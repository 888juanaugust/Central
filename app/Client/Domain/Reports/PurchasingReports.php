<?php

declare(strict_types=1);

namespace App\Client\Domain\Reports;

use App\Domain\Reports\Period;
use App\Domain\Settlement\SettlementService;
use App\Domain\Shared\Format;
use App\Models\Purchasing\GoodsReceipt;
use App\Models\Purchasing\GoodsReceiptLine;
use App\Models\Purchasing\PurchaseDownPayment;
use App\Models\Purchasing\PurchaseInvoice;
use App\Models\Purchasing\PurchaseInvoiceDownPayment;
use App\Models\Purchasing\PurchaseInvoiceLine;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\PurchaseOrderLine;
use App\Models\Purchasing\PurchaseReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What the purchasing chain did, read from its documents: the down payments
 * and where they went, each purchase order from order to payment, what is
 * still on order per item, and the documents themselves as a list or line by
 * line. A line's value is what it adds to its document's total: its amount
 * after its share of the header discount, with its tax when the prices are
 * before tax (`lineValue()`). Nothing is stored.
 */
final class PurchasingReports
{
    public const DOCUMENTS = ['purchase_order', 'goods_receipt', 'purchase_invoice', 'purchase_return'];

    public function __construct(private readonly SettlementService $settlement) {}

    /** @return array<string, string> */
    public static function documentLabels(): array
    {
        return ['purchase_order' => __('Purchase orders'), 'goods_receipt' => __('Goods receipts'), 'purchase_invoice' => __('Purchase invoices'), 'purchase_return' => __('Purchase returns')];
    }

    /**
     * The down payments dated in the period: how much, how much the invoices
     * have used, what is left, and on which invoices.
     *
     * @return list<array<string, mixed>>
     */
    public function downPayments(Period $period, ?int $vendorId = null): array
    {
        $payments = PurchaseDownPayment::query()->with('vendor')
            ->whereBetween('trans_date', [$period->fromDate(), $period->untilDate()])
            ->when($period->branchId, fn (Builder $q) => $q->where('branch_id', $period->branchId))
            ->when($vendorId, fn (Builder $q) => $q->where('vendor_id', $vendorId))
            ->orderBy('trans_date')->orderBy('number')->get();
        $uses = PurchaseInvoiceDownPayment::query()->whereIn('purchase_down_payment_id', $payments->pluck('id'))->get()->groupBy('purchase_down_payment_id');
        $invoices = PurchaseInvoice::query()->whereKey($uses->flatten()->pluck('purchase_invoice_id')->unique()->all())->pluck('number', 'id');

        $rows = [];
        $sum = ['total' => 0, 'paid' => 0, 'used' => 0, 'left' => 0];
        foreach ($payments as $payment) {
            $used = (int) ($uses[$payment->id] ?? collect())->sum('amount');
            $row = [
                'id' => $payment->id,
                'trans_date' => $payment->trans_date?->toDateString(),
                'number' => $payment->number,
                'vendor' => $payment->vendor?->name ?? '—',
                'total' => (int) $payment->total,
                'paid' => (int) $payment->total - $this->settlement->balance($payment),
                'used' => $used,
                'left' => (int) $payment->total - $used,
                'used_on' => ($uses[$payment->id] ?? collect())->map(fn ($use) => $invoices[$use->purchase_invoice_id] ?? '?')->unique()->implode(', '),
            ];
            foreach (array_keys($sum) as $key) {
                $sum[$key] += $row[$key];
            }
            $rows[] = $row;
        }

        return $rows === [] ? [] : [...$rows, ['id' => 'total', 'number' => __('Total'), 'is_total' => true] + $sum];
    }

