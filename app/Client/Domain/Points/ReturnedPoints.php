<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Models\PointSettlement;
use App\Client\Models\PointSettlementLine;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Currency\Currencies;
use App\Domain\Posting\PeriodLock;
use App\Domain\Posting\PostingService;
use App\Domain\Settlement\SettlementService;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesReturn;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;

/**
 * How many points goods give back when they return: of what points paid of
 * their invoice, the share the goods have in its total, rounded up on all
 * that came back so far. So pieces returned one by one give what they would
 * have given together, and points never turn into money.
 */
final class ReturnedPoints
{
    public function __construct(
        private readonly ReturnedGoods $goods,
        private readonly SettlementService $settlement,
        private readonly PostingService $postings,
        private readonly ApprovalEngine $approvals,
        private readonly PeriodLock $periods,
    ) {}

    /**
     * The invoices and returns whose points a change of the document can reach: by their goods now, and by the points
     * returns gave back before.
     *
     * @return array{invoices: list<int>, returns: list<int>}
     */
    public function reach(SalesInvoice|SalesReturn $document): array
    {
        $invoices = $document instanceof SalesInvoice ? [(int) $document->getKey()] : [];
        $returns = $document instanceof SalesReturn ? [(int) $document->getKey()] : [];
        do {
            $known = count($invoices) + count($returns);
            foreach (SalesReturn::query()->findMany($returns) as $return) {
                array_push($invoices, ...$this->goods->invoicesOf($return));
            }
            array_push($invoices, ...$this->settled($returns)->pluck('lines')->flatten()->pluck('sales_invoice_id')->all());
            $invoices = $this->unique(array_merge(...array_map($this->goods->sharing(...), $this->unique($invoices))));
            $before = PointSettlementLine::query()->whereIn('sales_invoice_id', $invoices)->with('settlement')->get()->pluck('settlement.source_id')->all();
            $returns = $this->unique([...$returns, ...$this->goods->returnsOf($invoices)->modelKeys(), ...$before]);
        } while (count($invoices) + count($returns) > $known);

        return ['invoices' => $invoices, 'returns' => $returns];
    }

    /**
     * What each return gives back now, while it is approved. One settled in a month that is closed since is left out:
     * it stands as it is, and the others make room for it.
     *
     * @param  list<int>  $invoices
     * @param  list<int>  $returns  as reach() found them
     * @return array<int, list<array{sales_order_id: int, sales_invoice_id: int, points: int, value: int, amount: int}>> by return
     */
    public function givenBack(array $invoices, array $returns): array
    {
        $settled = $this->settled($returns);
        $closed = $settled->filter(fn (PointSettlement $settlement): bool => $this->periods->isClosed($settlement->trans_date) && $this->postings->activePosting($settlement) !== null);
        $documents = SalesReturn::query()->findMany($returns)->keyBy('id');
        $given = array_fill_keys(array_diff($documents->modelKeys(), $closed->keys()->all()), []);
        // What each has room for: a credit that was used already is not given a second time.
        $credit = $documents->map(fn (SalesReturn $return): int => max(0, -$this->settlement->balanceExcept($return, $settled->get($return->id))));

        foreach (SalesInvoice::query()->whereKey($invoices)->orderBy('trans_date')->orderBy('id')->get() as $invoice) {
            $lines = PointSettlementLine::query()->whereHas('settlement', fn ($query) => $query->where('source_type', 'sales_invoice')->where('source_id', $invoice->id))->orderBy('id')->get();
            if ($lines->isEmpty()) {
                continue;
            }
            $left = $lines->mapWithKeys(fn (PointSettlementLine $line): array => [$line->id => $line->points - (int) $closed->pluck('lines')->flatten()
                ->where('sales_invoice_id', $invoice->id)->where('sales_order_id', $line->sales_order_id)->sum('points')])->all();
            $back = 0;
            foreach ($this->cameBack($invoice, $settled) as ['return' => $return, 'value' => $value]) {
                [$before, $back] = [$back, $back + $value];
                foreach (array_key_exists($return->id, $given) ? $lines : [] as $line) {
                    $share = $this->share($line->points, $back, (int) $invoice->total) - $this->share($line->points, $before, (int) $invoice->total);
                    $points = min($share, $left[$line->id], intdiv($credit[$return->id], $line->value));
                    if ($points > 0) {
                        $given[$return->id][] = ['sales_order_id' => $line->sales_order_id, 'sales_invoice_id' => (int) $invoice->id, 'points' => $points, 'value' => $line->value, 'amount' => $points * $line->value];
                        $left[$line->id] -= $points;
                        $credit[$return->id] -= $points * $line->value;
                    }
                }
            }
        }

        return $given;
    }

    /**
     * What approved returns brought back of the invoice, in the order they were settled, so that one approved late
     * changes nothing for those before it.
     *
     * @param  Collection<int, PointSettlement>  $settled
     * @return list<array{return: SalesReturn, good_net: int, value: int}>
     */
    private function cameBack(SalesInvoice $invoice, Collection $settled): array
    {
        $rows = array_filter($this->goods->of($invoice), fn (array $row): bool => (int) $row['return']->customer_id === (int) $invoice->customer_id
            && ! Currencies::isForeignModel($row['return']) && $this->approvals->isApproved($row['return']));
        $order = fn (array $row): int => $settled->get($row['return']->id)?->id ?? PHP_INT_MAX;
        usort($rows, fn (array $a, array $b): int => $order($a) <=> $order($b)); // stable: of two not settled yet, the earlier return

        return $rows;
    }

    private function share(int $points, int $value, int $total): int
    {
        return $total <= 0 ? 0 : BigInteger::of($points)->multipliedBy($value)->dividedBy($total, RoundingMode::Ceiling)->toInt();
    }

    /**
     * @param  list<int>  $returns
     * @return Collection<int, PointSettlement> by return
     */
    private function settled(array $returns): Collection
    {
        return PointSettlement::query()->where('source_type', 'sales_return')->whereIn('source_id', $returns)->with('lines')->get()->keyBy('source_id');
    }

    /**
     * @param  list<int|string|null>  $ids
     * @return list<int>
     */
    private function unique(array $ids): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter($ids))));
    }
}
