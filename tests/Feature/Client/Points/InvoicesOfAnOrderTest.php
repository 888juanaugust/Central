<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Points\InvoiceSettlement;
use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointSettlements;
use App\Client\Filament\Pages\OrderApprovals;
use App\Client\Models\CustomerPointEntry;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Posting\PeriodLock;
use App\Models\GeneralLedger\Posting;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use Livewire\Livewire;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** An order's points follow every invoice made from it: the next takes what the last left, a changed one is worked out again, and what no invoice needs goes back to the shop. */
final class InvoicesOfAnOrderTest extends TestCase
{
    use PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
    }

    /** An accepted order of so many pieces with so many points on it, all the shop had. */
    private function orderWith(int $points = 1_000, int $qty = 10): SalesOrder
    {
        $this->given($points);
        $order = $this->order($qty, $this->gudangJakarta);
        $this->putOn($order, $points);

        return $this->accepted($order);
    }

    private function downPayment(int $amount): SalesDownPayment
    {
        $downPayment = SalesDownPayment::query()->create(['number' => 'DP-'.uniqid(), 'trans_date' => '2026-10-17', 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'amount' => $amount, 'taxable' => false, 'inclusive_tax' => false, 'created_by' => $this->owner->id]);
        $downPayment->refreshTotal();
        $this->docs->created($downPayment);

        return $downPayment->fresh();
    }

    private function resize(SalesInvoice|SalesOrder $document, int $qty): void
    {
        $this->revise($document, fn (SalesInvoice|SalesOrder $document) => $document->lines()->first()->update(['quantity' => $qty, 'base_quantity' => $qty]));
    }

    /** An invoice Finance made and then changed to so many pieces: it waits for the Owner. */
    private function changedByFinance(SalesOrder $order, int $qty): SalesInvoice
    {
        $this->actingAs($this->finance);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20', by: $this->finance);
        $this->resize($invoice, $qty);
        $this->actingAs($this->owner);

        return $invoice->fresh();
    }

    /** @return array{0: int, 1: int, 2: int} on the order, taken by its invoices, and what the shop has besides */
    private function stand(SalesOrder $order): array
    {
        $on = app(OrderPoints::class)->of($order);

        return [$on->points, $on->taken, $this->points()];
    }

    private function postingOf(SalesInvoice $invoice): ?Posting
    {
        $settlement = app(PointSettlements::class)->of($invoice);

        return $settlement === null ? null : Posting::active()->where('posting_key', $settlement->postingKey())->first();
    }

    public function test_the_first_invoice_takes_what_it_can_and_the_next_the_rest(): void
    {
        $order = $this->orderWith();
        $first = $this->invoicedFrom($order, 4, '2026-10-20');
        $this->assertSame([666_000, 666_000], [$first->total, $first->paid_amount]);
        $this->assertSame([1_000, 666, 0], $this->stand($order));

        $next = $this->invoicedFrom($order, 6, '2026-10-21');
        $this->assertSame([999_000, 334_000], [$next->total, $next->paid_amount]);
        $this->assertSame([1_000, 1_000, 0], $this->stand($order));
    }

    public function test_an_invoice_made_through_a_delivery_takes_them_too(): void
    {
        $order = $this->orderWith(100);
        $invoice = $this->billedFrom($this->deliver($order, 10), 10, '2026-10-20');

        $this->assertSame([100_000, [100, 100, 0]], [$invoice->paid_amount, $this->stand($order)]);
    }

    public function test_what_no_invoice_needed_comes_back(): void
    {
        $order = $this->orderWith();
        $invoice = $this->invoicedFrom($order, 9, '2026-10-20', less: $this->downPayment(1_000_000));
        $this->assertSame([1_000, 498, 0], $this->stand($order), 'one piece is still to be invoiced');

        $this->resize($invoice, 10);
        $this->assertSame([665, 665, 335], $this->stand($order));
        $this->assertSame(['invoiced'], CustomerPointEntry::query()->where('kind', 'given_back')->pluck('reason')->all());
    }

    public function test_a_deleted_invoice_gives_its_points_back_to_the_order(): void
    {
        $order = $this->orderWith();
        $first = $this->invoicedFrom($order, 4, '2026-10-20');
        $this->invoicedFrom($order, 6, '2026-10-21');
        $this->docs->delete($first->fresh());

        $this->assertSame([1_000, 334, 0], $this->stand($order));
        $this->assertSame(666, app(OrderPoints::class)->of($order)->open());
        $this->assertSame(666_000, $this->invoicedFrom($order, 4, '2026-10-22')->paid_amount);
    }

    public function test_an_invoice_changed_twice_before_the_owner_approves(): void
    {
        $order = $this->orderWith();
        $invoice = $this->changedByFinance($order, 5);
        $this->assertSame([null, 0, 832], [$this->postingOf($invoice), $invoice->paid_amount, app(OrderPoints::class)->of($order)->taken], 'kept for it, not yet paid');

        $this->actingAs($this->finance);
        $this->resize($invoice, 3);
        $this->assertSame([null, 0], [$this->postingOf($invoice), $invoice->fresh()->paid_amount]);

        app(ApprovalEngine::class)->approve($invoice->fresh(), $this->owner);
        $this->assertSame([499_500, 499_000, 499], [$invoice->fresh()->total, $invoice->fresh()->paid_amount, app(OrderPoints::class)->of($order)->taken]);
    }

    public function test_a_rejected_invoice_is_not_paid_by_points(): void
    {
        $order = $this->orderWith();
        $invoice = $this->changedByFinance($order, 5);
        app(ApprovalEngine::class)->reject($invoice, $this->owner, 'Salah jumlah');

        $this->assertSame([null, 0], [$this->postingOf($invoice), $invoice->fresh()->paid_amount]);
        $this->assertSame([1_000, 832, 0], $this->stand($order), 'still kept for it until it is changed or deleted');
    }

    public function test_an_invoice_approved_after_its_month_closed_is_paid_on_the_day_of_approval(): void
    {
        $invoice = $this->changedByFinance($this->orderWith(), 6);
        $this->onDay('2026-11-05', function () use ($invoice): void {
            app(PeriodLock::class)->close(2026, 10);
            app(ApprovalEngine::class)->approve($invoice->fresh(), $this->owner);
        });

        $this->assertSame([999_000, 'paid', '2026-11-05'], [$invoice->fresh()->paid_amount, $invoice->fresh()->payment_status, $this->postingOf($invoice)?->trans_date->toDateString()]);
        $this->assertSame('2026-10-20', app(InvoiceSettlement::class)->read($invoice->fresh())->settledOn?->toDateString(), 'for "paid on time" it is the day of the invoice');
    }

    public function test_a_down_payment_added_later_goes_before_the_points(): void
    {
        $order = $this->orderWith();
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20');
        $this->assertSame(665_000, $invoice->balance());

        $downPayment = $this->downPayment(1_000_000);
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->downPayments()->create(['sales_down_payment_id' => $downPayment->id, 'amount' => 1_000_000]));
        $invoice->refresh();
        $this->assertSame([665_000, 0, 'paid'], [$invoice->paid_amount, $invoice->balance(), $invoice->payment_status]);
        $this->assertSame([665, 665, 335], $this->stand($order));
    }

    public function test_one_invoice_for_two_orders_takes_the_oldest_order_first(): void
    {
        $later = $this->orderWith();
        $older = $this->onDay('2026-10-16', fn (): SalesOrder => $this->orderWith(300, 2));
        $invoice = $this->invoicedFrom($later, 2, '2026-10-20');
        $this->assertSame([333, 0], [app(OrderPoints::class)->of($later)->taken, app(OrderPoints::class)->of($older)->taken]);

        $line = $older->lines()->first();
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->lines()->create(['sort' => 1, 'item_id' => $line->item_id, 'quantity' => 2, 'unit_id' => $line->unit_id, 'base_quantity' => 2, 'unit_price' => $line->unit_price,
            'tax_code_id' => $line->tax_code_id, 'warehouse_id' => $line->warehouse_id, 'source_line_type' => 'sales_order_line', 'source_line_id' => $line->id]));
        $this->assertSame([666_000, 666_000], [$invoice->fresh()->total, $invoice->fresh()->paid_amount]);
        $this->assertSame([300, 366], [app(OrderPoints::class)->of($older)->taken, app(OrderPoints::class)->of($later)->taken]);
    }

    public function test_an_order_lowered_to_what_was_invoiced_gives_the_rest_back_once_approved(): void
    {
        $order = $this->orderWith();
        $this->invoicedFrom($order, 4, '2026-10-20', less: $this->downPayment(500_000));
        $this->resize($order, 4);
        $this->assertSame([666, 166, 334], $this->stand($order), 'while it waits it keeps what its total has room for');

        $this->accepted($order);
        $this->assertSame([166, 166, 834], $this->stand($order));
    }

    public function test_a_cost_recalculation_leaves_the_settlement_alone(): void
    {
        $invoice = $this->invoicedFrom($this->orderWith(), 10, '2026-10-20');
        $settled = $this->postingOf($invoice)?->id;
        $billed = Posting::active()->where('posting_key', $invoice->postingKey())->value('id');
        $this->stock($this->gudangJakarta, 50, date: '2026-10-02', cost: 200_000);

        $this->assertNotSame($billed, Posting::active()->where('posting_key', $invoice->postingKey())->value('id'), 'the invoice was posted again at its new cost');
        $this->assertNotNull($settled);
        $this->assertSame([$settled, 1_000_000], [$this->postingOf($invoice)?->id, $invoice->fresh()->paid_amount]);
    }

    public function test_an_invoice_entered_or_saved_later_is_paid_on_its_own_date(): void
    {
        $order = $this->orderWith(200);
        $invoice = $this->onDay('2026-11-02', fn (): SalesInvoice => $this->invoicedFrom($order, 10, '2026-10-30'));
        $posting = $this->postingOf($invoice);
        $this->assertSame('2026-10-30', $posting?->trans_date->toDateString());

        $this->onDay('2026-11-03', fn () => $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->update(['description' => 'Alamat kirim diperbaiki'])));
        $this->assertSame($posting->id, $this->postingOf($invoice)?->id, 'nothing of the settlement changed, so October keeps it');
    }

    public function test_an_invoice_approved_days_later_is_paid_on_its_own_date(): void
    {
        $invoice = $this->changedByFinance($this->orderWith(), 6);
        $this->onDay('2026-11-03', fn () => app(ApprovalEngine::class)->approve($invoice->fresh(), $this->owner));

        $this->assertSame([999_000, '2026-10-20'], [$invoice->fresh()->paid_amount, $this->postingOf($invoice)?->trans_date->toDateString()]);
    }

    public function test_order_approvals_gives_back_what_no_invoice_needs(): void
    {
        $order = $this->orderWith();
        $this->invoicedFrom($order, 4, '2026-10-20', less: $this->downPayment(500_000));
        $this->resize($order, 4);

        $this->freshRequest();
        $this->actingAs($this->marketing);
        Livewire::test(OrderApprovals::class)->callTableAction('approve', $order->id);
        $this->assertSame(SalesOrder::APPROVED, $order->fresh()->approval_status);
        $this->assertSame([166, 166, 834], $this->stand($order));
    }

    public function test_points_an_invoice_frees_on_a_rejected_order_go_to_the_shop(): void
    {
        $order = $this->orderWith();
        $invoice = $this->invoicedFrom($order, 4, '2026-10-20');
        $this->resize($order, 9);
        app(ApprovalEngine::class)->reject($order->fresh(), $this->marketing, 'Tidak jadi');
        $this->assertSame([666, 666, 334], $this->stand($order));

        $this->resize($invoice, 2);
        $this->assertSame([333, 333, 667], $this->stand($order));
        $this->docs->delete($invoice->fresh());
        $this->assertSame([0, 0, 1_000], $this->stand($order));
    }
}
