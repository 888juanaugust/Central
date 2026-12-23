<?php

declare(strict_types=1);

namespace App\Filament\Shell\Waiting;

use App\Models\User;

/** A section that can list everything it holds: rows() and counts() come from all(). */
abstract class ListedSection implements WaitingSection
{
    /** @return list<WaitingRow> */
    abstract protected function all(User $user): array;

    public function rows(User $user, int $limit): array
    {
        return array_slice($this->all($user), 0, $limit);
    }

    public function counts(User $user): array
    {
        return array_count_values(array_column($this->all($user), 'screen'));
    }
}
