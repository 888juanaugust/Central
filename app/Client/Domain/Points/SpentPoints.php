<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Domain\Companies\CompanyContext;
use App\Client\Models\CustomerPointEntry;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesReturn;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * What the orders of the open company used of the shared points ledger, and
 * what came back. Points are used from the lots that end first; those that
 * last longest come back first, each line naming the one that used it. Points
 * that come back last at least thirty days more. The caller holds the
 * customer's points.
 */
final class SpentPoints
{
    /** Why points came back: the codes the ledger keeps. */
    public const CHANGED = 'changed';

    public const REJECTED = 'rejected';

    public const DELETED = 'deleted';

    public const LOWERED = 'lowered';

    public const SPLIT = 'split';

    /** All goods of the order are on invoices, and they needed fewer points. */
    public const INVOICED = 'invoiced';

    /** Goods that points paid for came back. */
    public const RETURNED = 'returned';

    /** How many days points last at the least once they came back. */
    public const DAYS_AT_LEAST = 30;

    public function __construct(
        private readonly PointLedger $ledger,
        private readonly PointWallet $wallet,
        private readonly CompanyContext $companies,
    ) {}

    /**
     * The points on some orders of the open company.
     *
     * @param  list<int>  $orderIds
     * @return array<int, PointsOnOrder> by order, one for each asked for
     */
    public function on(array $orderIds): array
    {
        $standing = $this->ofOrders($orderIds)->whereIn('kind', [PointLedger::USED, PointLedger::GIVEN_BACK])
            ->groupBy('source_id', 'rate')->havingRaw('sum(points) <> 0')
            ->selectRaw('source_id, rate, -sum(points) as points')->toBase()->get()->keyBy('source_id');

        $taken = $standing->isEmpty() ? [] : PointSettlements::takenFrom($orderIds);
        $found = [];
        foreach ($orderIds as $id) {
            $row = $standing->get($id);
            $found[$id] = $row === null ? new PointsOnOrder : new PointsOnOrder((int) $row->points, $taken[$id] ?? 0, (int) $row->rate);
        }

        return $found;
    }

    /** Who last put points on the order; null when nobody did, or it is not known. */
    public function by(SalesOrder $order): ?User
    {
        return $this->ofOrders([(int) $order->getKey()])->where('kind', PointLedger::USED)->with('creator')->orderByDesc('id')->first()?->creator;
    }

    /** @return array<int, string> the number of each order the ledger has points on, by its id: those that are gone included */
    public function orders(): array
    {
        return $this->ofCompany((new SalesOrder)->getMorphClass())->groupBy('source_id')->havingRaw('sum(points) <> 0')->orderBy('source_id')
            ->selectRaw('source_id, max(source_number) as number')->toBase()->pluck('number', 'source_id')->all();
    }

    /** @return array<int, array{number: string, points: int}> what each return gave back, by its id: those that are gone included */
    public function returns(): array
    {
        return $this->ofCompany((new SalesReturn)->getMorphClass())->where('kind', PointLedger::GIVEN_BACK)->groupBy('source_id')->orderBy('source_id')
            ->selectRaw('source_id, max(source_number) as number, sum(points) as points')->toBase()->get()
            ->mapWithKeys(fn ($row): array => [(int) $row->source_id => ['number' => (string) $row->number, 'points' => (int) $row->points]])->all();
    }

    /** Uses so many of the customer's points on the order, at a value each. */
    public function use(SalesOrder $order, int $points, int $value, ?User $by = null): void
    {
        $lots = $this->wallet->of((int) $order->customer_id)->lots;
        if ($points > array_sum(array_column($lots, 'points'))) {
            throw new LogicException("Order {$order->number} uses more points than its customer has.");
        }
        foreach ($lots as $lot) {
            $part = min($points, $lot['points']);
            if ($part > 0) {
                $this->ledger->write($this->row($order, (int) $order->customer_id, PointLedger::USED, -$part, $lot['lot'], null, $value), $by);
                $points -= $part;
            }
        }
    }

    /** Gives so many of the points used on the order back to whoever they came from: for the order itself, or for a return of its goods. */
    public function giveBack(SalesOrder $order, int $points, SalesOrder|SalesReturn $source, string $reason): void
    {
        $least = CarbonImmutable::today()->addDays(self::DAYS_AT_LEAST);
        foreach ($this->standing($order) as ['entry' => $entry, 'left' => $left, 'expires_on' => $expiresOn]) {
            $part = min($points, $left);
            if ($part <= 0) {
                continue;
            }
            $stays = $expiresOn !== null && $expiresOn->greaterThanOrEqualTo($least);
            $this->ledger->write($this->row($source, $entry->customer_id, PointLedger::GIVEN_BACK, $part,
                $stays ? $entry->lot : 'back:'.$entry->id.':'.CarbonImmutable::today()->toDateString(), $stays ? $expiresOn : $least, $entry->rate, $reason, $entry->id));
            $points -= $part;
        }
        if ($points > 0) {
            throw new LogicException("Order {$order->number} gives back more points than it used.");
        }
    }

