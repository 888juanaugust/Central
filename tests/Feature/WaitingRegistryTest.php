<?php

namespace Tests\Feature;

use App\Domain\Access\MenuKey;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Shell\Menu;
use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Filament\Shell\Waiting\WaitingSection;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use Tests\Support\WaitingFixtures;
use Tests\TestCase;

/** What waits for a user, as the home reads it: sections from a registry, cut to what the user may open. */
class WaitingRegistryTest extends TestCase
{
    use WaitingFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->enableAllModules();
        $this->admin = $this->actingAsAdmin();
    }

    private function salesUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        AccessGroup::query()->where('name', 'Sales')->firstOrFail()->users()->attach($user);

        return $user;
    }

    public function test_a_section_with_nothing_is_not_listed_and_the_total_is_the_sum(): void
    {
        $registry = new WaitingRegistry;
        $registry->register($this->section('a', [$this->row(MenuKey::SalesOrders), $this->row(MenuKey::SalesOrders), $this->row(MenuKey::PurchaseOrders)]));
        $registry->register($this->section('b', []));
        $registry->watch($this->section('w', [$this->row(MenuKey::SalesInvoices)]));

        $this->assertSame(['a'], array_column($registry->sectionsFor($this->admin), 'key'));
        $this->assertSame(3, $registry->total($this->admin));
        $this->assertSame(['w'], array_column($registry->watchesFor($this->admin), 'key'));
        $this->assertSame([MenuKey::SalesOrders->value => 2, MenuKey::PurchaseOrders->value => 1, MenuKey::SalesInvoices->value => 1], $registry->countsByScreen($this->admin));
        $this->assertSame(['Sales Orders', 'Purchase Orders'], array_column($registry->sectionsFor($this->admin)[0]['screens'], 'label'));
    }

    public function test_a_section_carries_its_label_its_count_and_a_link_to_each_screen(): void
    {
        $registry = new WaitingRegistry;
        $registry->register($this->section('a', [$this->row(MenuKey::SalesOrders), $this->row(MenuKey::SalesOrders)]));
        $tile = Menu::index()[MenuKey::SalesOrders->value];

        [$section] = $registry->sectionsFor($this->admin);

        $this->assertSame('Section a', $section['label']);
        $this->assertSame(2, $section['count']);
        $this->assertSame([['key' => MenuKey::SalesOrders->value, 'label' => $tile['label'], 'url' => $tile['url'], 'count' => 2]], $section['screens']);
    }

    public function test_rows_of_a_screen_the_user_may_not_open_are_dropped(): void
    {
        $registry = new WaitingRegistry;
        $registry->register($this->section('a', [$this->row(MenuKey::JournalVouchers)]));
        $this->actingAs($sales = $this->salesUser());

        $this->assertSame([], $registry->sectionsFor($sales));
        $this->assertSame(0, $registry->total($sales));
        $this->assertSame([], $registry->countsByScreen($sales));
    }

    public function test_dropped_rows_do_not_take_the_place_of_rows_the_user_may_open(): void
    {
        $registry = new WaitingRegistry;
        $registry->register($this->section('a', [
            ...array_fill(0, 3, $this->row(MenuKey::JournalVouchers)),
            $this->row(MenuKey::SalesOrders, 'SO-1'),
            $this->row(MenuKey::SalesOrders, 'SO-2'),
            $this->row(MenuKey::SalesOrders, 'SO-3'),
        ]));
        $this->actingAs($sales = $this->salesUser());

        [$section] = $registry->sectionsFor($sales, 2);

        $this->assertSame(['SO-1', 'SO-2'], array_column($section['rows'], 'number'));
        $this->assertSame(3, $section['count']);
        $this->assertSame([MenuKey::SalesOrders->value], array_column($section['screens'], 'key'));
    }

    public function test_the_answer_is_for_the_user_asked_about_whoever_is_signed_in(): void
    {
        $registry = new WaitingRegistry;
        $registry->register($this->section('a', [$this->row(MenuKey::JournalVouchers)]));
        $sales = $this->salesUser();

        $this->assertSame([], $registry->sectionsFor($sales));
        $this->assertSame(0, $registry->total($sales));
        $this->assertTrue($this->admin->is(auth()->user()), 'whoever was signed in still is');

        $this->actingAs($sales);

        $this->assertSame(1, $registry->total($this->admin));
        $this->assertTrue($sales->is(auth()->user()));

        auth()->forgetUser();

        $this->assertSame(1, $registry->total($this->admin));
        $this->assertNull(auth()->user(), 'nobody is signed in afterwards either');
    }

    public function test_rows_of_a_module_that_is_off_are_dropped(): void
    {
        $registry = new WaitingRegistry;
        $registry->register($this->section('a', [$this->row(MenuKey::CheckIns)]));
        $this->assertSame(1, $registry->total($this->admin));

        app(Preferensi::class)->set(PreferensiKey::SalesExtras, false);

        $this->assertSame(0, $registry->total($this->admin));
        $this->assertSame([], $registry->sectionsFor($this->admin));
    }

    public function test_at_most_the_limit_of_rows_is_returned_and_the_count_is_whole(): void
    {
        $registry = new WaitingRegistry;
        $registry->register($this->section('a', array_map(fn (int $i) => $this->row(MenuKey::SalesOrders, 'SO-'.$i), range(1, 7))));

        [$section] = $registry->sectionsFor($this->admin);

        $this->assertSame(['SO-1', 'SO-2', 'SO-3', 'SO-4', 'SO-5'], array_column($section['rows'], 'number'));
        $this->assertSame(7, $section['count']);
        $this->assertSame(7, $registry->total($this->admin));
    }

    public function test_a_watch_whose_rows_are_not_counted_is_still_listed_with_its_link(): void
    {
        $registry = new WaitingRegistry;
        $registry->watch($this->uncounted([$this->row(MenuKey::SalesInvoices)]));

        [$watch] = $registry->watchesFor($this->admin);

        $this->assertSame(0, $watch['count']);
        $this->assertCount(1, $watch['rows']);
        $this->assertSame([MenuKey::SalesInvoices->value], array_column($watch['screens'], 'key'));
        $this->assertSame(0, $watch['screens'][0]['count']);
        $this->assertSame(0, $registry->total($this->admin));
        $this->assertSame([], $registry->countsByScreen($this->admin));
    }

    public function test_one_reading_gives_sections_watches_total_and_counts_and_asks_each_section_once(): void
    {
        $registry = new WaitingRegistry;
        $registry->register($a = $this->countingSection('a', [$this->row(MenuKey::SalesOrders), $this->row(MenuKey::SalesOrders), $this->row(MenuKey::CheckIns)]));
        $registry->register($b = $this->countingSection('b', []));
        $registry->watch($w = $this->countingSection('w', [$this->row(MenuKey::SalesInvoices), $this->row(MenuKey::SalesOrders)]));
        $registry->watch($this->uncounted([$this->row(MenuKey::PurchaseOrders)]));

        $waiting = $registry->read($this->admin);

        $this->assertSame([1, 1, 1], [$a->asked, $b->asked, $w->asked]);
        $this->assertEquals($registry->sectionsFor($this->admin), $waiting['sections']);
        $this->assertEquals($registry->watchesFor($this->admin), $waiting['watches']);
        $this->assertSame(3, $waiting['total']);
        $this->assertSame($registry->total($this->admin), $waiting['total']);
        $this->assertSame([MenuKey::SalesOrders->value => 3, MenuKey::CheckIns->value => 1, MenuKey::SalesInvoices->value => 1], $waiting['counts']);
        $this->assertSame($registry->countsByScreen($this->admin), $waiting['counts']);
    }

    public function test_a_watch_that_counts_without_listing_a_row_still_counts_on_its_screen(): void
    {
        $registry = new WaitingRegistry;
        $registry->watch(new class implements WaitingSection
        {
            public function key(): string
            {
                return 'silent';
            }

            public function label(): string
            {
                return 'Silent';
            }

            public function rows(User $user, int $limit): array
            {
                return [];
            }

            public function counts(User $user): array
            {
                return [MenuKey::SalesInvoices->value => 4];
            }
        });

        $waiting = $registry->read($this->admin);

        $this->assertSame([], $waiting['watches']);
        $this->assertSame([MenuKey::SalesInvoices->value => 4], $waiting['counts']);
    }

    public function test_the_container_holds_one_registry_and_it_lists_the_approvals(): void
    {
        $this->assertSame(app(WaitingRegistry::class), app(WaitingRegistry::class));
        $this->assertSame([], app(WaitingRegistry::class)->sectionsFor($this->admin), 'nothing waits yet');
        $this->assertSame([], (new WaitingRegistry)->sectionsFor($this->admin));
    }

    /** @param  list<WaitingRow>  $rows */
    private function uncounted(array $rows): WaitingSection
    {
        return new class($rows) implements WaitingSection
        {
            /** @param  list<WaitingRow>  $rows */
            public function __construct(private readonly array $rows) {}

            public function key(): string
            {
                return 'overdue';
            }

            public function label(): string
            {
                return 'Overdue';
            }

            public function rows(User $user, int $limit): array
            {
                return array_slice($this->rows, 0, $limit);
            }

            public function counts(User $user): array
            {
                return [];
            }
        };
    }
}
