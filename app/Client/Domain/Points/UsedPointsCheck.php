<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Models\PointSettlement;
use App\Client\Models\PointSettlementLine;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Currency\Currencies;
use App\Models\Approval\ApprovalRequest;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesReturn;
use App\Models\Settlement\PaymentAllocation;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads what the orders of the open company used of the points against the
 * orders, the invoices points pay and the returns that gave some back, for
 * the nightly check. It names what differs and repairs nothing.
 */
final class UsedPointsCheck
{
    public function __construct(
        private readonly SpentPoints $spent,
        private readonly InvoicedOrders $invoiced,
        private readonly ReturnedPoints $returned,
        private readonly ApprovalEngine $approvals,
    ) {}

    /** @return list<array{number: string, ledger: int, documents: int}> in points */
    public function drift(): array
    {
        return [...$this->orders(), ...$this->settlements()];
    }

    /**
     * On an order stand at least the points invoices took, and above that no more than it has room for.
     *
     * @return list<array{number: string, ledger: int, documents: int}>
     */
    private function orders(): array
    {
        $numbers = $this->spent->orders();
        $settled = PointSettlementLine::query()->distinct()->pluck('sales_order_id')->all();
        $found = [];
        foreach (array_chunk(array_values(array_unique([...array_keys($numbers), ...$settled])), 200) as $ids) {
            $on = $this->spent->on($ids);
            $taken = PointSettlements::takenFrom($ids);
            $orders = SalesOrder::query()->findMany($ids)->keyBy('id');
            foreach ($ids as $id) {
                [$ledger, $took, $order] = [$on[$id]->points, $taken[$id] ?? 0, $orders->get($id)];
                if ($ledger === $took) {
                    continue; // most of them: on invoices, with nothing left
                }
                $documents = max($took, min($ledger, $order === null ? 0 : $this->room($order, $on[$id])));
                if ($ledger !== $documents) {
                    $found[] = ['number' => (string) ($order->number ?? $numbers[$id] ?? $id), 'ledger' => $ledger, 'documents' => $documents];
                }
            }
        }

        return $found;
    }

    /** How many points may stand on the order as it is now: the rules OrderPoints::follow() follows. */
    private function room(SalesOrder $order, PointsOnOrder $now): int
    {
        $status = $this->approvals->status($order);
        $none = $status === ApprovalRequest::REJECTED || Currencies::isForeignModel($order) || $this->spent->customersOf($order) !== [(int) $order->customer_id]
            || ($status === ApprovalRequest::APPROVED && $this->invoiced->isWhole($order));

        return $none || (int) $now->value <= 0 ? 0 : intdiv((int) $order->total, $now->value);
    }

    /**
     * A settlement pays its approved invoice, or takes off its approved return, exactly what its lines say; and a
     * return gave back the points its goods and its credit give now.
     *
     * @return list<array{number: string, ledger: int, documents: int}>
     */
    private function settlements(): array
    {
        $found = [];
        $returned = $this->spent->returns();
        $due = $this->due();
        PointSettlement::query()->with('lines')->chunkById(200, function (Collection $settlements) use (&$found, &$returned, &$due): void {
            $ids = $settlements->groupBy('source_type')->map->pluck('source_id');
            $invoices = SalesInvoice::query()->findMany($ids->get('sales_invoice', []))->keyBy('id');
            $returns = SalesReturn::query()->findMany($ids->get('sales_return', []))->keyBy('id');
            $paid = PaymentAllocation::query()->active()->where('payment_type', (new PointSettlement)->getMorphClass())->whereIn('payment_id', $settlements->modelKeys())
                ->groupBy('payment_id')->selectRaw('payment_id, abs(sum(amount)) as amount')->pluck('amount', 'payment_id');
            foreach ($settlements as $settlement) {
                $isReturn = $settlement->source_type === 'sales_return';
                $document = ($isReturn ? $returns : $invoices)->get($settlement->source_id);
                $lines = $document !== null && $this->approvals->isApproved($document) ? $settlement->lines : $settlement->lines->take(0);
                $points = (int) $lines->sum('points');
                $pays = (int) $paid->get($settlement->id, 0);
                if ($isReturn) {
                    $given = $returned[$settlement->source_id]['points'] ?? 0;
                    $points = $due[$settlement->source_id] ?? $points;
                    unset($returned[$settlement->source_id], $due[$settlement->source_id]);
                }
                $ledger = match (true) {
                    $isReturn && $given !== $points => $given,
                    $pays !== (int) $lines->sum('amount') => intdiv($pays, max(1, (int) $settlement->lines->max('value'))),
                    default => null,
                };
                if ($ledger !== null) {
                    $found[] = ['number' => $settlement->number, 'ledger' => $ledger, 'documents' => $points];
                }
            }
        });
        foreach ($returned as ['number' => $number, 'points' => $points]) { // given back with no settlement to say so
            $found[] = ['number' => $number, 'ledger' => $points, 'documents' => 0];
        }
        $missing = array_filter(array_diff_key($due, $returned)); // should have given some back, and has neither
        foreach (SalesReturn::query()->orderBy('id')->findMany(array_keys($missing)) as $return) {
            $found[] = ['number' => $return->number, 'ledger' => 0, 'documents' => $missing[$return->id]];
        }

        return $found;
    }

    /** @return array<int, int> the points each return of goods that points paid for gives back now, by its id; not of one a closed month keeps as it is */
    private function due(): array
    {
        $due = $seen = [];
        SalesInvoice::query()->whereIn('id', PointSettlement::query()->select('source_id')->where('source_type', 'sales_invoice'))
            ->chunkById(200, function (Collection $invoices) use (&$due, &$seen): void {
                foreach ($invoices as $invoice) {
                    if (isset($seen[$invoice->id])) {
                        continue; // worked out with another invoice of its deliveries
                    }
                    $reach = $this->returned->reach($invoice);
                    $seen += array_fill_keys($reach['invoices'], true);
                    foreach ($reach['returns'] === [] ? [] : $this->returned->givenBack(...$reach) as $return => $lines) {
                        $due[$return] = (int) array_sum(array_column($lines, 'points'));
                    }
                }
            });

        return $due;
    }
}
