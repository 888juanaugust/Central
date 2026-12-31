<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Points\OrderPoints;
use App\Client\Filament\Livewire\OrderPointsStrip;
use App\Client\Filament\Pages\OrderApprovals;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\Hak;
use App\Domain\Approval\ApprovalEngine;
use App\Filament\Resources\Sales\SalesInvoices\Pages\EditSalesInvoice;
use App\Filament\Resources\Sales\SalesOrders\Pages\EditSalesOrder;
use App\Filament\Resources\Sales\SalesOrders\SalesOrderResource;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Settings\UserRightOverride;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** Points on the staff's screens: the strip on the order page, Order Approvals and its window, and the invoice page. */
final class OrderPointsScreenTest extends TestCase
{
    use PointsFlow;

    private const FIELD = 'wire:submit="exchange"';

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
        $this->given(440);
    }

    private function as(User $user): void
    {
        $this->freshRequest();
        $this->actingAs($user);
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

    private function strip(SalesOrder $order): Testable
    {
        return Livewire::test(OrderPointsStrip::class, ['orderId' => $order->getKey()]);
    }

    private function page(SalesOrder $order): Testable
    {
        return Livewire::test(EditSalesOrder::class, ['record' => $order->getKey()])->assertOk();
    }

    private function invoicePage(SalesInvoice $invoice): Testable
    {
        return Livewire::test(EditSalesInvoice::class, ['record' => $invoice->getKey()])->assertOk();
    }

    private function on(SalesOrder $order): int
    {
        return app(OrderPoints::class)->of($order)->points;
    }

    private function balanceLine(int $points, int $on): string
    {
        return __('The customer has :points points, besides the :on on this order.', ['points' => $points, 'on' => $on]);
    }

    public function test_staff_put_points_on_a_waiting_order_and_read_what_is_left_to_pay(): void
    {
        $order = $this->waiting();
        $this->as($this->sales);
        $this->page($order)->assertSeeLivewire(OrderPointsStrip::class);

        $strip = $this->strip($order)->assertSee(__('The customer has :points points.', ['points' => 440]))->assertSee(__('1 point is worth :value.', ['value' => 'Rp 1.000']))->assertSee('Rp 1.665.000')
            ->set('points', '100')->assertHasNoErrors()->assertSee(__('Points (:points)', ['points' => 100]))->assertSee('−100.000')->assertSee('Rp 1.565.000');
        $this->assertSame([0, 440], [$this->on($order), $this->points('2026-10-17')], 'typing alone changes nothing');

        $strip->call('exchange')->assertHasNoErrors()->assertNotified(__(':points points exchanged on :number', ['points' => 100, 'number' => $order->number]))
            ->assertSee($this->balanceLine(340, 100))->assertSee('Rp 1.565.000')->assertSeeHtml(self::FIELD);
        $this->assertSame([100, 340], [$this->on($order), $this->points('2026-10-17')]);
        $this->assertSame(1_665_000, $order->fresh()->total);

        $strip->set('points', '60')->call('exchange')->assertSee('Rp 1.605.000');
        $this->assertSame(60, $this->on($order));
        $strip->set('points', '')->call('exchange')->assertNotified(__('No points on :number any more', ['number' => $order->number]))->assertSee(__('The customer has :points points.', ['points' => 440]));
        $this->assertSame([0, 440], [$this->on($order), $this->points('2026-10-17')]);
        $strip->call('exchange')->assertHasErrors('points')->assertSee(__('Enter how many points to exchange.'));
    }

    public function test_a_number_above_the_balance_is_refused_with_the_reason(): void
    {
        $order = $this->waiting(100);
        $this->as($this->sales);
        $because = __('The customer has :points points for this order: no more than that can be used.', ['points' => 440]);

        $this->strip($order)->set('points', '441')->assertHasErrors('points')->assertSee($because)->assertSee('Rp 1.565.000')
            ->call('exchange')->assertHasErrors('points')->assertSee($because)
            ->set('points', '440')->assertHasNoErrors()->assertSee('Rp 1.225.000');
        $this->strip($order)->set('points', '1.000')->call('exchange')->assertHasErrors('points')->assertSee($because); // a grouped number is read whole
        foreach (['-5', '1,5', 'seratus', '99999999999999999999'] as $typed) {
            $this->strip($order)->set('points', $typed)->call('exchange')->assertHasErrors('points');
        }
        $this->assertSame([100, 340], [$this->on($order), $this->points('2026-10-17')]);
    }

    public function test_the_field_is_gone_after_approval_and_for_a_reader(): void
    {
        $order = $this->waiting(100);
        $this->as($this->marketing); // opens the order, and does not change what someone else entered
        $this->page($order)->assertSeeLivewire(OrderPointsStrip::class)->assertDontSeeHtml(self::FIELD);
        $this->as($this->finance);
        $this->strip($order)->assertSee(__(':points points exchanged by :name.', ['points' => 100, 'name' => $this->sales->name]))->assertSee('Rp 1.565.000')->assertDontSeeHtml(self::FIELD)
            ->set('points', '50')->call('exchange')->assertNotified(__('Cannot change the points'));
        $this->assertSame(100, $this->on($order));

        $this->accepted($order);
        $this->as($this->sales);
        $this->strip($order)->assertSee(__('The order is approved, so its points can no longer be changed.'))->assertSee('Rp 1.565.000')->assertDontSeeHtml(self::FIELD)
            ->set('points', '50')->call('exchange')->assertNotified(__('Cannot change the points'));
        $this->assertSame(100, $this->on($order));
    }

    public function test_the_strip_reads_the_order_again_once_it_is_saved(): void
    {
        $order = $this->waiting(100);
        $this->as($this->sales);
        $page = $this->page($order);
        $keys = fn (): array => array_keys($page->snapshot['memo']['children']);
        $before = $keys();
        $page->call('$refresh');
        $this->assertSame($before, $keys(), 'what is being typed stays while the page draws itself again');

        $this->revise($order, fn (SalesOrder $order) => $order->lines()->first()->update(['quantity' => 5, 'base_quantity' => 5]));
        $page->call('$refresh');
        $this->assertNotSame($before, $keys());
    }

    public function test_another_salesperson_s_order_is_not_reached_by_its_id(): void
    {
        $order = $this->waiting(100);
        $this->as($this->member(CentralGroups::SALES, [$this->jakarta]));
        $this->page($order)->assertDontSeeLivewire(OrderPointsStrip::class);
        $this->strip($order)->assertForbidden();

        $away = $this->waiting();
        $away->forceFill(['branch_id' => $this->surabaya->id])->saveQuietly();
        $this->as($this->sales);
        $this->strip($away)->assertForbidden();
        $this->assertThrows(fn () => $this->strip($order)->set('orderId', $away->id), CannotUpdateLockedPropertyException::class);
    }

    public function test_a_warehouse_or_purchasing_user_sees_no_points(): void
    {
        $order = $this->waiting(100);
        foreach ([$this->inventory, $this->member(CentralGroups::WAREHOUSE, [$this->jakarta])] as $user) {
            $this->as($user);
            $this->strip($order)->assertForbidden();
        }
    }

    public function test_nothing_shows_while_points_are_off_and_the_order_has_none(): void
    {
        [$with, $without] = [$this->waiting(100), $this->waiting()];
        $this->pointsOn(from: '2026-10-17', more: ['enabled' => false]);

        $this->as($this->sales);
        $this->page($without)->assertDontSeeLivewire(OrderPointsStrip::class);
        $this->strip($without)->assertForbidden();
        $this->page($with)->assertSeeLivewire(OrderPointsStrip::class);
        $this->strip($with)->assertSee(__('Customer points are switched off.'))->assertSee('Rp 1.565.000')->assertDontSeeHtml(self::FIELD);
    }

    public function test_the_strip_says_when_the_points_count_at_an_earlier_value(): void
    {
        $order = $this->waiting(100);
        $this->pointsOn(value: 2_000, from: '2026-10-17');
        $says = __('The points on this order count at :value each. Exchange them again to count them at :now.', ['value' => 'Rp 1.000', 'now' => 'Rp 2.000']);

        $this->as($this->sales);
        $this->strip($order)->assertSee($says)->assertSee('Rp 1.565.000')
            ->set('points', '101')->assertSee('Rp 1.463.000')->set('points', '100')->call('exchange')->assertHasNoErrors()->assertDontSee($says)->assertSee('Rp 1.465.000');
        $this->assertSame(200_000, app(OrderPoints::class)->of($order)->amount());

        $this->pointsOn(value: 500, from: '2026-10-17');
        $this->accepted($order);
        $this->as($this->sales);
        $this->strip($order)->assertSee(__('1 point is worth :value.', ['value' => 'Rp 2.000']))->assertDontSee('Rp 500'); // what it counts at on this order
    }

    public function test_order_approvals_shows_points_and_what_is_left_to_pay(): void
    {
        $order = $this->waiting(100);
        $second = $this->sampleItem(['number' => 'YH-2', 'name' => 'Tie rod end']);
        $this->stock($this->gudangJakarta, 50, $second);
        $this->revise($order, fn (SalesOrder $order) => $order->lines()->create(['sort' => 1, 'item_id' => $second->id, 'quantity' => 1, 'unit_id' => $second->unit1_id, 'base_quantity' => 1, 'unit_price' => 100_000, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->gudangJakarta->id]));
        $plain = $this->waiting();

        $this->as($this->marketing);
        $list = Livewire::test(OrderApprovals::class)->assertCanSeeTableRecords([$order, $plain])->assertSee(__(':points points', ['points' => 100]))->assertSee(__('to pay :amount', ['amount' => '1.676.000']));
        $this->assertSame(1, substr_count($list->html(), __('to pay :amount', ['amount' => ''])), 'an order without points says nothing about them');
        $list->mountAction(TestAction::make('approve')->table($order))
            ->assertMountedActionModalSee([__('Order total'), '1.776.000', __('Points (:points)', ['points' => 100]), '−100.000', __('Left to pay'), 'Rp 1.676.000']);
        Livewire::test(OrderApprovals::class)->mountAction(TestAction::make('approve')->table($plain))->assertMountedActionModalDontSee(__('Left to pay'));
    }

    public function test_order_approvals_reads_the_points_of_a_page_at_once(): void
    {
        $this->waiting(100);
        $count = function (): int {
            $this->as($this->marketing);
            $reads = 0;
            DB::listen(function ($query) use (&$reads): void {
                $reads += str_contains($query->sql, 'customer_point_entries') ? 1 : 0;
            });
            Livewire::test(OrderApprovals::class)->assertOk();

            return $reads;
        };
        $one = $count();
        $this->waiting(50);
        $this->waiting(20);
        $this->assertGreaterThan(0, $one);
        $this->assertSame($one, $count());
    }

    public function test_the_invoice_page_shows_what_points_paid(): void
    {
        $order = $this->accepted($this->waiting(100));
        $invoice = $this->invoicedFrom($order, 10, '2026-10-17');
        $link = 'href="'.SalesOrderResource::getUrl('edit', ['record' => $order]).'"';

        $this->as($this->owner);
        $this->invoicePage($invoice)->assertSeeHtml($link);
        $this->as($this->finance);
        $this->invoicePage($invoice)->assertSee($order->number)->assertDontSeeHtml($link)->assertSee(__('When goods are returned, their share of the points comes back.'))
            ->assertSee(__('Invoice total'))->assertSee('−100.000')->assertSee(__('Invoice balance'))->assertSee('Rp 1.565.000')->assertDontSee(__('Other payments'));

        $this->pay($invoice, '2026-10-17', 565_000);
        $this->invoicePage($invoice)->assertSee(__('Other payments'))->assertSee('−565.000')->assertSee('Rp 1.000.000');

        $this->invoicePage($this->billed())->assertDontSee(__('Customer points'));
        UserRightOverride::query()->create(['user_id' => $this->finance->id, 'menu_key' => CentralScreen::CustomerPoints->value, 'right' => Hak::View->value, 'allowed' => false]);
        $this->as($this->finance);
        $this->invoicePage($invoice)->assertDontSee(__('Customer points'));
    }

    public function test_an_invoice_that_waits_for_the_owner_keeps_its_points(): void
    {
        $order = $this->accepted($this->waiting(100));
        $this->actingAs($this->finance);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-17', by: $this->finance);
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->lines()->first()->update(['quantity' => 8, 'base_quantity' => 8]));

        $this->as($this->finance);
        $this->invoicePage($invoice)->assertSee(__("Waiting for the Owner's approval"))->assertSee(__('They pay the invoice as soon as the Owner approves it.'))->assertSee(__('Invoice balance once approved'))->assertSee('Rp 1.232.000');

        app(ApprovalEngine::class)->reject($invoice->fresh(), $this->owner, 'Salah jumlah');
        $this->as($this->finance);
        $this->invoicePage($invoice)->assertSee(__('Invoice rejected'))->assertSee(__('They stay kept for it until it is changed or deleted.'))->assertDontSee(__("Waiting for the Owner's approval"));
    }
}
