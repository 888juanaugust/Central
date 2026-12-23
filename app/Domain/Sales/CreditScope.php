<?php

declare(strict_types=1);

namespace App\Domain\Sales;

/**
 * The books a credit check counts. The base counts the open company's
 * only; an installation that keeps several companies sharing one customer
 * binds its own, so the customer's debt everywhere is counted once.
 */
class CreditScope
{
    /**
     * Calls $count once per set of books counted, with true for the open
     * company's, and returns each result as [the company's name, the
     * result]: the open company's first, named ''.
     *
     * @template T
     *
     * @param  callable(bool): T  $count
     * @return list<array{0: string, 1: T}>
     */
    public function each(callable $count): array
    {
        return [['', $count(true)]];
    }
}
