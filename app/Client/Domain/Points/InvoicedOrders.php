<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Models\Sales\DeliveryLine;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesOrderLine;

/** Which orders an invoice bills: those its lines were pulled from, straight or through a delivery. */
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
}
