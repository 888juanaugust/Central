<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Points\InvoicePoints;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointRow;
use App\Client\Domain\Points\PointSettings;
use App\Client\Models\CustomerPointEntry;
use App\Domain\CashBank\GiroService;
use App\Domain\Documents\Accounts;
use App\Domain\Posting\PostingService;
use App\Models\Company\OpeningBalance;
use App\Models\GeneralLedger\Posting;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesReceipt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** An invoice paid by its due date gives points: 1.500.000 before tax at 100.000 a point is 15. */
final class EarningTest extends TestCase
{
    use PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
    }

    /** @return list<CustomerPointEntry> */
    private function live(?SalesInvoice $invoice = null): array
    {
        return app(PointLedger::class)->live()->when($invoice, fn ($rows) => $rows->where('source_type', 'sales_invoice')->where('source_id', $invoice->id))->orderBy('id')->get()->all();
    }

    public function test_an_invoice_paid_on_time_earns_on_its_value_before_tax(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $this->assertSame([], $this->live(), 'nothing before it is paid');

        $this->pay($invoice, '2026-11-14');

        [$row] = $this->live();
        $this->assertCount(1, $this->live());
        $this->assertSame(PointLedger::EARNED, $row->kind);
        $this->assertSame(15, $row->points);
        $this->assertSame($this->customer->id, $row->customer_id);
        $this->assertSame('2026-11-14', $row->entry_date->toDateString());
        $this->assertSame('2027-11-14', $row->expires_on->toDateString());
        $this->assertSame(100_000, $row->rate);
        $this->assertSame(['sales_invoice', $invoice->id, $invoice->number], [$row->source_type, $row->source_id, $row->source_number]);
        $this->assertSame(15, $this->points());
    }

    public function test_points_round_down_per_invoice(): void
    {
        $this->pointsOn();
        $this->pay($this->billed(5), '2026-11-01');
        $this->pay($this->billed(5), '2026-11-01');

        $this->assertSame(14, $this->points(), 'seven for each 750.000, not fifteen for both');
    }

    public function test_late_open_and_partly_paid_invoices_earn_nothing(): void
    {
        $this->pointsOn();
        $this->pay($this->billed(), '2026-11-17');
        $this->pay($this->billed(), '2026-11-01', 1_664_999);
        $this->billed();

        $this->assertSame([], $this->live());
    }

    public function test_what_a_discount_settled_does_not_earn(): void
    {
        $this->pointsOn();
        $this->pay($this->billed(), '2026-11-10', 1_648_350, 16_650);
        $this->assertSame(14, $this->points(), 'on 1.485.000');

        $this->pay($this->billed(), '2026-11-10', 0, 1_665_000);
        $this->assertSame(14, $this->points(), 'written off: no money came');
    }

    public function test_shipping_and_other_charges_do_not_earn(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->charges()->create(['sort' => 0, 'account_id' => Accounts::sales($this->item, $this->customer), 'amount' => 500_000, 'description' => 'Ongkir']));
        $this->pay($invoice, '2026-11-10');

        $this->assertSame(2_165_000, $invoice->fresh()->total);
        $this->assertSame(15, $this->points());
    }

    public function test_a_service_on_the_invoice_does_not_earn(): void
    {
        $this->pointsOn();
        $invoice = $this->billedWithService();
        $this->pay($invoice, '2026-11-10');

        $this->assertSame(2_220_000, $invoice->total);
        $this->assertSame(15, $this->points(), 'the goods alone');
    }

    public function test_an_invoice_of_billions_at_the_lowest_rate_can_still_be_paid(): void
    {
        $this->pointsOn(rate: 1);
        $this->pay($this->billed(10, price: 250_000_000), '2026-11-10');

        $this->assertSame(2_500_000_000, $this->points());
    }

    public function test_nothing_before_the_start_nothing_while_off_and_nothing_afterwards_for_those(): void
    {
        $before = $this->billed(date: '2026-10-16');
        $whileOff = $this->billed();
        $after = $this->billed(due: '2026-12-15');
        $this->pointsOn(from: '2026-10-17');
        $this->pointsOn(from: '2026-11-01', more: ['enabled' => false]);
        $this->pay($before, '2026-10-20');
        $this->pay($whileOff, '2026-11-10');
        $this->assertSame([], $this->live());

        $this->pointsOn(from: '2026-12-01');
        $this->pay($after, '2026-12-05');
        foreach ([$before, $whileOff, $after] as $invoice) {
            app(InvoicePoints::class)->refresh($invoice->id);
        }

        $this->assertSame([], $this->live($before));
        $this->assertSame([], $this->live($whileOff));
        $this->assertSame(15, $this->points());
    }

    public function test_opening_balances_never_earn(): void
    {
        $this->pointsOn();
        $old = OpeningBalance::query()->create(['party_type' => (new Customer)->getMorphClass(), 'party_id' => $this->customer->id, 'trans_date' => '2026-10-17', 'due_date' => '2026-11-16', 'amount' => 1_000_000, 'number' => 'OLD-9']);
        $this->docs->created($old);
        $this->revise($this->pay($this->billed(1, price: 50_000), '2026-11-01'), fn (SalesReceipt $receipt) => $receipt->lines()->create(['sort' => 1, 'receivable_type' => 'opening_balance', 'receivable_id' => $old->id, 'amount' => 1_000_000, 'discount' => 0]));

        $this->assertSame('paid', $old->fresh()->payment_status);
        $this->assertSame([], $this->live());
    }

    public function test_each_invoice_uses_the_rate_of_its_own_date(): void
    {
        $this->pointsOn(100_000);
        $this->pointsOn(200_000, from: '2026-11-01');
        $this->onDay('2026-11-05', function (): void {
            $this->pay($this->billed(due: '2026-11-30', date: '2026-10-31'), '2026-11-10');
            $this->assertSame(15, $this->points(), 'entered late, its own date counts');
            $this->pay($this->billed(due: '2026-11-30', date: '2026-11-01'), '2026-11-10');
            $this->assertSame(15 + 7, $this->points());
        });
    }

    public function test_a_change_starting_today_reaches_invoices_already_settled_today(): void
    {
        $this->pointsOn();
        $this->pay($this->billed(), '2026-10-17');
        $this->assertSame(15, $this->points());

        $this->pointsOn(300_000, from: '2026-10-17');
        $this->assertSame(5, $this->points());
        $this->assertCount(3, CustomerPointEntry::query()->get(), 'the first row stands beside the one that reverses it');

        $this->pointsOn(from: '2026-10-17', more: ['enabled' => false]);
        $this->assertSame(0, $this->points());
    }

    public function test_points_switched_on_and_off_on_one_day_leave_nothing(): void
    {
        $this->pointsOn(from: '2026-10-17');
        $this->pay($this->billed(), '2026-10-17');
        $this->assertSame(15, $this->points());

        $this->pointsOn(from: '2026-10-17', more: ['enabled' => false]);

        $this->assertNull(app(PointSettings::class)->startedOn());
        $this->assertSame([], $this->live());
    }

    public function test_a_receipt_changed_or_deleted_corrects_the_points(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $receipt = $this->pay($invoice, '2026-11-10');
        $this->assertSame(15, $this->points());

        $this->revise($receipt, fn (SalesReceipt $receipt) => $receipt->update(['trans_date' => '2026-11-17']));
        $this->assertSame(0, $this->points(), 'a day late after all');
        $this->revise($receipt, fn (SalesReceipt $receipt) => $receipt->update(['trans_date' => '2026-11-16']));
        $this->assertSame(15, $this->points());

        $this->docs->delete($receipt->fresh());
        $this->assertSame(0, $this->points());
    }

    public function test_a_receipt_moved_to_another_invoice_moves_the_points(): void
    {
        $this->pointsOn();
        $first = $this->billed();
        $second = $this->billed();
        $receipt = $this->pay($first, '2026-11-10');
        $this->revise($receipt, fn (SalesReceipt $receipt) => $receipt->lines()->first()->update(['receivable_id' => $second->id]));

        $this->assertSame([], $this->live($first));
        $this->assertSame(15, $this->live($second)[0]->points);
    }

    public function test_an_invoice_that_is_gone_or_not_posted_gives_nothing(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $this->pay($invoice, '2026-11-10');
        app(PostingService::class)->unpost($invoice->fresh());
        $this->assertSame(0, $this->points());

        app(PointLedger::class)->write(new PointRow(customerId: $this->customer->id, companyId: Company::bySlug('test')->id, kind: PointLedger::EARNED, points: 5, on: CarbonImmutable::parse('2026-10-17'),
            lot: InvoicePoints::lot(Company::bySlug('test')->id, 999_999), expiresOn: CarbonImmutable::parse('2027-10-17'), sourceType: 'sales_invoice', sourceId: 999_999));
        app(InvoicePoints::class)->refresh(999_999);
        $this->assertSame(0, $this->points());
    }

    public function test_posting_the_same_documents_again_writes_nothing(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $receipt = $this->pay($invoice, '2026-11-10');
        $rows = CustomerPointEntry::query()->count();

        $this->revise($receipt, fn () => null);
        app(PostingService::class)->post($invoice->fresh());
        app(InvoicePoints::class)->refreshSince(CarbonImmutable::parse('2026-10-01'));

        $this->assertSame(1, $rows);
        $this->assertSame($rows, CustomerPointEntry::query()->count());
    }

    public function test_a_cleared_giro_earns_and_a_bounced_one_does_not(): void
    {
        $this->pointsOn();
        $cleared = $this->payByGiro($this->billed(), '2026-11-01');
        $bounced = $this->payByGiro($this->billed(), '2026-11-01');
        $this->assertSame(0, $this->points(), 'a giro in hand is not money yet');

        app(GiroService::class)->clear($cleared->giro, '2026-11-16');
        app(GiroService::class)->bounce($bounced->giro, '2026-11-10');

        $this->assertSame(15, $this->points());
        $this->assertSame('2026-11-16', $this->live()[0]->entry_date->toDateString());
    }

    public function test_a_down_payment_paid_later_gives_the_points_of_its_invoice(): void
    {
        $this->pointsOn();
        $downPayment = SalesDownPayment::query()->create(['number' => 'DP-1', 'trans_date' => '2026-10-17', 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'amount' => 333_000, 'taxable' => false, 'inclusive_tax' => false, 'created_by' => $this->owner->id]);
        $downPayment->refreshTotal();
        $this->docs->created($downPayment);
        $invoice = $this->billed();
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->downPayments()->create(['sales_down_payment_id' => $downPayment->id, 'amount' => 333_000]));
        $this->pay($invoice, '2026-11-01');
        $this->assertSame(0, $this->points());

        $this->revise($this->pay($this->billed(1, price: 50_000), '2026-11-02'), fn (SalesReceipt $receipt) => $receipt->lines()->create(['sort' => 1, 'receivable_type' => 'sales_down_payment', 'receivable_id' => $downPayment->id, 'amount' => 333_000, 'discount' => 0]));

        $this->assertSame(15, $this->points());
        $this->assertSame('2026-11-02', $this->live($invoice)[0]->entry_date->toDateString());
    }

    public function test_two_companies_with_the_same_invoice_id_keep_their_own_points(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $other = Company::bySlug('other');
        app(PointLedger::class)->write(new PointRow(customerId: $this->customer->id, companyId: $other->id, kind: PointLedger::EARNED, points: 40, on: CarbonImmutable::parse('2026-10-17'),
            lot: InvoicePoints::lot($other->id, $invoice->id), expiresOn: CarbonImmutable::parse('2027-10-17'), sourceType: 'sales_invoice', sourceId: $invoice->id, sourceNumber: 'INV-X'));

        $receipt = $this->pay($invoice, '2026-11-10');
        $this->assertSame(55, $this->points());
        $this->docs->delete($receipt);

        $this->assertSame(40, $this->points());
    }

    public function test_a_new_cost_posts_the_invoices_again_and_leaves_the_points_alone(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $this->pay($invoice, '2026-11-10');
        $posted = Posting::active()->where('posting_key', $invoice->postingKey())->value('id');
        $held = 0;
        DB::listen(function ($query) use (&$held): void {
            $held += (int) in_array("customer-points:{$this->customer->id}", $query->bindings, true);
        });
        $this->stock($this->gudangJakarta, 50, date: '2026-10-02', cost: 130_000);

        $this->assertNotSame($posted, Posting::active()->where('posting_key', $invoice->postingKey())->value('id'), 'posted again at the new cost');
        $this->assertSame(0, $held, 'a cost changes no points: the customer is not held while the documents are posted');

        $this->assertSame(15, $this->points());

        $this->giveBack($invoice, 2, '2026-11-20');
        $this->assertGreaterThan(0, $held);
        $this->assertSame(12, $this->points(), 'a document made by a person is still looked at');
    }

    public function test_the_customer_is_held_before_the_payments_are_read(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $asked = [];
        DB::listen(function ($query) use (&$asked): void {
            $asked[] = $query->sql;
        });
        app(InvoicePoints::class)->refresh($invoice->id);

        $first = fn (string $text): int => array_key_first(array_filter($asked, fn (string $sql): bool => str_contains($sql, $text))) ?? PHP_INT_MAX;
        $this->assertLessThan($first('payment_allocations'), $first('pg_advisory_xact_lock'), 'two receipts of one invoice posted at once: the second sees the first');
    }
}
