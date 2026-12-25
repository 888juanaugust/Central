<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Reports\SalesCharts;
use App\Client\Domain\Sales\SalesPeople;
use App\Client\Filament\Pages\MySales;
use App\Client\Filament\Pages\SalesReport;
use App\Client\Screens\CentralScreen;
use App\Client\Shell\RoleShortcuts;
use App\Domain\Access\HakKhusus;
use App\Domain\Access\MenuKey;
use App\Domain\Reports\Period;
use App\Filament\Resources\Sales\Customers\Pages\ListCustomers;
use App\Filament\Resources\Sales\SalesInvoices\Pages\ListSalesInvoices;
use App\Models\Company\Employee;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesInvoice;
use App\Models\User;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/**
 * The Manager (REV-003) heads sales in its branches: it reads every
 * salesperson's customers, documents and performance there, and changes
 * nothing. A salesperson's branch is its team; the Owner sets the Manager's
 * branches as for any login.
 */
class SalesManagerTest extends TestCase
{
    use OrderFlow;

    private User $manager;

    private User $colleague;

    private Employee $mine;

    private Employee $theirs;

    private Customer $theirCustomer;

    private Customer $away;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 100, null, '2026-07-01');
        $this->stock($this->gudangSurabaya, 100, null, '2026-07-01');
        $this->manager = $this->member(CentralGroups::MANAGER, [$this->jakarta]);
        $this->colleague = $this->member(CentralGroups::SALES, [$this->jakarta]);
        $people = app(SalesPeople::class);
        $this->mine = $people->forUser($this->sales);
        $this->theirs = $people->forUser($this->colleague);
        $this->mine->forceFill(['branch_id' => $this->jakarta->id])->save();
        $this->theirs->forceFill(['branch_id' => $this->jakarta->id])->save();
        $this->customer->forceFill(['salesman_id' => $this->mine->id])->save();
        $this->theirCustomer = $this->sampleCustomer(['number' => 'C-THEIRS', 'name' => 'Bengkel Rekan', 'branch_id' => $this->jakarta->id, 'sales_user_id' => $this->colleague->id, 'salesman_id' => $this->theirs->id]);
        $this->away = $this->sampleCustomer(['number' => 'C-SBY', 'name' => 'Toko Surabaya', 'branch_id' => $this->surabaya->id, 'default_warehouse_id' => $this->gudangSurabaya->id]);
    }

    private function sale(Customer $customer, int $qty, int $price): SalesInvoice
    {
        $warehouse = $customer->is($this->away) ? $this->gudangSurabaya : $this->gudangJakarta;
        $invoice = $this->invoice($qty, $price, null, '2026-10-05', $warehouse);
        $invoice->forceFill(['customer_id' => $customer->id, 'branch_id' => $customer->branch_id])->save();

        return $invoice->fresh();
    }

    private function rights(MenuKey|CentralScreen $screen): array
    {
        return CentralGroups::find(CentralGroups::MANAGER)->load('rights')->rightsMatrix()[$screen->value] ?? [];
    }

    public function test_the_manager_reads_the_sales_screens_and_changes_nothing(): void
    {
        foreach ([MenuKey::Customers, MenuKey::SalesQuotations, MenuKey::SalesOrders, MenuKey::SalesInvoices, MenuKey::SalesReceipts, MenuKey::SalesReturns, MenuKey::CheckIns, MenuKey::SalesTargets, MenuKey::SalesmanCommissions, CentralScreen::SettlementClaims, CentralScreen::ReturnClaims, CentralScreen::ExpenseClaims, CentralScreen::Collections, CentralScreen::MySales, CentralScreen::SalesReport, CentralScreen::Teams] as $screen) {
            $this->assertEqualsCanonicalizing(['view', 'print'], $this->rights($screen), $screen->value);
        }
        $this->assertSame([], $this->rights(CentralScreen::OrderApprovals), 'the Manager approves no order');
        $this->assertSame([], $this->rights(MenuKey::PriceAndDiscountAdjustments));
        $every = collect(CentralGroups::find(CentralGroups::MANAGER)->load('rights')->rightsMatrix())->flatten()->unique()->sort()->values()->all();
        $this->assertSame(['print', 'view'], $every, 'reading and printing only, on every screen');
        $this->assertSame([HakKhusus::SeeCreditData->value], CentralGroups::find(CentralGroups::MANAGER)->specialRights()->pluck('right')->all());

        $this->assertContains(CentralGroups::MANAGER, RoleShortcuts::ROLE_ORDER);
        $this->assertContains(CentralScreen::SalesReport->value, (new RoleShortcuts)->keysFor($this->manager));
    }

    public function test_the_manager_reads_every_salespersons_customers_and_invoices_in_its_branches(): void
    {
        $ours = $this->sale($this->customer, 2, 100_000);
        $theirs = $this->sale($this->theirCustomer, 3, 100_000);
        $far = $this->sale($this->away, 7, 100_000);

        $this->actingAs($this->manager);
        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$this->customer, $this->theirCustomer])
            ->assertCanNotSeeTableRecords([$this->away]);
        Livewire::test(ListSalesInvoices::class)
            ->assertCanSeeTableRecords([$ours, $theirs])
            ->assertCanNotSeeTableRecords([$far]);
    }

    public function test_the_sales_report_shows_each_salesperson_and_narrows_to_one(): void
    {
        $this->sale($this->customer, 2, 100_000);      // 200.000, Budi's
        $this->sale($this->theirCustomer, 3, 100_000); // 300.000, the colleague's
        $this->sale($this->away, 7, 100_000);          // 700.000, Surabaya, nobody's
        $period = new Period('2026-10-01', '2026-10-31');

        $people = array_column(app(SalesCharts::class)->bySalesperson($period), 'amount', 'label');
        $this->assertSame([__('No salesperson') => 700_000, $this->theirs->name => 300_000, $this->mine->name => 200_000], $people);
        $this->assertSame(300_000, app(SalesCharts::class)->totals($period, ['salesman_id' => $this->theirs->id])['amount'], 'a salesperson filter narrows every chart');

        $this->actingAs($this->manager);
        $page = Livewire::test(SalesReport::class)
            ->set('filters.from', '2026-10-01')->set('filters.until', '2026-10-31')
            ->assertOk()
            ->assertSee(__('By salesperson'))->assertSee($this->theirs->name)->assertSee($this->mine->name)
            ->assertSee('500.000')->assertDontSee('700.000')->assertDontSee(__('Your customers only.'));
        $this->assertSame(500_000, $page->instance()->report()['totals']['amount'], 'only the branches the Manager holds');
        $page->set('filters.salesman_id', $this->theirs->id);
        $this->assertSame(300_000, $page->instance()->report()['totals']['amount']);

        $this->actingAs($this->sales);
        Livewire::test(SalesReport::class)->set('filters.from', '2026-10-01')->set('filters.until', '2026-10-31')
            ->assertDontSee(__('By salesperson'))->assertSee(__('Your customers only.'));
    }

    public function test_my_sales_shows_the_managers_salespeople_and_nobody_elses(): void
    {
        $this->sale($this->customer, 2, 100_000);
        $this->sale($this->theirCustomer, 3, 100_000);
        $this->sale($this->away, 7, 100_000);
        $stranger = $this->member(CentralGroups::SALES, [$this->surabaya]);
        $strangerEmployee = app(SalesPeople::class)->forUser($stranger);
        $strangerEmployee->forceFill(['branch_id' => $this->surabaya->id])->save();

        $this->actingAs($this->manager);
        $this->get(MySales::getUrl())->assertOk();
        $page = Livewire::test(MySales::class)
            ->assertSee($this->customer->name)->assertSee($this->theirCustomer->name)->assertDontSee($this->away->name)
            ->assertDontSee(__('Gross profit'))
            ->assertSee(__('What the customers of your salespeople owe and how old it is, the invoices they made, and the commission each earned them.'));
        $page->set('filters.view', 'commission')->assertOk();
        $this->assertEqualsCanonicalizing([$this->mine->id, $this->theirs->id], $page->instance()->teamIds(), 'the salespeople of its branches, not Surabaya\'s');
    }
}
