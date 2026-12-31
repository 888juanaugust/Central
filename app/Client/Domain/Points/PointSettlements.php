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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lets the points on an order pay its invoices. Beside an invoice stands one
 * settlement, worked out again whenever the invoice is saved or decided: each
 * of its orders gives the points no other invoice took, as far as something
 * is left to pay. It reaches the ledgers while the invoice is approved; until
 * then its points are only kept for it.
 */
final class PointSettlements
{
    public function __construct(
        private readonly InvoicedOrders $orders,
        private readonly SpentPoints $spent,
        private readonly OrderPoints $points,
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

    public function of(SalesInvoice $document): ?PointSettlement
    {
        return PointSettlement::query()->where('source_type', $document->getMorphClass())->where('source_id', $document->getKey())->first();
    }

    /** Makes the invoice's settlement what it should be now. */
    public function follow(SalesInvoice $invoice): void
    {
        $orders = $this->idsOf($this->orders->of($invoice));
        if ($this->of($invoice) === null && array_filter($this->spent->on($orders), fn (PointsOnOrder $on): bool => $on->points > 0) === []) {
            return; // most invoices: nothing to hold
        }
        DB::transaction(function () use ($invoice, $orders): void {
            // Held in the order an approval holds them: the documents, the customer's points last.
            $invoice = SalesInvoice::query()->lockForUpdate()->find($invoice->getKey());
            SalesOrder::query()->whereKey($orders)->orderBy('id')->lockForUpdate()->get(['id']);
            if ($invoice !== null) {
                $this->hold($invoice);
                $this->write($invoice, $this->paying($invoice));
                array_map($this->points->keepWhatInvoicesTook(...), $this->orders->of($invoice));
            }
        });
    }

    /** Takes the invoice's settlement away: its points are the orders' again. */
    public function withdraw(SalesInvoice $invoice): void
    {
        if ($this->of($invoice) !== null) {
            DB::transaction(function () use ($invoice): void {
                $this->hold($invoice);
                $this->write($invoice, []);
            });
        }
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
    private function write(SalesInvoice $document, array $lines): void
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
                'trans_date' => $this->periods->isClosed($document->trans_date) ? ($posting === null ? CarbonImmutable::today() : $standing->trans_date) : $document->trans_date,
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

    /** Holds the points of the invoice's customer, and of the one it was for before. */
    private function hold(SalesInvoice $document): void
    {
        $customers = array_unique(array_filter([(int) $document->customer_id, (int) $this->of($document)?->customer_id]));
        sort($customers);
        array_map($this->ledger->lock(...), $customers);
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
