<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Imports\StockReportItems;
use App\Domain\Access\Hak;
use App\Domain\Access\MenuKey;
use App\Domain\Imports\MasterImporter;
use App\Domain\Imports\SpreadsheetReader;
use App\Filament\Resources\Inventory\Items\Pages\ListItems;
use App\Models\Company\AuditLog;
use App\Models\Inventory\Item;
use App\Models\Inventory\ItemBrand;
use App\Models\Inventory\StockMovement;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Client\Support\Workbooks;
use Tests\TestCase;

/** The items import (Barang & Jasa) reads the previous system's stock report per warehouse as it stands. */
class StockReportItemImportTest extends TestCase
{
    use Workbooks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAsAdmin();
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkbooks();
        parent::tearDown();
    }

    public function test_the_stock_report_imports_as_items_with_their_brand_and_selling_price_and_no_quantities(): void
    {
        ItemBrand::query()->firstOrCreate(['name' => 'Osborn']);
        $report = $this->stockReport([
            ['OSBORN', 'TR-100', 'TIE ROD END (45046-09260)', [0, 95_000, 0, 95_000]],
            [null, 'xb 200 r/l', 'BALL JOINT LOWER R/L', [150_000]],
            ['ACME', 'XB-300/A', 'RACK END', [0, 0, 0, 4_063_024.8]],
            [null, 'XB-400', 'NO PRICE YET', [0, 0, 0, 0]],
            [null, 'XB-500', 'TWO PRICES', [100_000, 0, 0, 110_000]],
            [null, '', 'NO CODE', [10_000]],
            [null, 'XB-300/A', 'RACK END AGAIN', [5_000]],
        ]);

        $this->assertTrue(app(StockReportItems::class)->recognises(SpreadsheetReader::rows($report)));
        $this->assertFalse(app(StockReportItems::class)->recognises([['number', 'name', 'item_type'], ['', 'Widget', 'inventory']]), 'the template is not the report');

        $result = app(MasterImporter::class)->import('items', $report);

        $this->assertSame(4, $result['created']);
        $this->assertSame(['Row 13 (RACK END AGAIN): XB-300/A appears earlier in this file, at row 9; not imported.'], $result['duplicates'], 'rows are named as the report numbers them');
        $this->assertCount(2, $result['errors']);
        $this->assertStringContainsString('Row 11 (TWO PRICES): The warehouses give different selling prices', $result['errors'][0]);
        $this->assertStringContainsString('Row 12 (NO CODE): KODE is empty', $result['errors'][1]);

        $tieRod = Item::query()->where('number', 'TR-100')->sole();
        $this->assertSame(['TIE ROD END (45046-09260)', 'Osborn', 'PCS', 95_000, 'inventory'], [$tieRod->name, $tieRod->brand->name, $tieRod->unit1->name, $tieRod->sell_price, $tieRod->item_type instanceof \BackedEnum ? $tieRod->item_type->value : $tieRod->item_type], 'a brand on file is found whatever its case');
        $this->assertSame('Osborn', Item::query()->where('number', 'XB 200 R/L')->sole()->brand->name, 'Kategori Barang carries down its group; the code is kept whole');
        $rackEnd = Item::query()->where('number', 'XB-300/A')->sole();
        $this->assertSame(['ACME', 4_063_025], [$rackEnd->brand->name, $rackEnd->sell_price], 'a new brand is added');
        $this->assertSame(0, (int) Item::query()->where('number', 'XB-400')->value('sell_price'), 'an item no warehouse prices comes in without a price');
        $this->assertSame(0, StockMovement::query()->count(), 'the quantities are not read');
        $this->assertSame(0, DB::table('price_list_versions')->count(), 'no price list version is written');
        $this->assertSame('StockReportItems', AuditLog::query()->where('action', 'imported')->latest('id')->value('meta')['layout'] ?? null);

        $again = app(MasterImporter::class)->import('items', $report);
        $this->assertSame(0, $again['created'], 'run twice, nothing is added twice');
        $this->assertCount(5, $again['duplicates']);
        $this->assertStringContainsString('The stock report per warehouse', MasterImporter::hint('items'));
    }

    public function test_a_brand_not_on_file_comes_in_only_with_a_user_who_may_add_one(): void
    {
        $group = CentralGroups::claim(CentralGroups::PURCHASING);
        $matrix = $group->load('rights')->rightsMatrix();
        $this->assertContains(Hak::Create->value, $matrix[MenuKey::ItemsAndServices->value] ?? [], 'Purchasing adds items');
        $matrix[MenuKey::ItemBrands->value] = array_values(array_diff($matrix[MenuKey::ItemBrands->value] ?? [], [Hak::Create->value]));
        $group->syncRights($matrix);
        $user = User::factory()->create(['is_active' => true]);
        $group->users()->attach($user);
        $this->actingAs($user);

        $result = app(MasterImporter::class)->import('items', $this->stockReport([['NEWBRAND', 'NB-1', 'NEW BRAND PART', [10_000]]]));

        $this->assertSame(0, $result['created']);
        $this->assertStringContainsString('The brand "NEWBRAND" does not exist', $result['errors'][0]);
        $this->assertFalse(ItemBrand::query()->where('name', 'NEWBRAND')->exists());
    }

    public function test_the_items_screen_takes_the_report_as_it_is(): void
    {
        Storage::fake('local');
        $report = $this->stockReport([['OSBORN', 'TR-100', 'TIE ROD END', [95_000]]]);
        $limit = ini_get('memory_limit');
        // A limit below what the import asks for, above what the test already holds.
        ini_set('memory_limit', min(500, (int) ceil(memory_get_usage(true) / 1048576) + 64).'M');

        try {
            Livewire::test(ListItems::class)
                ->callAction('import', data: ['file' => UploadedFile::fake()->createWithContent('STOCK.xlsx', (string) file_get_contents($report))]);
            $this->assertSame((string) (512 * 1024 * 1024), ini_get('memory_limit'), 'a large report is given room for the request');
        } finally {
            ini_set('memory_limit', (string) $limit);
        }

        $this->assertSame(95_000, (int) Item::query()->where('number', 'TR-100')->value('sell_price'));
        $this->assertSame([], Storage::disk('local')->allFiles('imports'), 'the file is read once and not kept');
    }
}
