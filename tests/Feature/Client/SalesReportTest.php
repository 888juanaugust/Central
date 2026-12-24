<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Reports\SalesCharts;
use App\Client\Domain\Reports\SeatScope;
use App\Client\Filament\Pages\SalesReport;
use App\Domain\Reports\Period;
use App\Models\Inventory\Item;
use App\Models\Inventory\ItemBrand;
use App\Models\Inventory\ItemCategory;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The Sales Report: sales by month, the top items, by brand and by category, a seat's own customers only. */
class SalesReportTest extends TestCase
{
    use OrderFlow;

    private Item $bearing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $yuholi = ItemBrand::query()->firstOrCreate(['name' => 'YUHOLI']);
        $osborn = ItemBrand::query()->firstOrCreate(['name' => 'OSBORN']);
        $hydraulic = ItemCategory::query()->firstOrCreate(['name' => 'HYDRAULIC PART']);
        $bearingPart = ItemCategory::query()->firstOrCreate(['name' => 'BEARING PART']);
        $this->item->forceFill(['brand_id' => $yuholi->id, 'category_id' => $hydraulic->id])->save();
        $this->bearing = $this->sampleItem(['number' => 'BRG-01', 'name' => 'Bearing roda depan', 'brand_id' => $osborn->id, 'category_id' => $bearingPart->id]);
        $this->stock($this->gudangJakarta, 100, null, '2026-07-01');
        $this->stock($this->gudangJakarta, 100, $this->bearing, '2026-07-01');
    }

    public function test_sales_are_added_up_by_month_item_brand_and_category(): void
    {
        $this->invoice(2, 100_000, null, '2026-08-10');          // 200.000
        $this->invoice(3, 100_000, null, '2026-10-05');          // 300.000
        $this->invoice(4, 150_000, $this->bearing, '2026-10-12'); // 600.000
        $charts = app(SalesCharts::class);
        $period = new Period('2026-07-01', '2026-10-31');

        $months = $charts->byMonth($period);
        $this->assertSame(['2026-07', '2026-08', '2026-09', '2026-10'], array_column($months, 'key'), 'every month of the period, none left out');
        $this->assertSame([0, 200_000, 0, 900_000], array_column($months, 'amount'));

        $this->assertSame(['BRG-01', 'ITM-00001'], array_column($charts->items($period), 'number'), 'by value the bearing leads: 600.000 against 500.000');
        $byQuantity = $charts->items($period, measure: 'quantity');
        $this->assertSame(['ITM-00001', 'BRG-01'], array_column($byQuantity, 'number'), 'by quantity the widget leads: 5 against 4');
        $this->assertSame(['5.0000', '4.0000'], array_column($byQuantity, 'quantity'));
        $this->assertCount(1, $charts->items($period, limit: 1));

        $this->assertSame(['OSBORN' => 600_000, 'YUHOLI' => 500_000], array_column($charts->byBrand($period), 'amount', 'label'));
        $this->assertSame(['BEARING PART' => 600_000, 'HYDRAULIC PART' => 500_000], array_column($charts->byCategory($period), 'amount', 'label'));

        $this->assertSame(['amount' => 1_100_000, 'invoices' => 3, 'customers' => 1, 'items' => 2], $charts->totals($period));

        $this->assertSame([600_000], array_column($charts->byBrand($period, ['category_id' => $this->bearing->category_id]), 'amount'), 'a category filter narrows every chart');
    }

    public function test_a_salesperson_sees_only_the_sales_of_its_own_customers(): void
    {
        $this->invoice(2, 100_000, null, '2026-10-05');
        $other = $this->sampleCustomer(['number' => 'C-OTHER', 'name' => 'Someone else', 'branch_id' => $this->jakarta->id]);
        $foreign = $this->invoice(4, 100_000, null, '2026-10-06');
        $foreign->forceFill(['customer_id' => $other->id])->save();
        $period = new Period('2026-10-01', '2026-10-31');

        $this->assertSame(600_000, app(SalesCharts::class)->totals($period)['amount'], 'the Owner reads every sale');
        $this->assertSame(200_000, app(SalesCharts::class)->totals($period, [], (new SeatScope($this->sales))->invoices())['amount']);

        $this->actingAs($this->sales);
        Livewire::test(SalesReport::class)
            ->set('filters.from', '2026-10-01')->set('filters.until', '2026-10-31')
            ->assertOk()
            ->assertSee(__('Sales by month'))->assertSee(__('Top items'))->assertSee(__('By brand'))->assertSee(__('By category'))
            ->assertSee('200.000')->assertDontSee('600.000')
            ->assertSee(__('Your customers only.'));
    }

    public function test_finance_reads_every_sale_and_the_warehouse_cannot_open_the_report(): void
    {
        $this->invoice(2, 100_000, null, '2026-10-05');

        $this->actingAs($this->finance);
        Livewire::test(SalesReport::class)->set('filters.from', '2026-10-01')->assertOk()->assertSee('200.000')->assertDontSee(__('Your customers only.'));

        $this->actingAs($this->member(CentralGroups::WAREHOUSE, [$this->jakarta]));
        $this->get(SalesReport::getUrl())->assertForbidden();
    }
}
