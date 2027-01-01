<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Domain\Orders\OrderSplitter;
use App\Client\Models\CustomerUser;
use App\Client\Portal\PortalActor;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Audit\Auditor;
use App\Domain\Currency\Currencies;
use App\Domain\Posting\DocumentRepository;
use App\Domain\Shared\Format;
use App\Domain\Shared\PlainError;
use App\Models\Approval\ApprovalRequest;
use App\Models\Sales\SalesOrder;
use App\Models\User;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A customer's points on an order: who may put them there, when and how many.
 * Staff do it with the right to change the order, the shop itself on any
 * order of its own. They leave the balance at once and change no amount of
 * the order; what the shop pays less is worked out from their number and the
 * value of the day.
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
        private readonly InvoicedOrders $invoiced,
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

    /** What one point is worth on the order when a number is typed now; null while points are switched off. */
    public function worth(SalesOrder $order): ?int
    {
        return $this->value($this->of($order));
    }

    /** Why this user, or this buyer of the shop, cannot change the points on the order now, or cannot make them this number; null when nothing stands in the way. */
    public function refusal(SalesOrder $order, User|CustomerUser $by, ?int $points = null): ?string
    {
        try {
            $this->assertMayChange($order, $by);
            if ($points !== null) {
                $now = $this->of($order);
                $value = $this->value($now);
                if (! $this->stands($points, $now, $value)) {
                    $this->assertNumber($order, $points, $now, $value, $by);
                }
            }
        } catch (RuntimeException $e) {
            return PlainError::text($e);
        }

        return null;
    }

    /**
     * Makes the number of points on a waiting order what someone of the staff typed. The approval starts again, and
     * whoever typed the number does not give it.
     */
    public function set(SalesOrder $order, int $points, User $by): PointsOnOrder
    {
        return $this->change($order, $points, $by, function (SalesOrder $order) use ($by): void {
            $this->approvals->forget($order);
            $this->approvals->sync($order)?->forceFill(['edited_by' => $by->getKey()])->save();
        });
    }

    /**
     * Makes the number of points on a waiting order what the shop typed in the portal, written in the Portal user's
     * name. The approval goes on as it was: the shop approves nothing, and the order itself did not change.
     */
    public function exchange(SalesOrder $order, int $points, CustomerUser $buyer): PointsOnOrder
    {
        return PortalActor::run(fn (): PointsOnOrder => $this->change($order, $points, $buyer));
    }

    /**
     * Only the difference is written while a point keeps its value; after the Owner changed the value the whole number
     * counts at the new one.
     *
     * @param  (Closure(SalesOrder): void)|null  $then  what else follows from a change, inside the same transaction
     */
    private function change(SalesOrder $order, int $points, User|CustomerUser $by, ?Closure $then = null): PointsOnOrder
    {
        return DB::transaction(function () use ($order, $points, $by, $then): PointsOnOrder {
            // Held in the order an approval holds them: its request, the order, the customer's points.
            ApprovalRequest::query()->active()->where('approvable_type', $order->getMorphClass())->where('approvable_id', $order->getKey())->lockForUpdate()->first();
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->getKey());
            $this->assertMayChange($order, $by);
            $this->ledger->lock((int) $order->customer_id);

            $now = $this->of($order);
            $value = $this->value($now);
            if ($this->stands($points, $now, $value)) {
                return $now;
            }
            $this->assertNumber($order, $points, $now, $value, $by);
            $keeps = $value === $now->value ? $now->points : 0;
            if ($now->points > min($keeps, $points)) {
                $this->spent->giveBack($order, $now->points - min($keeps, $points), $order, SpentPoints::CHANGED);
            }
            if ($points > $keeps) {
                $this->spent->use($order, $points - $keeps, $value, $by instanceof User ? $by : null);
            }
            $after = $this->of($order);
            if ($then !== null) {
                $then($order);
            }
            Auditor::log('order_points_changed', $order, $order->number, [
                ...($by instanceof CustomerUser ? ['buyer' => $by->email] : []),
                'before' => ['points' => $now->points, 'value_per_point' => $now->value], 'after' => ['points' => $after->points, 'value_per_point' => $after->value],
            ], userId: $by instanceof User ? (int) $by->getKey() : null);

            return $after;
        });
    }

    /**
     * What becomes of the points when the order's request opens or is decided, whether points are switched on or off.
     * A decision on a request that was replaced meanwhile is refused, which undoes the whole approval.
     */
    public function decided(SalesOrder $order, ?ApprovalRequest $request): void
    {
        if ($request !== null && $this->approvals->current($order)?->id !== $request->id) {
            throw new RuntimeException(__(':number was changed while it was being approved. Look at it again.', ['number' => $order->number]));
        }
        if (! OrderSplitter::isExecuting()) { // the pieces share the points once all of them are approved
            $this->follow($order);
        }
    }

    /**
     * Gives back the points the order cannot keep as it stands: all of them once it is rejected or another customer's,
     * those its total has no room for, and, once all goods of an approved order are on invoices, those they did not
     * need. What its invoices took always stays.
     *
     * @param  bool  $invoiced  whether its invoices stay: the goods of one that goes are to be invoiced again
     */
    public function follow(SalesOrder $order, bool $invoiced = true): void
    {
        $now = $this->of($order);
        if ($now->points === 0) {
            return;
        }
        $status = $this->approvals->status($order);
        [$stays, $reason] = match (true) {
            $this->spent->customersOf($order) !== [(int) $order->customer_id], Currencies::isForeignModel($order) => [0, SpentPoints::CHANGED],
            $status === ApprovalRequest::REJECTED => [0, SpentPoints::REJECTED],
            $invoiced && $status === ApprovalRequest::APPROVED && $now->open() > 0 && $this->invoiced->isWhole($order) => [0, SpentPoints::INVOICED],
            default => [$this->fitting($order, $now->value), SpentPoints::LOWERED],
        };
        $this->keepAtMost($order, $stays, $reason);
    }

    /** Gives back what is on the order above a number, never what its invoices took. */
    public function keepAtMost(SalesOrder $order, int $points, string $reason): void
    {
        DB::transaction(function () use ($order, $points, $reason): void {
            array_map($this->ledger->lock(...), $this->spent->customersOf($order));
            $now = $this->of($order);
            $stays = max($points, $now->taken);
            if ($now->points > $stays) {
                $this->spent->giveBack($order, $now->points - $stays, $order, $reason);
            }
        });
    }

    /**
     * Shares an order's points among the pieces it was split into, by their totals; the odd points stay on the order.
     *
     * @param  list<SalesOrder>  $pieces  the order itself among them
     */
    public function share(SalesOrder $order, array $pieces): void
    {
        DB::transaction(function () use ($order, $pieces): void {
            array_map($this->ledger->lock(...), $this->spent->customersOf($order));
            $now = $this->of($order);
            $all = array_sum(array_map(fn (SalesOrder $piece): int => (int) $piece->total, $pieces));
            if ($now->points === 0 || $all <= 0) {
                return;
            }
            foreach ($pieces as $piece) {
                $part = $piece->is($order) ? 0 : BigInteger::of($now->open())->multipliedBy((int) $piece->total)->dividedBy($all, RoundingMode::Floor)->toInt();
                if ($part > 0) {
                    $this->spent->move($order, $piece, $part);
                }
            }
            foreach ($pieces as $piece) {
                $this->keepAtMost($piece, $this->fitting($piece, $now->value), SpentPoints::LOWERED);
            }
        });
    }

    private function assertMayChange(SalesOrder $order, User|CustomerUser $by): void
    {
        if (! $this->settings->isOn()) {
            throw new RuntimeException(__('Customer points are switched off.'));
        }
        if ($by instanceof CustomerUser) {
            $this->assertTheirs($order, $by);
        } elseif (! $this->rights->allows($by, MenuKey::SalesOrders, Hak::Update)) {
            throw new RuntimeException(__('Changing the points on an order takes the right to edit sales orders.'));
        }
        if ($order->approval_status !== SalesOrder::AWAITING || $this->approvals->status($order) !== ApprovalRequest::AWAITING) {
            throw new RuntimeException(__('Points are put on an order only while it waits for approval.'));
        }
        if (Currencies::isForeignModel($order)) {
            throw new RuntimeException(__('Points cannot be used on an order in a foreign currency.'));
        }
        if ($by instanceof User) {
            $this->documents->beforeUpdate($order); // the branch, and whose order it is, as for any edit
        }
    }

    /** The shop changes the points on its own orders only, while its login and its account are open. */
    private function assertTheirs(SalesOrder $order, CustomerUser $buyer): void
    {
        if ((int) $order->customer_id !== (int) $buyer->customer_id) {
            throw new RuntimeException(__('That order is not yours.'));
        }
        if (! $buyer->is_active) {
            throw new RuntimeException(__('This login is deactivated.'));
        }
        if (! $buyer->customer?->is_active) {
            throw new RuntimeException(__('This account cannot order: the customer is not active.'));
        }
    }

    /** Whether the order already has this number at what a point is worth now: typed again it changes nothing, whatever became of the balance. */
    private function stands(int $points, PointsOnOrder $now, ?int $value): bool
    {
        return $points === $now->points && ($points === 0 || $value === $now->value);
    }

    private function assertNumber(SalesOrder $order, int $points, PointsOnOrder $now, ?int $value, User|CustomerUser $by): void
    {
        if ($points < 0) {
            throw new RuntimeException(__('The number of points is zero or more.'));
        }
        if ($points < $now->taken) {
            throw new RuntimeException(__('The invoices of :number already use :points points.', ['number' => $order->number, 'points' => Format::number($now->taken)]));
        }
        $within = max(0, $this->within($order, $now));
        if ($points > $within) {
            $has = ['points' => Format::number($within)];
            throw new RuntimeException($by instanceof User
                ? __('The customer has :points points for this order: no more than that can be used.', $has)
                : __('You have :points points for this order: no more than that can be used.', $has));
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
