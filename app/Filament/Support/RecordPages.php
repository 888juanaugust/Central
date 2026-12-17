<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Closure;
use Filament\Actions\Action;

/**
 * Header actions an installation adds to a master record's edit page (a
 * client's "invite a buyer" on the customer, say), keyed by the page class.
 * A page that offers the seam spreads headerActions(static::class) among its
 * own; the closure makes the action, and its visibility decides the records
 * it shows on.
 */
final class RecordPages
{
    /** @var array<class-string, list<Closure(): Action>> */
    private static array $headerActions = [];

    /**
     * @param  class-string  $page
     * @param  Closure(): Action  $make
     */
    public static function addHeaderAction(string $page, Closure $make): void
    {
        self::$headerActions[$page][] = $make;
    }

    /**
     * @param  class-string  $page
     * @return list<Action>
     */
    public static function headerActions(string $page): array
    {
        return array_map(fn (Closure $make) => $make(), self::$headerActions[$page] ?? []);
    }
}
