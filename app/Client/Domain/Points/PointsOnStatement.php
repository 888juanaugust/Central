<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Models\PointSettlement;
use App\Domain\Reports\Period;
use App\Models\GeneralLedger\Posting;

/** What points paid, on a customer's statement: a payment beside the invoice, a charge where a return gave the points back. */
final class PointsOnStatement
{
    /** @return list<array{id: string, trans_date: string, order: int, number: string, kind: string, charge: ?int, payment: ?int}> up to the period's end */
    public static function entries(string $party, int $partyId, Period $period): array
    {
        if ($party !== 'customer') {
            return [];
        }

        return PointSettlement::query()->where('customer_id', $partyId)->where('trans_date', '<=', $period->untilDate())
            ->when($period->branchId, fn ($query) => $query->where('branch_id', $period->branchId))
            ->whereIn('id', Posting::active()->select('document_id')->where('document_type', 'point_settlement'))
            ->get()->map(fn (PointSettlement $settlement): array => [
                'id' => $settlement->postingKey(), 'trans_date' => $settlement->trans_date->toDateString(), 'number' => $settlement->number, 'kind' => __('Points'),
                ...($settlement->source_type === 'sales_return' ? ['order' => 1, 'charge' => $settlement->amount, 'payment' => null] : ['order' => 2, 'charge' => null, 'payment' => $settlement->amount]),
            ])->all();
    }
}
