<?php

namespace Tests\Feature\Client\Stock;

use App\Client\Domain\Stock\StockHint;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Shared\Enums\ItemType;
use App\Domain\Shared\Format;
use App\Filament\Resources\Sales\SalesOrders\Pages\CreateSalesOrder;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The stock a selling line can count on, said under the line as it is typed. */
class StockHintTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 10);
    }

    private function line(int $quantity, ?int $warehouseId = null, array $extra = []): array
    {
        return array_merge(['item_id' => $this->item->id, 'unit_id' => $this->item->unit1_id, 'quantity' => (string) $quantity, 'warehouse_id' => $warehouseId, 'source_line_id' => null], $extra);
    }

    private function hint(array $line, ?array $lines = null, $document = null): ?string
    {
        return app(StockHint::class)->hint($line, $this->customer->id, $lines ?? [$line], $document);
    }

    public function test_a_line_the_stock_covers_says_nothing(): void
    {
        $this->assertNull($this->hint($this->line(10)));
    }

    public function test_a_line_over_the_free_stock_says_how_much_is_free(): void
    {
        $this->assertSame(__('Free stock :quantity :unit at :warehouse', ['quantity' => Format::quantity('10'), 'unit' => 'PCS', 'warehouse' => 'Gudang Jakarta']), $this->hint($this->line(12)));
    }

    public function test_what_approved_orders_hold_is_not_free(): void
    {
        $held = $this->order(8);
        app(ApprovalEngine::class)->approve($held, $this->marketing);

        $this->assertStringContainsString(__('Free stock :quantity :unit at :warehouse', ['quantity' => Format::quantity('2'), 'unit' => 'PCS', 'warehouse' => 'Gudang Jakarta']), (string) $this->hint($this->line(3)));
    }

    public function test_an_order_being_edited_counts_its_own_holds_back(): void
    {
        $order = $this->order(8);
        app(ApprovalEngine::class)->approve($order, $this->marketing);

        $this->assertNull($this->hint($this->line(9), document: $order->fresh()), '2 free plus the 8 it holds');
        $this->assertNotNull($this->hint($this->line(11), document: $order->fresh()));
    }

    public function test_lines_of_the_same_item_at_the_same_warehouse_add_up(): void
    {
        $first = $this->line(6);
        $second = $this->line(6);

        $this->assertNotNull($this->hint($first, [$first, $second]), '12 asked of 10');
    }

    public function test_nothing_free_here_and_stock_elsewhere(): void
    {
        $this->stock($this->gudangSurabaya, 4);
        $this->stock($this->gudangJakarta, -10);

        $hint = (string) $this->hint($this->line(1, $this->gudangJakarta->id));
        $this->assertStringContainsString(__('No free stock at :warehouse', ['warehouse' => 'Gudang Jakarta']), $hint);
        $this->assertStringContainsString(__(':quantity elsewhere', ['quantity' => Format::quantity('4')]), $hint);
    }

    public function test_a_pulled_line_and_a_service_say_nothing(): void
    {
        $this->assertNull($this->hint($this->line(50, extra: ['source_line_id' => 1])));

        $service = $this->sampleItem(['number' => 'SVC-1', 'name' => 'Pasang', 'item_type' => ItemType::Service]);
        $line = ['item_id' => $service->id, 'unit_id' => $service->unit1_id, 'quantity' => '5', 'warehouse_id' => null, 'source_line_id' => null];
        $this->assertNull($this->hint($line));
    }

    public function test_an_empty_or_odd_quantity_says_nothing(): void
    {
        $this->assertNull($this->hint($this->line(0)));
        $this->assertNull($this->hint(['quantity' => 'abc'] + $this->line(1)));
    }

    public function test_the_order_screen_shows_the_hint_under_the_line(): void
    {
        $this->actingAs($this->sales);
        Livewire::test(CreateSalesOrder::class)
            ->fillForm(['customer_id' => $this->customer->id])
            ->set('data.lines', ['a' => ['item_id' => $this->item->id, 'quantity' => 12, 'unit_id' => $this->item->unit1_id, 'unit_price' => 150_000, 'discount_percent' => 0, 'discount_amount' => 0, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->gudangJakarta->id]])
            ->assertSee(__('Free stock :quantity :unit at :warehouse', ['quantity' => Format::quantity('10'), 'unit' => 'PCS', 'warehouse' => 'Gudang Jakarta']));
    }
}
