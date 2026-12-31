<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use Carbon\CarbonImmutable;
use stdClass;

/**
 * A customer's points for a date, worked out from the ledger of every
 * company; nothing of it is stored, and no job expires anything. Points of
 * one lot expire together. A lot that lost more than it gave is a debt: the
 * points of the other lots fill it, the soonest to expire first, as long as
 * they had not expired when the debt was made.
 */
final class PointWallet
{
    public function __construct(private readonly PointLedger $ledger) {}

    public function of(int $customerId, ?CarbonImmutable $on = null): PointBalance
    {
        return $this->many([$customerId], $on)[$customerId];
    }

    /**
     * @param  list<int>  $customerIds
     * @return array<int, PointBalance> by customer, one for each asked for
     */
    public function many(array $customerIds, ?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::today();
        $lots = $this->ledger->live()
            ->whereIn('customer_id', $customerIds)->where('entry_date', '<=', $on->toDateString())
            ->groupBy('customer_id', 'lot')->havingRaw('sum(points) <> 0')
            ->selectRaw('customer_id, lot, sum(points) as points, max(expires_on) as expires_on, max(entry_date) as last_on')
            ->toBase()->get()->groupBy('customer_id');

        $balances = [];
        foreach ($customerIds as $id) {
            $balances[$id] = $this->balance($lots->get($id)?->all() ?? [], $on->toDateString());
        }

        return $balances;
    }

    /** @param  array<int, stdClass>  $lots */
    private function balance(array $lots, string $on): PointBalance
    {
        $given = array_filter($lots, fn (stdClass $lot): bool => (int) $lot->points > 0);
        usort($given, fn (stdClass $a, stdClass $b): int => [$a->expires_on, $a->last_on, $a->lot] <=> [$b->expires_on, $b->last_on, $b->lot]);
        $debts = array_filter($lots, fn (stdClass $lot): bool => (int) $lot->points < 0);
        usort($debts, fn (stdClass $a, stdClass $b): int => [$a->last_on, $a->lot] <=> [$b->last_on, $b->lot]);
        $owed = array_map(fn (stdClass $lot): int => -(int) $lot->points, $debts);

        $left = [];
        foreach ($given as $lot) {
            $points = (int) $lot->points;
            foreach ($debts as $i => $debt) {
                if ($debt->last_on <= $lot->expires_on) {
                    $filled = min($points, $owed[$i]);
                    $points -= $filled;
                    $owed[$i] -= $filled;
                }
            }
            if ($points > 0 && $lot->expires_on >= $on) {
                $left[] = ['lot' => (string) $lot->lot, 'expires_on' => CarbonImmutable::parse($lot->expires_on), 'points' => $points];
            }
        }

        return new PointBalance(array_sum(array_column($left, 'points')) - array_sum($owed), $left);
    }
}
