<?php

namespace Tests\Feature;

use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Posting\DocumentRepository;
use App\Domain\Shared\Enums\PtkpStatus;
use App\Filament\Pages\Company\Calendar;
use App\Filament\Pages\GeneralLedger\AccountHistory;
use App\Filament\Pages\Reports\GeneralLedgerReport;
use App\Filament\Pages\Reports\InventoryValue;
use App\Filament\Pages\Reports\OpenSalesOrders;
use App\Filament\Pages\Reports\ReceivableAging;
use App\Filament\Pages\Reports\ReportCatalogue;
use App\Filament\Pages\Reports\StockCard;
use App\Filament\Pages\Tax\ETaxInvoiceExport;
use App\Models\CashBank\CashReceipt;
use App\Models\GeneralLedger\Account;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\SalesOrder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** On an Indonesian company the words a screen makes itself (row names, weekday headings, code names) are Indonesian too. */
class IndonesianReportTest extends TestCase
{
    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 09:00:00');
        $this->seed();
        $this->actingAsAdmin();
        app(Preferensi::class)->set(PreferensiKey::Language, 'id');
        app()->setLocale('id');
        $this->bank = (int) Account::query()->where('no', '1102')->value('id');
        $receipt = CashReceipt::query()->create(['number' => 'CR-1', 'trans_date' => '2026-11-03', 'bank_account_id' => $this->bank, 'payer' => 'Owner', 'created_by' => auth()->id()]);
        $receipt->lines()->create(['sort' => 0, 'account_id' => Account::query()->where('no', '3100')->value('id'), 'amount' => 1_000_000]);
        $receipt->refreshTotal();
        app(DocumentRepository::class)->created($receipt);
    }

    public function test_the_ledgers_name_their_opening_and_closing_rows(): void
    {
        Livewire::test(GeneralLedgerReport::class)
            ->set('filters.from', '2026-11-01')->set('filters.until', '2026-11-30')
            ->assertSee('CR-1')
            ->assertSee('Saldo awal')->assertSee('Saldo akhir')
            ->assertDontSee('Opening balance')->assertDontSee('Closing balance');

        Livewire::test(AccountHistory::class)
            ->fillForm(['account_id' => $this->bank, 'from' => '2026-11-01', 'until' => '2026-11-30'])
            ->assertSee('Saldo awal')->assertDontSee('Opening balance');

        Livewire::test(StockCard::class)
            ->set('filters.from', '2026-11-01')->set('filters.until', '2026-11-30')
            ->set('filters.item_id', $this->sampleItem()->id)
            ->assertSee('Saldo awal')->assertDontSee('Opening balance');
    }

    public function test_a_report_without_a_period_is_exported_as_of_a_day_in_indonesian(): void
    {
        $page = Livewire::test(InventoryValue::class)->instance();
        $response = (fn () => $this->getAction('export')->call())->call($page);

        $reader = new Reader;
        $reader->open($response->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        unlink($response->getFile()->getPathname());

        $this->assertSame('Per 30 Nov 2026', $rows[1][0]);
    }

    public function test_the_aging_report_says_what_it_shows_in_indonesian(): void
    {
        $this->assertStringStartsWith('Piutang ', ReceivableAging::description());
    }

    public function test_the_calendar_heads_its_columns_with_indonesian_weekdays(): void
    {
        Livewire::test(Calendar::class)
            ->assertSeeInOrder(['>Sen<', '>Sel<', '>Rab<', '>Kam<', '>Jum<', '>Sab<', '>Min<'], false)
            ->assertDontSeeHtml('>Mon<');
    }

    public function test_the_coretax_screen_names_the_reference_codes(): void
    {
        $page = Livewire::test(ETaxInvoiceExport::class)
            ->assertSee('Kode referensi')->assertDontSee('Reference codes')
            ->assertSee('Tarif PPN')->assertDontSee('vat_rate');
        $this->assertSame('faktur pajak', $page->instance()->getTable()->getModelLabel(), 'what a screen reader calls a row');

        $scalar = array_filter((array) config('pajak.coretax'), is_scalar(...));
        $names = array_keys($page->instance()->referenceCodes());
        $this->assertCount(count($scalar), $names, 'no two codes share a name');
        $this->assertSame([], array_intersect($names, array_keys($scalar)), 'every code has a name a person reads');

        $page->callAction('pasteSerials', ['pasted' => 'INV-UNKNOWN 010.002-26.00000777'])->assertNotified('1 baris tidak dikenali');
    }

    public function test_the_catalogue_heads_its_groups_as_the_menu_names_them(): void
    {
        $page = Livewire::test(ReportCatalogue::class);
        $html = $page->html();
        preg_match_all('/<h2[^>]*>([^<]*)<\/h2>/', $html, $headings);
        $headings = array_map(fn (string $h) => trim(html_entity_decode($h)), $headings[1]);

        $expected = ['Keuangan', 'Penjualan', 'Pembelian', 'Persediaan', 'Kas & Bank', 'Aset Tetap'];
        $this->assertEqualsCanonicalizing($expected, $headings);
    }

    public function test_the_open_order_report_names_an_orders_status(): void
    {
        $item = $this->sampleItem();
        $order = SalesOrder::query()->create(['number' => 'SO-1', 'trans_date' => '2026-11-10', 'customer_id' => $this->sampleCustomer()->id, 'taxable' => false, 'inclusive_tax' => false, 'approval_status' => 'approved', 'created_by' => auth()->id()]);
        $order->lines()->create(['sort' => 0, 'item_id' => $item->id, 'quantity' => 4, 'unit_id' => $item->unit1_id, 'base_quantity' => 4, 'unit_price' => 150_000, 'warehouse_id' => Warehouse::default()->id]);
        $order->refreshTotal();
        app(DocumentRepository::class)->created($order);

        $page = Livewire::test(OpenSalesOrders::class)
            ->set('filters.from', '2026-11-01')->set('filters.until', '2026-11-30')
            ->assertSee('SO-1')
            ->assertSee('Menunggu')->assertDontSee('pending');

        $row = (fn () => $this->exportRow($this->rows()[0]))->call($page->instance());
        $this->assertSame('Menunggu', end($row), 'the sheet says it as the screen does');
    }

    public function test_an_employees_tax_status_reads_in_indonesian(): void
    {
        $this->assertSame('TK/0 · Tidak kawin, tanpa tanggungan', PtkpStatus::from('TK/0')->getLabel());
        $this->assertSame('K/1 · Kawin, 1 tanggungan', PtkpStatus::from('K/1')->getLabel());
        $this->assertSame('K/3 · Kawin, 3 tanggungan', PtkpStatus::from('K/3')->getLabel());
    }
}
