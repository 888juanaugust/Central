<?php

namespace Tests\Feature;

use App\Domain\Access\MenuKey;
use App\Filament\Shell\Hue;
use App\Filament\Shell\Shortcuts;
use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Livewire\HomeSearch;
use App\Livewire\WaitingColumn;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\WaitingFixtures;
use Tests\TestCase;

/** The home, the page a person lands on: a greeting, one search, shortcuts, the company figures and what waits for them. */
class HomeTest extends TestCase
{
    use WaitingFixtures;

    public function test_the_home_greets_searches_and_shows_the_figures_to_whoever_may_see_them(): void
    {
        $this->seed();
        $admin = $this->actingAsAdmin();
        $admin->forceFill(['name' => 'Ayu Lestari'])->save();

        $this->get('/admin/dashboard')->assertOk()
            ->assertSee(__('Welcome, :name', ['name' => 'Ayu']))
            ->assertSee(__('Search a screen, customer, invoice or item'))
            ->assertSee('Sales this month')
            ->assertSee('ae-shortcuts', false)
            ->assertDontSee('fi-account-widget', false);
    }

    public function test_the_greeting_takes_the_first_word_of_the_name_and_none_when_it_is_blank(): void
    {
        $this->seed();
        $admin = $this->actingAsAdmin();

        foreach (['Budi' => 'Welcome, Budi', '  Siti   Nur Aini ' => 'Welcome, Siti', '  ' => 'Welcome'] as $name => $greeting) {
            $admin->forceFill(['name' => $name])->save();
            $this->get('/admin/dashboard')->assertOk()->assertSee('<h1 class="ae-home-title">'.$greeting.'</h1>', false);
        }
    }

    public function test_the_shortcuts_are_the_tiles_of_the_module_views(): void
    {
        $this->seed();
        $admin = $this->actingAsAdmin();
        $shortcuts = Shortcuts::forUser($admin);
        $this->assertNotEmpty($shortcuts);

        $home = $this->get('/admin/dashboard')->assertOk();
        $workspace = $this->get('/admin')->assertOk();
        foreach ($shortcuts as $tile) {
            foreach ([$home, $workspace] as $page) {
                $page->assertSee('class="ae-tile ae-hue-'.$tile['hue'].'" data-key="'.$tile['key'].'"', false);
            }
        }
    }

    public function test_the_search_field_finds_screens_and_records(): void
    {
        $this->seed();
        $this->seedDemo();
        $this->enableAllModules();
        $this->actingAsAdmin();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(HomeSearch::class)->set('query', 'Acme')->assertSee('Acme Trading');
        Livewire::test(HomeSearch::class)->set('query', 'sales inv')->assertSee(__('Screens'))->assertSee('Sales Invoices');
        Livewire::test(HomeSearch::class)->set('query', '   ')->assertDontSee(__('Screens'));
    }

    public function test_the_search_field_says_when_nothing_matches_and_nothing_when_blank(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(HomeSearch::class)->assertDontSee('ae-home-results', false)
            ->set('query', 'zzqx <b>')
            ->assertSee(__('Nothing matches “:query”', ['query' => 'zzqx <b>']))
            ->set('query', '')->assertDontSee('ae-home-results', false);
    }

    public function test_an_empty_column_says_so(): void
    {
        $this->seed();
        $this->actingAsAdmin();

        Livewire::withoutLazyLoading()->test(WaitingColumn::class)->assertSee(__('Nothing waits for you'))->assertDispatched('ae-counts');
    }

    public function test_the_column_holds_its_place_until_it_loads(): void
    {
        $this->seed();
        $this->actingAsAdmin();

        Livewire::test(WaitingColumn::class)->assertSee('ae-wait-skeleton', false)->assertSee(__('Waiting for you'))->assertDontSee(__('Nothing waits for you'));
    }

    // Review Focus 5
    public function test_a_row_with_no_party_and_no_amount_and_a_very_long_name_renders(): void
    {
        $this->seed();
        $this->actingAsAdmin();
        $long = trim(str_repeat('Toko Sumber Rejeki ', 4));
        app(WaitingRegistry::class)->register($this->section('odd', [
            new WaitingRow('', 'JV-2610-0001', null, null, '/admin/general-ledger/journal-voucher', MenuKey::JournalVouchers->value),
            new WaitingRow($long, 'SO-2610-0002', 1_250_000, now()->subDay(), '/admin/customer/sales-order', MenuKey::SalesOrders->value),
        ]));

        Livewire::withoutLazyLoading()->test(WaitingColumn::class)
            ->assertOk()->assertSee('JV-2610-0001')->assertSee('SO-2610-0002')->assertSee('Rp 1.250.000')
            ->assertDontSee('Rp 0')
            ->assertSee('title="'.$long.'"', false)
            ->assertSee(now()->subDay()->diffForHumans())
            ->assertSee(__('Open :screen', ['screen' => 'Journal Vouchers']));
    }

    public function test_a_row_is_marked_by_its_partys_initials_and_always_in_the_same_hue(): void
    {
        $row = fn (string $party, string $number = 'JV-1'): WaitingRow => new WaitingRow($party, $number, null, null, '/admin', MenuKey::SalesOrders->value);

        $this->assertSame('BM', $row('bengkel maju Jaya')->initials());
        $this->assertSame('B', $row('Bengkel')->initials());
        $this->assertSame('ÉT', $row(' école  Toko ')->initials());
        $this->assertSame('JV', $row('')->initials());
        $this->assertSame(Hue::NAMES[crc32('Bengkel') % 10], $row('Bengkel')->hue());
        $this->assertContains($row('')->hue(), Hue::NAMES);
    }

    public function test_one_render_asks_each_section_once(): void
    {
        $this->seed();
        $this->actingAsAdmin();
        $section = $this->countingSection('a', [$this->row(MenuKey::SalesOrders)]);
        $watch = $this->countingSection('w', [$this->row(MenuKey::SalesInvoices)]);
        app(WaitingRegistry::class)->register($section);
        app(WaitingRegistry::class)->watch($watch);

        Livewire::withoutLazyLoading()->test(WaitingColumn::class)
            ->assertSee('Section a')->assertSee('Section w')
            ->assertDispatched('ae-counts', counts: [MenuKey::SalesOrders->value => 1, MenuKey::SalesInvoices->value => 1]);

        $this->assertSame([1, 1], [$section->asked, $watch->asked]);
    }

    public function test_the_selected_tab_stays_selected_and_a_tab_that_is_gone_gives_way_to_the_first(): void
    {
        $this->seed();
        $this->actingAsAdmin();
        $first = $this->countingSection('a', []);
        app(WaitingRegistry::class)->register($first);
        app(WaitingRegistry::class)->register($last = $this->countingSection('b', [$this->row(MenuKey::PurchaseOrders, 'PO-1')]));

        // Section b is the first that holds something; when a fills up before it, b is still the one in view.
        $column = Livewire::withoutLazyLoading()->test(WaitingColumn::class)->assertSee('PO-1');
        $first->rows = [$this->row(MenuKey::SalesOrders, 'SO-1')];
        $column->call('$refresh')->assertSee('Section a')->assertSee('PO-1')->assertDontSee('SO-1');

        $last->rows = [];
        $column->call('$refresh')->assertSee('SO-1')->assertDontSee('Section b');
        $column->call('select', 'no-such-section')->assertSee('SO-1');
    }
}
