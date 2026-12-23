<?php

namespace Tests\Feature\Client\Shell;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Authorization\Authorizations;
use App\Client\Domain\Claims\SettlementClaims;
use App\Client\Domain\Warehouse\DeliveryMaker;
use App\Client\Filament\Pages\Authorizations as AuthorizationsPage;
use App\Client\Filament\Pages\Fulfilment;
use App\Client\Filament\Pages\OrderApprovals;
use App\Client\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Client\Filament\Resources\ReturnClaims\ReturnClaimResource;
use App\Client\Filament\Resources\SettlementClaims\SettlementClaimResource;
use App\Client\Models\ExpenseClaim;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Domain\Access\ScreenKey;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Resources\Sales\SalesOrders\SalesOrderResource;
use App\Filament\Shell\Menu;
use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Livewire\ApprovalsWaiting;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesInvoice;
use App\Models\Settings\UserRightOverride;
use App\Models\User;
use App\Modules\BaseModule;
use App\Modules\ModuleRegistry;
use Carbon\Carbon;
use Livewire\Livewire;
use Tests\Feature\Client\Support\HomeFixtures;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** Central's tabs of the home's waiting column: authorization requests for the Owner, filed claims for whoever may verify them, and the warehouse's orders ready to pick. */
class WaitingSectionsTest extends TestCase
{
    use HomeFixtures;
    use OrderFlow;

