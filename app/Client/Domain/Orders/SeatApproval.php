<?php

declare(strict_types=1);

namespace App\Client\Domain\Orders;

use App\Client\Domain\Authorization\OwnersCall;
use App\Client\Domain\Pricing\BelowCost;
use App\Client\Domain\Pricing\PriceSnapshots;
use App\Client\Domain\Stock\Reservations;
use App\Client\Domain\Teams\TeamAssigner;
use App\Domain\Approval\ApprovalType;
use App\Domain\Sales\OrderApproval;
use App\Models\Approval\ApprovalRequest;
use App\Models\Sales\SalesOrder;
use App\Models\User;
use RuntimeException;

/**
 * Central's approval of a sales order, on the base's engine: the customer's
 * marketing seat or an administrator decides (a customer with no seat yet
 * follows the base's approval rules), every line must have a price in force,
 * the base's credit check runs, the lines are stamped with why they got
 * their price, and the reservations ledger follows the decision.
 */
final class SeatApproval
{
    public static function type(): ApprovalType
    {
        $base = OrderApproval::type();

        return new ApprovalType(
            model: SalesOrder::class,
            transactionType: $base->transactionType,
            enabled: $base->enabled,
            requiredWithoutRule: $base->requiredWithoutRule,
            beforeApprove: function (SalesOrder $order, User $approver) use ($base): void {
                self::assertSeat($order, $approver);
                app(PriceSnapshots::class)->assertPriced($order);
                self::assertNotBelowCost($order, $approver);
                ($base->beforeApprove)($order, $approver);
                app(OrderSplitter::class)->assertNotScattered($order);
            },
            changed: function (SalesOrder $order, ?ApprovalRequest $request, ?User $actor) use ($base): void {
                ($base->changed)($order, $request, $actor);
                if ($request?->status === ApprovalRequest::APPROVED) {
                    app(PriceSnapshots::class)->stamp($order);
                }
                app(Reservations::class)->sync($order->fresh(), $request);
            },
            settledBefore: $base->settledBefore,
        );
    }

    /** A sale below cost is the Owner's to approve, whoever holds the seat. */
    public static function assertNotBelowCost(SalesOrder $order, User $approver): void
    {
        if (! self::mayApproveBelowCost($order, $approver)) {
            throw new RuntimeException(__(':number sells below cost; only the Owner approves a sale below cost.', ['number' => $order->number]));
        }
    }

    /** Whether the cost rule lets the user approve: the Owner, else an order not below cost or priced by the Owner. */
    public static function mayApproveBelowCost(SalesOrder $order, User $approver): bool
    {
        // The Owner's own entry or last change priced it: the seat may approve what the Owner already chose.
        return $approver->isAdministrator() || OwnersCall::byOwner($order) || app(BelowCost::class)->ofDocument($order) === [];
    }

    public static function assertSeat(SalesOrder $order, User $approver): void
    {
        if (! self::holdsSeat($order, $approver)) {
            throw new RuntimeException(__('Only :name\'s marketing seat or an administrator approves this order.', ['name' => $order->customer?->name]));
        }
    }

    /** Whether the seat rule lets the user approve: the customer's marketing seat or an administrator; anyone when the customer has no seat. */
    public static function holdsSeat(SalesOrder $order, User $approver): bool
    {
        // loadMissing, because lazy loading is refused when the waiting list reads several orders.
        $customer = $order->loadMissing('customer')->customer;

        return $customer?->marketing_user_id === null || TeamAssigner::holdsApprovalSeat($approver, $customer);
    }
}
