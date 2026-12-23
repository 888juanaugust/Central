<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Domain\Authorization\Authorizations;
use App\Client\Domain\Companies\Company;
use App\Client\Domain\Customers\CustomerTypeTerms;
use App\Client\Domain\Customers\Mirroring;
use App\Client\Domain\Notify\Notify;
use App\Client\Domain\Sales\SalesPeople;
use App\Client\Domain\Teams\TeamAssigner;
use App\Client\Models\AuthorizationRequest;
use App\Client\Models\CustomerType;
use App\Domain\Numbering\NumberGenerator;
use App\Domain\Numbering\TransactionType;
use App\Domain\Shared\RecordInUse;
use App\Filament\Support\SafeDelete;
use App\Models\Company\Branch;
use App\Models\Company\PaymentTerm;
use App\Models\Sales\Customer;
use App\Models\Sales\PriceCategory;
use Carbon\CarbonImmutable;
use Database\Seeders\System\DocumentSeriesSeeder;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** A customer is one record in every company. */
final class SharedCustomersTest extends TestCase
{
    use OrderFlow;

    private function inOther(int $id): ?object
    {
        return DB::table('company_other.customers')->where('id', $id)->first();
    }

    public function test_a_customer_made_in_one_company_is_in_every_company(): void
    {
        $term = PaymentTerm::query()->create(['name' => 'Net 30', 'due_days' => 30]);
        $otherTerm = (int) DB::table('company_other.payment_terms')->where('name', 'Net 30')->value('id');
        $this->assertNotSame(0, $otherTerm, 'the term itself is in the other company');

        $customer = Customer::query()->create(['number' => 'C-90001', 'name' => 'Bengkel Maju', 'payment_term_id' => $term->id, 'credit_limit_amount_enabled' => true, 'credit_limit_amount' => 25_000_000]);

        $mirrored = $this->inOther($customer->id);
        $this->assertNotNull($mirrored, 'the customer is in the other company, under the same id');
        $this->assertSame('C-90001', $mirrored->number);
        $this->assertSame('Bengkel Maju', $mirrored->name);
        $this->assertSame(25_000_000, (int) $mirrored->credit_limit_amount);
        $this->assertSame($otherTerm, (int) $mirrored->payment_term_id, "the term is the other company's own of the same name");
    }

