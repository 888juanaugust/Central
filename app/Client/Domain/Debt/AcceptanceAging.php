<?php

declare(strict_types=1);

namespace App\Client\Domain\Debt;

use App\Domain\Sales\Contracts\AgingDate;
use App\Models\Sales\DeliveryLine;
use App\Models\Sales\SalesInvoice;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Central's clock: an invoice ages from the acceptance, the day its goods
 * were delivered to the customer (the team's workflow, Dec 2026): the date of
 * the surat jalan its lines come from. Goods that left with the invoice itself
 * (a line straight from an order, or from no document) are accepted on the
 * invoice's own date; with both, the earliest day counts. The day is stamped
 * on the invoice (accepted_at) the first time it is asked for, once the lines
 * exist. The stamp is a cache of the documents, never edited by hand.
 */
final class AcceptanceAging implements AgingDate
{
    public function issued(SalesInvoice $invoice): CarbonInterface
    {
        if ($invoice->accepted_at !== null) {
            return CarbonImmutable::parse($invoice->accepted_at);
        }
        $accepted = $this->derive($invoice);
        if ($invoice->exists && $accepted !== null) {
            $invoice->forceFill(['accepted_at' => $accepted->toDateString()])->saveQuietly();
        }

        return $accepted ?? $invoice->trans_date;
    }

    public function issuedColumn(): string
    {
        return 'COALESCE(accepted_at, trans_date)';
    }

    /** The earliest delivery among the lines: a surat jalan's date, or the invoice's own for goods it delivered itself; null before the lines exist. */
    private function derive(SalesInvoice $invoice): ?CarbonImmutable
    {
        if (! $invoice->exists) {
            return null;
        }
        $lines = $invoice->lines()->get(['source_line_type', 'source_line_id']);
        if ($lines->isEmpty()) {
            return null;
        }
        $days = [];
        $deliveryLineIds = $lines->where('source_line_type', 'delivery_line')->pluck('source_line_id')->filter()->all();
        if ($deliveryLineIds !== []) {
            $delivered = DeliveryLine::query()->whereKey($deliveryLineIds)->join('deliveries', 'deliveries.id', '=', 'delivery_lines.delivery_id')->min('deliveries.trans_date');
            if ($delivered !== null) {
                $days[] = CarbonImmutable::parse($delivered)->startOfDay();
            }
        }
        if ($lines->contains(fn ($line) => $line->source_line_type !== 'delivery_line')) {
            $days[] = CarbonImmutable::parse($invoice->trans_date)->startOfDay();
        }

        return $days === [] ? CarbonImmutable::parse($invoice->trans_date) : min($days);
    }
}
