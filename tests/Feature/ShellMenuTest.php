<?php

namespace Tests\Feature;

use App\Domain\Access\MenuKey;
use App\Domain\Access\ScreenKind;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Pages\Workspace;
use App\Filament\Shell\Hue;
use App\Filament\Shell\Menu;
use App\Filament\Support\ErpResource;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use ReflectionMethod;
use Tests\TestCase;

/** The workspace shell: the menu and its modules' screens show what the user may open, and every form tab carries an icon for the side column. */
class ShellMenuTest extends TestCase
{
    public function test_the_workspace_is_home_and_the_dashboard_opens_as_its_first_tab(): void
    {
        $this->seed();
        $this->actingAsAdmin();

        $this->get('/admin')->assertOk()->assertSee('aeWorkspace', false)->assertSee('ae-side', false);
        $this->get('/admin/dashboard')->assertOk()->assertSee('Sales this month');

        $config = (new Workspace)->shellConfig();
        $this->assertSame('/admin', $config['home']);
        $this->assertSame('/admin/dashboard', $config['dashboard']);
        $this->assertSame(Workspace::MAX_TABS, $config['maxTabs']);
    }

    public function test_an_operator_sees_only_the_tiles_their_rights_allow(): void
    {
        $this->seed();
        $user = User::factory()->create(['is_active' => true]);
        AccessGroup::query()->where('name', 'Sales')->firstOrFail()->users()->attach($user);
        $this->actingAs($user);

        $tiles = collect(Menu::forUser())->flatMap(fn (array $group) => array_column($group['tiles'], 'key'))->all();

        $this->assertContains(MenuKey::SalesOrders->value, $tiles);
        $this->assertContains(MenuKey::Customers->value, $tiles);
        $this->assertNotContains(MenuKey::JournalVouchers->value, $tiles);
        $this->assertNotContains(MenuKey::Preferences->value, $tiles);
        $this->assertNotContains('settings', array_column(Menu::forUser(), 'key'), 'a module without one reachable screen is not on the rail');

        $this->get('/admin')->assertOk()->assertSee('Sales Orders')->assertDontSee('Journal Vouchers');
    }

    public function test_every_tile_has_a_kind_an_icon_and_a_url(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();

        foreach (Menu::forUser() as $group) {
            foreach ($group['tiles'] as $tile) {
                $this->assertNotNull(ScreenKind::tryFrom($tile['kind']), $tile['label']);
                $this->assertNotEmpty($tile['icon'], $tile['label'].' has no icon');
                $this->assertContains($tile['hue'], Hue::NAMES);
                $this->assertNotEmpty($tile['solid']);
                $this->assertStringStartsWith('/admin/', Menu::path($tile['url']));
            }
        }
        $this->assertCount(count(Menu::screens()), Menu::paths(), 'every screen has its own path');
    }

    public function test_every_outlined_tile_icon_has_its_solid_twin(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();

        $outlined = 0;
        $fallbacks = [];
        foreach (Menu::forUser() as $group) {
            foreach ($group['tiles'] as $tile) {
                $icon = $tile['icon'];
                if (! $icon instanceof Heroicon || ! str_starts_with($icon->value, 'o-')) {
                    continue;
                }
                $outlined++;
                if ($tile['solid'] === $icon) {
                    $fallbacks[] = $tile['label'];

                    continue;
                }
                $glyph = substr($icon->value, 2);
                $this->assertInstanceOf(Heroicon::class, $tile['solid'], $tile['label']);
                $this->assertSame($glyph, $tile['solid']->value, $tile['label']);
                $this->assertSame('heroicon-s-'.$glyph, $tile['solid']->getIconForSize(IconSize::Large), $tile['label']);
                $this->assertNotEmpty(svg('heroicon-s-'.$glyph)->toHtml(), $tile['label']);
            }
        }

        $this->assertGreaterThan(0, $outlined);
        $this->assertSame([], $fallbacks, 'tiles that keep their outline icon');
    }

    public function test_the_solid_rule_for_a_named_icon_and_for_one_already_solid(): void
    {
        $solid = new ReflectionMethod(Menu::class, 'solid');

        $this->assertSame('heroicon-s-cube', $solid->invoke(null, 'heroicon-o-cube'));
        $this->assertSame('heroicon-s-cube', $solid->invoke(null, 'heroicon-s-cube'));
        $this->assertSame(Heroicon::Clock, $solid->invoke(null, Heroicon::Clock));
        $this->assertSame('phosphor-o-cube', $solid->invoke(null, 'phosphor-o-cube'));
    }

