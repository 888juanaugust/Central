<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Illuminate\Support\Facades\DB;

/**
 * Moves a shared id sequence past every id a company's table has given out:
 * the ids it holds and the ids its own sequence drew for rows since deleted,
 * so a new row never takes a deleted row's id (and with it that row's
 * history). A sequence only moves forward.
 */
final class SharedIds
{
    public static function passOwnIds(string $table, string $sequence): void
    {
        $highest = max((int) DB::table($table)->max('id'), self::drawn(self::ownSequence($table)));
        if ($highest > self::drawn($sequence)) {
            DB::select('SELECT setval(?, ?, true)', [$sequence, $highest]);
        }
    }

    /** The sequence the table's id column was made with, if it still has one. */
    public static function ownSequence(string $table): ?string
    {
        return DB::selectOne('SELECT pg_get_serial_sequence(?, ?) AS name', [$table, 'id'])->name ?? null;
    }

    /** The last value a sequence handed out; 0 when it has handed out none. */
    public static function drawn(?string $sequence): int
    {
        if ($sequence === null) {
            return 0;
        }
        $state = DB::selectOne("SELECT last_value, is_called FROM {$sequence}");

        return $state->is_called ? (int) $state->last_value : 0;
    }
}
