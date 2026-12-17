<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Pricing;

use App\Client\Domain\Pricing\DiscountNote;
use App\Client\Models\CustomerPriceRule;
use App\Client\Models\PriceListItem;
use App\Client\Models\PriceListVersion;
use App\Domain\Shared\Format;
use App\Filament\Resources\Sales\SalesOrders\Pages\CreateSalesOrder;
use App\Models\Sales\PriceCategory;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** Where a selling line's discount comes from, said plainly under the line as it is typed. */
class DiscountNoteTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 10);
    }

    private function line(int $quantity, string $discount, array $extra = []): array
    {
        return array_merge(['item_id' => $this->item->id, 'unit_id' => $this->item->unit1_id, 'quantity' => (string) $quantity, 'discount_percent' => $discount, 'source_line_id' => null], $extra);
    }

    private function note(array $line): ?string
    {
        return app(DiscountNote::class)->note($line, $this->customer->id, today());
    }

    private function listPrice(int $price = 150_000): void
    {
        $version = PriceListVersion::query()->create(['effective_from' => '2026-10-01', 'status' => PriceListVersion::PUBLISHED, 'published_at' => now(), 'published_by' => $this->owner->id]);
        PriceListItem::query()->create(['version_id' => $version->id, 'item_id' => $this->item->id, 'price' => $price, 'qty_per_ctn' => 12, 'is_active' => true]);
    }

    private function words(string $percent, string $why): string
    {
        return __('Discount :percent · :why', ['percent' => Format::percent($percent), 'why' => $why]);
    }

    public function test_a_customer_rule_from_a_quantity_is_named_once_the_quantity_reaches_it(): void
    {
        $this->listPrice();
        CustomerPriceRule::query()->create(['customer_id' => $this->customer->id, 'item_id' => $this->item->id, 'min_base_quantity' => 12, 'discount_percent' => 10, 'reason' => 'bulk']);

        $this->assertNull($this->note($this->line(11, '10')), 'below the break the pricing gives no discount: a typed 10 % is not explained');
        $this->assertSame($this->words('10', __('the customer\'s own price rule, from :quantity :unit', ['quantity' => Format::quantity('12'), 'unit' => 'PCS'])), $this->note($this->line(12, '10')));
    }

    public function test_a_customer_rule_for_every_quantity(): void
    {
        $this->listPrice();
        CustomerPriceRule::query()->create(['customer_id' => $this->customer->id, 'item_id' => null, 'discount_percent' => 5, 'reason' => 'loyal']);

        $this->assertSame($this->words('5', __('the customer\'s own price rule')), $this->note($this->line(1, '5')));
    }

    public function test_the_tiers_blanket_discount_names_the_tier(): void
    {
        $this->listPrice();
        $tier = PriceCategory::query()->findOrFail($this->customer->price_category_id);
        $tier->update(['blanket_discount_percent' => 10]);

        $this->assertSame($this->words('10', __('tier :name', ['name' => $tier->name])), $this->note($this->line(3, '10')));
    }

    public function test_the_items_own_discount(): void
    {
        $this->item->update(['default_discount' => 15]);

        $this->assertSame($this->words('15', __('the item\'s own discount')), $this->note($this->line(2, '15')));
    }

    public function test_a_typed_discount_a_pulled_line_and_no_discount_say_nothing(): void
    {
        $this->assertNull($this->note($this->line(2, '7')), 'typed by hand');
        $this->assertNull($this->note($this->line(2, '0')));
        $this->item->update(['default_discount' => 15]);
        $this->assertNull($this->note($this->line(2, '15', ['source_line_id' => 1])), 'pulled from an order: the order priced it');
    }

    public function test_the_order_screen_shows_the_note_beside_the_stock_hint(): void
    {
        $this->listPrice();
        $tier = PriceCategory::query()->findOrFail($this->customer->price_category_id);
        $tier->update(['blanket_discount_percent' => 10]);

        $this->actingAs($this->sales);
        Livewire::test(CreateSalesOrder::class)
            ->fillForm(['customer_id' => $this->customer->id])
            ->set('data.lines', ['a' => ['item_id' => $this->item->id, 'quantity' => 12, 'unit_id' => $this->item->unit1_id, 'unit_price' => 150_000, 'discount_percent' => 10, 'discount_amount' => 0, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->gudangJakarta->id]])
            ->assertSeeHtml('<span class="ae-line-note">'.e($this->words('10', __('tier :name', ['name' => $tier->name]))).'</span>')
            ->assertSee(__('Free stock :quantity :unit at :warehouse', ['quantity' => Format::quantity('10'), 'unit' => 'PCS', 'warehouse' => 'Gudang Jakarta']));
    }
}
