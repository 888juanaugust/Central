<?php

namespace Tests\Feature\Client\Shell;

use App\Client\Access\CentralGroups;
use App\Client\Screens\CentralScreen;
use App\Client\Shell\RoleShortcuts;
use App\Domain\Access\MenuKey;
use App\Domain\Access\ScreenKind;
use App\Domain\Access\Screens;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Shell\Menu;
use App\Filament\Shell\Shortcuts;
use App\Filament\Shell\ShortcutSource;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use Tests\Feature\Client\Support\HomeFixtures;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The home's shortcuts: up to ten screens for a user's role, never one they may not open. */
class ShortcutsTest extends TestCase
{
    use HomeFixtures;
    use OrderFlow;

    private User $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->gudang = $this->warehouseUser();
    }

    public function test_every_configured_shortcut_is_a_real_screen(): void
    {
        foreach (config('client.shell.shortcuts') as $role => $keys) {
            $this->assertLessThanOrEqual(10, count($keys), $role);
            $this->assertSame(array_values(array_unique($keys)), $keys, $role);
            foreach ($keys as $key) {
                $this->assertNotNull(Screens::find($key), "{$role}: {$key}");
            }
        }
        $this->assertSame(RoleShortcuts::ROLE_ORDER, array_keys(config('client.shell.shortcuts')));
    }

    public function test_a_role_gets_its_list_cut_to_what_it_may_open(): void
    {
        $this->actingAs($this->gudang);
        $keys = array_column(Shortcuts::forUser($this->gudang), 'key');

        $this->assertSame(CentralScreen::Fulfilment->value, $keys[0]);
        $this->assertSame([], array_diff($keys, array_keys(Menu::index())));

        config()->set('client.shell.shortcuts.'.CentralGroups::WAREHOUSE, [MenuKey::SalesReceipts->value, MenuKey::DeliveryOrders->value]);
        $this->assertSame([MenuKey::DeliveryOrders->value], array_column(Shortcuts::forUser($this->gudang), 'key'), 'not padded, and nothing they may not open');
    }

    public function test_each_seeded_role_may_open_its_whole_list(): void
    {
        $this->enableAllModules(); // Check-ins is a sales extra, which Central installs with on
        $users = [
            CentralGroups::ADMINISTRATOR => $this->owner,
            CentralGroups::FINANCE => $this->finance,
            CentralGroups::PURCHASING => $this->inventory,
            CentralGroups::WAREHOUSE => $this->gudang,
            CentralGroups::MARKETING => $this->marketing,
            CentralGroups::SALES => $this->sales,
        ];

        foreach ($users as $role => $user) {
            $this->actingAs($user);
            $this->assertSame(config("client.shell.shortcuts.{$role}"), array_column(Shortcuts::forUser($user), 'key'), $role);
        }
    }

    public function test_a_shortcut_is_the_menu_index_entry_of_its_screen(): void
    {
        $this->actingAs($this->gudang);

        $this->assertSame(Menu::index()[CentralScreen::Fulfilment->value], Shortcuts::forUser($this->gudang)[0]);
    }

    public function test_a_screen_of_a_module_that_is_off_is_left_out(): void
    {
        $this->actingAs($this->sales);
        app(Preferensi::class)->set(PreferensiKey::SalesExtras, false);

        $this->assertSame(MenuKey::SalesOrders->value, Shortcuts::forUser($this->sales)[0]['key']);
    }

    public function test_the_first_role_in_the_order_wins(): void
    {
        CentralGroups::claim(CentralGroups::FINANCE)->users()->attach($this->sales);
        $this->actingAs($this->sales);

        $this->assertSame(MenuKey::SalesReceipts->value, Shortcuts::forUser($this->sales)[0]['key']);
    }

    public function test_a_user_with_no_central_role_gets_the_first_ten_work_screens_of_their_menu(): void
    {
        $accountant = User::factory()->create(['is_active' => true]);
        AccessGroup::query()->where('name', 'Accounting')->firstOrFail()->users()->attach($accountant);
        $accountant->branches()->sync([$this->jakarta->id]);
        $this->actingAs($accountant);

        $work = $this->workKeys();
        $this->assertGreaterThan(10, count($work));
        $this->assertSame(array_slice($work, 0, 10), array_column(Shortcuts::forUser($accountant), 'key'));
    }

    public function test_a_role_left_with_nothing_falls_back_the_same_way(): void
    {
        config()->set('client.shell.shortcuts.'.CentralGroups::WAREHOUSE, [MenuKey::SalesReceipts->value]);
        $this->actingAs($this->gudang);

        $work = $this->workKeys();
        $this->assertNotEmpty($work);
        $this->assertLessThan(10, count($work), 'a short menu is not padded with other kinds');
        $this->assertSame($work, array_column(Shortcuts::forUser($this->gudang), 'key'));
    }

    public function test_without_a_source_every_user_gets_the_work_screens_of_their_menu(): void
    {
        app()->offsetUnset(ShortcutSource::class);
        $this->actingAs($this->gudang);

        $this->assertSame($this->workKeys(), array_column(Shortcuts::forUser($this->gudang), 'key'));
    }

    public function test_the_shortcuts_of_another_user_are_read_as_that_user_and_the_sign_in_is_left_as_it_was(): void
    {
        $expected = config('client.shell.shortcuts.'.CentralGroups::WAREHOUSE);
        // The Owner may open Sales Receipts and a warehouse account may not: read as the Owner, the list would keep it.
        config()->set('client.shell.shortcuts.'.CentralGroups::WAREHOUSE, [MenuKey::SalesReceipts->value, ...$expected]);

        $this->actingAs($this->owner);
        $this->assertArrayHasKey(MenuKey::SalesReceipts->value, Menu::index());
        $this->assertSame($expected, array_column(Shortcuts::forUser($this->gudang), 'key'));
        $this->assertTrue(auth()->user()->is($this->owner));

        auth()->guard()->forgetUser();
        $this->assertSame($expected, array_column(Shortcuts::forUser($this->gudang), 'key'));
        $this->assertFalse(auth()->guard()->hasUser());
    }

    /** @return list<string> the signed-in user's Work screens, group by group as the menu lists them */
    private function workKeys(): array
    {
        $keys = [];
        foreach (Menu::forUser() as $group) {
            foreach ($group['kinds'] as $kind) {
                if ($kind['kind'] === ScreenKind::Work->value) {
                    array_push($keys, ...array_column($kind['tiles'], 'key'));
                }
            }
        }

        return $keys;
    }
}
