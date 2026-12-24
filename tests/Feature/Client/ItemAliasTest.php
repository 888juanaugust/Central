<?php

namespace Tests\Feature\Client;

use App\Client\Portal\Filament\Resources\Catalogue\Pages\ListCatalogue;
use App\Domain\Imports\MasterImporter;
use App\Domain\Reports\InventoryReports;
use App\Filament\Resources\Inventory\Items\Pages\CreateItem;
use App\Filament\Resources\Inventory\Items\Pages\ListItems;
use App\Filament\Support\LineItemFields;
use App\Models\Inventory\Item;
use App\Models\Inventory\Unit;
use Livewire\Livewire;
use Tests\Feature\Client\Support\Buyer;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** An item's other names: what staff and buyers also call it, and search finds it by any of them. */
class ItemAliasTest extends TestCase
{
    use Buyer, OrderFlow;

    private Item $pump;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->pump = $this->sampleItem(['number' => 'ITM-PUMP', 'name' => 'FUEL PUMP ASSY KIJANG', 'aliases' => 'rotak, pompa bensin']);
        $this->sampleItem(['number' => 'ITM-SHOCK', 'name' => 'SHOCK ABSORBER DEPAN']);
    }

    public function test_an_item_is_found_by_any_of_its_other_names_in_any_case(): void
    {
        $this->assertSame([$this->pump->id], Item::query()->matching('rotak')->pluck('id')->all());
        $this->assertSame([$this->pump->id], Item::query()->matching('ROTAK')->pluck('id')->all());
        $this->assertSame([$this->pump->id], Item::query()->matching('pompa')->pluck('id')->all());
        $this->assertSame([$this->pump->id], Item::query()->matching('fuel pump')->pluck('id')->all(), 'the name still finds it');
        $this->assertSame([$this->pump->id], Item::query()->matching('itm-pump')->pluck('id')->all(), 'and so does the code');
        $this->assertSame([], Item::query()->matching('kampas')->pluck('id')->all());
    }

    public function test_the_line_item_picker_the_reports_and_the_items_list_find_an_item_by_its_other_name(): void
    {
        $this->actingAsAdmin();

        $this->assertArrayHasKey($this->pump->id, LineItemFields::item()->getSearchResults('rotak'));
        $this->assertArrayHasKey($this->pump->id, InventoryReports::itemOptions('rotak'));

        Livewire::test(ListItems::class)->searchTable('rotak')
            ->assertCanSeeTableRecords([$this->pump])->assertCanNotSeeTableRecords([$this->item]);
    }

    public function test_the_item_form_keeps_other_names(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateItem::class)
            ->fillForm(['manual_number' => true, 'number' => 'ITM-BMC', 'name' => 'BRAKE MASTER CYLINDER', 'item_type' => 'inventory', 'unit1_id' => Unit::query()->where('name', 'PCS')->value('id') ?? $this->item->unit1_id,
                'aliases' => 'master rem, BMC'])
            ->call('create')->assertHasNoFormErrors();

        $this->assertSame('master rem, BMC', Item::query()->where('name', 'BRAKE MASTER CYLINDER')->value('aliases'));
    }

    public function test_the_items_import_reads_other_names_and_a_file_without_them_still_imports(): void
    {
        $this->actingAsAdmin();
        $this->assertContains('aliases', MasterImporter::columns('items'));

        $path = tempnam(sys_get_temp_dir(), 'items').'.csv';
        file_put_contents($path, "number,name,unit,aliases\nITM-NEW1,RADIATOR CAP,PCS,\"tutup radiator, tutup air\"\n");
        $plain = tempnam(sys_get_temp_dir(), 'items').'.csv';
        file_put_contents($plain, "number,name,unit\nITM-NEW2,FAN BELT,PCS\n");

        $this->assertSame(1, app(MasterImporter::class)->import('items', $path)['created']);
        $this->assertSame(1, app(MasterImporter::class)->import('items', $plain)['created']);
        @unlink($path);
        @unlink($plain);

        $this->assertSame('tutup radiator, tutup air', Item::query()->where('number', 'ITM-NEW1')->value('aliases'));
        $this->assertNull(Item::query()->where('number', 'ITM-NEW2')->value('aliases'));
    }

    public function test_a_buyer_finds_an_item_in_the_catalogue_by_its_other_name(): void
    {
        $this->stock($this->gudangJakarta, 5);
        $this->actingAsBuyer($this->buyer());

        Livewire::test(ListCatalogue::class)->searchTable('rotak')
            ->assertCanSeeTableRecords([$this->pump])->assertCanNotSeeTableRecords([$this->item]);
    }
}
