<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Domain\Points\PointSettings;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\TeamCustomer;
use App\Domain\Shared\RecordInUse;
use App\Models\Sales\Customer;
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
        return [];
    }

    public static function boot(ModuleContext $context): void
    {
        $context->app->scoped(PointSettings::class);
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
