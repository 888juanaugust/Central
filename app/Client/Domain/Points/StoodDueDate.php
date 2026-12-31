<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Models\GeneralLedger\DocumentRevision;
use App\Models\Sales\SalesInvoice;
use Carbon\CarbonImmutable;

/**
 * The due date an invoice is measured by. It may be moved for as long as it
 * has not passed, and put right on the day it was entered whatever it says;
 * moved afterwards, the one that passed goes on counting, so a late invoice
 * is not made punctual by its date.
 */
final class StoodDueDate
{
    public function of(SalesInvoice $invoice): CarbonImmutable
    {
        $own = $this->day($invoice->due_date ?? $invoice->trans_date);
        $stood = null;
        $last = null;
        $entered = $this->day($invoice->created_at ?? today());
        foreach (DocumentRevision::query()->where('document_type', $invoice->getMorphClass())->where('document_id', $invoice->getKey())->orderBy('revision')->get() as $revision) {
            $after = $revision->after['header']['due_date'] ?? null;
            if ($after === null) {
                continue;
            }
            $before = $revision->before['header']['due_date'] ?? $after;
            $stood ??= $this->day($before);
            $last = $this->day($after);
            $on = $this->day($revision->created_at);
            if (! $last->equalTo($this->day($before)) && $this->mayMove($stood, $entered, $on)) {
                [$stood, $entered] = [$last, $on];
            }
        }
        if ($stood === null) {
            return $own;
        }

        // An invoice being saved right now has no revision of it yet.
        return $own->equalTo($last) || ! $this->mayMove($stood, $entered, $this->day(today())) ? $stood : $own;
    }

    private function mayMove(CarbonImmutable $stood, CarbonImmutable $entered, CarbonImmutable $on): bool
    {
        return $on->lessThanOrEqualTo($stood->max($entered));
    }

    private function day(mixed $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay();
    }
}
