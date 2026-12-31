<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Models\CustomerPointEntry;
use Carbon\CarbonImmutable;

/** A line of the points ledger before it is written: what a document, an order or the Owner says it should hold. */
final readonly class PointRow
{
    public function __construct(
        public int $customerId,
        public int $companyId,
        /** One of the kinds of PointLedger. */
        public string $kind,
        /** Signed: what is given above zero, what is taken below it. */
        public int $points,
        public CarbonImmutable $on,
        /** What expires together; a row that takes points carries the lot it takes from. */
        public string $lot,
        public ?CarbonImmutable $expiresOn = null,
        public ?string $sourceType = null,
        public ?int $sourceId = null,
        public ?string $sourceNumber = null,
        /** The rate, or the value of a point, on the day. */
        public ?int $rate = null,
        public ?string $reason = null,
        /** The line whose points this one gives back. */
        public ?int $givesBackId = null,
    ) {}

    public static function of(CustomerPointEntry $entry): self
    {
        return new self($entry->customer_id, $entry->company_id, $entry->kind, $entry->points, $entry->entry_date, $entry->lot, $entry->expires_on,
            $entry->source_type, $entry->source_id, $entry->source_number, $entry->rate, $entry->reason, $entry->gives_back_id);
    }

    /** @return array<string, int|string|null> the ledger's columns; two rows that say the same have the same */
    public function columns(): array
    {
        return [
            'customer_id' => $this->customerId, 'company_id' => $this->companyId, 'kind' => $this->kind, 'points' => $this->points,
            'entry_date' => $this->on->toDateString(), 'expires_on' => $this->expiresOn?->toDateString(), 'lot' => $this->lot,
            'source_type' => $this->sourceType, 'source_id' => $this->sourceId, 'source_number' => $this->sourceNumber, 'rate' => $this->rate, 'reason' => $this->reason, 'gives_back_id' => $this->givesBackId,
        ];
    }
}
