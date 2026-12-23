<?php

namespace Tests\Feature;

use App\Client\Access\CentralGroups;
use App\Domain\Access\MenuKey;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Shell\Menu;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider;
use Filament\Livewire\GlobalSearch;
use Livewire\Livewire;
use Tests\TestCase;

/** The search box in the panel's top bar: any keyword, as any role, answers without an error. */
class GlobalSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seedDemo();
        $this->enableAllModules();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_every_searchable_screen_answers_a_keyword_for_the_administrator(): void
    {
        $this->actingAsAdmin();

        foreach (['a', 'Acme', '2026', 'INV-'] as $keyword) {
            $results = Filament::getGlobalSearchProvider()->getResults($keyword);
            $this->assertNotNull($results, $keyword);
        }
        $this->assertNotEmpty(Filament::getGlobalSearchProvider()->getResults('Acme')->getCategories(), 'the demo customer is found');
    }

    public function test_every_central_role_can_search(): void
    {
        foreach ([CentralGroups::FINANCE, CentralGroups::MARKETING, CentralGroups::SALES, CentralGroups::PURCHASING, CentralGroups::WAREHOUSE] as $role) {
            $user = User::factory()->create(['is_active' => true]);
            CentralGroups::claim($role)->users()->attach($user);
            $this->actingAs($user);
            $this->freshRequest();

            $this->assertNotNull(Filament::getGlobalSearchProvider()->getResults('a'), $role);
        }
    }

    public function test_the_search_box_renders_its_results(): void
    {
        $this->actingAsAdmin();

        Livewire::test(GlobalSearch::class)
            ->set('search', 'a')
            ->assertOk()
            ->assertSee('Acme Trading');
    }

    public function test_a_screen_the_user_may_open_is_found_by_name_before_any_record(): void
    {
        $this->actingAsAdmin();
        $categories = Filament::getGlobalSearchProvider()->getResults('sales inv')->getCategories();

        $this->assertSame(__('Screens'), $categories->keys()->first());
        $this->assertContains('Sales Invoices', collect($categories->first())->map(fn ($result) => (string) $result->title)->all());

        $result = collect($categories->first())->first(fn ($result): bool => (string) $result->title === 'Sales Invoices');
        $screen = Menu::index()[MenuKey::SalesInvoices->value];
        $this->assertSame($screen['url'], $result->url);
        $this->assertSame([__('Module') => $screen['groupLabel']], $result->details);
    }

    public function test_the_records_still_follow_the_screens(): void
    {
        $this->actingAsAdmin();
        $categories = Filament::getGlobalSearchProvider()->getResults('sales')->getCategories();
        $records = app(DefaultGlobalSearchProvider::class)->getResults('sales')->getCategories();

        $this->assertNotEmpty($records->all(), 'there are records to follow the screens');
        $this->assertSame([__('Screens'), ...$records->keys()->all()], $categories->keys()->all());
        $this->assertEquals($records->all(), $categories->except(__('Screens'))->all());
    }

    public function test_at_most_eight_screens_are_listed_those_starting_with_the_query_first(): void
    {
        $this->actingAsAdmin();
        $labels = collect(Menu::index())->pluck('label');
        $starting = $labels->filter(fn (string $label): bool => str_starts_with(mb_strtolower($label), 's'));
        $others = $labels->filter(fn (string $label): bool => mb_stripos($label, 's') > 0);
        $expected = $starting->concat($others)->take(8)->values()->all();

        $found = Filament::getGlobalSearchProvider()->getResults('  S ')->getCategories()->get(__('Screens'));

        $this->assertCount(8, $found);
        $this->assertSame($expected, collect($found)->map(fn ($result) => (string) $result->title)->all());
    }

    public function test_a_screen_is_found_by_the_middle_of_its_name(): void
    {
        $this->actingAsAdmin();

        $titles = $this->screensFor('invoic');

        $this->assertContains('Sales Invoices', $titles);
        $this->assertContains('Purchase Invoices', $titles);
    }

    public function test_a_name_starting_with_the_query_stands_before_one_that_only_holds_it(): void
    {
        $this->actingAsAdmin();
        $menu = collect(Menu::index())->pluck('label')->filter(fn (string $label): bool => mb_stripos($label, 'pay') !== false)->values()->all();

        $titles = $this->screensFor('pay');

        $this->assertLessThan(8, count($titles));
        $this->assertNotSame($menu, $titles, 'the menu lists them in another order');
        $this->assertSame(['Payment Terms', 'Payroll Entries', 'Payments', 'Payment Orders', 'Sales Down Payments', 'Purchase Down Payments', 'Purchase Payments'], $titles);
    }

    /** @return list<string> the names of the screens the search lists for the query */
    private function screensFor(string $query): array
    {
        return collect(Filament::getGlobalSearchProvider()->getResults($query)->getCategories()->get(__('Screens'), []))
            ->map(fn ($result) => (string) $result->title)->values()->all();
    }

    public function test_a_blank_query_names_no_screen(): void
    {
        $this->actingAsAdmin();

        foreach (['', '   '] as $query) {
            $this->assertFalse(Filament::getGlobalSearchProvider()->getResults($query)->getCategories()->has(__('Screens')));
        }
    }

    public function test_a_screen_the_user_may_not_open_is_not_found(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        CentralGroups::claim(CentralGroups::SALES)->users()->attach($user);
        $this->actingAs($user);
        $this->freshRequest();
        $titles = fn (string $query): array => collect(Filament::getGlobalSearchProvider()->getResults($query)->getCategories()->get(__('Screens'), []))
            ->map(fn ($result) => (string) $result->title)->all();

        $this->assertContains('Sales Orders', $titles('Sales Ord'), 'a screen of their own is found');
        $this->assertNotContains('Journal Vouchers', $titles('Journal'));
    }

    public function test_a_screen_of_a_module_that_is_off_is_not_found(): void
    {
        $this->actingAsAdmin();
        $label = MenuKey::FixedAssets->label();
        $titles = fn (): array => collect(Filament::getGlobalSearchProvider()->getResults($label)->getCategories()->get(__('Screens'), []))
            ->map(fn ($result) => (string) $result->title)->all();
        $this->assertContains($label, $titles());

        app(Preferensi::class)->set(PreferensiKey::FixedAssets, false);
        $this->freshRequest();

        $this->assertNotContains($label, $titles());
    }

    public function test_the_query_is_taken_literally(): void
    {
        $this->actingAsAdmin();
        foreach (['%', '_', '.*', '\\'] as $query) {
            $this->assertFalse(Filament::getGlobalSearchProvider()->getResults($query)->getCategories()->has(__('Screens')), $query);
        }
    }

    public function test_a_screen_is_found_by_its_indonesian_name(): void
    {
        $this->actingAsAdmin();
        app()->setLocale('id');
        $label = MenuKey::SalesInvoices->label();
        $this->assertStringContainsStringIgnoringCase('faktur', $label);

        $found = Filament::getGlobalSearchProvider()->getResults('faktur')->getCategories()->get(__('Screens'));

        $this->assertContains($label, collect($found)->map(fn ($result) => (string) $result->title)->all());
    }
}
