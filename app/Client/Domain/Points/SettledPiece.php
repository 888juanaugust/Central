<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use Carbon\CarbonImmutable;

/** One part of what settled an invoice: how much, the day it counts from, and whether it was money. */
final readonly class SettledPiece
{
    public const MONEY = 'money';

    /** The credit of goods of this very invoice that came back. */
    public const RETURNED = 'returned';

    /** A discount on the receipt, or a write-off: settled without money. */
    public const DISCOUNT = 'discount';

    /** What the customer's points paid of it: settled without money too. */
    public const POINTS = 'points';

    public function __construct(public string $by, public int $amount, public CarbonImmutable $on) {}
}
