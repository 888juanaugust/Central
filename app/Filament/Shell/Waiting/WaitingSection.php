<?php

declare(strict_types=1);

namespace App\Filament\Shell\Waiting;

use App\Models\User;

/**
 * A kind of thing that waits for a user, registered with the WaitingRegistry.
 * A section returns only what the user may act on; the registry also drops
 * whatever belongs to a screen the user may not open. Both methods are called
 * with that user signed in.
 */
interface WaitingSection
{
    public function key(): string;

    public function label(): string;

    /** @return list<WaitingRow> the first $limit rows */
    public function rows(User $user, int $limit): array;

    /** @return array<string, int> ScreenKey value → rows that belong to it */
    public function counts(User $user): array;
}