    private User $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 50);
        $this->stock($this->gudangSurabaya, 20);
        $this->gudang = $this->warehouseUser();
    }

    public function test_a_warehouse_user_sees_the_orders_of_their_own_warehouse_ready_to_pick(): void
    {
        $jakarta = $this->order(5, $this->gudangJakarta);
        $surabaya = $this->order(5, $this->gudangSurabaya);
        app(ApprovalEngine::class)->approve($jakarta, $this->marketing);
        app(ApprovalEngine::class)->approve($surabaya, $this->marketing);

        $numbers = array_map(fn (WaitingRow $row) => $row->number, $this->rows($this->gudang, 'ready-to-pick'));
        $this->assertSame([$jakarta->number], $numbers);
        $this->assertNull($this->rows($this->gudang, 'ready-to-pick')[0]->amount);
        $this->assertNotContains('ready-to-pick', $this->sectionKeys($this->owner), 'no warehouse limit, no section');
    }

    public function test_orders_ready_to_pick_stand_oldest_approval_first_until_they_are_delivered(): void
    {
        $enteredFirst = $this->order(2, $this->gudangJakarta);
        $enteredLast = $this->order(3, $this->gudangJakarta);
        app(ApprovalEngine::class)->approve($enteredLast, $this->marketing);
        Carbon::setTestNow('2026-10-17 10:00:00');
        app(ApprovalEngine::class)->approve($enteredFirst, $this->marketing);
        $this->actingAs($this->gudang);

        $section = array_column(app(WaitingRegistry::class)->sectionsFor($this->gudang), null, 'key')['ready-to-pick'];

        $this->assertSame(__('Ready to pick'), $section['label']);
        $this->assertSame(2, $section['count']);
        $this->assertSame([$enteredLast->number, $enteredFirst->number], array_map(fn (WaitingRow $row) => $row->number, $section['rows']));
        $row = $section['rows'][0];
        $this->assertSame($this->customer->name, $row->party);
        $this->assertTrue($enteredLast->fresh()->approved_at->equalTo($row->at));
        $this->assertSame(Menu::path(Fulfilment::getUrl()), $row->url);
        $this->assertSame(CentralScreen::Fulfilment->value, $row->screen);

        app(DeliveryMaker::class)->make($enteredLast, $this->gudangJakarta, [], $this->gudang);

        $this->assertSame([$enteredFirst->number], array_map(fn (WaitingRow $row) => $row->number, $this->rows($this->gudang, 'ready-to-pick')));
    }

    public function test_a_warehouse_user_without_the_fulfilment_screen_has_nothing_ready_to_pick(): void
    {
        app(ApprovalEngine::class)->approve($this->order(5, $this->gudangJakarta), $this->marketing);
        $this->revokeView($this->gudang, CentralScreen::Fulfilment);

        $this->assertNotContains('ready-to-pick', $this->sectionKeys($this->gudang));
        $this->assertSame(0, app(WaitingRegistry::class)->total($this->gudang));
    }

    public function test_an_order_waiting_for_approval_belongs_to_order_approvals_and_to_one_section_only(): void
    {
        $order = $this->order(5, $this->gudangJakarta);

        $row = collect($this->rows($this->owner, 'approvals'))->firstWhere('number', $order->number);
        $this->assertSame(CentralScreen::OrderApprovals->value, $row->screen);
        $this->assertSame(Menu::path(OrderApprovals::getUrl()), $row->url);
        $this->assertSame(1, collect(app(WaitingRegistry::class)->sectionsFor($this->owner, 50))->flatMap(fn (array $section) => $section['rows'])->where('number', $order->number)->count());
        $this->assertSame(app(WaitingRegistry::class)->total($this->owner), array_sum(array_column(app(WaitingRegistry::class)->sectionsFor($this->owner), 'count')));
    }

    public function test_a_waiting_order_shows_the_total_order_approvals_shows_its_approver(): void
    {
        $order = $this->order(5, $this->gudangJakarta);

        $row = collect($this->rows($this->marketing, 'approvals'))->firstWhere('number', $order->number);

        $this->assertSame(CentralScreen::OrderApprovals->value, $row->screen);
        $this->assertSame((int) $order->total, $row->amount);
        Livewire::test(OrderApprovals::class)->assertTableColumnStateSet('total', $order->total, $order);
    }

    public function test_whoever_may_not_open_order_approvals_keeps_the_orders_own_screen(): void
    {
        $order = $this->order(5, $this->gudangJakarta);
        $this->revokeView($this->marketing, CentralScreen::OrderApprovals);

        $row = collect($this->rows($this->marketing, 'approvals'))->firstWhere('number', $order->number);

        $this->assertSame(MenuKey::SalesOrders->value, $row->screen);
        $this->assertSame(Menu::path(SalesOrderResource::getUrl('edit', ['record' => $order])), $row->url);
    }

    public function test_a_claim_waits_for_whoever_may_verify_it_and_never_for_its_filer(): void
    {
        $claim = $this->settlementClaimFiledBy($this->sales);

        $this->assertSame(['claims'], $this->sectionKeys($this->finance));
        $this->assertSame($claim->invoice->number, $this->rows($this->finance, 'claims')[0]->number);
        $this->assertSame(CentralScreen::SettlementClaims->value, $this->rows($this->finance, 'claims')[0]->screen);
        $this->assertNotContains('claims', $this->sectionKeys($this->sales), 'the filer, who also has no right to verify');

        $own = $this->settlementClaimFiledBy($this->owner);
        $numbers = array_map(fn (WaitingRow $row) => $row->number, $this->rows($this->owner, 'claims'));
        $this->assertContains($claim->invoice->number, $numbers);
        $this->assertNotContains($own->invoice->number, $numbers, 'two keys, the Owner included');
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
            $this->assertSame($claim instanceof ExpenseClaim ? '#'.$claim->id : $claim->invoice->number, $row->number, 'the document alone: the party holds the name');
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
        $this->assertSame($claim->invoice->number, $rows[0]->number);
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

    public function test_an_order_waits_for_its_customers_marketing_seat_and_the_owner_only(): void
    {
        $other = $this->secondMarketing();
        $order = $this->order(5, $this->gudangJakarta);

        $this->assertWaitsFor($order->number, $this->marketing);
        $this->assertWaitsFor($order->number, $this->owner);
        $this->assertDoesNotWaitFor($order->number, $other);
        $this->assertSame(0, app(WaitingRegistry::class)->total($other));
    }

    public function test_an_order_of_a_customer_with_no_seat_waits_for_any_marketing_member(): void
    {
        $other = $this->secondMarketing();
        Customer::query()->whereKey($this->customer->id)->update(['marketing_user_id' => null]);
        $order = $this->order(5, $this->gudangJakarta);

        $this->assertWaitsFor($order->number, $this->marketing);
        $this->assertWaitsFor($order->number, $other);
    }

    public function test_an_order_below_cost_waits_for_the_owner_unless_the_owner_priced_it(): void
    {
        $this->actingAs($this->sales);
        $entered = $this->order(2, price: 90_000);
        $this->assertDoesNotWaitFor($entered->number, $this->marketing);
        $this->assertWaitsFor($entered->number, $this->owner);

        $entered->forceFill(['updated_by' => $this->owner->id])->save();
        $this->assertWaitsFor($entered->number, $this->marketing);

        $this->actingAs($this->sales);
        $byOwner = $this->order(2, price: 90_000, enteredBy: $this->owner);
        $this->assertWaitsFor($byOwner->number, $this->marketing);
    }

    public function test_an_invoice_reserved_for_the_owner_does_not_wait_for_a_marketing_member(): void
    {
        $other = $this->secondMarketing();

        $revised = $this->invoiceEnteredBy($this->marketing, 150_000);
        $before = $this->docs->beforeUpdate($revised->fresh());
        $revised->forceFill(['updated_by' => $this->marketing->id])->save();
        $revised->lines()->first()->update(['unit_price' => 160_000]);
        $revised->refreshTotal();
        $this->docs->updated($revised->fresh(), $before);
        $belowCost = $this->invoiceEnteredBy($this->finance, 80_000);

        foreach ([$revised, $belowCost] as $invoice) {
            $this->assertFalse(app(ApprovalEngine::class)->isApproved($invoice->fresh()));
            $this->assertWaitsFor($invoice->number, $this->owner);
            $this->assertDoesNotWaitFor($invoice->number, $other);
        }
    }

    private function invoiceEnteredBy(User $user, int $price): SalesInvoice
    {
        $this->actingAs($user);
        $invoice = SalesInvoice::query()->create(['number' => 'INV-'.uniqid(), 'trans_date' => today()->toDateString(), 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'taxable' => true, 'inclusive_tax' => false,
            'payment_term_id' => $this->customer->payment_term_id, 'created_by' => $user->id]);
        $invoice->lines()->create(['sort' => 0, 'item_id' => $this->item->id, 'quantity' => 1, 'unit_id' => $this->item->unit1_id, 'base_quantity' => 1, 'unit_price' => $price, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->gudangJakarta->id]);
        $invoice->refreshTotal();
        $this->docs->created($invoice);

        return $invoice->fresh();
    }

    /** On the home and on the bell alike. */
    private function assertWaitsFor(string $number, User $user): void
    {
        $this->assertContains($number, array_map(fn (WaitingRow $row) => $row->number, $this->rows($user, 'approvals')), 'the home');
        $this->assertContains($number, array_column(ApprovalsWaiting::itemsFor($user), 'number'), 'the bell');
    }

    private function assertDoesNotWaitFor(string $number, User $user): void
    {
        $this->assertNotContains($number, array_map(fn (WaitingRow $row) => $row->number, $this->rows($user, 'approvals')), 'the home');
        $this->assertNotContains($number, array_column(ApprovalsWaiting::itemsFor($user), 'number'), 'the bell');
    }

    private function revokeView(User $user, ScreenKey $screen): void
    {
        UserRightOverride::query()->create(['user_id' => $user->id, 'menu_key' => $screen->value, 'right' => Hak::View->value, 'allowed' => false]);
        app(HakAkses::class)->forget($user);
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
