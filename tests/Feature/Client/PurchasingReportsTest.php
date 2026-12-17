<?php

namespace Tests\Feature\Client;

use App\Client\Domain\Reports\PurchasingReports;
use App\Client\Filament\Pages\Reports\PurchaseDocuments;
use App\Client\Filament\Pages\Reports\PurchaseOrderHistory;
use App\Domain\Posting\DocumentRepository;
use App\Domain\Reports\Period;
use App\Filament\Pages\Reports\ReportRegistry;
use App\Models\Company\TaxCode;
use App\Models\GeneralLedger\Account;
use App\Models\Inventory\Item;
use App\Models\Inventory\Unit;
use App\Models\Inventory\Warehouse;
use App\Models\Purchasing\GoodsReceipt;
use App\Models\Purchasing\PurchaseDownPayment;
use App\Models\Purchasing\PurchaseInvoice;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\PurchasePayment;
use App\Models\Purchasing\Vendor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** The purchasing chain read back: down payments and their use, each order to payment, what is still on order, the documents. */
class PurchasingReportsTest extends TestCase
{
    private Vendor $vendor;

    private Item $item;

    private Warehouse $warehouse;

    private TaxCode $vat;

    private DocumentRepository $docs;

    private Period $november;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-15 09:00:00');
        CarbonImmutable::setTestNow('2026-11-15 09:00:00');
        $this->seed();
        $this->actingAsAdmin();
        $this->vendor = $this->sampleVendor();
        $this->item = Item::query()->create(['number' => 'ITM-00001', 'name' => 'Widget', 'unit1_id' => Unit::query()->where('name', 'PCS')->value('id')]);
        $this->warehouse = Warehouse::default();
        $this->vat = TaxCode::default();
        $this->docs = app(DocumentRepository::class);
        $this->november = new Period('2026-11-01', '2026-11-30');
    }

    private function order(string $number, int $qty, int $price): PurchaseOrder
    {
        $po = PurchaseOrder::query()->create(['number' => $number, 'trans_date' => '2026-11-01', 'vendor_id' => $this->vendor->id, 'taxable' => true, 'inclusive_tax' => false, 'created_by' => auth()->id()]);
        $po->lines()->create(['sort' => 0, 'item_id' => $this->item->id, 'quantity' => $qty, 'unit_id' => $this->item->unit1_id, 'base_quantity' => $qty, 'unit_price' => $price, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->warehouse->id]);
        $po->refreshTotal();
        $this->docs->created($po);

        return $po->fresh();
    }

    /** Receives part of the order, bills what came in against a down payment, and pays part of the bill. */
    private function chain(): array
    {
        $po = $this->order('PO-1', 10, 100_000);
        $line = $po->lines()->first();
        $gr = GoodsReceipt::query()->create(['number' => 'GR-1', 'trans_date' => '2026-11-03', 'vendor_id' => $this->vendor->id, 'taxable' => true, 'inclusive_tax' => false, 'created_by' => auth()->id()]);
        $grLine = $gr->lines()->create(['sort' => 0, 'item_id' => $this->item->id, 'quantity' => 6, 'unit_id' => $this->item->unit1_id, 'base_quantity' => 6, 'unit_price' => 100_000, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->warehouse->id, 'source_line_type' => 'purchase_order_line', 'source_line_id' => $line->id]);
        $gr->refreshTotal();
        $this->docs->created($gr);

        $dp = PurchaseDownPayment::query()->create(['number' => 'DP-1', 'trans_date' => '2026-11-02', 'vendor_id' => $this->vendor->id, 'amount' => 200_000, 'taxable' => true, 'inclusive_tax' => false, 'tax_code_id' => $this->vat->id, 'created_by' => auth()->id()]);
        $dp->refreshTotal();
        $this->docs->created($dp);

        $bill = PurchaseInvoice::query()->create(['number' => 'BILL-1', 'trans_date' => '2026-11-05', 'vendor_id' => $this->vendor->id, 'taxable' => true, 'inclusive_tax' => false, 'created_by' => auth()->id()]);
        $bill->lines()->create(['sort' => 0, 'item_id' => $this->item->id, 'quantity' => 6, 'unit_id' => $this->item->unit1_id, 'base_quantity' => 6, 'unit_price' => 100_000, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->warehouse->id, 'source_line_type' => 'goods_receipt_line', 'source_line_id' => $grLine->id]);
        $bill->downPayments()->create(['purchase_down_payment_id' => $dp->id, 'amount' => 111_000]);
        $bill->refreshTotal();
        $this->docs->created($bill);

        $payment = PurchasePayment::query()->create(['number' => 'CB-1', 'trans_date' => '2026-11-10', 'vendor_id' => $this->vendor->id, 'bank_account_id' => Account::query()->where('no', '1102')->value('id'), 'payment_method' => 'bank_transfer', 'created_by' => auth()->id()]);
        $payment->lines()->create(['sort' => 0, 'payable_type' => 'purchase_invoice', 'payable_id' => $bill->id, 'amount' => 222_000, 'discount' => 0]);
        $payment->refreshTotal();
        $this->docs->created($payment);

        return [$po->fresh(), $gr->fresh(), $dp->fresh(), $bill->fresh()];
    }

    public function test_a_down_payment_shows_what_the_bills_used_and_what_is_left(): void
    {
        [, , $dp, $bill] = $this->chain();

        $rows = app(PurchasingReports::class)->downPayments($this->november);

        $this->assertSame('DP-1', $rows[0]['number']);
        $this->assertSame(222_000, $rows[0]['total']);
        $this->assertSame(111_000, $rows[0]['used']);
        $this->assertSame(111_000, $rows[0]['left']);
        $this->assertSame($bill->number, $rows[0]['used_on']);
        $this->assertTrue($rows[1]['is_total']);
    }

    public function test_an_order_is_followed_to_its_payment(): void
    {
        [$po, , , $bill] = $this->chain();
        $this->assertSame(666_000, $bill->total);

        $row = app(PurchasingReports::class)->orderHistory($this->november)[0];

        $this->assertSame('PO-1', $row['number']);
        $this->assertSame('10.0000', $row['ordered']);
        $this->assertSame('6.0000', $row['received']);
        $this->assertSame((int) $po->total, $row['ordered_value']);
        $this->assertSame(666_000, $row['invoiced']);
        $this->assertSame(333_000, $row['paid'], 'the down payment used and the payment: half the bill');
        $this->assertSame(333_000, $row['owed']);
        $this->assertSame('BILL-1', $row['invoices']);
    }

    public function test_what_is_still_on_order_per_item(): void
    {
        $this->chain();
        $this->order('PO-2', 5, 100_000);

        $rows = app(PurchasingReports::class)->openByItem($this->november);

        $this->assertSame('ITM-00001', $rows[0]['code']);
        $this->assertSame('15.0000', $rows[0]['ordered']);
        $this->assertSame('9.0000', $rows[0]['open'], '4 of PO-1 and 5 of PO-2');
        $this->assertSame(2, $rows[0]['orders']);
        $this->assertSame(999_000, $rows[0]['value'], '9 at 111.000 with VAT');
    }

    public function test_the_documents_as_a_list_or_line_by_line(): void
    {
        $this->chain();
        $reports = app(PurchasingReports::class);

        $list = $reports->documents('purchase_invoice', $this->november);
        $this->assertSame(['BILL-1', __('Total')], array_column($list, 'number'));
        $this->assertSame(666_000, $list[0]['total']);

        $lines = $reports->documents('goods_receipt', $this->november, detail: true);
        $this->assertSame('ITM-00001', $lines[0]['code']);
        $this->assertSame('6.0000', $lines[0]['quantity']);

        $this->assertSame([], $reports->documents('purchase_return', $this->november));
        $this->assertSame([], $reports->documents('purchase_order', $this->november, vendorId: $this->sampleVendor(['number' => 'V-2', 'name' => 'Other'])->id));
    }

    public function test_the_reports_are_in_the_catalogue_and_render(): void
    {
        $this->chain();
        $this->assertContains(PurchaseOrderHistory::class, ReportRegistry::every()->all());

        Livewire::test(PurchaseOrderHistory::class)->set('filters.from', '2026-11-01')->assertSee('PO-1')->assertSee('BILL-1');
        Livewire::test(PurchaseDocuments::class)->set('filters.from', '2026-11-01')->set('filters.document', 'goods_receipt')->set('filters.detail', true)->assertSee('GR-1')->assertSee('Widget');
    }
}