    public function test_a_change_and_its_contacts_and_addresses_follow(): void
    {
        $customer = Customer::query()->create(['number' => 'C-90002', 'name' => 'Toko Sinar']);
        $kept = $customer->contacts()->create(['name' => 'Budi', 'sort' => 1]);
        $gone = $customer->addresses()->create(['address' => 'Jl. Lama 1', 'sort' => 1]);
        $this->assertSame('Budi', DB::table('company_other.customer_contacts')->where('id', $kept->id)->value('name'));

        $customer->update(['name' => 'Toko Sinar Jaya']);
        $added = $customer->contacts()->create(['name' => 'Sari', 'sort' => 2]);
        $gone->delete();

        $this->assertSame('Toko Sinar Jaya', $this->inOther($customer->id)->name);
        $this->assertSame([$kept->id, $added->id], DB::table('company_other.customer_contacts')->where('customer_id', $customer->id)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(0, DB::table('company_other.customer_addresses')->where('customer_id', $customer->id)->count());
    }

    public function test_an_unmatched_master_takes_the_default_and_is_logged_where_it_landed(): void
    {
        $branch = Branch::query()->create(['name' => 'Cabang Makassar', 'code' => 'MKS', 'is_default' => false, 'used_all_user' => true, 'is_active' => true]);
        $default = (int) DB::table('company_other.branches')->insertGetId(['name' => 'Pusat', 'code' => 'PST', 'is_default' => true, 'used_all_user' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $customer = Customer::query()->create(['number' => 'C-90003', 'name' => 'CV Timur', 'branch_id' => $branch->id]);

        $this->assertSame($default, (int) $this->inOther($customer->id)->branch_id, "no branch MKS there: the company's default");
        $note = DB::table('company_other.audit_logs')->where('action', 'customer_mirrored')->where('document_id', $customer->id)->sole();
        $this->assertSame(['branch_id'], json_decode($note->meta, true)['unmatched']);
        $this->assertSame('Test Company', json_decode($note->meta, true)['from']);

        $customer->update(['notes' => 'Calls on Mondays']);
        $this->assertSame(1, DB::table('company_other.audit_logs')->where('action', 'customer_mirrored')->count(), 'a later save notes nothing new');
    }

    public function test_a_payment_term_made_or_renamed_in_one_company_is_the_same_elsewhere(): void
    {
        $term = PaymentTerm::query()->create(['name' => 'Net 45', 'due_days' => 45, 'is_default' => true]);
        $this->assertSame(45, (int) DB::table('company_other.payment_terms')->where('name', 'Net 45')->value('due_days'));
        $this->assertFalse((bool) DB::table('company_other.payment_terms')->where('name', 'Net 45')->value('is_default'), 'each company keeps its own default');

        $term->update(['name' => 'Net 50', 'due_days' => 50]);

        $this->assertSame(['Net 50'], DB::table('company_other.payment_terms')->pluck('name')->all(), 'renamed, not added');
        $this->assertSame(50, (int) DB::table('company_other.payment_terms')->value('due_days'));
    }

    public function test_a_customer_type_maps_its_price_category_and_term_by_name(): void
    {
        $price = PriceCategory::query()->create(['name' => 'Grosir Test']);
        $term = PaymentTerm::query()->create(['name' => 'Net 60 Test', 'due_days' => 60]);
        CustomerType::query()->create(['code' => 'DST', 'name' => 'Distributor Test', 'price_category_id' => $price->id, 'payment_term_id' => $term->id]);

        $type = DB::table('company_other.customer_types')->where('code', 'DST')->sole();
        $this->assertSame('Grosir Test', DB::table('company_other.price_categories')->where('id', $type->price_category_id)->value('name'));
        $this->assertSame('Net 60 Test', DB::table('company_other.payment_terms')->where('id', $type->payment_term_id)->value('name'));
    }

    public function test_quiet_saves_still_reach_every_company(): void
    {
        $this->prepareOrderFlow();
        $customer = $this->customer;
        app(TeamAssigner::class)->assign($customer, $this->sales, $this->marketing, $this->owner);
        $this->assertSame($this->sales->id, (int) $this->inOther($customer->id)->sales_user_id);
        $this->assertSame($this->marketing->id, (int) $this->inOther($customer->id)->marketing_user_id);

        $type = CustomerType::query()->create(['code' => 'BKX', 'name' => 'Bengkel Test', 'credit_limit_age_days' => 45]);
        $customer->forceFill(['customer_type_id' => $type->id])->saveQuietly();
        app(CustomerTypeTerms::class)->applyToAll($type);
        $this->assertSame(45, (int) $this->inOther($customer->id)->credit_limit_age_days);

        $theirs = (int) DB::table('company_other.employees')->insertGetId(['number' => 'E-90001', 'name' => $this->sales->name, 'user_id' => $this->sales->id, 'is_salesman' => true, 'withhold_income_tax' => false, 'previous_income' => 0, 'previous_tax' => 0, 'bpjs_health' => false, 'bpjs_employment' => false, 'jp_participant' => false, 'jkk_rate' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $customer->forceFill(['salesman_id' => null])->saveQuietly();
        app(SalesPeople::class)->sync();
        $this->assertNotNull($customer->fresh()->salesman_id);
        $this->assertSame($theirs, (int) $this->inOther($customer->id)->salesman_id, "the seat's salesperson there is the one linked to the same login");
    }

    public function test_a_customer_used_in_another_company_is_not_deleted(): void
    {
        $customer = Customer::query()->create(['number' => 'C-90004', 'name' => 'Toko Dipakai']);
        $this->openCompany('other');
        DB::table('opening_balances')->insert(['party_type' => (new Customer)->getMorphClass(), 'party_id' => $customer->id, 'sort' => 1, 'trans_date' => '2026-01-01', 'document_date' => '2026-01-01', 'amount' => 1_000_000, 'paid_amount' => 0, 'payment_status' => 'unpaid', 'exchange_rate' => 1, 'fc_amount' => 1_000_000, 'fc_paid_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->openCompany('test');

        $this->assertFalse(SafeDelete::run($customer));
        Notification::assertNotified();
        $this->assertNotNull(Customer::query()->find($customer->id));
        $this->assertNotNull($this->inOther($customer->id));

        $free = Customer::query()->create(['number' => 'C-90005', 'name' => 'Toko Bebas']);
        $this->assertTrue(SafeDelete::run($free));
        $this->assertNull($this->inOther($free->id), 'deleted in every company');
    }

    public function test_a_customer_used_elsewhere_names_the_company_in_the_refusal(): void
    {
        $customer = Customer::query()->create(['number' => 'C-90006', 'name' => 'Toko Dipakai']);
        $this->openCompany('other');
        DB::table('opening_balances')->insert(['party_type' => (new Customer)->getMorphClass(), 'party_id' => $customer->id, 'sort' => 1, 'trans_date' => '2026-01-01', 'document_date' => '2026-01-01', 'amount' => 1_000_000, 'paid_amount' => 0, 'payment_status' => 'unpaid', 'exchange_rate' => 1, 'fc_amount' => 1_000_000, 'fc_paid_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->openCompany('test');

        $this->assertThrows(fn () => $customer->delete(), RecordInUse::class, 'Other Company');
    }

    public function test_key_data_waits_for_the_owner_before_it_reaches_other_companies(): void
    {
        $this->prepareOrderFlow();
        $this->actingAs($this->sales);
        $customer = $this->customer->fresh();
        $customer->name = 'Acme Trading Baru';
        $customer->notes = 'Gate on the left';
        $customer->save();

        $this->assertSame('Acme Trading', $this->inOther($customer->id)->name, 'the held change waits');
        $this->assertSame('Gate on the left', $this->inOther($customer->id)->notes, 'the rest travels at once');

        $this->actingAs($this->owner);
        app(Authorizations::class)->approve(AuthorizationRequest::query()->sole(), $this->owner);
        $this->assertSame('Acme Trading Baru', $this->inOther($customer->id)->name);
    }

    public function test_share_customers_fills_a_company_that_missed_some(): void
    {
        $customer = Mirroring::paused(fn () => Customer::query()->create(['number' => 'C-90010', 'name' => 'Terlewat']));
        $this->assertNull($this->inOther($customer->id));

        $this->artisan('central:share-customers')->assertSuccessful();
        $this->assertSame('Terlewat', $this->inOther($customer->id)?->name);
        $this->artisan('central:share-customers')->assertSuccessful();
        $this->assertSame(1, DB::table('company_other.customers')->where('number', 'C-90010')->count());
    }

    public function test_share_customers_refuses_a_company_with_customers_of_its_own(): void
    {
        DB::table('company_other.customers')->insert(['id' => 999_001, 'number' => 'OWN-1', 'name' => 'Sendiri', 'ship_same_as_bill' => true, 'default_sales_disc' => 0, 'default_inc_tax' => false, 'tax_same_as_bill' => true, 'credit_limit_mode' => 'per_customer', 'credit_limit_age_enabled' => false, 'credit_limit_age_days' => 0, 'credit_limit_amount_enabled' => false, 'credit_limit_amount' => 0, 'is_active' => true]);

        $this->artisan('central:share-customers')->assertFailed();
        $this->assertSame('Sendiri', $this->inOther(999_001)->name);
    }

    public function test_a_seat_counts_only_where_its_holder_has_the_role(): void
    {
        $this->prepareOrderFlow();
        app(TeamAssigner::class)->assign($this->customer, $this->sales, $this->marketing, $this->owner);
        $other = Company::bySlug('other');
        foreach ([$this->sales, $this->marketing, $this->owner] as $user) {
            DB::table('shared.company_user')->insertOrIgnore(['company_id' => $other->id, 'user_id' => $user->id, 'created_at' => now()]);
        }
        $this->assertTrue(TeamAssigner::holdsApprovalSeat($this->marketing, $this->customer));
        $this->assertTrue(TeamAssigner::holdsSeat($this->sales, $this->customer));
        $this->assertCount(2, app(Notify::class)->team($this->customer));

        $this->openCompany('other');
        $there = Customer::query()->findOrFail($this->customer->id);
        $this->assertSame($this->marketing->id, (int) $there->marketing_user_id, 'the seat itself is shared');
        $this->assertFalse(TeamAssigner::holdsApprovalSeat($this->marketing->fresh(), $there), 'no Marketing role in this company: the seat does not approve here');
        $this->assertFalse(TeamAssigner::holdsSeat($this->sales->fresh(), $there));
        $this->assertTrue(TeamAssigner::holdsApprovalSeat($this->owner->fresh(), $there), 'the Owner approves anywhere');
        $this->assertCount(0, app(Notify::class)->team($there), 'nobody here is told as its team');
    }

    public function test_two_companies_never_give_one_number_twice(): void
    {
        $this->seed(DocumentSeriesSeeder::class);
        $this->openCompany('other');
        $this->seed(DocumentSeriesSeeder::class);
        $this->openCompany('test');
        $numbers = app(NumberGenerator::class);
        $today = CarbonImmutable::today();

        $first = Customer::query()->create(['number' => $numbers->next($numbers->defaultSeries(TransactionType::Customer), $today), 'name' => 'Pertama']);
        $this->openCompany('other');
        $second = Customer::query()->create(['number' => $numbers->next($numbers->defaultSeries(TransactionType::Customer), $today), 'name' => 'Kedua']);
        $this->openCompany('test');

        $this->assertNotSame($first->number, $second->number);
        $this->assertSame('Kedua', Customer::query()->find($second->id)?->name, 'the second came back to the first company under its own id');
    }
}
