<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointLedger;
use App\Client\Models\CustomerPointEntry;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Models\Approval\ApprovalRequest;
use App\Models\Company\AuditLog;
use App\Models\Company\Currency;
use App\Models\Company\TaxCode;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesOrder;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** Points on an order that waits for approval: they leave the balance at once, within what the shop has and the order costs. */
final class OrderPointsTest extends TestCase
{
    use PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
    }

    /** An order of 1.665.000 with its tax, waiting for approval. */
    private function waiting(int $qty = 10): SalesOrder
    {
        return $this->order($qty, $this->gudangJakarta);
    }

    /** The other company, with the same shop in it. */
    private function openOther(): void
    {
        $this->openCompany('other');
        $this->seed();
        app(Preferensi::class)->set(PreferensiKey::SalesOrderApproval, true);
        $this->customer = Customer::query()->findOrFail($this->customer->id);
        $this->item = $this->sampleItem();
        $this->gudangJakarta = Warehouse::default();
        $this->vat = TaxCode::default();
    }

    private function refused(Closure $do, string $because): void
    {
        $lines = CustomerPointEntry::query()->count();
        $this->assertThrows($do, RuntimeException::class, $because);
        $this->assertSame($lines, CustomerPointEntry::query()->count(), 'a refusal writes nothing');
    }

    /** @return list<array{0: string, 1: int, 2: ?string}> kind, points and expiry of the lines an order wrote */
    private function linesOf(SalesOrder $order): array
    {
        return CustomerPointEntry::query()->where('source_type', 'sales_order')->where('source_id', $order->id)->orderBy('id')->get()
            ->map(fn (CustomerPointEntry $entry): array => [$entry->kind, $entry->points, $entry->expires_on?->toDateString()])->all();
    }

    public function test_points_leave_the_balance_at_once(): void
    {
        $this->given(440);
        $order = $this->waiting();
        $before = $order->only(['subtotal', 'discount_amount', 'dpp_total', 'tax_total', 'total']);
        $lines = $order->lines()->get()->toArray();

        $on = $this->putOn($order, 100);

        $this->assertSame(340, $this->points());
        $this->assertSame([100, 0, 100, 1_000, 100_000], [$on->points, $on->taken, $on->open(), $on->value, $on->amount()]);
        $this->assertEquals($on, app(OrderPoints::class)->of($order));
        $this->assertSame($before, $order->fresh()->only(array_keys($before)));
        $this->assertSame($lines, $order->lines()->get()->toArray());
        $log = AuditLog::query()->where('action', 'order_points_changed')->sole();
        $this->assertSame([$order->number, $this->sales->id], [$log->reference, (int) $log->user_id]);
        $this->assertEquals(['before' => ['points' => 0, 'value_per_point' => null], 'after' => ['points' => 100, 'value_per_point' => 1_000]], $log->meta);
    }

    public function test_no_more_than_the_balance_and_no_more_than_the_total(): void
    {
        $this->given(440);
        $order = $this->waiting();
        $this->assertSame(440, app(OrderPoints::class)->most($order));
        $this->refused(fn () => $this->putOn($order, 441), '440');
        $this->refused(fn () => $this->putOn($order, -1), 'zero or more');

        $this->given(1_560);
        $this->assertSame(1_665, app(OrderPoints::class)->most($order));
        $this->refused(fn () => $this->putOn($order, 1_666), '1.665');
        $this->assertSame(1_665_000, $this->putOn($order, 1_665)->amount());
        $this->assertSame(1_665, app(OrderPoints::class)->most($order), 'the points on it count as the shop\'s own');
        $this->assertSame(335, $this->points());
    }

    public function test_the_soonest_to_expire_are_used_first_and_the_longest_lasting_come_back_first(): void
    {
        $this->given(390);
        $this->given(50, months: 3);
        $order = $this->waiting();

        $this->putOn($order, 100);
        $this->assertSame([[PointLedger::USED, -50, null], [PointLedger::USED, -50, null]], $this->linesOf($order));
        [$soon, $late] = CustomerPointEntry::query()->where('kind', PointLedger::USED)->orderBy('id')->get()->all();
        $this->assertSame('2027-01-01', CustomerPointEntry::query()->where('lot', $soon->lot)->max('expires_on'));

        $this->putOn($order, 60);
        $back = CustomerPointEntry::query()->where('kind', PointLedger::GIVEN_BACK)->sole();
        $this->assertSame([40, $late->lot, $late->id, '2027-10-01', 1_000, 'changed'], [$back->points, $back->lot, (int) $back->gives_back_id, $back->expires_on->toDateString(), $back->rate, $back->reason]);
        $this->assertSame(380, $this->points());
        $this->assertSame(380, $this->points('2027-01-02'), 'the fifty that end first are all on the order');
    }

    public function test_points_that_come_back_last_at_least_thirty_days(): void
    {
        $this->given(100, '2026-09-27', 1); // to 27 October, ten days away
        $order = $this->waiting();
        $this->putOn($order, 100);
        $this->putOn($order, 40);

        $this->assertSame([[PointLedger::USED, -100, null], [PointLedger::GIVEN_BACK, 60, '2026-11-16']], $this->linesOf($order));
        $this->assertSame(60, $this->points('2026-11-16'));
        $this->assertSame(0, $this->points('2026-11-17'));

        $this->onDay('2026-11-05', fn () => $this->putOn($order, 0));
        $this->assertSame([PointLedger::GIVEN_BACK, 40, '2026-12-05'], $this->linesOf($order)[2], 'the points had ended while they were on the order');
        $this->assertSame(100, $this->points('2026-11-05'));
        $this->assertSame(40, $this->points('2026-12-05'));
    }

    public function test_points_with_thirty_days_left_keep_their_own_day(): void
    {
        $this->given(100, '2026-10-16', 1); // to 16 November, thirty days away
        $order = $this->waiting();
        $this->putOn($order, 100);
        $this->putOn($order, 0);

        $this->assertSame(1, CustomerPointEntry::query()->distinct()->count('lot'));
        $this->assertSame([PointLedger::GIVEN_BACK, 100, '2026-11-16'], $this->linesOf($order)[1]);
    }

    public function test_points_are_used_on_their_last_day_and_not_a_day_later(): void
    {
        $this->given(100, '2026-09-17', 1); // to 17 October
        $order = $this->waiting();
        $this->assertSame(100, app(OrderPoints::class)->most($order));

        $this->onDay('2026-10-18', fn () => $this->refused(fn () => $this->putOn($order, 1), '0'));
        $this->assertSame(100, $this->putOn($order, 100)->points);
        $this->onDay('2026-10-18', fn () => $this->assertSame(100, app(OrderPoints::class)->of($order)->points, 'they stay on the order after their day'));
        $this->assertSame(0, $this->points());
    }

    public function test_the_same_number_again_changes_nothing(): void
    {
        $this->given(440);
        $order = $this->waiting();
        $this->putOn($order, 0);
        $this->assertSame(0, AuditLog::query()->where('action', 'order_points_changed')->count());
        $this->putOn($order, 100);
        $lines = CustomerPointEntry::query()->count();
        $request = app(ApprovalEngine::class)->current($order)->id;

        $this->assertSame(100, $this->putOn($order, 100)->points);

        $this->assertSame($lines, CustomerPointEntry::query()->count());
        $this->assertSame($request, app(ApprovalEngine::class)->current($order)->id);
        $this->assertSame(1, AuditLog::query()->where('action', 'order_points_changed')->count());
    }

    public function test_the_same_number_stands_when_the_balance_fell_below_zero_since(): void
    {
        $this->given(100);
        $order = $this->waiting();
        $this->putOn($order, 100);
        $this->given(-20);

        $this->assertSame(100, $this->putOn($order, 100)->points);
        $this->assertNull(app(OrderPoints::class)->refusal($order->fresh(), $this->owner, 100));
        $this->refused(fn () => $this->putOn($order, 90), __('The customer has :points points for this order: no more than that can be used.', ['points' => 80]));
    }

    public function test_a_number_typed_after_the_value_changed_counts_at_the_new_value(): void
    {
        $this->given(440);
        $order = $this->waiting();
        $this->putOn($order, 100);
        $this->pointsOn(value: 2_000, from: '2026-10-18');

        $this->onDay('2026-10-18', function () use ($order): void {
            $this->assertSame(100_000, app(OrderPoints::class)->of($order)->amount(), 'the order keeps the value of the day it was typed');
            $on = $this->putOn($order, 100);
            $this->assertSame([100, 2_000, 200_000], [$on->points, $on->value, $on->amount()]);
        });
        $this->assertSame(340, $this->points());
    }

    public function test_only_an_order_that_waits(): void
    {
        $this->given(440);
        $this->refused(fn () => $this->putOn($this->accepted($this->waiting()), 100), 'waits for approval');

        $rejected = $this->waiting();
        app(ApprovalEngine::class)->reject($rejected, $this->marketing, 'Not now');
        $this->refused(fn () => $this->putOn($rejected, 100), 'waits for approval');

        app(Preferensi::class)->set(PreferensiKey::SalesOrderApproval, false);
        $this->refused(fn () => $this->putOn($this->waiting(), 100), 'waits for approval');
    }

    public function test_not_on_an_order_in_a_foreign_currency(): void
    {
        $this->given(440);
        $order = $this->waiting();
        $order->forceFill(['currency_id' => Currency::query()->create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimals' => 2, 'is_active' => true])->id])->saveQuietly();

        $this->refused(fn () => $this->putOn($order, 100), 'foreign currency');
    }

    public function test_nothing_while_points_are_off(): void
    {
        $this->given(440);
        $order = $this->waiting();
        $this->putOn($order, 100);
        $this->pointsOn(from: '2026-10-17', more: ['enabled' => false]);

        $this->refused(fn () => $this->putOn($order, 50), 'switched off');
        $this->assertSame(0, app(OrderPoints::class)->most($this->waiting()));
        $this->assertSame(100, app(OrderPoints::class)->of($order)->points, 'those on it stay');
    }

    public function test_whoever_may_edit_the_order_puts_points_on_it_and_then_does_not_approve_it(): void
    {
        $this->given(440);
        $order = $this->waiting();
        $this->refused(fn () => $this->putOn($order, 100, $this->finance), 'right to edit');
        $this->refused(fn () => $this->putOn($order, 100, $this->marketing), 'entered by another user');

        // An order from the portal was entered by nobody on the staff.
        $order->forceFill(['created_by' => null])->saveQuietly();
        $before = app(ApprovalEngine::class)->current($order);
        $this->assertTrue(app(ApprovalEngine::class)->canApprove($order, $this->marketing));
        $this->putOn($order, 100, $this->marketing);

        $request = app(ApprovalEngine::class)->current($order);
        $this->assertNotSame($before->id, $request->id, 'an approval already given does not cover the points');
        $this->assertSame([ApprovalRequest::AWAITING, $this->marketing->id], [$request->status, (int) $request->edited_by]);
        $this->assertFalse(app(ApprovalEngine::class)->canApprove($order, $this->marketing));
        $this->assertTrue(app(ApprovalEngine::class)->canApprove($order, $this->owner));
    }

    public function test_two_orders_never_use_the_same_points(): void
    {
        $this->given(440);
        $this->putOn($this->waiting(), 300);

        $this->openOther();
        $order = $this->waiting();
        $this->refused(fn () => $this->putOn($order, 200, $this->owner), '140');
        $this->assertSame(140, $this->putOn($order, 140, $this->owner)->points);
        $this->assertSame(0, $this->points());
    }

    public function test_two_companies_with_the_same_order_id_keep_their_own_points(): void
    {
        $this->given(440);
        $numbering = fn () => DB::select("select setval(pg_get_serial_sequence('sales_orders', 'id'), 900001, false)");
        $numbering();
        $here = $this->waiting();
        $this->putOn($here, 300);

        $this->openOther();
        $numbering();
        $there = $this->waiting();
        $this->assertSame($here->id, $there->id);
        $this->assertSame(0, app(OrderPoints::class)->of($there)->points);
        $this->putOn($there, 40, $this->owner);
        $this->putOn($there, 10, $this->owner);
        $this->assertSame(10, app(OrderPoints::class)->of($there)->points);

        $this->openCompany('test');
        $this->assertSame(300, app(OrderPoints::class)->of($here)->points);
        $this->assertSame(130, $this->points());
    }
}
