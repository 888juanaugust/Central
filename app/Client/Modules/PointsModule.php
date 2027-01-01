<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointsDecisions;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointSettlements;
use App\Client\Domain\Points\PointsOnPrint;
use App\Client\Domain\Points\PointsOnStatement;
use App\Client\Domain\Points\PointsWatch;
use App\Client\Domain\Points\SpentPoints;
use App\Client\Filament\Support\PointsOnPages;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\PointSettlement;
use App\Client\Models\TeamCustomer;
use App\Client\Screens\CentralScreen;
use App\Domain\Posting\Blockers\SettledBlocker;
use App\Domain\Reports\TradeReports;
use App\Domain\Shared\RecordInUse;
use App\Models\Approval\ApprovalRequest;
use App\Models\GeneralLedger\DocumentRevision;
use App\Models\GeneralLedger\Posting;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesReturn;
use App\Modules\BaseModule;
use App\Modules\ModuleContext;
use Illuminate\Support\Facades\View;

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

    public static function morphMap(): array
    {
        return ['point_settlement' => PointSettlement::class];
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
        // They pay its invoices, and come back with the goods: a settlement beside each document is worked out again once it is saved, and when it is decided.
        $settlements = fn (): PointSettlements => $context->app->make(PointSettlements::class);
        foreach (['sales_invoice' => SalesInvoice::class, 'sales_return' => SalesReturn::class] as $alias => $model) {
            DocumentRevision::created(function (DocumentRevision $revision) use ($alias, $model, $settlements): void {
                if ($revision->document_type === $alias && $revision->action !== 'deleted' && ($document = $model::query()->find($revision->document_id)) !== null) {
                    $settlements()->follow($document);
                }
            });
            PointsDecisions::listen($context->approvals, $model, fn (SalesInvoice|SalesReturn $document) => $settlements()->follow($document));
            $model::deleting(fn (SalesInvoice|SalesReturn $document) => $settlements()->withdraw($document));
        }
        PointsOnPages::register();
        View::composer('print.document', PointsOnPrint::class);
        SettledBlocker::followedBy('point_settlement');
        TradeReports::alsoOnStatement(self::key(), PointsOnStatement::entries(...));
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
