<?php

namespace Tests\Feature\Client;

use App\Client\Domain\Pricing\BelowCost;
use App\Client\Domain\Warehouse\DeliveryMaker;
use App\Domain\Approval\ApprovalEngine;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use Brick\Math\BigDecimal;
use RuntimeException;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** A sale below the moving-average cost: the Owner approves it, whoever holds the seat; cost stays hidden without the right. */
class BelowCostTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 20, date: '2026-10-01', cost: 100_000);
    }

    public function test_an_order_priced_at_or_above_cost_is_approved_by_its_seat(): void
    {
        $order = $this->order(2, price: 100_000);

        $this->assertSame([], app(BelowCost::class)->ofDocument($order));
        $this->assertTrue(app(ApprovalEngine::class)->approve($order, $this->marketing));
    }

    public function test_an_order_below_cost_is_refused_to_the_seat_and_approved_by_the_owner(): void
    {
        $order = $this->order(2, price: 90_000);
        $this->assertCount(1, app(BelowCost::class)->ofDocument($order));

        try {
            app(ApprovalEngine::class)->approve($order, $this->marketing);
            $this->fail('the marketing seat may not approve a sale below cost');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('below cost', $e->getMessage());
        }
        $this->assertSame(SalesOrder::AWAITING, $order->fresh()->approval_status);

        $this->assertTrue(app(ApprovalEngine::class)->approve($order->fresh(), $this->owner));
        $this->assertSame(SalesOrder::APPROVED, $order->fresh()->approval_status);
    }

    public function test_a_discount_that_takes_the_price_under_cost_counts(): void
    {
        $order = $this->order(2, price: 105_000);
        $order->lines()->update(['discount_percent' => 10]);
        $order->refreshTotal();

        $this->assertCount(1, app(BelowCost::class)->ofDocument($order->fresh()), '105.000 less 10 % is 94.500, under 100.000');
    }

    public function test_an_invoice_below_cost_waits_for_the_owner_unless_its_order_was_approved_at_that_price(): void
    {
        // Entered by Finance, so the Owner approving it is a second person.
        $this->actingAs($this->finance);
        $direct = SalesInvoice::query()->create(['number' => 'INV-DIRECT', 'trans_date' => today()->toDateString(), 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'taxable' => true, 'inclusive_tax' => false,
            'payment_term_id' => $this->customer->payment_term_id, 'created_by' => $this->finance->id]);
        $direct->lines()->create(['sort' => 0, 'item_id' => $this->item->id, 'quantity' => 1, 'unit_id' => $this->item->unit1_id, 'base_quantity' => 1, 'unit_price' => 80_000, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->gudangJakarta->id]);
        $direct->refreshTotal();
        $this->docs->created($direct);
        $direct = $direct->fresh();
        $this->actingAs($this->owner);
        $engine = app(ApprovalEngine::class);
        $this->assertFalse($engine->isApproved($direct), 'a direct invoice below cost waits');
        $this->assertThrows(fn () => $engine->approve($direct, $this->marketing), RuntimeException::class, 'below cost');
        $this->assertTrue($engine->approve($direct->fresh(), $this->owner));

        $order = $this->order(2, price: 90_000);
        $engine->approve($order, $this->owner);
        $this->actingAs($this->owner);
        $delivery = app(DeliveryMaker::class)->make($order->fresh(), $this->gudangJakarta, [], $this->owner);
        $line = $delivery->lines()->first();
        $invoice = SalesInvoice::query()->create(['number' => 'INV-FROM-SJ', 'trans_date' => today()->toDateString(), 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'taxable' => true, 'inclusive_tax' => false,
            'payment_term_id' => $this->customer->payment_term_id, 'created_by' => $this->finance->id]);
        $invoice->lines()->create(['sort' => 0, 'item_id' => $line->item_id, 'quantity' => 2, 'unit_id' => $line->unit_id, 'base_quantity' => 2, 'unit_price' => $line->unit_price, 'tax_code_id' => $line->tax_code_id,
            'warehouse_id' => $this->gudangJakarta->id, 'source_line_type' => 'delivery_line', 'source_line_id' => $line->id]);
        $invoice->refreshTotal();
        $this->docs->created($invoice);

        $this->assertTrue($engine->isApproved($invoice->fresh()), 'the Owner approved this price on the order already');
    }

    public function test_the_words_show_cost_only_to_a_user_with_the_cost_right(): void
    {
        $words = fn ($user) => app(BelowCost::class)->words(BigDecimal::of('100000'), $user);

        $this->assertSame(__('Below cost'), $words($this->marketing));
        $this->assertStringContainsString('100.000', $words($this->inventory), 'Purchasing holds the cost right');
    }
}
