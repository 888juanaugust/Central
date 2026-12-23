<?php

namespace App\Providers\Filament;

use App\Client\Filament\Companies\ChooseCompany;
use App\Client\Http\OpenCompany;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Shared\Format;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Workspace;
use App\Filament\Shell\ScreenSearch;
use App\Filament\Support\InitialsAvatar;
use App\Filament\Support\SafeDelete;
use App\Filament\Support\SideTabIcons;
use App\Filament\Widgets\CompanyPulse;
use App\Http\Controllers\A1SlipController;
use App\Http\Controllers\PrintController;
use App\Http\Middleware\EndInactiveSessions;
use App\Http\Middleware\EnforceAccessWindow;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\SetLocale;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\LocalFontProvider;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\View\View;

/**
 * The one panel. Its look is docs/design/DESIGN.md (tokens in
 * resources/css/filament/admin/theme.css), its colours overridable per client
 * in config/client.php. Its shell is the workspace: a named menu of the ten
 * module groups (App\Filament\Modul), a tile menu per group, and every
 * screen opened as a live tab (App\Filament\Pages\Workspace). Forms show
 * their tabs as icons down the left side. The brand is the company's name
 * once set in Preferences, else the app name.
 */
class AdminPanelProvider extends PanelProvider
{
    /**
     * The staff panel's name: the client's staff name when it sets one (config/client.php
     * names.staff), else the company's name from Preferences, else the app name; never fails,
     * the login page needs it before anything else works.
     */
    public static function brandName(): string
    {
        $staff = trim((string) config('client.names.staff', ''));
        if ($staff !== '') {
            return $staff;
        }

        $company = rescue(fn () => (string) app(Preferensi::class)->get(PreferensiKey::CompanyName), '', false);

        return trim($company) !== '' ? $company : (string) config('app.name');
    }

    /** The company's mark for a panel's header; the name beside it is for screen readers alone unless it is to be shown. */
    public static function brand(string $name, bool $named = false): View
    {
        return view('filament.shell.brand', [
            'logo' => (string) config('client.theme.logo', 'images/logo.svg'),
            'logoDark' => (string) config('client.theme.logo_dark', ''),
            'name' => $name,
            'named' => $named,
        ]);
    }

    public function boot(): void
    {
        // Form tabs stand down the left side as icons; the status tabs above a list stay on top.
        Tabs::configureUsing(fn (Tabs $tabs) => $tabs->vertical(fn (Tabs $component): bool => blank($component->getLivewireProperty())));
        Tab::configureUsing(fn (Tab $tab) => $tab
            ->icon(fn (Tab $component) => SideTabIcons::for((string) $component->getLabel()))
            ->extraAttributes(fn (Tab $component): array => ['title' => (string) $component->getLabel()], merge: true));

        // A record something else still uses is refused with where it is used, never a database error.
        // (Documents set their own ->using(), through the document repository, which refuses the same way.)
        DeleteAction::configureUsing(fn (DeleteAction $action) => $action->using(fn (Model $record): bool => SafeDelete::run($record)));

        // Every date field types and shows dates in the format Preferences choose.
        DatePicker::configureUsing(fn (DatePicker $picker) => $picker->displayFormat(fn (): string => Format::dateInputFormat()));

        // An upload field takes only a file uploaded through it: a path typed into its state (another file on the
        // private disk) is refused, never read, moved, signed for download or deleted. 20 MB at most.
        FileUpload::configureUsing(fn (FileUpload $upload) => $upload->preventFilePathTampering()->maxSize(20 * 1024));

        // DESIGN.md: in a list of records a cell with nothing to show shows a dash, in both panels. A row that opens its
        // record makes every cell a link to it, and a link needs text. A report's rows keep their blanks. A column that
        // sets its own placeholder keeps it; a cell a person types or picks in is left alone (there it is the prompt).
        foreach ([TextColumn::class, IconColumn::class, ImageColumn::class, ColorColumn::class] as $shown) {
            $shown::configureUsing(fn (Column $column) => $column->placeholder(fn (Column $column): ?string => self::showsDash($column) ? '—' : null));
        }

        // DESIGN.md: an empty list names the record. A list a search, filter or tab narrowed says so and how to widen it.
        Table::configureUsing(fn (Table $table) => $table
            ->emptyStateHeading(fn (Table $table): ?string => self::listRecords($table) === null ? null : (self::isNarrowed($table)
                ? __('No :records match', ['records' => self::recordsLabel($table)])
                : __('No :records yet', ['records' => self::recordsLabel($table)])))
            ->emptyStateDescription(fn (Table $table): ?string => self::listRecords($table) !== null && self::isNarrowed($table)
                ? __('Change the search, the filters or the tab to see more.')
                : null)
            ->emptyStateIcon(fn (Table $table): ?string => self::listRecords($table) === null ? null : (self::isNarrowed($table)
                ? 'heroicon-o-magnifying-glass'
                : 'heroicon-o-inbox'))
            // The filter button shows a funnel and the count of filters in force, so its name starts with that count:
            // what a person reads on the button is what a screen reader says and what voice control listens for.
            ->filtersTriggerAction(fn (Action $action): Action => $action
                ->label(fn (Action $action): string => __(':count active filter(s)', ['count' => $action->getTable()?->getActiveFiltersCount() ?? 0]))));
    }

