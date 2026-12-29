<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Pricing;

use App\Client\Models\CustomerPriceRule;
use App\Client\Models\PriceListItem;
use App\Client\Models\PriceListVersion;
use App\Filament\Resources\Sales\SalesOrders\Pages\CreateSalesOrder;
use App\Models\Inventory\Unit;
use App\Models\Sales\SalesOrder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/**
 * A selling line typed by hand is priced again when its unit changes (the
 * price follows the unit) and when its quantity changes while the customer
 * has a rule that starts at a quantity, whatever the item. Without such a
 * rule a quantity change keeps the line's price.
 */
class LineRepricingTest extends TestCase
{
    use OrderFlow;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 100);
        $this->assertFalse((bool) $this->item->fresh()->use_wholesale_price, 'an ordinary item, not wholesale-priced');
        $version = PriceListVersion::query()->create(['effective_from' => '2026-10-01', 'status' => PriceListVersion::PUBLISHED, 'published_at' => now(), 'published_by' => $this->owner->id]);
        PriceListItem::query()->create(['version_id' => $version->id, 'item_id' => $this->item->id, 'price' => 150_000, 'qty_per_ctn' => 12, 'is_active' => true]);
    }

    /** The order screen with one line of the item, picked as a person would. */
    private function form(int $quantity = 1): Testable
    {
        $page = Livewire::test(CreateSalesOrder::class)->fillForm(['customer_id' => $this->customer->id]);
        $this->key = (string) array_key_first($page->get('data.lines'));
        $page->set("data.lines.{$this->key}.item_id", $this->item->id)
            ->set("data.lines.{$this->key}.warehouse_id", $this->gudangJakarta->id)
            ->set("data.lines.{$this->key}.quantity", $quantity);

        return $page;
    }

    private function line(Testable $page, string $field): mixed
    {
        return $page->get("data.lines.{$this->key}.{$field}");
    }

    public function test_a_discount_rule_from_a_quantity_comes_and_goes_with_the_quantity(): void
    {
        CustomerPriceRule::query()->create(['customer_id' => $this->customer->id, 'item_id' => $this->item->id, 'min_base_quantity' => 12, 'discount_percent' => 10, 'reason' => 'bulk']);
        $this->actingAs($this->sales);

        $page = $this->form(11);
        $this->assertEquals(0, (float) $this->line($page, 'discount_percent'));

        $page->set("data.lines.{$this->key}.quantity", 12);
        $this->assertEquals(10, (float) $this->line($page, 'discount_percent'));
        $page->assertSee(__('Discount :percent · :why', ['percent' => '10%', 'why' => __('the customer\'s own price rule, from :quantity :unit', ['quantity' => '12', 'unit' => 'PCS'])]));

        $page->set("data.lines.{$this->key}.quantity", 11);
        $this->assertEquals(0, (float) $this->line($page, 'discount_percent'));
    }

    public function test_a_blanket_rule_from_a_quantity_comes_and_goes_with_the_quantity(): void
    {
        CustomerPriceRule::query()->create(['customer_id' => $this->customer->id, 'item_id' => null, 'min_base_quantity' => 12, 'discount_percent' => 5, 'reason' => 'bulk, every item']);
        $this->actingAs($this->sales);

        $page = $this->form(11);
        $this->assertEquals(0, (float) $this->line($page, 'discount_percent'));

        $page->set("data.lines.{$this->key}.quantity", 12);
        $this->assertEquals(5, (float) $this->line($page, 'discount_percent'), 'a rule for every item starts at a quantity too');

        $page->set("data.lines.{$this->key}.quantity", 11);
        $this->assertEquals(0, (float) $this->line($page, 'discount_percent'));
    }

    public function test_a_quantity_rule_not_in_force_for_the_customer_leaves_a_typed_price(): void
    {
        $other = $this->sampleCustomer(['number' => 'C-OTHER', 'name' => 'Other Trading']);
        $rules = [
            'inactive' => ['is_active' => false],
            'ended before the order\'s date' => ['effective_until' => '2026-10-01'],
            'not yet in force' => ['effective_from' => '2026-11-01'],
            'another customer\'s' => ['customer_id' => $other->id],
        ];
        $this->actingAs($this->owner);

        foreach ($rules as $why => $attributes) {
            CustomerPriceRule::query()->delete();
            CustomerPriceRule::query()->create($attributes + ['customer_id' => $this->customer->id, 'item_id' => $this->item->id, 'min_base_quantity' => 12, 'discount_percent' => 10, 'reason' => 'bulk']);

            $page = $this->form(2);
            $page->set("data.lines.{$this->key}.unit_price", 140_000)
                ->set("data.lines.{$this->key}.quantity", 30);
            $this->assertEquals(140_000, (float) $this->line($page, 'unit_price'), "a rule {$why} does not price the line again");
            $this->assertEquals(0, (float) $this->line($page, 'discount_percent'), $why);
        }
    }

    public function test_a_price_rule_from_a_quantity_prices_the_line_and_the_order_saves(): void
    {
        CustomerPriceRule::query()->create(['customer_id' => $this->customer->id, 'item_id' => $this->item->id, 'min_base_quantity' => 12, 'price' => 95_000, 'reason' => 'bulk']);
        $this->actingAs($this->sales);

        $page = $this->form(12);
        $this->assertEquals(95_000, (float) $this->line($page, 'unit_price'));
        $page->call('create')->assertHasNoFormErrors();
        $this->assertEquals(95_000, (float) SalesOrder::query()->sole()->lines()->sole()->unit_price);
    }

    public function test_without_a_quantity_rule_a_typed_price_stays_when_the_quantity_changes(): void
    {
        CustomerPriceRule::query()->create(['customer_id' => $this->customer->id, 'item_id' => $this->item->id, 'discount_percent' => 5, 'reason' => 'loyal']);
        $this->actingAs($this->owner);

        $page = $this->form(2);
        $page->set("data.lines.{$this->key}.unit_price", 140_000)
            ->set("data.lines.{$this->key}.quantity", 30);
        $this->assertEquals(140_000, (float) $this->line($page, 'unit_price'));
    }

    public function test_a_unit_change_prices_the_line_in_its_unit_and_sales_can_save(): void
    {
        $carton = Unit::query()->where('name', 'CTN')->firstOrFail();
        $this->item->units()->create(['sort' => 0, 'unit_id' => $carton->id, 'ratio' => 12, 'sell_price' => 0]);
        $this->actingAs($this->sales);

        $page = $this->form(2);
        $page->set("data.lines.{$this->key}.unit_id", $carton->id);
        $this->assertEquals(1_800_000, (float) $this->line($page, 'unit_price'), '12 × 150,000');

        $page->set("data.lines.{$this->key}.unit_id", $this->item->unit1_id);
        $this->assertEquals(150_000, (float) $this->line($page, 'unit_price'));

        $page->set("data.lines.{$this->key}.unit_id", $carton->id)->call('create')->assertHasNoFormErrors();
        $this->assertSame(24.0, (float) SalesOrder::query()->sole()->lines()->sole()->base_quantity);
    }

    public function test_a_pulled_line_keeps_its_price(): void
    {
        CustomerPriceRule::query()->create(['customer_id' => $this->customer->id, 'item_id' => $this->item->id, 'min_base_quantity' => 12, 'discount_percent' => 10, 'reason' => 'bulk']);
        $this->actingAs($this->owner);

        $page = $this->form(2);
        $page->set("data.lines.{$this->key}.source_line_id", 99)
            ->set("data.lines.{$this->key}.quantity", 12);
        $this->assertEquals(0, (float) $this->line($page, 'discount_percent'));
    }
}
