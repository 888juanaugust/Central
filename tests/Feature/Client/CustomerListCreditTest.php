<?php

namespace Tests\Feature\Client;

use App\Domain\Sales\CreditCheck;
use App\Filament\Resources\Sales\Customers\Pages\ListCustomers;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The customer list shows a salesperson each customer's discount and what is left of its credit limit. */
class CustomerListCreditTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 50);
    }

    public function test_sales_sees_the_discount_and_the_credit_left_of_its_own_customers(): void
    {
        $this->customer->forceFill(['default_sales_disc' => 5, 'credit_limit_amount_enabled' => true, 'credit_limit_amount' => 10_000_000])->save();
        $invoice = $this->invoice(10); // 1.500.000 + VAT
        $unlimited = $this->sampleCustomer(['number' => 'C-FREE', 'name' => 'No limit shop', 'branch_id' => $this->jakarta->id, 'sales_user_id' => $this->sales->id]);

        $this->assertSame(10_000_000 - $invoice->total, app(CreditCheck::class)->remainingCredit($this->customer));
        $this->assertNull(app(CreditCheck::class)->remainingCredit($unlimited), 'no limit, nothing to count down');

        $this->actingAs($this->sales);
        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$this->customer, $unlimited])
            ->assertTableColumnVisible('remaining_credit')
            ->assertTableColumnStateSet('remaining_credit', 10_000_000 - $invoice->total, $this->customer)
            ->assertTableColumnStateSet('remaining_credit', null, $unlimited)
            ->assertTableColumnStateSet('credit_limit_amount', 10_000_000, $this->customer)
            ->assertTableColumnFormattedStateSet('default_sales_disc', '5%', $this->customer)
            ->assertTableColumnFormattedStateSet('default_sales_disc', '—', $unlimited);
    }

    public function test_open_orders_count_against_the_credit_left(): void
    {
        $this->customer->forceFill(['credit_limit_amount_enabled' => true, 'credit_limit_amount' => 10_000_000])->save();
        $check = app(CreditCheck::class);
        $before = $check->remainingCredit($this->customer);
        $order = $this->order(4);
        $open = $check->openOrders($this->customer);

        $this->assertSame($before - $open, $check->remainingCredit($this->customer->fresh()));
        $this->assertGreaterThanOrEqual(0, $open);
        $this->assertNotNull($order);
    }
}
