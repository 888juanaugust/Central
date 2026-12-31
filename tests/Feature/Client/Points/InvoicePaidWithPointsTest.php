<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointSettlements;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\PointSettlement;
use App\Domain\Documents\Accounts;
use App\Domain\Documents\PaymentStatus;
use App\Domain\Posting\DocumentRepository;
use App\Domain\Reports\Period;
use App\Domain\Reports\TradeReports;
use App\Domain\Sales\CommissionCalculator;
use App\Domain\Sales\CreditCheck;
use App\Domain\Tax\CoretaxXmlWriter;
use App\Domain\Tax\LegacyCsvWriter;
use App\Models\Company\AuditLog;
use App\Models\GeneralLedger\JournalLine;
use App\Models\GeneralLedger\Posting;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesmanCommission;
use App\Models\Sales\SalesOrder;
use Illuminate\Database\Eloquent\Collection;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** An order's points pay its invoice on the invoice's date, change none of its amounts, and count as paid for everyone who asks. */
final class InvoicePaidWithPointsTest extends TestCase
{
    use PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
    }

    /** An accepted order of ten pieces (1.665.000) with so many points on it. */
    private function orderWith(int $points): SalesOrder
    {
        $order = $this->order(10, $this->gudangJakarta);
        if ($points > 0) {
            $this->given($points);
            $this->putOn($order, $points);
        }

        return $this->accepted($order);
    }

    private function earned(SalesInvoice $invoice): int
    {
        return (int) CustomerPointEntry::query()->where('source_type', 'sales_invoice')->where('source_id', $invoice->id)->sum('points');
    }

    public function test_the_points_pay_the_invoice_on_its_date(): void
    {
        $order = $this->orderWith(100);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20');

        $this->assertSame([1_665_000, 100_000, 1_565_000, PaymentStatus::PARTIAL], [$invoice->total, $invoice->paid_amount, $invoice->balance(), $invoice->payment_status]);
        $settlement = app(PointSettlements::class)->of($invoice);
        $this->assertSame([100_000, '2026-10-20', $invoice->number], [$settlement->amount, $settlement->trans_date->toDateString(), $settlement->number]);
        $lines = JournalLine::query()->whereHas('posting', fn ($query) => $query->whereNull('superseded_at')->where('document_type', 'point_settlement'))->with('account')->orderBy('sort')->get();
        $this->assertSame([['4310', 100_000, 0], [Accounts::receivable($this->customer), 0, 100_000]],
            [[$lines[0]->account->no, (int) $lines[0]->debit, (int) $lines[0]->credit], [$lines[1]->account_id, (int) $lines[1]->debit, (int) $lines[1]->credit]]);
        $this->assertSame('2026-10-20', $lines[0]->trans_date->toDateString());

        $on = app(OrderPoints::class)->of($order);
        $this->assertSame([100, 100, 0], [$on->points, $on->taken, $on->open()]);
        $log = AuditLog::query()->where('action', 'points_settled')->sole();
        $this->assertSame([$invoice->id, 0, 100_000], [$log->document_id, $log->meta['before']['amount'], $log->meta['after']['amount']]);
    }

    public function test_the_invoice_its_tax_base_and_its_tax_are_those_without_points(): void
    {
        $with = $this->invoicedFrom($this->orderWith(100), 10, '2026-10-20');
        $without = $this->invoicedFrom($this->orderWith(0), 10, '2026-10-20');

        $header = ['subtotal', 'discount_amount', 'charges_total', 'dpp_total', 'tax_total', 'total', 'down_payment_total'];
        $this->assertSame($without->only($header), $with->only($header));
        $line = ['quantity', 'unit_price', 'discount_percent', 'discount_amount', 'dpp_amount', 'tax_amount'];
        $this->assertSame($without->lines()->first()->only($line), $with->lines()->first()->only($line));
        foreach ([CoretaxXmlWriter::class, LegacyCsvWriter::class] as $writer) {
            $row = fn (SalesInvoice $invoice): string => str_replace($invoice->number, 'INV', app($writer)->write(new Collection([$invoice])));
            $this->assertSame($row($without), $row($with));
        }
    }

    public function test_an_order_paid_whole_with_points(): void
    {
        $invoice = $this->invoicedFrom($this->orderWith(1_665), 10, '2026-10-20');

        $this->assertSame([1_665_000, 0, 'paid'], [$invoice->paid_amount, $invoice->balance(), $invoice->payment_status]);
        $this->assertSame([0, 0], [$this->earned($invoice), $this->points()]);
    }

    public function test_what_points_paid_does_not_earn(): void
    {
        $invoice = $this->invoicedFrom($this->orderWith(100), 10, '2026-10-20');
        $this->pay($invoice, '2026-10-30');

        $this->assertSame('paid', $invoice->fresh()->payment_status);
        $this->assertSame(14, $this->earned($invoice), 'not the 15 of an invoice paid in money');
    }

    public function test_a_down_payment_goes_first(): void
    {
        $downPayment = SalesDownPayment::query()->create(['number' => 'DP-1', 'trans_date' => '2026-10-17', 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'amount' => 1_000_000, 'taxable' => false, 'inclusive_tax' => false, 'created_by' => $this->owner->id]);
        $downPayment->refreshTotal();
        $this->docs->created($downPayment);
        $order = $this->orderWith(1_000);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20', less: $downPayment);

        $this->assertSame([1_000_000, 665_000, 0], [$invoice->down_payment_total, $invoice->paid_amount, $invoice->balance()]);
        $this->assertSame(665, app(OrderPoints::class)->of($order)->taken);
    }

    public function test_points_pay_in_whole_points(): void
    {
        $this->pointsOn(value: 7_000, from: '2026-10-17');
        $invoice = $this->invoicedFrom($this->orderWith(237), 10, '2026-10-20');

        $this->assertSame([1_659_000, 6_000], [$invoice->paid_amount, $invoice->balance()]);
    }

    public function test_the_commission_counts_what_points_paid(): void
    {
        [$ana, $ben] = [$this->sampleEmployee(['name' => 'Ana']), $this->sampleEmployee(['number' => 'EMP-00002', 'name' => 'Ben'])];
        SalesmanCommission::query()->create(['name' => 'Lima persen', 'active_period' => 'forever', 'salesman_scope' => 'all', 'requirement' => 'none', 'gain_type' => 'percent', 'gain_basis' => 'sales_value', 'gain_value' => 5, 'is_active' => true]);
        foreach ([[$ana, 100], [$ben, 0]] as [$salesperson, $points]) {
            $invoice = $this->invoicedFrom($this->orderWith($points), 10, '2026-10-20');
            $invoice->lines()->update(['salesman_id' => $salesperson->id]);
            $this->pay($invoice, '2026-10-30');
        }

        $rows = collect(app(CommissionCalculator::class)->statement('2026-10-01', '2026-10-31', 'payment'))->keyBy('name');
        $this->assertSame([1_500_000, 75_000], [$rows['Ben']['sales'], $rows['Ben']['commission']]);
        $this->assertSame([1_500_000, 75_000], [$rows['Ana']['sales'], $rows['Ana']['commission']]);
    }

    public function test_the_credit_check_counts_the_full_order_until_it_is_invoiced(): void
    {
        $order = $this->orderWith(100);
        $check = app(CreditCheck::class);
        $this->assertSame([1_665_000, 0], [$check->openOrders($this->customer), $check->exposure($this->customer)]);

        $this->invoicedFrom($order, 10, '2026-10-20');
        $this->assertSame([0, 1_565_000], [$check->openOrders($this->customer), $check->exposure($this->customer)]);
    }

    public function test_the_customer_statement_shows_what_points_paid(): void
    {
        $invoice = $this->invoicedFrom($this->orderWith(100), 10, '2026-10-20');

        $rows = collect(TradeReports::statement('customer', $this->customer->id, Period::month(2026, 10)));
        $points = $rows->firstWhere('kind', __('Points'));
        $this->assertSame([$invoice->number, null, 100_000, 1_565_000], [$points['number'] ?? null, $points['charge'] ?? null, $points['payment'] ?? null, $points['balance'] ?? null]);
        $this->assertSame(1_565_000, $rows->last()['balance'], 'what the shop owes');
        $this->assertSame([], collect(TradeReports::statement('vendor', $this->customer->id, Period::month(2026, 10)))->where('kind', __('Points'))->all());
    }

    public function test_points_alone_do_not_lock_the_invoice_and_a_receipt_does(): void
    {
        $invoice = $this->invoicedFrom($this->orderWith(100), 10, '2026-10-20');
        $this->assertNull(app(DocumentRepository::class)->lockReason($invoice));

        $this->pay($invoice, '2026-10-30', 50_000);
        $this->assertStringContainsString('payments have been applied', (string) app(DocumentRepository::class)->lockReason($invoice->fresh()));
    }

    public function test_an_order_without_points_makes_no_settlement(): void
    {
        $this->invoicedFrom($this->orderWith(0), 10, '2026-10-20');
        $this->billed();

        $this->assertSame([0, 0], [PointSettlement::query()->count(), Posting::query()->where('document_type', 'point_settlement')->count()]);
    }
}
