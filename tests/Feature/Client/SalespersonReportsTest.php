<?php

namespace Tests\Feature\Client;

use App\Client\Domain\Reports\SalespersonReports;
use App\Client\Domain\Reports\SeatScope;
use App\Client\Domain\Sales\SalesPeople;
use App\Client\Filament\Pages\MySales;
use App\Client\Filament\Pages\Reports\UnpaidInvoicesBySalesperson;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Reports\Period;
use App\Domain\Sales\CommissionCalculator;
use App\Domain\Shared\Enums\AccountType;
use App\Filament\Pages\Reports\ReportRegistry;
use App\Models\Company\Employee;
use App\Models\GeneralLedger\Account;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesmanCommission;
use App\Models\Sales\SalesReceipt;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** Receivables, invoices and commission per salesperson; a seat reads only its own. */
class SalespersonReportsTest extends TestCase
{
    use OrderFlow;

    private Employee $budi;

    private Employee $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        app(SalesPeople::class)->sync();
        $this->budi = Employee::query()->where('user_id', $this->sales->id)->sole();
        $this->other = $this->sampleEmployee(['number' => 'EMP-OTHER', 'name' => 'Zainal']);
        $this->stock($this->gudangJakarta, 100, null, '2026-01-01');
        app(Preferensi::class)->set(PreferensiKey::CommissionBasis, 'invoice');
    }

    private function sell(int $qty, int $price, ?Employee $salesman, string $date, $customer = null): SalesInvoice
    {
        $customer ??= $this->customer;
        $invoice = SalesInvoice::query()->create(['number' => 'INV-'.uniqid(), 'trans_date' => $date, 'customer_id' => $customer->id, 'branch_id' => $customer->branch_id, 'taxable' => false, 'inclusive_tax' => false,
            'payment_term_id' => $customer->payment_term_id, 'created_by' => $this->owner->id]);
        $invoice->lines()->create(['sort' => 0, 'item_id' => $this->item->id, 'quantity' => $qty, 'unit_id' => $this->item->unit1_id, 'base_quantity' => $qty, 'unit_price' => $price, 'tax_code_id' => null, 'warehouse_id' => $this->gudangJakarta->id, 'salesman_id' => $salesman?->id]);
        $invoice->refreshTotal();
        $this->docs->created($invoice);

        return $invoice->fresh();
    }

    private function receive(SalesInvoice $invoice, int $amount): void
    {
        $bank = Account::query()->ofType(AccountType::CashBank)->orderBy('no')->firstOrFail();
        $receipt = SalesReceipt::query()->create(['number' => 'CB-'.uniqid(), 'trans_date' => today()->toDateString(), 'customer_id' => $invoice->customer_id, 'branch_id' => $invoice->branch_id, 'bank_account_id' => $bank->id, 'payment_method' => 'cash', 'amount' => 0, 'created_by' => $this->owner->id]);
        $receipt->lines()->create(['sort' => 0, 'receivable_type' => 'sales_invoice', 'receivable_id' => $invoice->id, 'amount' => $amount, 'discount' => 0]);
        $receipt->refreshTotal();
        $this->docs->created($receipt);
    }

    /** @return list<array<string, mixed>> the rows that are invoices or customers, not headings or totals */
    private function detail(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $r) => ! ($r['is_heading'] ?? false) && ! ($r['is_total'] ?? false)));
    }

    public function test_unpaid_invoices_follow_their_salesperson_and_subtract_what_was_paid(): void
    {
        $budis = $this->sell(2, 150_000, null, '2026-09-01'); // no line salesperson: the customer's, Budi
        $zainals = $this->sell(1, 200_000, $this->other, '2026-10-01');
        $paid = $this->sell(1, 120_000, $this->budi, '2026-10-02');
        $this->receive($budis, 100_000);
        $this->receive($paid, 120_000);

        $rows = app(SalespersonReports::class)->unpaid(today()->toDateString());
        $detail = collect($this->detail($rows))->keyBy('number');

        $this->assertEqualsCanonicalizing([$budis->number, $zainals->number], $detail->keys()->all(), 'the paid invoice is gone');
        $this->assertSame($this->budi->id, $detail[$budis->number]['salesman_id']);
        $this->assertSame(200_000, $detail[$budis->number]['balance']);
        $this->assertSame(100_000, $detail[$budis->number]['paid']);
        $this->assertSame($this->other->id, $detail[$zainals->number]['salesman_id']);
        $grand = collect($rows)->firstWhere('id', 'grand');
        $this->assertSame(400_000, $grand['balance']);

        $onlyBudi = $this->detail(app(SalespersonReports::class)->unpaid(today()->toDateString(), $this->budi->id));
        $this->assertSame([$budis->number], array_column($onlyBudi, 'number'));
    }

    public function test_aging_spreads_each_customers_balance_by_age(): void
    {
        $this->sell(1, 100_000, $this->budi, today()->subDays(45)->toDateString());
        $this->sell(1, 50_000, $this->budi, today()->toDateString());

        $rows = $this->detail(app(SalespersonReports::class)->aging(today()->toDateString()));

        $this->assertCount(1, $rows);
        $this->assertSame(2, $rows[0]['invoices']);
        $this->assertSame(150_000, $rows[0]['total']);
        $this->assertSame(45, $rows[0]['oldest_days']);
        $this->assertSame(50_000, $rows[0]['current']);
    }

    public function test_commission_per_invoice_adds_up_to_the_statement(): void
    {
        SalesmanCommission::query()->create(['name' => 'Three percent', 'active_period' => 'forever', 'salesman_scope' => 'all', 'requirement' => 'none', 'gain_type' => 'percent', 'gain_basis' => 'sales_value', 'gain_value' => 3, 'is_active' => true]);
        $this->sell(1, 100_001, $this->budi, '2026-10-05');
        $this->sell(2, 100_000, $this->budi, '2026-10-06');
        $this->sell(1, 300_000, $this->other, '2026-10-07');

        $period = new Period('2026-10-01', '2026-10-31');
        $rows = app(SalespersonReports::class)->commission($period);
        $statement = collect(app(CommissionCalculator::class)->statement('2026-10-01', '2026-10-31'))->keyBy('salesman_id');

        $budis = array_values(array_filter($this->detail($rows), fn ($r) => $r['salesman_id'] === $this->budi->id));
        $this->assertCount(2, $budis);
        $this->assertSame($statement[$this->budi->id]['commission'], array_sum(array_column($budis, 'commission')));
        $this->assertSame(9_000, $statement[$this->budi->id]['commission']);
        $this->assertSame(collect($statement)->sum('commission'), collect($rows)->firstWhere('id', 'grand')['commission']);

        $own = $this->detail(app(SalespersonReports::class)->commission($period, only: [$this->budi->id]));
        $this->assertSame([$this->budi->id], array_values(array_unique(array_column($own, 'salesman_id'))), 'a seat sees only its own pay');
    }

    public function test_commission_per_invoice_tells_what_the_customer_has_paid_from_what_is_still_owed(): void
    {
        SalesmanCommission::query()->create(['name' => 'Three percent', 'active_period' => 'forever', 'salesman_scope' => 'all', 'requirement' => 'none', 'gain_type' => 'percent', 'gain_basis' => 'sales_value', 'gain_value' => 3, 'is_active' => true]);
        $paid = $this->sell(1, 100_000, $this->budi, '2026-10-05');
        $open = $this->sell(2, 100_000, $this->budi, '2026-10-06');
        $this->receive($paid, 100_000);
        $this->receive($open, 50_000);

        $rows = app(SalespersonReports::class)->commission(new Period('2026-10-01', '2026-10-31'));
        $detail = collect($this->detail($rows))->keyBy('number');

        $this->assertSame(__('Paid in full'), $detail[$paid->number]['customer_paid']);
        $this->assertSame(0, $detail[$paid->number]['balance']);
        $this->assertSame(3_000, $detail[$paid->number]['commission_paid']);
        $this->assertSame(0, $detail[$paid->number]['commission_unpaid']);
        $this->assertSame(__('Not yet paid'), $detail[$open->number]['customer_paid']);
        $this->assertSame(150_000, $detail[$open->number]['balance']);
        $this->assertSame(0, $detail[$open->number]['commission_paid']);
        $this->assertSame(6_000, $detail[$open->number]['commission_unpaid']);
        $grand = collect($rows)->firstWhere('id', 'grand');
        $this->assertSame(3_000, $grand['commission_paid']);
        $this->assertSame(6_000, $grand['commission_unpaid']);
        $this->assertSame($grand['commission'], $grand['commission_paid'] + $grand['commission_unpaid']);
    }

    public function test_a_seat_reads_only_its_own_customers(): void
    {
        $stranger = $this->sampleCustomer(['number' => 'C-OTHER', 'name' => 'Toko Lain', 'branch_id' => $this->jakarta->id]);
        $mine = $this->sell(1, 100_000, null, '2026-10-01');
        $named = $this->sell(1, 100_000, $this->budi, '2026-10-02', $stranger); // a stranger's invoice that names Budi on a line
        $theirs = $this->sell(1, 100_000, $this->other, '2026-10-03', $stranger);

        $reports = app(SalespersonReports::class);
        $sales = array_column($this->detail($reports->unpaid(today()->toDateString(), scope: (new SeatScope($this->sales))->invoices())), 'number');
        $marketing = array_column($this->detail($reports->unpaid(today()->toDateString(), scope: (new SeatScope($this->marketing))->invoices())), 'number');
        $finance = array_column($this->detail($reports->unpaid(today()->toDateString(), scope: (new SeatScope($this->finance))->invoices())), 'number');

        sort($sales);
        $this->assertSame([$mine->number, $named->number], $sales);
        $this->assertSame([$mine->number], $marketing);
        $this->assertSame([], $finance, 'a non-seat reads the catalogue, not My Sales');
        $this->assertNotContains($theirs->number, $sales);
    }

    public function test_the_catalogue_carries_the_reports_and_my_sales_is_the_seats_own_screen(): void
    {
        $this->assertContains(UnpaidInvoicesBySalesperson::class, ReportRegistry::every()->all());
        $this->assertNotContains(MySales::class, ReportRegistry::every()->all());

        $this->sell(1, 100_000, null, '2026-10-01');
        $this->actingAs($this->sales);
        $this->get(MySales::getUrl())->assertOk();
        $this->get(UnpaidInvoicesBySalesperson::getUrl())->assertForbidden();
        Livewire::test(MySales::class)->assertSee($this->customer->name)->assertDontSee(__('Gross profit'))
            ->set('filters.view', 'commission')->assertOk();

        $this->actingAs($this->finance);
        $this->get(UnpaidInvoicesBySalesperson::getUrl())->assertOk();
        $this->get(MySales::getUrl())->assertForbidden();

        $this->actingAs($this->marketing);
        $this->get(MySales::getUrl())->assertOk();
    }
}
