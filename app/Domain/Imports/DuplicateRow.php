<?php

declare(strict_types=1);

namespace App\Domain\Imports;

use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/** A row naming a record that exists already, or one an earlier row of the file named: an import only adds, so the row is left out and listed. */
final class DuplicateRow extends RuntimeException
{
    /**
     * Refuses a row whose number is on file, or, for a row without a number, whose name is (both
     * compared without regard to case). The record on file stays as it is.
     */
    public static function check(Builder $query, string $number, string $name): void
    {
        $found = $number !== ''
            ? $query->whereRaw('lower(number) = ?', [mb_strtolower($number)])->first()
            : $query->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($found !== null) {
            throw new self(__('Already on file as :number :name; not imported.', ['number' => $found->getAttribute('number'), 'name' => $found->getAttribute('name')]));
        }
    }
}
