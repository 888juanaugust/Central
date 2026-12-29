<?php

namespace Tests\Feature\Client;

use App\Domain\Access\MenuKey;
use App\Domain\Posting\DocumentRepository;
use App\Filament\Resources\FixedAssets\FiscalAssetCategories\FiscalAssetCategoryResource;
use App\Filament\Resources\Inventory\InventoryAdjustments\Pages\EditInventoryAdjustment;
use App\Filament\Resources\Inventory\Items\Pages\EditItem;
use App\Filament\Resources\Purchasing\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\Sales\SalesOrders\Pages\CreateSalesOrder;
use App\Filament\Support\ErpResource;
use App\Models\Company\TaxCode;
use App\Models\Inventory\InventoryAdjustment;
use App\Models\Inventory\Item;
use App\Models\Inventory\Warehouse;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema as Database;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A number field someone empties: the page stays up while they type, and the form saves or says what is missing. */
class EmptyNumberFieldTest extends TestCase
{
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAsAdmin();
        $this->item = $this->sampleItem(['tax1_id' => TaxCode::default()->id]);
    }

    /** @return array<string, array{class-string, string}> */
    public static function orders(): array
    {
        return [
            'sales order' => [CreateSalesOrder::class, 'customer_id'],
            'purchase order' => [CreatePurchaseOrder::class, 'vendor_id'],
        ];
    }

    #[DataProvider('orders')]
    public function test_an_order_stays_open_while_its_quantity_or_price_is_empty(string $page, string $party): void
    {
        $partyId = $party === 'customer_id' ? $this->sampleCustomer()->id : $this->sampleVendor()->id;
        $form = Livewire::test($page)->fillForm([
            $party => $partyId,
            'taxable' => true,
            'lines' => [['item_id' => $this->item->id, 'quantity' => 3, 'unit_id' => $this->item->unit1_id, 'unit_price' => 150_000, 'discount_percent' => 0, 'tax_code_id' => TaxCode::default()->id, 'warehouse_id' => Warehouse::default()->id]],
        ])->assertSee('450.000');
        $line = 'data.lines.'.array_key_first($form->get('data.lines'));

        $form->set("{$line}.unit_price", '')->assertOk()->assertDontSee('450.000');
        $form->set("{$line}.unit_price", 150_000)->set("{$line}.quantity", '')->assertOk()->assertDontSee('450.000');

        $form->call('create')->assertHasErrors(["{$line}.quantity" => 'required']);
    }

    public function test_an_item_saves_with_its_number_fields_emptied(): void
    {
        $fields = ['default_discount', 'sell_price', 'min_sell_qty', 'purchase_price', 'min_purchase_qty', 'min_stock'];
        $this->item->update(array_fill_keys($fields, 7));

        Livewire::test(EditItem::class, ['record' => $this->item->getRouteKey()])
            ->fillForm(array_fill_keys($fields, ''))
            ->call('save')
            ->assertHasNoFormErrors();

        foreach ($fields as $field) {
            $this->assertEquals(0, $this->item->refresh()->getAttribute($field), $field);
        }
    }

    public function test_an_empty_measure_stays_empty_and_is_not_made_zero(): void
    {
        $this->item->update(['weight_gr' => 250]);

        Livewire::test(EditItem::class, ['record' => $this->item->getRouteKey()])
            ->fillForm(['weight_gr' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($this->item->refresh()->weight_gr, 'nobody weighed it');
    }

    public function test_a_cost_hidden_from_someone_is_not_saved_as_zero(): void
    {
        $adjustment = InventoryAdjustment::query()->create(['number' => 'ADJ-1', 'trans_date' => today(), 'created_by' => auth()->id()]);
        $adjustment->lines()->create(['sort' => 0, 'item_id' => $this->item->id, 'adjustment_type' => 'quantity', 'quantity' => 4, 'unit_id' => $this->item->unit1_id, 'base_quantity' => 4, 'unit_cost' => 55_555, 'total_cost' => 0, 'warehouse_id' => Warehouse::default()->id]);
        app(DocumentRepository::class)->created($adjustment);
        $this->item->openingStocks()->create(['trans_date' => '2026-01-01', 'quantity' => 1, 'unit_cost' => 44_444, 'warehouse_id' => Warehouse::default()->id]);

        $storekeepers = AccessGroup::query()->create(['name' => 'Storekeepers']);
        $storekeepers->syncRights([MenuKey::InventoryAdjustments->value => ['view', 'update'], MenuKey::ItemsAndServices->value => ['view', 'update']]);
        $keeper = User::factory()->create();
        $storekeepers->users()->attach($keeper);
        $this->actingAs($keeper);
        $this->freshRequest();

        $edit = Livewire::test(EditInventoryAdjustment::class, ['record' => $adjustment->getRouteKey()]);
        $this->assertNull(Arr::first($edit->get('data.lines'))['unit_cost'], 'the cost is not on the page');
        $edit->call('save')->assertHasNoFormErrors();
        $this->assertEquals(55_555, $adjustment->lines()->sole()->unit_cost);

        Livewire::test(EditItem::class, ['record' => $this->item->getRouteKey()])->call('save')->assertHasNoFormErrors();
        $this->assertEquals(44_444, $this->item->openingStocks()->sole()->unit_cost);
    }

    /** Every form of the panel: a number field on a column that takes no null is required, or empties to zero. */
    public function test_no_number_field_can_be_left_empty_on_a_column_that_refuses_it(): void
    {
        $this->enableAllModules();
        $this->freshRequest();

        $bad = [];
        $seen = 0;
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            if (! is_subclass_of($resource, ErpResource::class)) {
                continue;
            }
            $pages = $resource::getPages();
            $host = isset($pages['create']) ? new ($pages['create']->getPage()) : new ($pages['index']->getPage());
            $model = $resource::getModel();
            $schema = $resource::form(Schema::make($host)->model($model)->operation('create'));
            foreach ($this->numbers($schema, new $model, $host) as [$field, $table]) {
                $seen++;
                if (! $field->isDehydrated() || $field->getName() === 'exchange_rate') {
                    continue; // only shown; and a rate is asked for in a foreign currency, the only time it shows
                }
                $column = Arr::first(Database::getColumns($table), fn (array $c): bool => $c['name'] === $field->getName());
                if ($column === null || $column['nullable'] || $field->isRequired() || $field->mutateDehydratedState(null) !== null) {
                    continue;
                }
                $bad[] = class_basename($resource).": {$table}.{$field->getName()}";
            }
        }

        $this->assertGreaterThan(60, $seen, 'the walk reaches the fields');
        $this->assertSame([], $bad, "Number fields that crash the save when left empty; make them required, or give them ->default(0):\n".implode("\n", $bad));
    }

    public function test_a_fiscal_category_asks_for_its_rate(): void
    {
        Livewire::test(FiscalAssetCategoryResource::getPages()['index']->getPage())
            ->callAction('create', ['name' => 'Kelompok uji', 'depreciation_method' => 'straight_line', 'useful_life_years' => 4, 'rate_percent' => ''])
            ->assertHasFormErrors(['rate_percent' => 'required']);
    }

    /**
     * The number inputs under a schema with the table each one is saved in, the line grids' included.
     *
     * @return iterable<array{TextInput, string}>
     */
    private function numbers(Schema $schema, mixed $model, mixed $host): iterable
    {
        foreach ($schema->getComponents(withHidden: true) as $component) {
            if ($component instanceof TextInput && ($component->isNumeric() || is_numeric($component->getDefaultState()))) {
                yield [$component, $model->getTable()];
            }
            if ($component instanceof Repeater) {
                $relation = $component->getRelationshipName();
                if ($relation !== null) {
                    $line = $model->{$relation}()->getRelated();
                    yield from $this->numbers(Schema::make($host)->model($line::class)->operation('create')->components($component->getDefaultChildComponents()), $line, $host);
                }

                continue;
            }
            if (! $component instanceof Component) {
                continue; // an action among the fields
            }
            foreach ($component->getChildSchemas(withHidden: true) as $child) {
                yield from $this->numbers($child, $model, $host);
            }
        }
    }
}
