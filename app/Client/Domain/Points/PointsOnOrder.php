<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use Brick\Math\BigInteger;

/** The points on an order: how many, how many of them its invoices took, and what one is worth on it. */
final readonly class PointsOnOrder
{
    public function __construct(
        /** Used on the order, less what came back from it; goods returned later do not lower it. */
        public int $points = 0,
        /** Of these, what its invoices took. */
        public int $taken = 0,
        /** Rupiah of one point, of the day the number was typed; null while there are none. */
        public ?int $value = null,
    ) {}

    /** What no invoice has taken yet. */
    public function open(): int
    {
        return $this->points - $this->taken;
    }

    /** What the points take off what the shop pays, in rupiah. */
    public function amount(): int
    {
        return BigInteger::of($this->points)->multipliedBy($this->value ?? 0)->toInt();
    }
}
