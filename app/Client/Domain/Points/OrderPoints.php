<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Audit\Auditor;
use App\Domain\Currency\Currencies;
use App\Domain\Posting\DocumentRepository;
use App\Domain\Shared\Format;
use App\Models\Approval\ApprovalRequest;
use App\Models\Sales\SalesOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A customer's points on an order: who may put them there, when and how many.
 * They leave the balance at once and change no amount of the order; what the
 * shop pays less is worked out from their number and the value of the day.
 */
final class OrderPoints
{
    public function __construct(
        private readonly SpentPoints $spent,
        private readonly PointLedger $ledger,
        private readonly PointWallet $wallet,
        private readonly PointSettings $settings,
        private readonly ApprovalEngine $approvals,
        private readonly DocumentRepository $documents,
        private readonly HakAkses $rights,
    ) {}

    public function of(SalesOrder $order): PointsOnOrder
    {
        $id = (int) $order->getKey();

        return $this->spent->on([$id])[$id];
    }

    /** The highest number the order takes now: what the shop has, those already on it included, and no more than the order costs. */
    public function most(SalesOrder $order): int
    {
        $now = $this->of($order);

        return max(0, min($this->within($order, $now), $this->fitting($order, $this->value($now))));
    }

    /**
     * Makes the number of points on a waiting order what someone typed. Only the difference is written while a point
     * keeps its value; after the Owner changed the value the whole number counts at the new one. The approval starts
     * again, and whoever typed the number does not give it.
     */
    public function set(SalesOrder $order, int $points, User $by): PointsOnOrder
    {
        return DB::transaction(function () use ($order, $points, $by): PointsOnOrder {
            // Held in the order an approval holds them: its request, the order, the customer's points.
            ApprovalRequest::query()->active()->where('approvable_type', $order->getMorphClass())->where('approvable_id', $order->getKey())->lockForUpdate()->first();
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->getKey());
            $this->assertMayChange($order, $by);
            $this->ledger->lock((int) $order->customer_id);

            $now = $this->of($order);
            $value = $this->value($now);
            $this->assertNumber($order, $points, $now, $value);
            if ($points === $now->points && ($points === 0 || $value === $now->value)) {
                return $now;
            }
            $keeps = $value === $now->value ? $now->points : 0;
            if ($now->points > min($keeps, $points)) {
                $this->spent->giveBack($order, $now->points - min($keeps, $points), $order, SpentPoints::CHANGED);
            }
            if ($points > $keeps) {
                $this->spent->use($order, $points - $keeps, $value, $by);
            }
            $after = $this->of($order);
            $this->approvals->forget($order);
            $this->approvals->sync($order)?->forceFill(['edited_by' => $by->getKey()])->save();
            Auditor::log('order_points_changed', $order, $order->number, ['before' => ['points' => $now->points, 'value' => $now->value], 'after' => ['points' => $after->points, 'value' => $after->value]], userId: (int) $by->getKey());

            return $after;
        });
    }

    private function assertMayChange(SalesOrder $order, User $by): void
    {
        if (! $this->settings->isOn()) {
            throw new RuntimeException(__('Customer points are switched off.'));
        }
        if (! $this->rights->allows($by, MenuKey::SalesOrders, Hak::Update)) {
            throw new RuntimeException(__('Changing the points on an order takes the right to edit sales orders.'));
        }
        if ($order->approval_status !== SalesOrder::AWAITING || $this->approvals->status($order) !== ApprovalRequest::AWAITING) {
            throw new RuntimeException(__('Points are put on an order only while it waits for approval.'));
        }
        if (Currencies::isForeignModel($order)) {
            throw new RuntimeException(__('Points cannot be used on an order in a foreign currency.'));
        }
        $this->documents->beforeUpdate($order); // the branch, and whose order it is, as for any edit
    }

    private function assertNumber(SalesOrder $order, int $points, PointsOnOrder $now, ?int $value): void
    {
        if ($points < 0) {
            throw new RuntimeException(__('The number of points is zero or more.'));
        }
        if ($points < $now->taken) {
            throw new RuntimeException(__('The invoices of :number already use :points points.', ['number' => $order->number, 'points' => Format::number($now->taken)]));
        }
        $within = max(0, $this->within($order, $now));
        if ($points > $within) {
            throw new RuntimeException(__('The customer has :points points for this order: no more than that can be used.', ['points' => Format::number($within)]));
        }
        $fitting = $this->fitting($order, $value);
        if ($points > $fitting) {
            throw new RuntimeException(__(':number takes at most :points points: more would be worth more than the order.', ['number' => $order->number, 'points' => Format::number($fitting)]));
        }
    }

    /** What the shop has for this order: its balance, and the points already on it. */
    private function within(SalesOrder $order, PointsOnOrder $now): int
    {
        return $this->wallet->of((int) $order->customer_id)->points + $now->points;
    }

    /** How many points the order's total has room for. */
    private function fitting(SalesOrder $order, ?int $value): int
    {
        return $value === null || $value <= 0 ? 0 : intdiv((int) $order->total, $value);
    }

    /** What a point is worth on the order now: today's value, or the one it already pays an invoice with; null while points are off. */
    private function value(PointsOnOrder $now): ?int
    {
        $terms = $this->settings->on(today());

        return $terms === null || ! $terms->enabled ? null : ($now->taken > 0 ? $now->value : $terms->valuePerPoint);
    }
}
