<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointsDecisions;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointsWatch;
use App\Client\Domain\Points\SpentPoints;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\TeamCustomer;
use App\Client\Screens\CentralScreen;
use App\Domain\Shared\RecordInUse;
use App\Models\Approval\ApprovalRequest;
use App\Models\GeneralLedger\Posting;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesOrder;
use App\Modules\BaseModule;
use App\Modules\ModuleContext;

/**
 * Customer points: what a shop earns by paying its invoices on time, one
 * balance for every company. The module is always on; the points themselves
 * are switched on by the Owner's own settings, dated, for all companies at once.
 */
final class PointsModule extends BaseModule
{
    public static function key(): string
    {
        return 'central-points';
    }

    public static function menuKeys(): array
    {
        return [CentralScreen::CustomerPoints];
    }

    public static function boot(ModuleContext $context): void
    {
        $context->app->scoped(PointSettings::class);
        // Registered after the settlement ledger: a receipt's allocations are written when its invoices are read.
        $context->postings->extend(fn (Posting $posting) => $context->app->make(PointsWatch::class)->touched($posting));
        $context->postings->onUnpost(fn (Posting $posting) => $context->app->make(PointsWatch::class)->touched($posting));
        // Points on an order follow its approval. This module stands after Central's orders, so their own type is the one extended.
        PointsDecisions::listen($context->approvals, SalesOrder::class, fn (SalesOrder $order, ?ApprovalRequest $request) => $context->app->make(OrderPoints::class)->decided($order, $request));
        SalesOrder::deleting(fn (SalesOrder $order) => $context->app->make(OrderPoints::class)->keepAtMost($order, 0, SpentPoints::DELETED));
        // A customer with a history of points is kept, in every company: the history names it by its id alone.
        foreach ([Customer::class, TeamCustomer::class] as $model) {
            $model::deleting(function (Customer $customer): void {
                if (CustomerPointEntry::query()->where('customer_id', $customer->getKey())->exists()) {
                    throw new RecordInUse($customer, [__('Customer Points')]);
                }
            });
        }
    }
}