    public function test_a_groups_tiles_stand_by_kind_work_first(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();

        foreach (Menu::forUser() as $group) {
            $kinds = array_column($group['kinds'], 'kind');
            $this->assertSame(array_values(array_intersect(['work', 'setup', 'tool'], $kinds)), $kinds, $group['label']);
            $this->assertSame(count($group['tiles']), array_sum(array_map(fn (array $kind) => count($kind['tiles']), $group['kinds'])));
            foreach ($group['kinds'] as $kind) {
                $this->assertNotEmpty($kind['tiles']);
                $this->assertSame(ScreenKind::from($kind['kind'])->label(), $kind['label']);
                foreach ($kind['tiles'] as $tile) {
                    $this->assertSame($kind['kind'], $tile['kind'], $tile['label']);
                }
            }
        }
        $this->assertSame('sales', Menu::index()[MenuKey::SalesInvoices->value]['group']);
        $this->assertSame(__('menu.modules.Sales'), Menu::index()[MenuKey::SalesInvoices->value]['groupLabel']);
        $this->assertEqualsCanonicalizing(
            collect(Menu::forUser())->flatMap(fn (array $group) => array_column($group['tiles'], 'key'))->all(),
            array_keys(Menu::index()),
        );
    }

    public function test_the_index_follows_the_signed_in_user_and_the_module_switches(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();
        $this->assertArrayHasKey(MenuKey::JournalVouchers->value, Menu::index());
        $this->assertArrayHasKey(MenuKey::SalesTargets->value, Menu::index());

        app(Preferensi::class)->set(PreferensiKey::SalesExtras, false);
        $this->freshRequest();
        $this->assertArrayNotHasKey(MenuKey::SalesTargets->value, Menu::index());

        $sales = User::factory()->create(['is_active' => true]);
        AccessGroup::query()->where('name', 'Sales')->firstOrFail()->users()->attach($sales);
        $this->actingAs($sales);
        $this->assertArrayNotHasKey(MenuKey::JournalVouchers->value, Menu::index());
        $this->assertArrayHasKey(MenuKey::SalesOrders->value, Menu::index());
    }

    public function test_the_menu_names_every_module_and_keeps_settings_at_the_foot(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();

        $html = (string) $this->get('/admin')->assertOk()
            ->assertSeeInOrder(['Dashboard', 'Company', 'General Ledger', 'Cash &amp; Bank', 'Sales', 'Purchasing', 'Inventory', 'Fixed Assets', 'Tax', 'Reports', 'ae-side-foot', 'Settings', __('Collapse menu')], false)
            ->assertSee('aria-controls="ae-modmenu-sales"', false)
            ->getContent();

        $modules = array_column(Menu::forUser(), 'label');
        $this->assertSame('Settings', array_pop($modules));
        [$list, $foot] = $this->menuRows($html);
        $this->assertSame(['Dashboard', ...$modules], $list);
        $this->assertSame(['Settings', __('Collapse menu')], $foot);
        $this->assertStringNotContainsString('ae-rail', $html);
    }

    public function test_the_menu_leaves_out_a_module_the_user_has_no_screen_in(): void
    {
        $this->seed();
        $this->enableAllModules();
        $user = User::factory()->create(['is_active' => true]);
        AccessGroup::query()->where('name', 'Sales')->firstOrFail()->users()->attach($user);
        $this->actingAs($user);

        $html = (string) $this->get('/admin')->assertOk()->getContent();
        [$list, $foot] = $this->menuRows($html);
        $this->assertSame(['Dashboard', ...array_column(Menu::forUser(), 'label')], $list);
        $this->assertSame([__('Collapse menu')], $foot, 'without the Settings group the foot holds the fold alone');

        preg_match_all('/<button[^>]*data-group-btn="([^"]+)"/', $html, $rows);
        preg_match_all('/<section[^>]*id="ae-modmenu-([^"]+)"/', $html, $views);
        $this->assertSame(array_column(Menu::forUser(), 'key'), $rows[1]);
        $this->assertSame($rows[1], $views[1], 'every row opens a view that is there, and no view is without its row');
    }

