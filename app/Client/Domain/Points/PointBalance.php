<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;

/** A customer's points on a date: how many, and which of them end when. */
final readonly class PointBalance
{
    /** @param  list<array{lot: string, expires_on: CarbonImmutable, points: int}>  $lots  what is left, the soonest to expire first */
    public function __construct(
        /** Below zero when goods came back after their points were used: the next points fill it. */
        public int $points,
        public array $lots,
    ) {}

    /** The points that end within so many days of a date, the last day included. */
    public function expiringWithin(int $days, CarbonImmutable $on): int
    {
        $last = $on->addDays($days)->toDateString();

        return array_sum(array_map(fn (array $lot): int => $lot['expires_on']->toDateString() <= $last ? $lot['points'] : 0, $this->lots));
    }

    /** The points that end on one day. */
    public function endingOn(CarbonImmutable $day): int
    {
        return array_sum(array_map(fn (array $lot): int => $lot['expires_on']->equalTo($day) ? $lot['points'] : 0, $this->lots));
    }

    /** What the points take off an order under the given settings, in rupiah; never below zero. */
    public function worth(?PointTerms $terms): int
    {
        return BigInteger::of(max(0, $this->points))->multipliedBy($terms->valuePerPoint ?? 0)->toInt();
    }
}
