<?php

declare(strict_types=1);

namespace App\Client\Shell;

use App\Client\Access\CentralGroups;
use App\Filament\Shell\ShortcutSource;
use App\Models\User;

/**
 * Central's home shortcuts by role (config client.shell.shortcuts). A user of
 * several roles gets the list of the first one in ROLE_ORDER; a user of none
 * gets no list, and the home falls back to their menu.
 */
final class RoleShortcuts implements ShortcutSource
{
    public const ROLE_ORDER = [
        CentralGroups::ADMINISTRATOR,
        CentralGroups::FINANCE,
        CentralGroups::PURCHASING,
        CentralGroups::WAREHOUSE,
        CentralGroups::MANAGER,
        CentralGroups::MARKETING,
        CentralGroups::SALES,
    ];

    public function keysFor(User $user): array
    {
        foreach (self::ROLE_ORDER as $role) {
            $holds = $role === CentralGroups::ADMINISTRATOR ? $user->isAdministrator() : CentralGroups::isMember($user, $role);
            if ($holds) {
                return config("client.shell.shortcuts.{$role}", []);
            }
        }

        return [];
    }
}