    public function test_a_modules_screens_stand_in_the_sheet_by_kind(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();

        $this->get('/admin')->assertOk()
            ->assertSee('id="ae-modmenu-sales"', false)
            ->assertSee('data-key="customer__sales-invoice"', false)
            ->assertSeeInOrder([__('Transactions and processes'), __('Setup and masters'), __('Inquiries, tools and reports')])
            ->assertDontSee('ae-flyout', false)
            ->assertDontSee('ae-tile-work', false);

        $this->assertArrayHasKey('/admin/customer/sales-invoice', (new Workspace)->shellConfig()['paths']);
    }

    public function test_the_shell_learns_only_the_screens_and_modules_the_user_may_open(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();

        $config = (new Workspace)->shellConfig();
        $this->assertSame(['label' => MenuKey::SalesInvoices->label(), 'group' => 'sales'], $config['screens'][MenuKey::SalesInvoices->value]);
        $this->assertSame(array_column(Menu::forUser(), 'label', 'key'), $config['groups']);
        $this->assertEqualsCanonicalizing(array_keys($config['screens']), array_values($config['paths']), 'every path leads to a screen the shell can name');

        $sales = User::factory()->create(['is_active' => true]);
        AccessGroup::query()->where('name', 'Sales')->firstOrFail()->users()->attach($sales);
        $this->actingAs($sales);

        $config = (new Workspace)->shellConfig();
        $this->assertArrayNotHasKey(MenuKey::JournalVouchers->value, $config['screens']);
        $this->assertArrayNotHasKey('settings', $config['groups']);
        $this->get('/admin')->assertOk()
            ->assertSee('id="ae-modmenu-sales"', false)
            ->assertDontSee('id="ae-modmenu-settings"', false)
            ->assertDontSee('data-key="'.MenuKey::JournalVouchers->value.'"', false);
    }

    public function test_a_module_counts_its_screens_and_names_its_filter(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();

        $html = (string) $this->get('/admin')->assertOk()->getContent();
        foreach (Menu::forUser() as $group) {
            $count = count($group['tiles']);
            $this->assertSame(1, preg_match('/<section[^>]*id="ae-modmenu-'.preg_quote($group['key'], '/').'".*?<\/section>/s', $html, $section), $group['label']);
            $this->assertStringContainsString($count === 1 ? __('1 screen') : __(':count screens', ['count' => $count]), $section[0]);
            $this->assertStringContainsString('placeholder="'.e(__('Search in :module', ['module' => $group['label']])).'"', $section[0]);
            $this->assertSame($count, substr_count($section[0], 'data-name="'), $group['label']);
        }
    }

    public function test_every_form_tab_has_an_icon_for_the_side_column(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();

        $missing = [];
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            if (! is_subclass_of($resource, ErpResource::class)) {
                continue;
            }
            $pages = $resource::getPages();
            $host = isset($pages['create']) ? new ($pages['create']->getPage()) : new ($pages['index']->getPage());
            foreach ($this->tabs($resource::form(Schema::make($host))->getComponents()) as $tab) {
                if ($tab->getIcon() === null) {
                    $missing[] = class_basename($resource).': '.$tab->getLabel();
                }
            }
        }

        $this->assertSame([], $missing, "Form tabs without an icon; add them to App\\Filament\\Support\\SideTabIcons:\n".implode("\n", $missing));
    }

    /** @return array{list<string>, list<string>} the names in the left menu: its list, then its foot */
    private function menuRows(string $html): array
    {
        $this->assertSame(1, preg_match('/<nav[^>]*class="ae-side".*?<\/nav>/s', $html, $nav), 'the menu is a nav');
        $parts = explode('class="ae-side-foot"', $nav[0]);
        $this->assertCount(2, $parts, 'the menu has one foot');

        return array_map(function (string $part): array {
            preg_match_all('/<span class="ae-side-name">([^<]+)<\/span>/', $part, $names);

            return array_map(fn (string $name): string => html_entity_decode(trim($name)), $names[1]);
        }, $parts);
    }

    /**
     * @param  array<int, mixed>  $components
     * @return list<Tab>
     */
    private function tabs(array $components): array
    {
        $tabs = [];
        foreach ($components as $component) {
            if ($component instanceof Tab) {
                $tabs[] = $component;
            }
            $children = rescue(fn () => method_exists($component, 'getDefaultChildComponents') ? $component->getDefaultChildComponents() : [], [], false);
            array_push($tabs, ...$this->tabs($children));
        }

        return $tabs;
    }
}
