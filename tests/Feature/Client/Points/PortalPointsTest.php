<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointLedger;
use App\Client\Filament\Livewire\CustomerPointsTab;
use App\Client\Filament\Livewire\OrderPointsStrip;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\CustomerUser;
use App\Client\Portal\Domain\Cart;
use App\Client\Portal\Filament\Livewire\ExchangePoints;
use App\Client\Portal\Filament\Pages\CartPage;
use App\Client\Portal\Filament\Pages\Home;
use App\Client\Portal\Filament\Pages\PointsPage;
use App\Client\Portal\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Client\Portal\Filament\Resources\Orders\OrderResource;
use App\Client\Portal\Filament\Resources\Orders\Pages\ListOrders;
use App\Client\Portal\Filament\Resources\Orders\Pages\ViewOrder;
use App\Client\Portal\Filament\Widgets\PointsLine;
use App\Client\Portal\Filament\Widgets\ReorderLastOrder;
use App\Client\Portal\PortalActor;
use App\Domain\Approval\ApprovalEngine;
use App\Models\Approval\ApprovalRequest;
use App\Models\Company\AuditLog;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Tests\Feature\Client\Support\Buyer;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** The shop's own points in the portal: the exchange on a waiting order, the Points page, the home and the invoice. */
final class PortalPointsTest extends TestCase
{
    use Buyer, PointsFlow;

    private const FIELD = 'wire:submit="exchange"';

