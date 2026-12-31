<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Models\Sales\DeliveryLine;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesInvoiceLine;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesOrderLine;
use Brick\Math\BigDecimal;

/** Which orders an invoice bills, those its lines were pulled from, straight or through a delivery; and whether an order is billed whole. */
final class InvoicedOrders
{
    /** @return list<SalesOrder> of the invoice's own customer, the oldest first */
    public function of(SalesInvoice $invoice): array
    {
        $sources = $invoice->lines()->whereNotNull('source_line_id')->get(['source_line_type', 'source_line_id'])->groupBy('source_line_type')->map->pluck('source_line_id');
        $lines = [
            ...$sources->get('sales_order_line', collect())->all(),
            ...DeliveryLine::query()->whereIn('id', $sources->get('delivery_line', collect()))->where('source_line_type', 'sales_order_line')->pluck('source_line_id')->all(),
        ];
        if ($lines === []) {
            return [];
        }

        return SalesOrder::query()->where('customer_id', $invoice->customer_id)
            ->whereIn('id', SalesOrderLine::query()->select('sales_order_id')->whereIn('id', $lines))
            ->orderBy('trans_date')->orderBy('id')->get()->all();
    }

    /** Whether all goods of the order are on invoices, those that wait for approval included. */
    public function isWhole(SalesOrder $order): bool
    {
        $lines = $order->lines()->pluck('base_quantity', 'id');
        $deliveryLines = DeliveryLine::query()->where('source_line_type', 'sales_order_line')->whereIn('source_line_id', $lines->keys())->pluck('source_line_id', 'id');
        $billed = [];
        foreach (SalesInvoiceLine::query()
            ->where(fn ($query) => $query->where('source_line_type', 'sales_order_line')->whereIn('source_line_id', $lines->keys()))
            ->orWhere(fn ($query) => $query->where('source_line_type', 'delivery_line')->whereIn('source_line_id', $deliveryLines->keys()))
            ->get(['source_line_type', 'source_line_id', 'base_quantity']) as $line) {
            $of = $line->source_line_type === 'delivery_line' ? $deliveryLines[$line->source_line_id] : $line->source_line_id;
            $billed[$of] = ($billed[$of] ?? BigDecimal::zero())->plus((string) $line->base_quantity);
        }

        return $lines->every(fn ($ordered, int $id): bool => ($billed[$id] ?? BigDecimal::zero())->isGreaterThanOrEqualTo((string) $ordered));
    }
}
