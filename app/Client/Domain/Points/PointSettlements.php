<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Models\PointSettlement;
use App\Client\Models\PointSettlementLine;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Audit\Auditor;
use App\Domain\Currency\Currencies;
use App\Domain\Posting\PeriodLock;
use App\Domain\Posting\PostingService;
use App\Domain\Settlement\SettlementService;
use App\Domain\Shared\Enums\AccountType;
use App\Models\GeneralLedger\Account;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesReturn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lets the points on an order pay its invoices. Beside an invoice stands one
 * settlement, worked out again whenever the invoice is saved or decided: each
 * of its orders gives the points no other invoice took, as far as something
 * is left to pay. It reaches the ledgers while the invoice is approved; until
 * then its points are only kept for it. Beside a return of its goods stands
 * another that gives points back, and takes them off the return's credit.
 */
final class PointSettlements
{
    public function __construct(
        private readonly InvoicedOrders $orders,
        private readonly SpentPoints $spent,
        private readonly OrderPoints $points,
        private readonly ReturnedPoints $returned,
        private readonly PointLedger $ledger,
        private readonly SettlementService $settlement,
        private readonly PostingService $postings,
        private readonly ApprovalEngine $approvals,
        private readonly PeriodLock $periods,
    ) {}

    /** The account what points pay goes to: the configured number, created in the chart when missing. */
    public static function discountAccount(): Account
    {
        return Account::query()->firstOrCreate(['no' => (string) config('points.discount_account', '4310')],
            ['name' => 'Customer Points Discount', 'account_type' => AccountType::Revenue, 'is_system' => false, 'is_active' => true, 'used_all_user' => true]);
    }

    /**
     * How many points of some orders invoices took, those that wait for approval included.
     *
     * @param  list<int>  $orderIds
     * @return array<int, int> by order
     */
    public static function takenFrom(array $orderIds, ?SalesInvoice $except = null): array
    {
        return PointSettlementLine::query()
            ->whereIn('sales_order_id', $orderIds)
            ->whereHas('settlement', fn ($query) => $query->where('source_type', 'sales_invoice')->when($except, fn ($query) => $query->where('source_id', '!=', $except->getKey())))
            ->groupBy('sales_order_id')->selectRaw('sales_order_id, sum(points) as points')
            ->pluck('points', 'sales_order_id')->map(fn ($points): int => (int) $points)->all();
    }

    public function of(SalesInvoice|SalesReturn $document): ?PointSettlement
    {
        return PointSettlement::query()->where('source_type', $document->getMorphClass())->where('source_id', $document->getKey())->first();
    }

    /** Makes the settlement of an invoice or a return what it should be now, and those of the returns that depend on it. */
    public function follow(SalesInvoice|SalesReturn $document): void
    {
        $reach = $this->returned->reach($document);
        if ($this->within($reach)->exists() || ($document instanceof SalesInvoice && $this->hasPoints($document))) { // most documents have nothing to do with points
            $this->rework($document, $reach);
        }
    }

    /** Takes the settlement of a document that goes away: an invoice's points are its orders' again, a return's are used again. */
    public function withdraw(SalesInvoice|SalesReturn $document): void
    {
        if ($this->of($document) !== null) {
            $this->rework($document, $this->returned->reach($document), goes: true);
        }
    }

    /** @param  array{invoices: list<int>, returns: list<int>}  $reach */
    private function rework(SalesInvoice|SalesReturn $document, array $reach, bool $goes = false): void
    {
        DB::transaction(function () use ($document, $reach, $goes): void {
            $this->hold($reach, $document instanceof SalesInvoice ? $document : null);
            $invoice = $document instanceof SalesInvoice ? SalesInvoice::query()->findOrFail($document->getKey()) : null;
            $orders = [];
            if ($invoice !== null) {
                $orders = [...$this->of($invoice)?->lines()->pluck('sales_order_id')->all() ?? [], ...$this->idsOf($this->orders->of($invoice))];
                $this->write($invoice, $goes ? [] : $this->paying($invoice));
            }
            $given = $this->returned->givenBack(...$reach);
            // Settled in the order they were worked out in, which is the order they count in from now on.
            $returns = SalesReturn::query()->whereKey(array_keys($given))->orderBy('trans_date')->orderBy('id')->get();
            foreach ($returns as $return) {
                $this->write($return, $given[$return->id]);
            }
            $this->spent->returned($returns->map(fn (SalesReturn $return): array => ['return' => $return, 'points' => $this->byOrder($given[$return->id])])->all());
            foreach (SalesOrder::query()->findMany($orders) as $order) {
                $this->points->follow($order, invoiced: ! $goes);
            }
        });
    }

    private function hasPoints(SalesInvoice $invoice): bool
    {
        return array_filter($this->spent->on($this->idsOf($this->orders->of($invoice))), fn (PointsOnOrder $on): bool => $on->points > 0) !== [];
    }

    /**
     * What the points of its orders pay of an invoice, the oldest order first.
     *
     * @return list<array{sales_order_id: int, sales_invoice_id: null, points: int, value: int, amount: int}>
     */
    private function paying(SalesInvoice $invoice): array
    {
        if (Currencies::isForeignModel($invoice)) {
            return [];
        }
        $orders = $this->idsOf($this->orders->of($invoice));
        $on = $this->spent->on($orders);
        $taken = self::takenFrom($orders, $invoice);
        $left = max(0, $this->settlement->balanceExcept($invoice, $this->of($invoice)));
        $lines = [];
        foreach ($orders as $id) {
            $value = (int) $on[$id]->value;
            $points = $value <= 0 ? 0 : min($on[$id]->points - ($taken[$id] ?? 0), intdiv($left, $value));
            if ($points > 0) {
                $lines[] = ['sales_order_id' => $id, 'sales_invoice_id' => null, 'points' => $points, 'value' => $value, 'amount' => $points * $value];
                $left -= $points * $value;
            }
        }

        return $lines;
    }