    private CustomerUser $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
        $this->given(440);
        $this->shop = $this->buyer();
    }

    /** An order of 1.665.000 with its tax, waiting for approval. */
    private function waiting(int $points = 0): SalesOrder
    {
        $order = $this->order(10, $this->gudangJakarta);
        if ($points > 0) {
            $this->putOn($order, $points);
        }

        return $order->fresh();
    }

    /** An order of another shop. */
    private function foreign(): SalesOrder
    {
        $mine = $this->customer;
        $this->customer = $this->sampleCustomer(['name' => 'Other shop', 'number' => 'C-OTHER', 'branch_id' => $this->jakarta->id, 'default_warehouse_id' => $this->gudangJakarta->id]);
        try {
            return $this->order(10, $this->gudangJakarta);
        } finally {
            $this->customer = $mine;
        }
    }

    /** A request of the shop. */
    private function asShop(): void
    {
        $this->freshRequest();
        Filament::clearResolvedInstance('filament'); // it was bound to the request before
        $this->actingAsBuyer($this->shop);
    }

    private function field(SalesOrder $order): Testable
    {
        return Livewire::test(ExchangePoints::class, ['orderId' => $order->getKey()]);
    }

    private function orderPage(SalesOrder $order): Testable
    {
        return Livewire::test(ViewOrder::class, ['record' => $order->getKey()])->assertOk();
    }

    private function on(SalesOrder $order): int
    {
        return app(OrderPoints::class)->of($order)->points;
    }

    private function refused(Closure $do, string $because): void
    {
        $lines = CustomerPointEntry::query()->count();
        $this->assertThrows($do, RuntimeException::class, $because);
        $this->assertSame($lines, CustomerPointEntry::query()->count(), 'a refusal writes nothing');
    }

    public function test_the_shop_exchanges_points_on_its_waiting_order(): void
    {
        $order = $this->waiting();
        $this->asShop();
        $this->orderPage($order)->assertSeeLivewire(ExchangePoints::class);

        $field = $this->field($order)->assertSee(__('You have :points points.', ['points' => 440]))->assertSee(__('1 point is worth :value.', ['value' => 'Rp 1.000']))->assertSee('Rp 1.665.000')
            ->set('points', '100')->assertHasNoErrors()->assertSee('−100.000')->assertSee('Rp 1.565.000');
        $this->assertSame([0, 440], [$this->on($order), $this->points('2026-10-17')], 'typing alone changes nothing');

        $field->call('exchange')->assertHasNoErrors()->assertNotified(__(':points points exchanged on :number', ['points' => 100, 'number' => $order->number]))
            ->assertSee(__('You have :points points, besides the :on on this order.', ['points' => 340, 'on' => 100]))->assertSeeHtml(self::FIELD);
        $this->assertSame([100, 340], [$this->on($order), $this->points('2026-10-17')]);
        $this->assertSame(1_665_000, $order->fresh()->total);

        $field->set('points', '60')->call('exchange')->assertSee('Rp 1.605.000');
        $field->set('points', '')->call('exchange')->assertNotified(__('No points on :number any more', ['number' => $order->number]));
        $this->assertSame([0, 440], [$this->on($order), $this->points('2026-10-17')]);
        $field->call('exchange')->assertHasErrors('points');
    }

    public function test_what_the_shop_exchanges_is_written_by_the_portal_and_leaves_the_approval_as_it_was(): void
    {
        $order = $this->waiting();
        $request = ApprovalRequest::query()->active()->where('approvable_id', $order->id)->where('approvable_type', 'sales_order')->sole();
        $staff = auth('web')->id();
        $this->asShop();
        $this->field($order)->set('points', '100')->call('exchange')->assertHasNoErrors();

        $portal = PortalActor::user()->id;
        $this->assertSame([$portal], CustomerPointEntry::query()->where('kind', PointLedger::USED)->pluck('created_by')->all());
        $log = AuditLog::query()->where('action', 'order_points_changed')->sole();
        $this->assertSame([$portal, $order->number, $this->shop->email, 0, 100], [$log->user_id, $log->reference, $log->meta['buyer'], $log->meta['before']['points'], $log->meta['after']['points']]);
        $this->assertSame([$request->id, null], [app(ApprovalEngine::class)->current($order->fresh())->id, $request->fresh()->edited_by], 'marketing decides on the same request');
        $this->assertSame('customer', auth()->getDefaultDriver(), 'the guard is restored');
        $this->assertSame($staff, auth('web')->id(), 'and whoever was signed in there');

        $this->actingAsStaff($this->marketing);
        $this->accepted($order);
        $this->assertSame([100, 340], [$this->on($order), $this->points('2026-10-17')]);
        $this->assertSame(1_565_000, $this->invoicedFrom($order->fresh(), 10, '2026-10-17')->balance(), 'and the points pay the invoice');
    }

    public function test_the_shop_changes_what_staff_put_on_and_the_rejected_order_gives_it_back(): void
    {
        $order = $this->waiting(100);
        $this->asShop();
        $this->field($order)->assertSet('points', '100')->set('points', '150')->call('exchange')->assertHasNoErrors();
        $this->assertSame([150, 290], [$this->on($order), $this->points('2026-10-17')]);

        $this->actingAsStaff($this->marketing);
        app(ApprovalEngine::class)->reject($order->fresh(), $this->marketing, 'Stok kosong');
        $this->assertSame([0, 440], [$this->on($order), $this->points('2026-10-17')]);
        $this->asShop();
        $this->orderPage($order)->assertDontSeeLivewire(ExchangePoints::class);
    }

    public function test_a_number_the_shop_does_not_have_or_the_order_does_not_cost_is_refused(): void
    {
        $order = $this->waiting();
        $this->asShop();
        $this->field($order)->set('points', '441')->assertHasErrors('points')->assertSee(__('You have :points points for this order: no more than that can be used.', ['points' => 440]))
            ->call('exchange')->assertHasErrors('points');
        foreach (['-5', '1,5', 'seratus', '99999999999999999999'] as $typed) {
            $this->field($order)->set('points', $typed)->call('exchange')->assertHasErrors('points');
        }
        $this->given(5_000);
        $this->field($order)->set('points', '1.666')->call('exchange')->assertHasErrors('points');
        $this->assertSame(0, $this->on($order));
        $this->field($order)->set('points', '1.665')->call('exchange')->assertHasNoErrors()->assertSee('Rp 0');
        $this->assertSame(1_665, $this->on($order));
    }

    public function test_once_approved_the_points_only_show(): void
    {
        [$with, $without] = [$this->waiting(100), $this->waiting()];
        $this->asShop();
        $open = $this->field($with);
        $this->actingAsStaff($this->owner);
        $this->accepted($with);
        $this->accepted($without);

        $this->asShop();
        $open->set('points', '50')->call('exchange')->assertNotified(__('Cannot change the points'));
        $this->assertSame(100, $this->on($with));
        $this->orderPage($with)->assertSeeLivewire(ExchangePoints::class);
        $this->field($with)->assertSee(__(':points points exchanged.', ['points' => 100]))->assertSee(__('The order is approved, so its points can no longer be changed.'))->assertSee('Rp 1.565.000')->assertDontSeeHtml(self::FIELD)
            ->assertDontSee($this->sales->name);
        $this->orderPage($without)->assertDontSeeLivewire(ExchangePoints::class);
    }

    public function test_another_shop_s_order_is_out_of_reach(): void
    {
        [$mine, $theirs] = [$this->waiting(), $this->foreign()];
        $this->asShop();
        $this->field($theirs)->assertNotFound();
        $this->assertThrows(fn () => $this->field($mine)->set('orderId', $theirs->id), CannotUpdateLockedPropertyException::class);
        $this->refused(fn () => app(OrderPoints::class)->exchange($theirs, 10, $this->shop), __('That order is not yours.'));
        $this->assertSame('customer', auth()->getDefaultDriver(), 'a refusal restores the guard too');
    }

    public function test_a_closed_login_or_account_exchanges_nothing(): void
    {
        $order = $this->waiting();
        $this->shop->forceFill(['is_active' => false])->save();
        $this->refused(fn () => app(OrderPoints::class)->exchange($order, 10, $this->shop), __('This login is deactivated.'));
        $this->shop->forceFill(['is_active' => true])->save();
        $this->customer->forceFill(['is_active' => false])->saveQuietly();
        $this->refused(fn () => app(OrderPoints::class)->exchange($order, 10, $this->shop->fresh()), __('This account cannot order: the customer is not active.'));
    }

    public function test_a_shop_with_nothing_to_exchange_reads_how_points_are_earned(): void
    {
        $order = $this->waiting();
        $this->given(-440);
        $this->asShop();
        $this->field($order)->assertSee(__('You have nothing to exchange yet.'))->assertSee(__('You earn points when an invoice is paid in full by its due date.'))->assertDontSeeHtml(self::FIELD);
    }

    public function test_the_points_page_shows_the_balance_the_rules_and_the_history(): void
    {
        $order = $this->waiting(100);
        $this->asShop();
        $this->field($order)->set('points', '150')->call('exchange');

        $this->get(PointsPage::getUrl())->assertOk();
        $page = Livewire::test(PointsPage::class)->assertOk()
            ->assertSee(__('Points balance'))->assertSee('290')->assertSee('Rp 290.000')->assertSee('1 Oct 2027')
            ->assertSee(__('How points work'))->assertSee('Rp 100.000')->assertSee(__('Points last :n months from the day you earn them. Those that end first are used first.', ['n' => 12]));
        $this->assertSame([[PointLedger::USED, -50], [PointLedger::USED, -100], [PointLedger::CORRECTED, 440]], array_map(fn (CustomerPointEntry $entry): array => [$entry->kind, (int) $entry->getAttribute('together')], $page->instance()->getTableRecords()->items()));
        $page->assertSee($order->number)->assertSee(__('Exchanged in the portal'))->assertSee(__('Exchanged by :name', ['name' => $this->sales->name]))
            ->assertDontSee('Hadiah pembukaan')->assertDontSee($this->owner->name);
        $this->assertStringNotContainsString('/admin/', $page->html());
    }

    /** An order that another branch ships is renumbered when it is approved: the history says the number the order has. */
    public function test_the_history_says_the_number_the_order_has_now(): void
    {
        $order = $this->waiting(100);
        $order->forceFill(['number' => 'SO-SBY-99'])->saveQuietly();
        $this->asShop();
        Livewire::test(PointsPage::class)->assertSee('SO-SBY-99')->assertDontSee(CustomerPointEntry::query()->where('kind', PointLedger::USED)->value('source_number'));
        $this->actingAsStaff($this->owner);
        Livewire::test(CustomerPointsTab::class, ['customerId' => $this->customer->id])->assertSee('SO-SBY-99');
    }

    public function test_the_page_holds_the_lines_of_this_shop_only(): void
    {
        $mine = $this->customer;
        $theirs = $this->foreign();
        $this->customer = Customer::query()->findOrFail($theirs->customer_id);
        $this->given(77);
        $this->putOn($theirs, 7);
        $this->customer = $mine;

        $this->asShop();
        $page = Livewire::test(PointsPage::class)->assertSee('440')->assertDontSee($theirs->number);
        $this->assertCount(1, $page->instance()->getTableRecords()->items());
    }

    public function test_points_taken_back_read_as_such_and_the_rules_follow_the_settings(): void
    {
        $this->pointsOn(rate: 250_000, value: 2_000, from: '2026-10-17', more: ['return_percent' => 50, 'months' => 6]);
        $this->asShop();
        $rules = implode(' ', Livewire::test(PointsPage::class)->instance()->howItWorks());
        foreach (['Rp 250.000', 'Rp 2.000', '50%', '6'] as $number) {
            $this->assertStringContainsString($number, $rules);
        }

        $this->actingAsStaff($this->owner);
        $this->pointsOn(rate: 250_000, value: 2_000, from: '2026-10-17', more: ['return_percent' => 0]);
        $this->asShop();
        $this->assertStringNotContainsString('%', implode(' ', Livewire::test(PointsPage::class)->instance()->howItWorks()));
    }

    /** An invoice from before the start never earns, however it is paid: the rule names the day. */
    public function test_the_rules_name_the_day_points_started(): void
    {
        $this->pointsOn(rate: 250_000, from: '2026-10-17');
        $this->asShop();
        $rules = Livewire::test(PointsPage::class)->instance()->howItWorks();
        $this->assertStringContainsString('1 Oct 2026', $rules[0], 'the first day, whatever changed since');
        $this->assertContains(__('The part of an invoice that points pay earns no points.'), $rules);
    }

    public function test_the_home_says_what_the_shop_has(): void
    {
        $this->asShop();
        $this->get(Home::getUrl())->assertOk()->assertSeeLivewire(PointsLine::class)->assertSee(PointsPage::getUrl());
        Livewire::test(PointsLine::class)->assertSee('440')->assertSee('Rp 440.000')->assertSee('1 Oct 2027');

        $this->actingAsStaff($this->owner);
        $this->given(-440);
        $this->asShop();
        Livewire::test(PointsLine::class)->assertSee(__('You earn points when an invoice is paid in full by its due date.'));
    }

    public function test_an_order_just_placed_says_points_can_be_exchanged(): void
    {
        $last = $this->waiting();
        $says = ' '.__('You have :points points. You may exchange them on this order until it is approved.', ['points' => 440]);
        $this->asShop();
        Livewire::test(ReorderLastOrder::class)->call('placeAgain');
        $order = SalesOrder::query()->where('placed_by_customer_user_id', $this->shop->id)->latest('id')->first();
        $this->assertNotified($order, $says);

        Livewire::test(ListOrders::class)->callTableAction('reorder', $last, ['lines' => [['line_id' => $last->lines()->first()->id, 'quantity' => 1]]]);
        $this->assertNotified(SalesOrder::query()->latest('id')->first(), $says);

        app(Cart::class)->add($this->shop, $this->item, $this->item->unit1_id, 1);
        Livewire::test(CartPage::class)->callAction('checkout', ['terms' => true]);
        $this->assertNotified(SalesOrder::query()->latest('id')->first(), $says);

        $this->given(-440);
        Livewire::test(ListOrders::class)->callTableAction('reorder', $last, ['lines' => [['line_id' => $last->lines()->first()->id, 'quantity' => 1]]]);
        $this->assertNotified(SalesOrder::query()->latest('id')->first(), '');
    }

    private function assertNotified(SalesOrder $order, string $says): void
    {
        Notification::assertNotified(Notification::make()->title(__('Order :number placed', ['number' => $order->number]))->success()->persistent()
            ->body(__('It is with your marketing for approval.').$says)
            ->actions($says === '' ? [] : [Action::make('points')->label(__('Exchange points'))->url(OrderResource::getUrl('view', ['record' => $order]))]));
    }

    public function test_the_invoice_shows_what_points_paid(): void
    {
        $invoice = $this->invoicedFrom($this->accepted($this->waiting(100)), 10, '2026-10-17');
        $plain = $this->billed();
        $this->pay($invoice, '2026-10-17', 565_000);

        $this->asShop();
        $page = fn ($invoice): Testable => Livewire::test(ViewInvoice::class, ['record' => $invoice->getKey()])->assertOk();
        $page($invoice)->assertSee(__('Points (:points)', ['points' => 100]))->assertSee('−100.000')->assertSee('−565.000')->assertSee(__('Invoice balance'))->assertSee('Rp 1.000.000')->assertDontSeeHtml('/admin/');
        $page($plain)->assertDontSee(__('Your points'));
    }

    /** Whether the Owner still decides on an invoice, or turned it down, is the company's own business. */
    public function test_an_invoice_points_do_not_pay_yet_says_only_that_they_are_kept(): void
    {
        $order = $this->accepted($this->waiting(100));
        $this->actingAs($this->finance);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-17', by: $this->finance);
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->lines()->first()->update(['quantity' => 8, 'base_quantity' => 8]));
        $kept = function () use ($invoice): void {
            $this->asShop();
            Livewire::test(ViewInvoice::class, ['record' => $invoice->getKey()])->assertOk()
                ->assertSee(__(':points points are kept for this invoice.', ['points' => 100]))->assertSee(__('Left to pay'))->assertSee('Rp 1.232.000')
                ->assertDontSee('once it is approved')->assertDontSee(__('Invoice balance once approved'));
        };
        $kept();

        $this->actingAsStaff($this->owner);
        app(ApprovalEngine::class)->reject($invoice->fresh(), $this->owner, 'Salah jumlah');
        $kept();
    }

    public function test_nothing_shows_while_points_are_off(): void
    {
        [$with, $without] = [$this->waiting(100), $this->waiting()];
        $this->pointsOn(from: '2026-10-17', more: ['enabled' => false]);

        $this->asShop();
        $this->get(Home::getUrl())->assertOk()->assertDontSeeLivewire(PointsLine::class)->assertDontSee('/portal/points');
        $this->get('/portal/points')->assertForbidden();
        $this->orderPage($without)->assertDontSeeLivewire(ExchangePoints::class);
        $this->field($without)->assertNotFound();
        $this->orderPage($with)->assertSeeLivewire(ExchangePoints::class);
        $this->field($with)->assertSee(__('Customer points are switched off.'))->assertSee('Rp 1.565.000')->assertDontSeeHtml(self::FIELD);
        $this->refused(fn () => app(OrderPoints::class)->exchange($without, 10, $this->shop), __('Customer points are switched off.'));
    }

    public function test_staff_read_that_the_shop_did_it_itself(): void
    {
        $order = $this->waiting();
        $this->asShop();
        $this->field($order)->set('points', '100')->call('exchange')->assertHasNoErrors();

        $self = __('the customer, in the portal');
        $this->actingAsStaff($this->finance);
        Livewire::test(OrderPointsStrip::class, ['orderId' => $order->id])->assertSee(__(':points points exchanged by :name.', ['points' => 100, 'name' => $self]));
        Livewire::test(CustomerPointsTab::class, ['customerId' => $this->customer->id])->assertSee(__('Exchanged by :name', ['name' => $self]))->assertDontSee(PortalActor::user()->name);
    }

    public function test_the_order_page_shows_in_indonesian(): void
    {
        $order = $this->waiting(100);
        $this->shop->forceFill(['locale' => 'id'])->save();
        $this->asShop();
        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk()->assertSee('Poin Anda')->assertSee('Tukar poin')->assertSee('Sisa yang harus dibayar');
        $this->get(PointsPage::getUrl())->assertOk()->assertSee('Cara kerja poin')->assertSee('Saldo poin');
        $this->get(Home::getUrl())->assertOk()->assertSee('Poin Anda');
    }
}
