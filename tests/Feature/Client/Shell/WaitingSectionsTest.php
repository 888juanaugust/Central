<?php

namespace Tests\Feature\Client\Shell;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Authorization\Authorizations;
use App\Client\Domain\Claims\SettlementClaims;
use App\Client\Filament\Pages\Authorizations as AuthorizationsPage;
use App\Client\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Client\Filament\Resources\ReturnClaims\ReturnClaimResource;
use App\Client\Filament\Resources\SettlementClaims\SettlementClaimResource;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\ScreenKey;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Shell\Menu;
use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Modules\BaseModule;
use App\Modules\ModuleRegistry;
use Carbon\Carbon;
use Tests\Feature\Client\Support\HomeFixtures;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** Central's tabs of the home's waiting column: authorization requests for the Owner, filed claims for whoever may verify them. */
class WaitingSectionsTest extends TestCase
{
    use HomeFixtures;
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 50);
    }

    public function test_a_claim_waits_for_whoever_may_verify_it_and_never_for_its_filer(): void
    {
        $claim = $this->settlementClaimFiledBy($this->sales);

        $this->assertSame(['claims'], $this->sectionKeys($this->finance));
        $this->assertSame($claim->auditReference(), $this->rows($this->finance, 'claims')[0]->number);
        $this->assertSame(CentralScreen::SettlementClaims->value, $this->rows($this->finance, 'claims')[0]->screen);
        $this->assertNotContains('claims', $this->sectionKeys($this->sales), 'the filer, who also has no right to verify');

        $own = $this->settlementClaimFiledBy($this->owner);
        $numbers = array_map(fn (WaitingRow $row) => $row->number, $this->rows($this->owner, 'claims'));
        $this->assertContains($claim->auditReference(), $numbers);
        $this->assertNotContains($own->auditReference(), $numbers, 'two keys, the Owner included');
    }

    public function test_the_three_kinds_of_claim_stand_newest_first_each_with_its_party_amount_and_page(): void
    {
        $filed = [];
        foreach (['09:01', '09:02'] as $minute => $time) {
            Carbon::setTestNow("2026-10-17 {$time}:00");
            $filed[] = [$this->settlementClaimFiledBy($this->sales, 40_000 + $minute), SettlementClaimResource::class, CentralScreen::SettlementClaims, $this->customer->name, 40_000 + $minute];
            Carbon::setTestNow("2026-10-17 {$time}:10");
            $filed[] = [$this->expenseClaimFiledBy($this->sales, $minute === 0 ? null : $this->customer, 75_000), ExpenseClaimResource::class, CentralScreen::ExpenseClaims, $minute === 0 ? $this->sales->name : $this->customer->name, 75_000];
            Carbon::setTestNow("2026-10-17 {$time}:20");
            $filed[] = [$this->returnClaimFiledBy($this->sales), ReturnClaimResource::class, CentralScreen::ReturnClaims, $this->customer->name, null];
        }
        $this->actingAs($this->owner);

        $section = array_column(app(WaitingRegistry::class)->sectionsFor($this->owner, 10), null, 'key')['claims'];

        $this->assertSame(__('Claims to verify'), $section['label']);
        $this->assertSame(6, $section['count']);
        $this->assertCount(6, $section['rows']);
        foreach (array_reverse($filed) as $i => [$claim, $resource, $screen, $party, $amount]) {
            $row = $section['rows'][$i];
            $this->assertSame($claim->fresh()->auditReference(), $row->number);
            $this->assertSame($screen->value, $row->screen);
            $this->assertSame($party, $row->party);
            $this->assertSame($amount, $row->amount);
            $this->assertSame(Menu::path($resource::getUrl('view', ['record' => $claim])), $row->url);
            $this->assertTrue($claim->created_at->equalTo($row->at));
        }
    }

    public function test_a_return_claim_carries_no_amount(): void
    {
        $claim = $this->returnClaimFiledBy($this->sales);

        $rows = $this->rows($this->inventory, 'claims');

        $this->assertCount(1, $rows);
        $this->assertSame($claim->auditReference(), $rows[0]->number);
        $this->assertNull($rows[0]->amount);
    }

    public function test_a_decided_claim_and_one_of_another_branch_do_not_wait(): void
    {
        $claim = $this->settlementClaimFiledBy($this->sales);
        $elsewhere = $this->member(CentralGroups::FINANCE, [$this->surabaya]);
        $this->assertNotContains('claims', $this->sectionKeys($elsewhere));

        $this->actingAs($this->finance);
        app(SettlementClaims::class)->reject($claim, $this->finance, 'no such transfer');

        $this->assertNotContains('claims', $this->sectionKeys($this->finance));
    }

    public function test_an_authorization_request_waits_for_the_owner_and_never_for_whoever_asked(): void
    {
        $request = app(Authorizations::class)->askChange($this->customer, ['name' => ['from' => $this->customer->name, 'to' => 'Toko Baru']], $this->finance, 'renamed');

        $this->assertContains('authorizations', $this->sectionKeys($this->owner));
        $this->assertNotContains('authorizations', $this->sectionKeys($this->finance), 'it can open the screen to see what it asked, and gets no empty tab');

        $row = $this->rows($this->owner, 'authorizations')[0];
        $this->assertSame($this->finance->name, $row->party);
        $this->assertSame($request->subject_label, $row->number);
        $this->assertNull($row->amount);
        $this->assertTrue($request->created_at->equalTo($row->at));
        $this->assertSame(Menu::path(AuthorizationsPage::getUrl()), $row->url);
        $this->assertSame(CentralScreen::Authorizations->value, $row->screen);

        Carbon::setTestNow('2026-10-17 10:00:00');
        $byOwner = app(Authorizations::class)->askChange($this->item, ['name' => ['from' => $this->item->name, 'to' => 'Bearing 6204']], $this->owner);
        $this->assertNotContains($byOwner->subject_label, array_map(fn (WaitingRow $row) => $row->number, $this->rows($this->owner, 'authorizations')));

        $later = app(Authorizations::class)->askChange($this->item, ['name' => ['from' => $this->item->name, 'to' => 'Bearing 6205']], $this->marketing);
        $this->assertSame([$later->subject_label, $request->subject_label], array_map(fn (WaitingRow $row) => $row->number, $this->rows($this->owner, 'authorizations')), 'newest first');

        app(Authorizations::class)->reject($request, $this->owner);
        app(Authorizations::class)->reject($later, $this->owner);
        $this->assertNotContains('authorizations', $this->sectionKeys($this->owner));
    }

    public function test_the_rows_of_a_screen_that_is_switched_off_do_not_wait(): void
    {
        $this->settlementClaimFiledBy($this->sales);
        app(Authorizations::class)->askChange($this->customer, ['name' => ['from' => $this->customer->name, 'to' => 'Toko Baru']], $this->finance);
        $this->assertSame(['authorizations', 'claims'], $this->sectionKeys($this->owner));

        // Central's claims and authorizations are always on, so a stand-in module takes their screens over, with its feature off.
        app(Preferensi::class)->set(PreferensiKey::FixedAssets, false);
        $this->freshRequest();
        $modules = [...app(ModuleRegistry::class)->all(), SwitchedOffScreens::class];
        $this->app->instance(ModuleRegistry::class, new ModuleRegistry($modules, app(Preferensi::class)));

        $this->assertSame([], $this->sectionKeys($this->owner));
        $this->assertSame(0, app(WaitingRegistry::class)->total($this->owner));
    }
}

final class SwitchedOffScreens extends BaseModule
{
    public static function key(): string
    {
        return 'test-switched-off';
    }

    public static function feature(): ?PreferensiKey
    {
        return PreferensiKey::FixedAssets;
    }

    /** @return list<ScreenKey> */
    public static function menuKeys(): array
    {
        return [CentralScreen::Authorizations, CentralScreen::SettlementClaims];
    }
}
