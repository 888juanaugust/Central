<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Sales\SalesPeople;
use App\Models\Company\Employee;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** Every Sales login is a salesperson (Penjual) its lines can name, and a customer's sales seat is its salesperson. */
class SalespeopleTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
    }

    public function test_a_sales_login_becomes_a_salesperson_and_its_customers_follow(): void
    {
        $this->assertNull(Employee::query()->where('user_id', $this->sales->id)->first());

        $done = app(SalesPeople::class)->sync();

        $employee = Employee::query()->where('user_id', $this->sales->id)->sole();
        $this->assertSame($this->sales->name, $employee->name);
        $this->assertTrue(Employee::query()->salesmen()->whereKey($employee->id)->exists(), 'the login is in the Penjual list');
        $this->assertNotEmpty($employee->number);
        $this->assertSame($employee->id, $this->customer->fresh()->salesman_id, 'the seat is the customer\'s salesperson');
        $this->assertSame(['linked' => 1, 'customers' => 1], $done);

        $this->assertSame(['linked' => 0, 'customers' => 0], app(SalesPeople::class)->sync(), 'running again changes nothing');
        $this->assertSame(1, Employee::query()->where('user_id', $this->sales->id)->count());
    }

    public function test_an_employee_with_the_same_email_is_linked_not_copied(): void
    {
        $existing = $this->sampleEmployee(['number' => 'EMP-9', 'name' => 'Budi Sales', 'email' => strtoupper($this->sales->email), 'is_salesman' => false]);

        app(SalesPeople::class)->forUser($this->sales);

        $this->assertSame($this->sales->id, $existing->fresh()->user_id);
        $this->assertTrue($existing->fresh()->is_salesman);
        $this->assertSame('Budi Sales', $existing->fresh()->name, 'the Owner\'s name for them stays');
        $this->assertSame(1, Employee::query()->where('is_salesman', true)->count());
    }

    public function test_a_login_switched_off_leaves_the_penjual_list_and_other_roles_are_not_salespeople(): void
    {
        app(SalesPeople::class)->forUser($this->sales);
        $this->sales->forceFill(['is_active' => false])->save();

        $this->assertFalse(Employee::query()->salesmen()->where('user_id', $this->sales->id)->exists());
        $this->assertNull(app(SalesPeople::class)->forUser($this->marketing));
    }

    public function test_the_command_links_a_new_sales_login(): void
    {
        $new = $this->member(CentralGroups::SALES, [$this->jakarta]);

        $this->artisan('central:salespeople')->assertSuccessful();

        $this->assertTrue(Employee::query()->salesmen()->where('user_id', $new->id)->exists());
    }
}
