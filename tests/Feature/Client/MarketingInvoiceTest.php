<?php

namespace Tests\Feature\Client;

use App\Client\Domain\Warehouse\DeliveryMaker;
use App\Domain\Approval\ApprovalEngine;
use App\Filament\Resources\Sales\SalesInvoices\Pages\CreateSalesInvoice;
use App\Filament\Resources\Sales\SalesReceipts\SalesReceiptResource;
use App\Models\Sales\SalesInvoice;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** Office practice: Marketing makes the invoice from the surat jalan; recording the money stays with Finance. */
class MarketingInvoiceTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 20, date: '2026-10-01');
    }

    public function test_marketing_invoices_a_surat_jalan_and_cannot_record_its_payment(): void
    {
        $order = $this->order(4);
        app(ApprovalEngine::class)->approve($order, $this->marketing);
        $this->actingAs($this->owner);
        $delivery = app(DeliveryMaker::class)->make($order->fresh(), $this->gudangJakarta, [], $this->owner);

        $this->actingAs($this->marketing);
        Livewire::withQueryParams(['source' => 'delivery:'.$delivery->id])
            ->test(CreateSalesInvoice::class)
            ->assertSchemaStateSet(['customer_id' => $this->customer->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $invoice = SalesInvoice::query()->sole();
        $this->assertSame($this->marketing->id, (int) $invoice->created_by);
        $this->get(SalesReceiptResource::getUrl('create'))->assertForbidden();
    }
}