    /** @param  list<array{sales_order_id: int, sales_invoice_id: ?int, points: int, value: int, amount: int}>  $lines */
    private function write(SalesInvoice|SalesReturn $document, array $lines): void
    {
        $standing = $this->of($document);
        $posting = $standing === null ? null : $this->postings->activePosting($standing);
        $before = $this->paid($standing, $posting !== null);

        if ($lines === []) {
            if ($posting !== null) {
                $this->postings->unpost($standing);
            }
            $standing?->delete();
            $after = $this->paid(null, false);
        } else {
            $settlement = $standing ?? new PointSettlement(['source_type' => $document->getMorphClass(), 'source_id' => $document->getKey()]);
            $settlement->fill([
                'number' => $document->number,
                'customer_id' => $document->customer_id,
                'branch_id' => $document->branch_id,
                'trans_date' => $this->dateOf($document, $lines, $posting === null ? null : $standing->trans_date),
                'amount' => array_sum(array_column($lines, 'amount')),
            ]);
            $changed = $settlement->isDirty() || $settlement->lines()->get()->map->only(array_keys($lines[0]))->all() !== $lines;
            if ($changed) {
                $settlement->save();
                $settlement->lines()->delete();
                $settlement->lines()->createMany($lines);
            }
            $approved = $this->approvals->isApproved($document);
            if ($approved && ($changed || $posting === null)) {
                $this->postings->post($settlement);
            } elseif (! $approved && $posting !== null) {
                $this->postings->unpost($settlement);
            }
            $after = $this->paid($settlement, $approved);
        }

        if ($before !== $after) {
            Auditor::log('points_settled', $document, $document->number, ['before' => $before, 'after' => $after]);
        }
    }

    /** @return array{points: int, amount: int} what a settlement pays; nothing while its document waits */
    private function paid(?PointSettlement $settlement, bool $posted): array
    {
        return $settlement === null || ! $posted ? ['points' => 0, 'amount' => 0]
            : ['points' => (int) $settlement->lines()->sum('points'), 'amount' => $settlement->amount];
    }

    /**
     * The document's own day, and for a return not before the invoice whose points it gives back. Once that month is
     * closed: the day it was posted with, else today.
     *
     * @param  list<array{sales_invoice_id: ?int}>  $lines
     */
    private function dateOf(SalesInvoice|SalesReturn $document, array $lines, ?CarbonImmutable $posted): CarbonImmutable
    {
        $day = CarbonImmutable::parse($document->trans_date);
        $invoiced = SalesInvoice::query()->whereKey(array_filter(array_column($lines, 'sales_invoice_id')))->max('trans_date');
        if ($invoiced !== null) { // max(null) would be this very moment
            $day = $day->max(CarbonImmutable::parse($invoiced));
        }

        return $this->periods->isClosed($day) ? $posted ?? CarbonImmutable::today() : $day;
    }

    /**
     * Holds everything a change of some documents writes, in the order an approval holds it: the documents, their
     * orders, and last the points of their customers, those they were for before included. Whoever works out the points
     * of documents starts here, so that two people at work on one customer wait for each other.
     *
     * @param  array{invoices: list<int>, returns: list<int>}  $reach
     * @param  SalesInvoice|null  $invoice  the one that changes, whose orders may give it points
     */
    public function hold(array $reach, ?SalesInvoice $invoice = null): void
    {
        $customers = [
            ...SalesInvoice::query()->whereKey($reach['invoices'])->orderBy('id')->lockForUpdate()->pluck('customer_id'),
            ...SalesReturn::query()->whereKey($reach['returns'])->orderBy('id')->lockForUpdate()->pluck('customer_id'),
            ...$this->within($reach)->pluck('customer_id'),
        ];
        $orders = PointSettlementLine::query()->whereHas('settlement', fn ($query) => $query->where('source_type', 'sales_invoice')->whereIn('source_id', $reach['invoices']))->pluck('sales_order_id')->all();
        SalesOrder::query()->whereKey([...$orders, ...($invoice === null ? [] : $this->idsOf($this->orders->of($invoice)))])->orderBy('id')->lockForUpdate()->get(['id']);
        $customers = array_unique(array_map(intval(...), $customers));
        sort($customers);
        array_map($this->ledger->lock(...), $customers);
    }

    /**
     * The settlements of some invoices and returns.
     *
     * @param  array{invoices: list<int>, returns: list<int>}  $reach
     * @return Builder<PointSettlement>
     */
    private function within(array $reach): Builder
    {
        return PointSettlement::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('source_type', 'sales_invoice')->whereIn('source_id', $reach['invoices']))
            ->orWhere(fn (Builder $query) => $query->where('source_type', 'sales_return')->whereIn('source_id', $reach['returns'])));
    }

    /**
     * @param  list<array{sales_order_id: int, points: int}>  $lines
     * @return array<int, int> points by order
     */
    private function byOrder(array $lines): array
    {
        $points = [];
        foreach ($lines as $line) {
            $points[$line['sales_order_id']] = ($points[$line['sales_order_id']] ?? 0) + $line['points'];
        }

        return $points;
    }

    /**
     * @param  list<SalesOrder>  $orders
     * @return list<int>
     */
    private function idsOf(array $orders): array
    {
        return array_map(fn (SalesOrder $order): int => (int) $order->getKey(), $orders);
    }
}