    /**
     * Makes what some returns gave back what it should be, by order: a number that stands stays, any other is reversed
     * and written again. All are reversed first, so that none takes the place of another meanwhile.
     *
     * @param  list<array{return: SalesReturn, points: array<int, int>}>  $returns
     */
    public function returned(array $returns): void
    {
        $missing = [];
        foreach ($returns as ['return' => $return, 'points' => $points]) {
            $standing = $this->returnedBy([(int) $return->getKey()])->with('givesBack')->orderBy('id')->get()->groupBy('givesBack.source_id');
            foreach ($standing as $order => $entries) {
                if ((int) $entries->sum('points') === ($points[$order] ?? 0)) {
                    unset($points[$order]);
                } else {
                    $entries->each($this->ledger->reverse(...));
                }
            }
            $missing[] = ['return' => $return, 'points' => $points];
        }
        foreach ($missing as ['return' => $return, 'points' => $points]) {
            foreach (SalesOrder::query()->findMany(array_keys($points)) as $order) {
                $this->giveBack($order, $points[$order->id], $return, self::RETURNED);
            }
        }
    }

    /**
     * The lines some returns gave points back with.
     *
     * @param  list<int>  $returnIds
     * @return Builder<CustomerPointEntry>
     */
    public function returnedBy(array $returnIds): Builder
    {
        return $this->ofCompany((new SalesReturn)->getMorphClass())->where('kind', PointLedger::GIVEN_BACK)->whereIn('source_id', $returnIds);
    }

    /**
     * Hands so many points of an order to a piece split from it. Each stays in its lot, whatever day that ends, so the
     * split gives the customer nothing and takes nothing.
     */
    public function move(SalesOrder $from, SalesOrder $to, int $points): void
    {
        foreach ($this->standing($from) as ['entry' => $entry, 'left' => $left, 'expires_on' => $expiresOn]) {
            $part = min($points, $left);
            if ($part > 0) {
                $this->ledger->write($this->row($from, $entry->customer_id, PointLedger::GIVEN_BACK, $part, $entry->lot, $expiresOn ?? CarbonImmutable::today(), $entry->rate, self::SPLIT, $entry->id));
                $this->ledger->write($this->row($to, $entry->customer_id, PointLedger::USED, -$part, $entry->lot, null, $entry->rate), $entry->creator);
                $points -= $part;
            }
        }
        if ($points > 0) {
            throw new LogicException("Order {$from->number} hands on more points than it used.");
        }
    }

    /** @return list<int> whose points are on the order now, one customer unless it was just given to another */
    public function customersOf(SalesOrder $order): array
    {
        return $this->ofOrders([(int) $order->getKey()])->groupBy('customer_id')->havingRaw('sum(points) <> 0')->orderBy('customer_id')->toBase()->pluck('customer_id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * The lines that used points on the order and did not get all of them back, the lot that lasts longest first.
     *
     * @return list<array{entry: CustomerPointEntry, left: int, expires_on: ?CarbonImmutable}>
     */
    private function standing(SalesOrder $order): array
    {
        $used = $this->ofOrders([(int) $order->getKey()])->where('kind', PointLedger::USED)->with('creator')->orderByDesc('id')->get();
        $back = $this->ledger->live()->whereIn('gives_back_id', $used->modelKeys())->groupBy('gives_back_id')->selectRaw('gives_back_id, sum(points) as points')->pluck('points', 'gives_back_id');
        // The day a lot ends is read where it stands now: an invoice changed since may have moved it.
        $ends = $this->ledger->live()->whereIn('customer_id', $used->pluck('customer_id')->unique())->whereIn('lot', $used->pluck('lot')->unique())
            ->groupBy('customer_id', 'lot')->selectRaw('customer_id, lot, max(expires_on) as expires_on')->toBase()->get()->keyBy(fn ($row): string => $row->customer_id.' '.$row->lot);

        $standing = [];
        foreach ($used as $entry) {
            $left = -$entry->points - (int) $back->get($entry->id, 0);
            $end = $ends->get($entry->customer_id.' '.$entry->lot)?->expires_on;
            if ($left > 0) {
                $standing[] = ['entry' => $entry, 'left' => $left, 'expires_on' => $end === null ? null : CarbonImmutable::parse($end)];
            }
        }
        usort($standing, fn (array $a, array $b): int => $b['expires_on'] <=> $a['expires_on']); // stable: of two that end on one day, the later line

        return $standing;
    }

    private function row(SalesOrder|SalesReturn $source, int $customerId, string $kind, int $points, string $lot, ?CarbonImmutable $expiresOn, ?int $value, ?string $reason = null, ?int $givesBackId = null): PointRow
    {
        return new PointRow(
            customerId: $customerId, companyId: $this->companyId(), kind: $kind, points: $points, on: CarbonImmutable::today(), lot: $lot, expiresOn: $expiresOn,
            sourceType: $source->getMorphClass(), sourceId: (int) $source->getKey(), sourceNumber: (string) $source->number, rate: $value, reason: $reason, givesBackId: $givesBackId,
        );
    }

    /**
     * @param  list<int>  $orderIds
     * @return Builder<CustomerPointEntry>
     */
    private function ofOrders(array $orderIds): Builder
    {
        return $this->ofCompany((new SalesOrder)->getMorphClass())->whereIn('source_id', $orderIds);
    }

    /** @return Builder<CustomerPointEntry> the lines the open company's documents of a type stand behind */
    private function ofCompany(string $type): Builder
    {
        return $this->ledger->live()->where('company_id', $this->companyId())->where('source_type', $type);
    }

    private function companyId(): int
    {
        return (int) $this->companies->current()?->id;
    }
}
