<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Access\CentralGroups;
use App\Client\Console\SalespeopleCommand;
use App\Client\Domain\Sales\SalesPeople;
use App\Client\Screens\CentralScreen;
use App\Models\User;
use App\Modules\BaseModule;
use App\Modules\ModuleContext;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Salespeople as logins: every Sales login is a salesperson (Penjual) its
 * lines, commission and targets can name, and each sales or marketing seat
 * reads its own receivables and sales on My Sales, and its own sales in
 * charts on the Sales Report. Always on.
 */
final class SalespeopleModule extends BaseModule
{
    public static function key(): string
    {
        return 'central-salespeople';
    }

    public static function menuKeys(): array
    {
        return [CentralScreen::MySales, CentralScreen::SalesReport];
    }

    public static function boot(ModuleContext $context): void
    {
        // A Sales login saved active or inactive keeps its salesperson in step (the nightly run catches group changes).
        User::saved(function (User $user) use ($context): void {
            if (CentralGroups::isMember($user, CentralGroups::SALES)) {
                $context->app->make(SalesPeople::class)->forUser($user);
            }
        });
    }

    public static function commands(): array
    {
        return [SalespeopleCommand::class];
    }

    public static function schedule(Schedule $schedule): void
    {
        $schedule->command('central:salespeople')->dailyAt('06:40')->withoutOverlapping()->onOneServer();
    }
}