    /**
     * Each purchase order dated in the period from order to payment: ordered,
     * received (in base units and as a share), invoiced, paid and what is
     * still owed on what was invoiced. An invoice line counts for the order it
     * was pulled from, straight or through its goods receipt; what it paid is
     * its invoice's paid share.
     *
     * @return list<array<string, mixed>>
     */
    public function orderHistory(Period $period, ?int $vendorId = null): array
    {
        $orders = PurchaseOrder::query()->with(['vendor', 'lines'])
            ->whereBetween('trans_date', [$period->fromDate(), $period->untilDate()])
            ->when($period->branchId, fn (Builder $q) => $q->where('branch_id', $period->branchId))
            ->when($vendorId, fn (Builder $q) => $q->where('vendor_id', $vendorId))
            ->orderBy('trans_date')->orderBy('number')->get();
        $orderLines = $orders->flatMap->lines;
        $receiptLines = GoodsReceiptLine::query()->where('source_line_type', 'purchase_order_line')->whereIn('source_line_id', $orderLines->pluck('id'))->get(['id', 'source_line_id']);
        $orderOfLine = $orderLines->pluck('purchase_order_id', 'id');
        $orderOfReceiptLine = $receiptLines->mapWithKeys(fn ($l) => [$l->id => $orderOfLine[$l->source_line_id] ?? null]);
        $invoiceLines = PurchaseInvoiceLine::query()->with('purchaseInvoice')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('source_line_type', 'purchase_order_line')->whereIn('source_line_id', $orderLines->pluck('id')))
                ->orWhere(fn (Builder $q) => $q->where('source_line_type', 'goods_receipt_line')->whereIn('source_line_id', $receiptLines->pluck('id'))))
            ->get();

        $invoiced = [];
        $paid = [];
        $numbers = [];
        $paidShare = [];
        foreach ($invoiceLines as $line) {
            $orderId = $line->source_line_type === 'purchase_order_line' ? ($orderOfLine[$line->source_line_id] ?? null) : ($orderOfReceiptLine[$line->source_line_id] ?? null);
            $invoice = $line->purchaseInvoice;
            if ($orderId === null || $invoice === null) {
                continue;
            }
            $value = $this->lineValue($line, $invoice);
            $paidShare[$invoice->id] ??= (int) $invoice->total > 0 ? BigDecimal::of((int) $invoice->total - $this->settlement->balance($invoice))->dividedBy((int) $invoice->total, 8, RoundingMode::HalfUp) : BigDecimal::zero();
            $invoiced[$orderId] = ($invoiced[$orderId] ?? 0) + $value;
            $paid[$orderId] = ($paid[$orderId] ?? 0) + $paidShare[$invoice->id]->multipliedBy($value)->toScale(0, RoundingMode::HalfUp)->toInt();
            $numbers[$orderId][$invoice->number] = true;
        }

        $rows = [];
        $sum = ['ordered_value' => 0, 'invoiced' => 0, 'paid' => 0, 'owed' => 0];
        foreach ($orders as $order) {
            $ordered = $order->lines->reduce(fn (BigDecimal $c, $l) => $c->plus((string) $l->base_quantity), BigDecimal::zero());
            $received = $order->lines->reduce(fn (BigDecimal $c, $l) => $c->plus((string) $l->processed_quantity), BigDecimal::zero());
            $row = [
                'id' => $order->id,
                'trans_date' => $order->trans_date?->toDateString(),
                'number' => $order->number,
                'vendor' => $order->vendor?->name ?? '—',
                'ordered' => (string) $ordered,
                'received' => (string) $received,
                'received_share' => $ordered->isPositive() ? Format::percent((string) $received->multipliedBy(100)->dividedBy($ordered, 1, RoundingMode::HalfUp)) : '',
                'ordered_value' => (int) $order->total,
                'invoiced' => $invoiced[$order->id] ?? 0,
                'paid' => $paid[$order->id] ?? 0,
                'owed' => ($invoiced[$order->id] ?? 0) - ($paid[$order->id] ?? 0),
                'invoices' => implode(', ', array_keys($numbers[$order->id] ?? [])),
                'status' => Format::code((string) $order->status, 'fulfilment'),
            ];
            foreach (array_keys($sum) as $key) {
                $sum[$key] += $row[$key];
            }
            $rows[] = $row;
        }

        return $rows === [] ? [] : [...$rows, ['id' => 'total', 'number' => __('Total'), 'is_total' => true] + $sum];
    }

    /**
     * What is still on order, per item: the lines of open purchase orders
     * dated in the period, the quantity not yet received and its value (the
     * line's value for the part still to come).
     *
     * @return list<array<string, mixed>>
     */
    public function openByItem(Period $period, ?int $vendorId = null): array
    {
        $lines = PurchaseOrderLine::query()->with(['purchaseOrder', 'item'])
            ->whereHas('purchaseOrder', fn (Builder $q) => $q->whereIn('status', ['pending', 'partial'])
                ->whereBetween('trans_date', [$period->fromDate(), $period->untilDate()])
                ->when($period->branchId, fn (Builder $b) => $b->where('branch_id', $period->branchId))
                ->when($vendorId, fn (Builder $b) => $b->where('vendor_id', $vendorId)))
            ->whereColumn('processed_quantity', '<', 'base_quantity')
            ->get();

        $byItem = [];
        foreach ($lines as $line) {
            $base = BigDecimal::of((string) $line->base_quantity);
            $open = $base->minus((string) $line->processed_quantity);
            $value = $base->isPositive() ? BigDecimal::of($this->lineValue($line, $line->purchaseOrder))->multipliedBy($open)->dividedBy($base, 0, RoundingMode::HalfUp)->toInt() : 0;
            $id = (int) $line->item_id;
            $byItem[$id] ??= ['id' => $id, 'code' => $line->item?->number ?? '', 'name' => $line->item?->name ?? '', 'ordered' => BigDecimal::zero(), 'received' => BigDecimal::zero(), 'open' => BigDecimal::zero(), 'value' => 0, 'orders' => [], 'oldest' => null];
            $byItem[$id]['ordered'] = $byItem[$id]['ordered']->plus($base);
            $byItem[$id]['received'] = $byItem[$id]['received']->plus((string) $line->processed_quantity);
            $byItem[$id]['open'] = $byItem[$id]['open']->plus($open);
            $byItem[$id]['value'] += $value;
            $byItem[$id]['orders'][$line->purchase_order_id] = true;
            $date = $line->purchaseOrder?->trans_date?->toDateString();
            $byItem[$id]['oldest'] = $byItem[$id]['oldest'] === null || ($date !== null && $date < $byItem[$id]['oldest']) ? $date : $byItem[$id]['oldest'];
        }
        usort($byItem, fn ($a, $b) => $a['code'] <=> $b['code']);

        $rows = [];
        $total = 0;
        foreach ($byItem as $row) {
            $rows[] = ['id' => $row['id'], 'code' => $row['code'], 'name' => $row['name'], 'ordered' => (string) $row['ordered'], 'received' => (string) $row['received'], 'open' => (string) $row['open'], 'value' => $row['value'], 'orders' => count($row['orders']), 'oldest' => $row['oldest']];
            $total += $row['value'];
        }

        return $rows === [] ? [] : [...$rows, ['id' => 'total', 'code' => __('Total'), 'value' => $total, 'is_total' => true]];
    }

    /**
     * The purchase documents of one kind dated in the period: one row per
     * document, or with the detail one row per line.
     *
     * @return list<array<string, mixed>>
     */
    public function documents(string $kind, Period $period, bool $detail = false, ?int $vendorId = null): array
    {
        $class = match ($kind) {
            'goods_receipt' => GoodsReceipt::class,
            'purchase_invoice' => PurchaseInvoice::class,
            'purchase_return' => PurchaseReturn::class,
            default => PurchaseOrder::class,
        };
        $documents = $class::query()->with(['vendor', 'branch', ...($detail ? ['lines.item', 'lines.unit'] : [])])
            ->whereBetween('trans_date', [$period->fromDate(), $period->untilDate()])
            ->when($period->branchId, fn (Builder $q) => $q->where('branch_id', $period->branchId))
            ->when($vendorId, fn (Builder $q) => $q->where('vendor_id', $vendorId))
            ->orderBy('trans_date')->orderBy('number')->get();

        $rows = [];
        $sum = ['dpp' => 0, 'tax' => 0, 'total' => 0];
        foreach ($documents as $document) {
            $head = ['trans_date' => $document->trans_date?->toDateString(), 'number' => $document->number, 'vendor' => $document->vendor?->name ?? '—'];
            if (! $detail) {
                $row = ['id' => $document->id] + $head + ['branch' => $document->branch?->name ?? '', 'dpp' => (int) $document->dpp_total, 'tax' => (int) $document->tax_total, 'total' => (int) $document->total, 'status' => $this->statusOf($document)];
                foreach (array_keys($sum) as $key) {
                    $sum[$key] += $row[$key];
                }
                $rows[] = $row;

                continue;
            }
            foreach ($document->lines->sortBy('sort') as $line) {
                $row = ['id' => $document->id.'-'.$line->id] + $head + [
                    'code' => $line->item?->number ?? '', 'item' => $line->item?->name ?? '', 'quantity' => (string) $line->quantity, 'unit' => $line->unit?->name ?? '',
                    'unit_price' => (string) $line->unit_price, 'dpp' => (int) $line->dpp_amount, 'tax' => (int) $line->tax_amount, 'total' => $this->lineValue($line, $document),
                ];
                foreach (array_keys($sum) as $key) {
                    $sum[$key] += $row[$key];
                }
                $rows[] = $row;
            }
        }

        return $rows === [] ? [] : [...$rows, ['id' => 'total', 'number' => __('Total'), 'is_total' => true] + $sum];
    }

    /**
     * What a line adds to its document's total: its amount less its share of
     * the header discount (in proportion to the subtotal), plus its tax when
     * the prices are before tax. Charges belong to the document, not a line.
     */
    private function lineValue(Model $line, ?Model $document): int
    {
        $amount = (int) $line->amount;
        $subtotal = (int) ($document?->subtotal ?? 0);
        $discount = (int) ($document?->discount_amount ?? 0);
        $share = $subtotal > 0 && $discount !== 0
            ? BigDecimal::of($discount)->multipliedBy($amount)->dividedBy($subtotal, 0, RoundingMode::HalfUp)->toInt()
            : 0;

        return $amount - $share + ($document?->inclusive_tax ? 0 : (int) $line->tax_amount);
    }

    private function statusOf(Model $document): string
    {
        if ($document instanceof PurchaseInvoice || $document instanceof PurchaseReturn) {
            return Format::code((string) $document->payment_status, 'payment');
        }

        return Format::code((string) $document->status, 'fulfilment');
    }
}
