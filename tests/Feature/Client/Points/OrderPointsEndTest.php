<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Orders\OrderSplitter;
use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointWallet;
use App\Client\Domain\Points\UsedPointsCheck;
use App\Client\Models\CustomerPointEntry;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Models\Approval\ApprovalDecision;
use App\Models\Inventory\InventoryAdjustment;
use App\Models\Sales\SalesOrder;
use RuntimeException;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** What becomes of the points on an order: they come back when it is rejected, deleted, lowered or given to another customer, stand once it is approved, and follow its split. */
final class OrderPointsEndTest extends TestCase
{
    use PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
    }

    private function withPoints(int $points = 100, int $of = 440): SalesOrder
    {
        $this->given($of);
        $order = $this->order(10, $this->gudangJakarta);
        $this->putOn($order, $points);

        return $order->fresh();
    }

    private function on(SalesOrder $order): int
    {
        return app(OrderPoints::class)->of($order)->points;
    }

    private function resize(SalesOrder $order, int $qty): void
    {
        $this->revise($order, fn (SalesOrder $order) => $order->lines()->first()->update(['quantity' => $qty, 'base_quantity' => $qty]));
    }

    /** @return list<string> why points came back, in order */
    private function reasons(): array
    {
        return CustomerPointEntry::query()->where('kind', 'given_back')->orderBy('id')->pluck('reason')->all();
    }

    public function test_a_rejected_order_gives_all_points_back(): void
    {
        $order = $this->withPoints();
        app(ApprovalEngine::class)->reject($order, $this->marketing, 'Not now');

        $this->assertSame([440, 0, ['rejected']], [$this->points(), $this->on($order), $this->reasons()]);
        $this->resize($order, 8);
        $this->assertSame(SalesOrder::AWAITING, $order->fresh()->approval_status);
        $this->assertSame([440, 0], [$this->points(), $this->on($order)], 'sent again, it starts without points');
    }

    public function test_a_deleted_order_gives_all_points_back(): void
    {
        $order = $this->withPoints();
        $this->docs->delete($order);

        $this->assertSame([440, ['deleted']], [$this->points(), $this->reasons()]);
    }

    public function test_an_order_lowered_below_its_points_keeps_what_fits(): void
    {
        $order = $this->withPoints(1_600, 1_600);
        $this->resize($order, 5);

        $this->assertSame([832, 768, ['lowered']], [$this->on($order), $this->points(), $this->reasons()]);
        $this->resize($order, 10);
        $this->assertSame([832, 768], [$this->on($order), $this->points()], 'a larger order takes no points by itself');
    }

    public function test_an_order_changed_after_its_approval_waits_again_with_its_points(): void
    {
        $order = $this->accepted($this->withPoints());
        $this->resize($order, 8);

        $this->assertSame([SalesOrder::AWAITING, 100, 340], [$order->fresh()->approval_status, $this->on($order), $this->points()]);
        $this->putOn($order, 120);
        $this->assertSame(320, $this->points());
    }

    public function test_an_order_moved_to_another_customer_gives_the_points_back_to_the_first(): void
    {
        $order = $this->withPoints();
        $other = $this->sampleCustomer(['number' => 'C-00002', 'name' => 'Toko Sinar', 'branch_id' => $this->jakarta->id, 'default_warehouse_id' => $this->gudangJakarta->id, 'sales_user_id' => $this->sales->id, 'marketing_user_id' => $this->marketing->id]);
        $this->revise($order, fn (SalesOrder $order) => $order->update(['customer_id' => $other->id]));

        $this->assertSame([440, 0, ['changed']], [$this->points(), $this->on($order), $this->reasons()]);
        $this->assertSame(0, app(PointWallet::class)->of($other->id)->points);
        $this->assertSame(0, CustomerPointEntry::query()->where('customer_id', $other->id)->count());
    }

    public function test_approval_fixes_the_points(): void
    {
        $order = $this->accepted($this->withPoints());
        $lines = CustomerPointEntry::query()->count();

        $this->assertThrows(fn () => $this->putOn($order, 50), RuntimeException::class);
        $this->assertSame([100, 340, $lines], [$this->on($order), $this->points(), CustomerPointEntry::query()->count()]);
    }

    public function test_an_order_whose_points_changed_while_it_was_being_approved_is_not_approved(): void
    {
        $order = $this->withPoints();
        $once = true;
        ApprovalDecision::creating(function () use ($order, &$once): void {
            if ($once) {
                $once = false;
                $this->putOn($order, 200);
            }
        });

        $this->assertThrows(fn () => $this->accepted($order), RuntimeException::class, 'was changed while it was being approved');
        $this->assertSame(SalesOrder::AWAITING, $order->fresh()->approval_status);
        $this->accepted($order);
        $this->assertSame(SalesOrder::APPROVED, $order->fresh()->approval_status);
    }

    public function test_a_split_order_shares_its_points_by_the_totals(): void
    {
        InventoryAdjustment::query()->get()->each(fn (InventoryAdjustment $adjustment) => $this->docs->delete($adjustment));
        $this->stock($this->gudangJakarta, 6);
        $this->stock($this->gudangSurabaya, 10);
        $order = $this->withPoints(101);
        $splitter = app(OrderSplitter::class);

        [$parent, $sibling] = $splitter->execute($order, $splitter->plan($order), $this->marketing);

        $points = app(OrderPoints::class);
        $this->assertSame([999_000, 666_000], [$parent->total, $sibling->total]);
        $this->assertSame([61, 40], [$points->of($parent)->points, $points->of($sibling)->points]);
        $this->assertSame(101_000, $points->of($parent)->amount() + $points->of($sibling)->amount());
        $this->assertSame(339, $this->points(), 'the split gives and takes nothing');
        $this->assertSame(1, CustomerPointEntry::query()->distinct()->count('lot'));
        $this->assertSame([$this->sales->id], CustomerPointEntry::query()->where('kind', 'used')->distinct()->pluck('created_by')->map(fn ($id): int => (int) $id)->all(), 'used by whoever typed the number');
    }

    public function test_the_pieces_of_a_split_keep_no_more_than_their_totals(): void
    {
        InventoryAdjustment::query()->get()->each(fn (InventoryAdjustment $adjustment) => $this->docs->delete($adjustment));
        $this->stock($this->gudangJakarta, 6);
        $this->stock($this->gudangSurabaya, 10);
        $this->pointsOn(value: 7_000, from: '2026-10-17');
        $order = $this->withPoints(237); // 1.659.000 of 1.665.000
        $splitter = app(OrderSplitter::class);

        [$parent, $sibling] = $splitter->execute($order, $splitter->plan($order), $this->marketing);

        $points = app(OrderPoints::class);
        $this->assertSame([142, 94], [$points->of($parent)->points, $points->of($sibling)->points], '143 points would be worth more than 999.000');
        $this->assertSame(440 - 142 - 94, $this->points());
    }

    public function test_points_on_an_order_come_back_also_while_points_are_off(): void
    {
        $order = $this->withPoints();
        $this->pointsOn(from: '2026-10-17', more: ['enabled' => false]);
        app(ApprovalEngine::class)->reject($order, $this->marketing, 'Not now');

        $this->assertSame([440, 0], [$this->points(), $this->on($order)]);
    }

    public function test_an_order_lowered_while_no_approval_is_asked_keeps_what_fits(): void
    {
        $order = $this->accepted($this->withPoints(1_600, 1_600));
        app(Preferensi::class)->set(PreferensiKey::SalesOrderApproval, false);
        $this->resize($order, 5);

        $this->assertSame([SalesOrder::APPROVED, 832], [$order->fresh()->approval_status, $this->on($order)]);
    }

    public function test_an_order_given_to_another_customer_takes_the_points_of_that_customer(): void
    {
        $order = $this->withPoints();
        $other = $this->sampleCustomer(['number' => 'C-00002', 'name' => 'Toko Sinar', 'branch_id' => $this->jakarta->id, 'default_warehouse_id' => $this->gudangJakarta->id, 'sales_user_id' => $this->sales->id, 'marketing_user_id' => $this->marketing->id]);
        $this->revise($order, fn (SalesOrder $order) => $order->update(['customer_id' => $other->id]));
        $this->customer = $other;
        $this->given(300);

        $this->assertSame(50, $this->putOn($order, 50)->points);
        $this->assertSame([50, 250], [$this->on($order), $this->points()]);
        $this->accepted($order);
        $this->assertSame([50, 250], [$this->on($order), $this->points()]);
        $this->assertSame([], app(UsedPointsCheck::class)->drift());
    }
}
