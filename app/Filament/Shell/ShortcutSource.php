<?php

declare(strict_types=1);

namespace App\Filament\Shell;

use App\Models\User;

/**
 * Which screens the home offers a user as shortcuts. The base binds none; a
 * client that knows its users' roles binds one.
 */
interface ShortcutSource
{
    /** @return list<string> ScreenKey values, in order */
    public function keysFor(User $user): array;
}
