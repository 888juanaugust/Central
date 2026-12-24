<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Shell\Menu;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The panel's home: the left menu, the tab strip, one live frame per open
 * screen and, over the frames, the screens of the module being chosen from.
 * Every screen is an ordinary panel page shown in a frame, so a half-typed form
 * keeps its state while another tab or a module's view is in front.
 */
class Workspace extends Page
{
    public const MAX_TABS = 10;

    protected string $view = 'filament.shell.workspace';

    protected static bool $shouldRegisterNavigation = false;

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function getTitle(): string|Htmlable
    {
        return __('Workspace');
    }

    /** @return array<string, mixed> what the shell needs in the browser; the screens and modules are only those the user may open */
    public function shellConfig(): array
    {
        $index = Menu::index();

        return [
            'home' => Menu::path(static::getUrl()),
            'dashboard' => Menu::path(Dashboard::getUrl()),
            'brand' => AdminPanelProvider::brandName(),
            // Per sign-in: the session id changes at every sign-in, so a new one starts with the dashboard alone (never the id itself).
            'storageKey' => 'ae.tabs.'.auth()->id().'.'.substr(hash('sha256', session()->getId()), 0, 12),
            'maxTabs' => self::MAX_TABS,
            'paths' => Menu::paths(),
            'screens' => array_map(fn (array $tile): array => ['label' => $tile['label'], 'group' => $tile['group']], $index),
            'groups' => array_column($index, 'groupLabel', 'group'),
            'labels' => [
                'dashboard' => __('Dashboard'),
                'close' => __('Close tab'),
                'loading' => __('Loading…'),
                'makeRoom' => __('Up to :max tabs stay open. Close “:title” to open this screen?', ['max' => self::MAX_TABS]),
                'full' => __('Up to :max tabs stay open, and every other tab has unsaved changes. Save or close one first.', ['max' => self::MAX_TABS]),
                'unsaved' => __('This tab has unsaved changes. Close it anyway?'),
            ],
        ];
    }
}
