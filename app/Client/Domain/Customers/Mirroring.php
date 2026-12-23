<?php

declare(strict_types=1);

namespace App\Client\Domain\Customers;

/**
 * Whether saves of customers and their terms are written to the other
 * companies now. A new company's install seeds its own defaults without
 * touching anyone else's, then takes the home company's customers and terms.
 */
final class Mirroring
{
    private static int $paused = 0;

    public static function on(): bool
    {
        return self::$paused === 0;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function paused(callable $callback): mixed
    {
        self::$paused++;
        try {
            return $callback();
        } finally {
            self::$paused--;
        }
    }
}
