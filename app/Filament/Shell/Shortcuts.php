<?php

declare(strict_types=1);

namespace App\Filament\Shell;

use App\Domain\Access\ScreenKind;
use App\Models\User;

/** The home's shortcuts: up to ten screens a user may open. */
final class Shortcuts
{
    public const LIMIT = 10;

    /**
     * The screens the bound ShortcutSource names, cut to what the user may open. With no source
     * bound, or nothing left of its list, the first Work screens of the user's menu in menu order.
     *
     * @return list<array{key: string, label: string, url: string, icon: mixed, solid: mixed, hue: string, kind: string, group: string, groupLabel: string}>
     */
    public static function forUser(User $user): array
    {
        return SignedInAs::run($user, function () use ($user): array {
            $index = Menu::index();
            $shortcuts = [];
            foreach (app()->bound(ShortcutSource::class) ? app(ShortcutSource::class)->keysFor($user) : [] as $key) {
                if (isset($index[$key])) {
                    $shortcuts[] = $index[$key];
                }
            }
            if ($shortcuts === []) {
                $shortcuts = array_values(array_filter($index, fn (array $tile): bool => $tile['kind'] === ScreenKind::Work->value));
            }

            return array_slice($shortcuts, 0, self::LIMIT);
        });
    }
}
