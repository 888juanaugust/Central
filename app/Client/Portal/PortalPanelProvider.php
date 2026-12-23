<?php

declare(strict_types=1);

namespace App\Client\Portal;

use App\Client\Http\OpenCompany;
use App\Client\Models\CustomerUser;
use App\Client\Portal\Domain\CreditStrip;
use App\Client\Portal\Filament\Pages\EditPortalProfile;
use App\Client\Portal\Filament\Pages\Home;
use App\Client\Portal\Http\DocumentController;
use App\Client\Portal\Http\EndInactiveBuyerSessions;
use App\Client\Portal\Http\PortalBrand;
use App\Client\Portal\Http\PortalLocale;
use App\Client\Site\Copy;
use App\Domain\Audit\Auditor;
use App\Filament\Support\InitialsAvatar;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

/**
 * The buyer portal: a second panel at /portal for the company's customers,
 * on the customer guard, built from the same tokens and typeface as the
 * workspace but not the workspace — a sidebar, a top bar, the buyer's own pages.
 */
class PortalPanelProvider extends PanelProvider
{
    public const ID = 'portal';

    public function boot(): void
    {
        // A deactivated buyer is signed out before the panel's own check would only refuse them (as the base does for staff).
        $kernel = $this->app->make(Kernel::class);
        if (method_exists($kernel, 'getMiddlewarePriority')) {
            $priority = $kernel->getMiddlewarePriority();
            $at = array_search(AuthenticatesRequests::class, $priority, true);
            if ($at !== false && ! in_array(EndInactiveBuyerSessions::class, $priority, true)) {
                array_splice($priority, $at, 0, [EndInactiveBuyerSessions::class]);
                $kernel->setMiddlewarePriority($priority);
            }
        }

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof CustomerUser) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
        // A buyer setting or resetting their password is on the record, with nobody as the actor.
        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            if ($event->user instanceof CustomerUser) {
                Auditor::log('portal_password_reset', $event->user, null, ['email' => $event->user->email]);
            }
        });
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id(self::ID)
            ->path('portal')
            ->authGuard('customer')
            ->authPasswordBroker('customer_users')
            ->login()
            ->passwordReset()
            ->profile(EditPortalProfile::class, isSimple: true)
            ->defaultAvatarProvider(InitialsAvatar::class)
            // Customers see the trading name (Javaindo), never the staff system's.
            ->brandName(fn (): string => Copy::shortName().' · '.__('Portal'))
            // The menu shows the trading name beside the mark; the sign-in, password and profile pages show the mark alone.
            ->brandLogo(fn (): View => self::hasShell()
                ? AdminPanelProvider::brand(Copy::shortName(), named: true)
                : AdminPanelProvider::brand(Copy::shortName().' · '.__('Portal')))
            ->brandLogoHeight('1.75rem')
            ->favicon(fn (): string => asset((string) config('client.theme.logo', 'images/logo.svg')))
            ->colors(array_merge([
                'primary' => '#4467d3',
                'gray' => Color::Slate,
                'success' => '#166534',
                'warning' => '#8a5a00',
                'danger' => '#a11d1d',
                'info' => '#4467d3',
            ], array_filter((array) config('client.theme.colors', []))))
            ->font('Geist Variable', provider: LocalFontProvider::class)
            ->monoFont('Geist Mono Variable', provider: LocalFontProvider::class)
            ->viteTheme('resources/css/filament/portal/theme.css')
            ->darkMode(true)
            ->defaultThemeMode(ThemeMode::Light)
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(Width::SevenExtraLarge)
            ->spa()
            ->databaseTransactions()
            ->discoverResources(in: app_path('Client/Portal/Filament/Resources'), for: 'App\Client\Portal\Filament\Resources')
            ->discoverPages(in: app_path('Client/Portal/Filament/Pages'), for: 'App\Client\Portal\Filament\Pages')
            ->discoverWidgets(in: app_path('Client/Portal/Filament/Widgets'), for: 'App\Client\Portal\Filament\Widgets')
            ->pages([Home::class])
            ->authenticatedRoutes(function (): void {
                // A buyer's document as a PDF, from a signed link only (PortalDocuments::url).
                Route::get('/document/{alias}/{id}', DocumentController::class)->whereNumber('id')->middleware('signed')->name('document');
            })
            // Above every page: the buyer's free credit, what they owe and what is on order, and the aging banner when it applies.
            ->renderHook(PanelsRenderHook::PAGE_START, fn (): View|string => ($buyer = auth('customer')->user()) instanceof CustomerUser && $buyer->customer
                ? view('client.portal.credit-strip', ['strip' => app(CreditStrip::class)->of($buyer->customer)])
                : '')
            // The bar says where the buyer is and who they are; the menu's foot folds it.
            ->renderHook(PanelsRenderHook::TOPBAR_START, fn (): View|string => self::hasShell() ? view('client.portal.shell.crumb') : '')
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): View|string => self::hasShell() ? view('client.portal.shell.user-id') : '')
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): View|string => self::hasShell() ? view('client.portal.shell.menu-foot') : '')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                // The portal is Javaindo's: the home company, before a buyer's login is read.
                OpenCompany::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->middleware([OpenCompany::class, EndInactiveBuyerSessions::class, PortalLocale::class, PortalBrand::class], isPersistent: true)
            ->authMiddleware([Authenticate::class], isPersistent: true);
    }

    /**
     * A signed-in buyer on a page with the menu and the bar: not the sign-in, password or profile pages. A component
     * updating on its own asks on Livewire's route, so the answer comes from the route of the page it stands on.
     */
    private static function hasShell(): bool
    {
        if (! auth('customer')->user() instanceof CustomerUser) {
            return false;
        }

        $page = Livewire::isLivewireRequest()
            ? rescue(fn () => Route::getRoutes()->match(Request::create('/'.ltrim(Livewire::originalPath(), '/'))), null, false)
            : request()->route();

        return ! $page?->named('filament.'.self::ID.'.auth.*');
    }
}
