<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Portal\Domain\CreditStrip;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Sales\CreditCheck;
use App\Filament\Support\CustomerFields;
use App\Models\Sales\Customer;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** A customer's credit counts its debt in every company. */
final class CombinedCreditTest extends TestCase
{
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = Customer::query()->create(['number' => 'C-80001', 'name' => 'Bengkel Gabungan', 'credit_limit_amount_enabled' => true, 'credit_limit_amount' => 10_000_000]);
    }

    private function invoice(string $schema, int $total, string $date = '2026-12-01', string $status = 'unpaid'): int
    {
        return (int) DB::table("{$schema}.sales_invoices")->insertGetId(['number' => 'INV-'.$schema.'-'.$total, 'trans_date' => $date, 'customer_id' => $this->customer->id, 'total' => $total, 'payment_status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function approvedOrder(string $schema, int $id, int $amount): void
    {
        $unit = DB::table("{$schema}.units")->insertGetId(['name' => 'PCS-'.$id, 'created_at' => now(), 'updated_at' => now()]);
        $item = DB::table("{$schema}.items")->insertGetId(['number' => 'I-'.$id, 'name' => 'Bearing', 'unit1_id' => $unit, 'created_at' => now(), 'updated_at' => now()]);
        DB::table("{$schema}.sales_orders")->insert(['id' => $id, 'number' => 'SO-'.$schema.'-'.$id, 'trans_date' => '2026-12-01', 'customer_id' => $this->customer->id, 'status' => 'pending', 'approval_status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table("{$schema}.sales_order_lines")->insert(['sales_order_id' => $id, 'item_id' => $item, 'quantity' => 1, 'base_quantity' => 1, 'amount' => $amount, 'tax_amount' => 0]);
    }

    public function test_exposure_and_open_orders_add_up_every_company(): void
    {
        $this->invoice('company_test', 1_000_000);
        $this->invoice('company_other', 2_000_000);
        $this->approvedOrder('company_test', 700_001, 300_000);
        $this->approvedOrder('company_other', 700_002, 400_000);

        $check = app(CreditCheck::class);
        $this->assertSame(3_000_000, $check->exposure($this->customer));
        $this->assertSame(700_000, $check->openOrders($this->customer));
        $this->assertSame(['Other Company' => 2_000_000], $check->exposureByCompany($this->customer));
        $this->assertSame('company_test', DB::selectOne('SELECT current_schema() AS s')->s, 'the open company is open again');
    }

    public function test_an_order_with_the_same_id_elsewhere_is_still_counted(): void
    {
        $this->approvedOrder('company_test', 700_010, 300_000);
        $this->approvedOrder('company_other', 700_010, 400_000);

        $this->assertSame(400_000, app(CreditCheck::class)->openOrders($this->customer, 700_010), "only this company's order being approved is left out");
    }

    public function test_a_freeze_in_one_company_stops_a_sale_in_another_and_lifts_when_it_settles(): void
    {
        app(Preferensi::class)->set(PreferensiKey::CreditFreezeDays, 150);
        $aged = $this->invoice('company_other', 500_000, today()->subDays(151)->toDateString());
        $check = app(CreditCheck::class);

        $this->assertSame(151, $check->oldestUnpaidDays($this->customer));
        $this->assertThrows(fn () => $check->assert($this->customer, 100_000), RuntimeException::class, 'frozen');

        DB::table('company_other.sales_invoices')->where('id', $aged)->update(['payment_status' => 'paid']);
        $check->assert($this->customer, 100_000);
        $this->assertSame(0, $check->oldestUnpaidDays($this->customer));
    }

    public function test_the_limit_counts_debt_held_elsewhere(): void
    {
        $this->invoice('company_other', 9_500_000);

        $this->assertThrows(fn () => app(CreditCheck::class)->assert($this->customer, 600_000), RuntimeException::class, 'over its credit limit');

        app()->setLocale('id');
        try {
            $this->assertThrows(fn () => app(CreditCheck::class)->assert($this->customer, 600_000), RuntimeException::class, 'melewati batas kreditnya');
        } finally {
            app()->setLocale('en');
        }
    }

    public function test_two_companies_of_one_name_are_both_counted(): void
    {
        // A third company named like the second: its tables copied empty (rolled back with the test).
        DB::statement('CREATE SCHEMA company_third');
        foreach (DB::table('information_schema.tables')->where('table_schema', 'company_other')->where('table_type', 'BASE TABLE')->pluck('table_name') as $table) {
            DB::statement("CREATE TABLE company_third.\"{$table}\" (LIKE company_other.\"{$table}\" INCLUDING DEFAULTS)");
        }
        DB::table('shared.companies')->insert(['slug' => 'third', 'schema' => 'company_third', 'name' => 'Other Company', 'is_home' => false, 'is_active' => true, 'sort' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->invoice('company_test', 1_000_000);
        $this->invoice('company_other', 2_000_000);
        DB::table('company_third.sales_invoices')->insert(['id' => 1, 'number' => 'INV-3', 'trans_date' => '2026-12-01', 'customer_id' => $this->customer->id, 'total' => 500_000, 'payment_status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);

        $check = app(CreditCheck::class);
        $this->assertSame(3_500_000, $check->exposure($this->customer), 'neither company of the one name is dropped');
        $this->assertSame(['Other Company' => 2_500_000], $check->exposureByCompany($this->customer), 'one name, one line, both counted');
    }

    public function test_the_order_form_and_the_portal_strip_name_the_company_holding_debt(): void
    {
        app(Preferensi::class)->set(PreferensiKey::CreditNoticeDays, 120);
        app(Preferensi::class)->set(PreferensiKey::CreditFreezeDays, 150);
        $here = $this->invoice('company_test', 1_000_000, today()->subDays(10)->toDateString());
        $this->invoice('company_other', 2_000_000, today()->subDays(130)->toDateString());

        $this->assertStringContainsString('Other Company', CustomerFields::exposureSummary($this->customer));
        $strip = app(CreditStrip::class)->of($this->customer);
        $this->assertSame(['Other Company' => 2_000_000], $strip['elsewhere']);
        $this->assertSame('notice', $strip['state']);
        $this->assertSame('INV-company_other-2000000 (Other Company)', $strip['oldest_number']);
        $this->assertSame(today()->subDays(130)->addDays(151)->toDateString(), $strip['freezes_on']?->toDateString());
        $this->assertNull(DB::table('company_test.sales_invoices')->where('id', $here)->value('accepted_at'), "nothing of the other company's invoice is written here");
    }
}
