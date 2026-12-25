<?php

namespace Tests\Feature;

use App\Client\Access\CentralGroups;
use App\Client\Domain\SystemActor;
use App\Client\Portal\PortalActor;
use App\Domain\Inventory\StockQuery;
use App\Models\Inventory\Item;
use App\Models\Inventory\Unit;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\Customer;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use Database\Seeders\Defaults\AccessGroupSeeder;
use Tests\TestCase;

/** The three seed layers: System and Defaults for every installation, Demo only on request. */
class SeedTest extends TestCase
{
    public function test_the_default_seed_leaves_no_company_data_behind(): void
    {
        $this->seed();

        // The only users are the administrator and the two actors nobody signs in as. The whole set is compared, never
        // "the first row": without an ORDER BY the table's order is not defined, and it changes with a write to a row.
        $this->assertEqualsCanonicalizing(
            [env('ADMIN_EMAIL') ?: 'admin@example.test', SystemActor::email(), PortalActor::email()],
            User::query()->pluck('email')->all(),
        );
        $this->assertNotNull(Unit::query()->where('name', 'PCS')->first());
        $this->assertNotNull(Warehouse::default());
        $this->assertEqualsCanonicalizing([...AccessGroupSeeder::GROUPS, CentralGroups::NAMES[CentralGroups::MARKETING], CentralGroups::NAMES[CentralGroups::MANAGER], CentralGroups::NAMES[CentralGroups::PORTAL]], AccessGroup::query()->pluck('name')->all());
        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, Item::query()->count());
    }

    public function test_the_demo_company_seeds_once_with_opening_stock(): void
    {
        $this->seed();
        $this->seedDemo();
        $this->seedDemo();

        $this->assertSame(3, Customer::query()->count());
        $this->assertSame(6, Item::query()->count());
        $this->assertSame('C-00001', Customer::query()->where('name', 'Acme Trading')->value('number'));
        $widget = Item::query()->where('name', 'Widget A-100')->firstOrFail();
        $this->assertSame('40.0000', StockQuery::onHand($widget->id, Warehouse::default()->id));
    }
}
