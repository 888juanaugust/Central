<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Models\Sales\DeliveryLine;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesInvoiceLine;
use App\Models\Sales\SalesReturn;

/** Which invoices a sales return belongs to: the one it names, or those made from the delivery it names. */
final class ReturnedGoods
{
    /** @return list<int> by the invoices' dates; none for a return that names no document */
    public function invoicesOf(SalesReturn $return): array
    {
        if (! $return->source_id) {
            return [];
        }

        return match ($return->source_type) {
            'sales_invoice' => [(int) $return->source_id],
            'delivery' => SalesInvoice::query()
                ->whereIn('id', SalesInvoiceLine::query()->select('sales_invoice_id')->where('source_line_type', 'delivery_line')
                    ->whereIn('source_line_id', DeliveryLine::query()->select('id')->where('delivery_id', $return->source_id)))
                ->orderBy('trans_date')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            default => [],
        };
    }
}
