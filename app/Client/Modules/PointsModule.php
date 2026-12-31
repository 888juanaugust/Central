<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Domain\Points\PointSettings;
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
    }
}
