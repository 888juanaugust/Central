<?php

declare(strict_types=1);

namespace App\Client;

use App\Client\Access\PortalGroupMembership;
use App\Client\Domain\Companies\CompaniesServiceProvider;
use App\Client\Domain\Debt\AcceptanceAging;
use App\Client\Domain\Imports\EmployeeImport;
use App\Client\Domain\Imports\StockReportItems;
use App\Client\Domain\Ops\Alerts\NullSender;
use App\Client\Domain\Ops\Alerts\WhatsAppSender;
use App\Client\Domain\Ops\Backup\BackupCipher;
use App\Client\Domain\Ops\Backup\DatabaseDumper;
use App\Client\Domain\Ops\Backup\FileArchiver;
use App\Client\Domain\Ops\Launch\LaunchReadiness;
use App\Client\Domain\Ops\Security\RecordsAuthEvents;
use App\Client\Domain\Pricing\CentralPrices;
use App\Client\Domain\Stock\Reservations;
use App\Client\Http\CheckInPhotoController;
use App\Client\Http\ExpenseClaimPhotoController;
use App\Client\Http\OpenCompany;
use App\Client\Http\ReturnClaimPhotoController;
use App\Client\Portal\PortalPanelProvider;
use App\Client\Shell\RoleShortcuts;
use App\Client\Site\Http\SiteContentSecurityPolicy;
use App\Client\Site\Http\SiteLocale;
use App\Client\Site\SiteSettings;
use App\Domain\Access\GroupMembership;
use App\Domain\Sales\Contracts\AgingDate;
use App\Domain\Sales\Contracts\Prices;
use App\Filament\Shell\ShortcutSource;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Monolog\Formatter\JsonFormatter;

/**
 * Central's own code lives under app/Client and boots from here, last of
 * all providers, so it can override anything the base registered. What
 * belongs here:
 *
 *  - extra modules (listed in config/client.php under "modules"), each with
 *    its own resources, pages, models, migrations and seeders;
 *  - bindings that replace a base service (bind the interface or class
 *    to Central's implementation in register());
 *  - extra blockers, ledger writers or fulfilment chains, wired in boot()
 *    through the same services the standard modules use (see
 *    App\Modules\ModuleContext);
 *  - Central's translations (lang/<locale>.json), print layouts and the
 *    buyer portal's panel.
 *
 * Never patch a base module in place; override it from here, so the base
 * stays readable as the base (CLAUDE.md, Architecture).
 */
class ClientServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/pricelist.php', 'pricelist');
        $this->mergeConfigFrom(__DIR__.'/config/claims.php', 'claims');
        $this->mergeConfigFrom(__DIR__.'/config/portal.php', 'portal');
        $this->mergeConfigFrom(__DIR__.'/config/site.php', 'site');
        $this->mergeConfigFrom(__DIR__.'/config/orders.php', 'orders');
        $this->mergeConfigFrom(__DIR__.'/config/stock.php', 'stock');
        $this->mergeConfigFrom(__DIR__.'/config/ops.php', 'ops');
        $this->mergeConfigFrom(__DIR__.'/config/points.php', 'points');
        // Several companies, a schema each, sharing the staff logins.
        $this->app->register(CompaniesServiceProvider::class);
        // The buyer portal: a second panel on the customer guard (sub-project 4).
        $this->app->register(PortalPanelProvider::class);
        $this->app->singleton(Reservations::class);
        $this->app->scoped(SiteSettings::class);
        $this->app->scoped(LaunchReadiness::class);
        // Backups: the cipher, the dumper and the archiver read their config when asked for, never earlier.
        $this->app->bind(BackupCipher::class, fn () => BackupCipher::fromConfig());
        $this->app->bind(DatabaseDumper::class, fn () => DatabaseDumper::fromConfig());
        $this->app->bind(FileArchiver::class, fn () => FileArchiver::fromConfig());
        $this->app->bind(ShortcutSource::class, RoleShortcuts::class); // the home's shortcuts, by role
        $this->app->bind(GroupMembership::class, PortalGroupMembership::class); // the Portal group is the Portal user's alone
        // Every selling line is priced by Central's rules: customer deals, the tier, the list in force.
        $this->app->bind(Prices::class, CentralPrices::class);
        // WhatsApp alerts: the sender for the configured provider, none until one is chosen (sub-project 11).
        $this->app->bind(WhatsAppSender::class, fn () => match (trim((string) config('ops.whatsapp.provider'))) {
            default => new NullSender,
        });
        // The security log: one JSON line per sign-in event, read by CrowdSec and shipped off the box.
        // Defined here rather than in config/logging.php, which stays the base's.
        if (! config()->has('logging.channels.'.RecordsAuthEvents::CHANNEL)) {
            config()->set('logging.channels.'.RecordsAuthEvents::CHANNEL, [
                'driver' => 'daily',
                'path' => storage_path('logs/security.log'),
                'level' => 'info',
                'days' => 30,
                'formatter' => JsonFormatter::class,
                'replace_placeholders' => true,
            ]);
        }
        // Kept files are written by the web server (www-data) and read by the app user (central, in group www-data)
        // for backups, and the other way round for exports the workers write: private stays out of reach of every
        // other account, but open to the group. Defined here rather than in config/filesystems.php, the base's.
        if (! config()->has('filesystems.disks.local.permissions')) {
            config()->set('filesystems.disks.local.permissions', [
                'file' => ['public' => 0664, 'private' => 0660],
                'dir' => ['public' => 0775, 'private' => 0770],
            ]);
        }
        $this->app->bind(AgingDate::class, AcceptanceAging::class); // an invoice ages from the delivery of its goods
        // Employees import in the layout of the previous system's employee list (Karyawan → Import).
        $this->app->bind('imports.employees', EmployeeImport::class);
        // The items import also reads the previous system's stock report per warehouse as it stands.
        $this->app->tag([StockReportItems::class], 'imports.layouts.items');
    }

    public function boot(): void
    {
        // Every notification stays on screen until it is closed: none fades while someone reads elsewhere.
        Notification::configureUsing(fn (Notification $notification) => $notification->persistent());

        // A table's filter button carries its count only while a filter is on. Filament draws the count whatever it
        // is, so at nought a utility class takes it off the button (both panels' themes build it: the admin theme
        // scans this folder, and the portal's imports the admin's). The button's name stays the base's.
        Action::configureUsing(function (Action $action): void {
            if ($action->getName() === 'openFilters') {
                $action->extraAttributes(fn (Action $action): array => ['class' => ($action->getTable()?->getActiveFiltersCount() ?? 0) > 0 ? null : '[&_.fi-icon-btn-badge-ctn]:hidden'], merge: true);
            }
        });

        // A number field that starts at zero is zero again when someone empties it: its column takes no null, so the
        // save would fail. A locked field is left alone (a cost hidden from the user must never be saved as zero).
        TextInput::configureUsing(fn (TextInput $input) => $input->mutateDehydratedStateUsing(
            fn (TextInput $component, mixed $state): mixed => blank($state) && ! $component->isDisabled()
                && is_numeric($default = $component->getDefaultState()) && (float) $default === 0.0 ? 0 : $state,
        ));

        // Every sign-in attempt on either guard is audited and logged for the security watch.
        Event::subscribe(RecordsAuthEvents::class);

        // One bell in the staff topbar, the approvals; the reminders open from the user menu, under Profile.
        FilamentView::registerRenderHook(
            PanelsRenderHook::USER_MENU_PROFILE_AFTER,
            fn (): string => Filament::getCurrentPanel()?->getId() === 'admin' && Filament::getCurrentPanel()->hasDatabaseNotifications()
                ? view('client.shell.notifications-item')->render() : '',
        );

        // The public site (sub-project 5), registered once the application has
        // booted, after the base's routes/web.php. The base sends "/" to the panel
        // with Route::redirect, on every verb; the site's "/" is GET only. Without
        // a route cache the later one wins, but the compiled matcher that
        // `php artisan optimize` caches takes the first, so the redirect would win
        // in production. It is dropped here, before the site is added: "/" is the
        // landing page with or without the cache.
        $this->app->booted(function (): void {
            if ($this->app->routesAreCached()) {
                return;
            }
            $router = $this->app->make(Router::class);
            $kept = new RouteCollection;
            foreach ($router->getRoutes()->getRoutes() as $route) {
                if ($route->uri() !== '/') {
                    $kept->add($route);
                }
            }
            $router->setRoutes($kept);

            // The public site is Javaindo's: always the home company.
            Route::middleware(['web', OpenCompany::class.':'.OpenCompany::HOME, SiteLocale::class, SiteContentSecurityPolicy::class])->group(__DIR__.'/routes/site.php');

            // A buyer's photo on a return claim, for staff: a signed link from the claim's page, the right checked again.
            Route::middleware(['web', 'signed'])->get('/admin/return-claim-photos/{photo}', ReturnClaimPhotoController::class)
                ->whereNumber('photo')->name('client.return-claim-photo');
            // A receipt photo on an expense claim, the same way.
            Route::middleware(['web', 'signed'])->get('/admin/expense-claim-photos/{photo}', ExpenseClaimPhotoController::class)
                ->whereNumber('photo')->name('client.expense-claim-photo');
            // A photo of the visit on a check-in, the same way.
            Route::middleware(['web', 'signed'])->get('/admin/check-in-photos/{photo}', CheckInPhotoController::class)
                ->whereNumber('photo')->name('client.check-in-photo');
        });
    }
}
