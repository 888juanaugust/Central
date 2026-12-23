<?php

declare(strict_types=1);

namespace App\Filament\Shell;

use App\Domain\Access\ScreenKind;
use App\Domain\Access\Screens;
use App\Filament\Modul;
use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Support\ErpPage;
use App\Filament\Support\ErpResource;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;

/**
 * The module menu of the workspace shell: one group per module, one tile per
 * screen the current user can reach, in the standard's order. A screen is
 * reachable when its class is registered, its module is switched on and the
 * user's rights let them view it (ErpResource / ErpPage decide both).
 */
final class Menu
{
    /** The order in which a module's menu lists its kinds of screen. */
    public const KIND_ORDER = [ScreenKind::Work, ScreenKind::Setup, ScreenKind::Tool];

    /** @return array<string, class-string> menu key value → the screen's resource or page class */
    public static function screens(): array
    {
        $panel = Filament::getPanel('admin');
        $screens = [];
        foreach ($panel->getResources() as $resource) {
            if (is_subclass_of($resource, ErpResource::class)) {
                $screens[$resource::menuKey()->value] ??= $resource;
            }
        }
        // Every report page shares the catalogue's key; the catalogue itself is the tile.
        $pages = collect($panel->getPages())->filter(fn (string $page) => is_subclass_of($page, ErpPage::class))
            ->sortBy(fn (string $page) => is_subclass_of($page, ReportPage::class) ? 1 : 0);
        foreach ($pages as $page) {
            $screens[$page::menuKey()->value] ??= $page;
        }

        return $screens;
    }

    /**
     * The groups with at least one reachable screen. A group's tiles are flat, in the standard's order;
     * its kinds hold the same tiles by kind, in KIND_ORDER, leaving out a kind with none.
     *
     * @return list<array{
     *     key: string,
     *     label: string,
     *     icon: string,
     *     tiles: list<array{key: string, label: string, url: string, icon: mixed, solid: mixed, hue: string, kind: string}>,
     *     kinds: list<array{kind: string, label: string, tiles: list<array{key: string, label: string, url: string, icon: mixed, solid: mixed, hue: string, kind: string}>}>
     * }>
     */
    public static function forUser(): array
    {
        $screens = self::screens();
        $groups = [];
        foreach (Modul::cases() as $modul) {
            $keys = Screens::of($modul);
            $tiles = [];
            foreach ($keys as $key) {
                $class = $screens[$key->value] ?? null;
                if ($class === null || ! $class::canAccess()) {
                    continue;
                }
                $icon = $class::getNavigationIcon();
                $tiles[] = [
                    'key' => $key->value,
                    'label' => $key->label(),
                    'url' => self::url($class),
                    'icon' => $icon,
                    'solid' => self::solid($icon),
                    'hue' => Hue::of($key),
                    'kind' => $key->kind()->value,
                ];
            }
            if ($tiles === []) {
                continue;
            }
            $kinds = [];
            foreach (self::KIND_ORDER as $kind) {
                $ofKind = array_values(array_filter($tiles, fn (array $tile): bool => $tile['kind'] === $kind->value));
                if ($ofKind !== []) {
                    $kinds[] = ['kind' => $kind->value, 'label' => $kind->label(), 'tiles' => $ofKind];
                }
            }
            $groups[] = ['key' => $modul->value, 'label' => $modul->getLabel(), 'icon' => $modul->getIcon(), 'tiles' => $tiles, 'kinds' => $kinds];
        }

        return $groups;
    }

    /**
     * Every screen the current user may open, by menu key value. Built on each call, so it follows
     * whoever is signed in and the modules switched on at that moment.
     *
     * @return array<string, array{key: string, label: string, url: string, icon: mixed, solid: mixed, hue: string, kind: string, group: string, groupLabel: string}>
     */
    public static function index(): array
    {
        $index = [];
        foreach (self::forUser() as $group) {
            foreach ($group['tiles'] as $tile) {
                $index[$tile['key']] = [...$tile, 'group' => $group['key'], 'groupLabel' => $group['label']];
            }
        }

        return $index;
    }

    /** @return array<string, string> path → menu key value, for every screen the user may open, so a framed page can tell one screen from another */
    public static function paths(): array
    {
        $paths = [];
        foreach (self::screens() as $key => $class) {
            if (! $class::canAccess()) {
                continue; // the browser learns only the screens it can reach
            }
            $paths[self::path(self::url($class))] = $key;
        }

        return $paths;
    }

    public static function path(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/') ?: '/';
    }

    /**
     * The solid twin of an outline Heroicon, in the form it was given (name or enum case); any other icon
     * stays as it is. The enum's solid cases carry the glyph's bare name, and the size they are drawn at
     * picks the variant: large and up draws heroicon-s-, the smaller sizes the mini and micro solids.
     */
    private static function solid(mixed $icon): mixed
    {
        if ($icon instanceof Heroicon) {
            return str_starts_with($icon->value, 'o-') ? Heroicon::tryFrom(substr($icon->value, 2)) ?? $icon : $icon;
        }

        return is_string($icon) && str_starts_with($icon, 'heroicon-o-')
            ? substr_replace($icon, 'heroicon-s-', 0, strlen('heroicon-o-'))
            : $icon;
    }

    /** @param  class-string  $class */
    private static function url(string $class): string
    {
        return is_subclass_of($class, ErpResource::class) ? $class::getUrl('index') : $class::getUrl();
    }
}
