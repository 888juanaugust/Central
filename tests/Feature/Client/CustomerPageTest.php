<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Claims\SettlementClaims;
use App\Client\Filament\Livewire\CustomerClaims;
use App\Client\Filament\Livewire\CustomerCredit;
use App\Client\Filament\Livewire\CustomerInvoices;
use App\Client\Filament\Livewire\CustomerOrders;
use App\Client\Filament\Resources\SettlementClaims\SettlementClaimResource;
use App\Domain\Shared\Format;
use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Filament\Resources\Sales\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Sales\Customers\Pages\EditCustomer;
use App\Filament\Resources\Sales\Customers\Pages\ListCustomers;
use App\Filament\Resources\Sales\SalesInvoices\SalesInvoiceResource;
use App\Filament\Resources\Sales\SalesOrders\SalesOrderResource;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/**
 * One page per customer: beside its details, the customer's orders, invoices, credit and claims in tabs.
 * A salesperson reads its own customers (and new ones not yet given a sales seat), never another's.
 */
class CustomerPageTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 50);
    }

    public function test_an_existing_customer_shows_its_orders_invoices_credit_and_claims_in_tabs(): void
    {
        $this->actingAs($this->sales);
        Livewire::test(EditCustomer::class, ['record' => $this->customer->getKey()])
            ->assertOk()
            ->assertSeeHtml('data-customer-tab="orders"')
            ->assertSeeHtml('data-customer-tab="invoices"')
            ->assertSeeHtml('data-customer-tab="credit"')
            ->assertSeeHtml('data-customer-tab="claims"');

        Livewire::test(CreateCustomer::class)->assertOk()->assertDontSeeHtml('data-customer-tab=');
    }

    public function test_the_tabs_list_this_customers_documents_only(): void
    {
        $order = $this->order(3);
        $invoice = $this->invoice(2, 100_000);
        $other = $this->sampleCustomer(['number' => 'C-OTHER', 'name' => 'Someone else', 'branch_id' => $this->jakarta->id, 'sales_user_id' => $this->sales->id]);
        $foreignInvoice = $this->invoice(1, 100_000);
        $foreignInvoice->forceFill(['customer_id' => $other->id])->save();
        $this->actingAs($this->sales);
        $claim = app(SettlementClaims::class)->file($invoice, 100_000, 'Transfer BCA, slip on file', $this->sales);

        Livewire::test(CustomerOrders::class, ['customerId' => $this->customer->getKey()])
            ->assertCanSeeTableRecords([$order]);
        Livewire::test(CustomerInvoices::class, ['customerId' => $this->customer->getKey()])
            ->assertCanSeeTableRecords([$invoice])->assertCanNotSeeTableRecords([$foreignInvoice])
            ->assertTableColumnStateSet('balance', $invoice->balance(), $invoice);
        Livewire::test(CustomerClaims::class, ['customerId' => $this->customer->getKey()])
            ->assertSee($invoice->number)->assertSee('100.000');
        Livewire::test(CustomerClaims::class, ['customerId' => $other->getKey()])
            ->assertDontSee($invoice->number);
        $this->assertNotNull($claim);
    }

    public function test_a_document_is_a_link_only_for_staff_who_may_open_it(): void
    {
        $order = $this->order(3);
        $invoice = $this->invoice(2, 100_000);
        $claim = app(SettlementClaims::class)->file($invoice, 100_000, 'Transfer BCA, slip on file', $this->sales);
        $rows = [
            CustomerOrders::class => [$order->number, SalesOrderResource::getUrl('edit', ['record' => $order])],
            CustomerInvoices::class => [$invoice->number, SalesInvoiceResource::getUrl('edit', ['record' => $invoice])],
            CustomerClaims::class => [$invoice->number, SettlementClaimResource::getUrl('view', ['record' => $claim])],
        ];
        $expected = [
            'owner' => [CustomerOrders::class => true, CustomerInvoices::class => true, CustomerClaims::class => true],
            'marketing' => [CustomerOrders::class => true, CustomerInvoices::class => true, CustomerClaims::class => true],
            'sales' => [CustomerOrders::class => true, CustomerInvoices::class => false, CustomerClaims::class => true],
            'finance' => [CustomerOrders::class => false, CustomerInvoices::class => true, CustomerClaims::class => true],
        ];

        $linked = $opened = [];
        foreach (array_keys($expected) as $role) {
            $this->actingAs($this->{$role});
            foreach ($rows as $tab => [$number, $url]) {
                $linked[$role][$tab] = str_contains(Livewire::test($tab, ['customerId' => $this->customer->getKey()])->assertSee($number)->html(), 'href="'.$url.'"');
                $opened[$role][$tab] = $this->get($url)->isOk();
            }
        }

        $this->assertSame($expected, $opened);
        $this->assertSame($expected, $linked);
    }

    public function test_the_credit_tab_adds_up_the_limit_what_is_owed_and_what_is_left(): void
    {
        $this->customer->forceFill(['credit_limit_amount_enabled' => true, 'credit_limit_amount' => 10_000_000])->save();
        $invoice = $this->invoice(10);

        $this->actingAs($this->sales);
        Livewire::test(CustomerCredit::class, ['customerId' => $this->customer->getKey()])
            ->assertSee('10.000.000')
            ->assertSee(Format::money(10_000_000 - $invoice->total))
            ->assertSee(__('In good standing'));

        $this->actingAs($this->owner); // the Owner's own change of key data needs no request
        $this->customer->forceFill(['credit_limit_amount' => 1_000_000])->save();
        $this->actingAs($this->sales);
        Livewire::test(CustomerCredit::class, ['customerId' => $this->customer->getKey()])->assertSee(__('Over its credit limit'));

        $this->actingAs($this->inventory); // Purchasing holds no credit data
        Livewire::test(CustomerCredit::class, ['customerId' => $this->customer->getKey()])->assertForbidden();
    }

    public function test_a_salesperson_reads_its_own_customers_and_new_ones_never_another_salespersons(): void
    {
        $colleague = $this->member(CentralGroups::SALES, [$this->jakarta]);
        $theirs = $this->sampleCustomer(['number' => 'C-THEIRS', 'name' => 'Theirs', 'branch_id' => $this->jakarta->id, 'sales_user_id' => $colleague->id]);
        $unassigned = $this->sampleCustomer(['number' => 'C-NEW', 'name' => 'Brand new', 'branch_id' => $this->jakarta->id]);

        $this->actingAs($this->sales);
        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$this->customer, $unassigned])
            ->assertCanNotSeeTableRecords([$theirs]);
        $this->get(CustomerResource::getUrl('edit', ['record' => $theirs]))->assertNotFound();

        Livewire::test(CustomerInvoices::class, ['customerId' => $theirs->getKey()])->assertForbidden();

        $this->actingAs($this->marketing);
        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$this->customer, $theirs, $unassigned]);
        $this->actingAs($this->owner);
        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$this->customer, $theirs, $unassigned]);
    }
}