    /**
     * Whether an empty cell of this column shows a dash: its row is a record, or the cell opens something. The rows a
     * report works out (a heading, a total, a line with no debit) are neither: there a dash would read as nil.
     */
    private static function showsDash(Column $column): bool
    {
        $record = $column->getRecord();

        if ($record instanceof Model) {
            return true;
        }

        $table = $column->getTable();

        return filled($column->getUrl()) || $column->getAction() !== null
            || ($record !== null && (filled($table->getRecordUrl($record)) || filled($table->getRecordAction($record))));
    }

    /** The list page a table sits on, if it is a resource's list. */
    private static function listRecords(Table $table): ?ListRecords
    {
        $livewire = $table->getLivewire();

        return $livewire instanceof ListRecords ? $livewire : null;
    }

    private static function isNarrowed(Table $table): bool
    {
        $list = self::listRecords($table);

        if ($list === null) {
            return false;
        }

        if (filled($list->getTableSearch()) || array_filter($list->getTableColumnSearches()) !== [] || $table->getActiveFiltersCount() > 0) {
            return true;
        }

        return filled($list->activeTab) && $list->activeTab !== (string) $list->getDefaultActiveTab();
    }

    /** "faktur penjualan", "SPT PPN": lower case mid-sentence, except a word all in capitals. */
    private static function recordsLabel(Table $table): string
    {
        return collect(explode(' ', $table->getPluralModelLabel()))
            ->map(fn (string $word): string => mb_strlen($word) > 1 && mb_strtoupper($word) === $word ? $word : mb_strtolower($word))
            ->implode(' ');
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(EditProfile::class, isSimple: false)
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ])
            ->brandName(fn (): string => self::brandName())
            // The company's mark beside its name; the files are config('client.theme.logo') and its dark twin under public/.
            ->brandLogo(fn (): View => self::brand(self::brandName()))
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
            ->viteTheme('resources/css/filament/admin/theme.css')
            // Light unless the user picks Dark or System in the user menu (DESIGN.md, dark mode).
            ->darkMode(true)
            ->defaultThemeMode(ThemeMode::Light)
            ->navigation(false)
            ->maxContentWidth(Width::Full)
            ->spa()
            // The bell: reminders a module sends (the 30-day delivery watch, counts due, birthdays), polled every minute.
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->databaseTransactions()
            // The bar's search finds a screen by its name, before the records.
            ->globalSearch(ScreenSearch::class)
            ->unsavedChangesAlerts()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            // Central's own screens (CLAUDE.md, the client layer).
            ->discoverResources(in: app_path('Client/Filament/Resources'), for: 'App\Client\Filament\Resources')
            ->discoverPages(in: app_path('Client/Filament/Pages'), for: 'App\Client\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([CompanyPulse::class])
            // Where a login with several companies chooses one; signed in, but no company needed yet.
            ->routes(fn () => Route::get('/choose-company', ChooseCompany::class)->name('pages.choose-company'))
            // Beside "Sign out": back to the choice of company.
            ->userMenuItems([
                Action::make('switch-company')
                    ->label(fn (): string => __('Switch company'))
                    ->icon('heroicon-o-building-office-2')
                    ->url(fn (): string => route(OpenCompany::CHOICE_ROUTE))
                    ->visible(fn (): bool => ChooseCompany::canSwitch()),
            ])
            ->authenticatedRoutes(function (): void {
                // Behind sign-in and the access window, like every screen; the print page opens only from a signed link.
                Route::get('/print/{alias}/{id}', PrintController::class)->whereNumber('id')->middleware('signed')->name('print');
                Route::get('/payroll/a1/{employee}/{year}', A1SlipController::class)->whereNumber(['employee', 'year'])->name('a1');
            })
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.shell.head'))
            ->renderHook(
                PanelsRenderHook::LAYOUT_START,
                // A page opened on its own reopens in the workspace, except while the user must first change their
                // password or set up a second factor: then the profile page stands alone (the workspace would only send
                // them back to it).
                fn (array $scopes): View|string => in_array(Workspace::class, $scopes, true) ? view('filament.shell.side')
                    : (auth()->user()?->profileFirst() !== null ? '' : view('filament.shell.deep-link')),
            )
            // The topbar is its own component and renders hooks without page scopes; the button shows on narrow screens only,
            // and the breadcrumb on the workspace only (theme.css).
            ->renderHook(PanelsRenderHook::TOPBAR_START, fn (): View => view('filament.shell.menu-button'))
            ->renderHook(PanelsRenderHook::TOPBAR_START, fn (): View => view('filament.shell.crumb'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): View => view('filament.shell.user-bar'))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                // Several companies: the company this request works in, before anything reads one.
                OpenCompany::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->middleware([OpenCompany::class, EndInactiveSessions::class, SetLocale::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
                EnforceAccessWindow::class,
                RequirePasswordChange::class,
            ], isPersistent: true);
    }
}
