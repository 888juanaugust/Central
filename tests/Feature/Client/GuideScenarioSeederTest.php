<?php

namespace Tests\Feature\Client;

use App\Client\Models\CustomerUser;
use App\Client\Models\ExpenseClaim;
use App\Client\Models\PortalCart;
use App\Client\Models\PriceListImport;
use App\Client\Models\ReturnClaim;
use App\Client\Models\SettlementClaim;
use App\Client\Portal\Domain\PortalClaims;
use App\Client\Seeders\Demo\GuideScenarioSeeder;
use App\Models\GeneralLedger\JournalLine;
use App\Models\Sales\Delivery;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** The working day the user guide is photographed on: it seeds on a fresh demo install, through the services, once. */
class GuideScenarioSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        Notification::fake();
        $this->seed();
        $this->seedDemo();
    }

    public function test_it_seeds_every_step_of_the_flow_on_the_demo_company(): void
    {
        $this->seed(GuideScenarioSeeder::class);

        foreach (['owner', 'keuangan', 'marketing', 'sales', 'pembelian', 'gudang'] as $login) {
            $this->assertTrue(User::query()->where('email', "{$login}@example.test")->where('is_active', true)->exists(), $login);
        }
        $this->assertSame(3, SalesOrder::query()->where('approval_status', SalesOrder::AWAITING)->count());
        $this->assertTrue(SalesOrder::query()->whereNotNull('split_parent_id')->exists(), 'an order split across the two cabang');
        $this->assertSame(2, Delivery::query()->count(), 'one paid long ago, one received yesterday and still open to a claim');
        $recent = SalesInvoice::query()->whereHas('customer', fn ($q) => $q->where('name', 'Acme Trading'))->orderByDesc('trans_date')->firstOrFail();
        $this->assertTrue(app(PortalClaims::class)->canClaim(CustomerUser::query()->where('email', 'buyer@example.test')->sole(), $recent), 'the buyer can file a claim on it');

        $oldest = SalesInvoice::query()->orderBy('trans_date')->firstOrFail();
        $this->assertGreaterThan(150, (int) $oldest->trans_date->diffInDays(today()), 'one invoice past the freeze');

        $this->assertSame(2, SettlementClaim::query()->count());
        $this->assertSame(2, ReturnClaim::query()->count());
        $this->assertSame(1, ExpenseClaim::query()->count());
        $buyer = CustomerUser::query()->where('email', 'buyer@example.test')->sole();
        $this->assertSame('Acme Trading', $buyer->customer->name);
        $this->assertSame(3, PortalCart::query()->where('customer_user_id', $buyer->id)->sole()->lines()->count());

        $waiting = PriceListImport::query()->where('status', PriceListImport::PARSED)->sole();
        $this->assertNotEmpty($waiting->diff['buckets'] ?? [], 'the second file waits in its preview with a diff');

        // Everything went through the posting layer: the books balance.
        $this->assertSame((int) JournalLine::query()->sum('debit'), (int) JournalLine::query()->sum('credit'));
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->seed(GuideScenarioSeeder::class);
        $orders = SalesOrder::query()->count();
        $invoices = SalesInvoice::query()->count();

        $this->seed(GuideScenarioSeeder::class);

        $this->assertSame($orders, SalesOrder::query()->count());
        $this->assertSame($invoices, SalesInvoice::query()->count());
    }

    public function test_it_never_runs_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        app(GuideScenarioSeeder::class)->run();
    }
}
