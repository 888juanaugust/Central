<?php

declare(strict_types=1);

namespace App\Filament\Shell\Waiting;

use App\Models\User;

/** A section that can list everything it holds: rows() and counts() come from all(). */
abstract class ListedSection implements WaitingSection
{
    /** @return list<WaitingRow> */
    abstract protected function all(User $user): array;

    /** @return list<WaitingRow> every row, for a reader that takes both the rows and their counts from one asking */
    final public function everyRow(User $user): array
    {
        return $this->all($user);
    }

    public function rows(User $user, int $limit): array
    {
        return array_slice($this->all($user), 0, $limit);
    }

    public function counts(User $user): array
    {
        return self::countOf($this->all($user));
    }

    /**
     * @param  list<WaitingRow>  $rows
     * @return array<string, int>
     */
    public static function countOf(array $rows): array
    {
        return array_count_values(array_column($rows, 'screen'));
    }
}
