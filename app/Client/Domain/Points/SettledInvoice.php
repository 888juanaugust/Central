<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use Carbon\CarbonImmutable;

/** Whether an invoice was paid by its due date, and how much of it in money. */
final readonly class SettledInvoice
{
    public function __construct(
        /** The day nothing was open any more; null while something is. */
        public ?CarbonImmutable $settledOn,
        /** The due date that counts: one moved after it had passed does not. */
        public CarbonImmutable $dueOn,
        public int $money,
        /** Settled without money: discounts on receipts and write-offs. */
        public int $lowering,
    ) {}

    public function onTime(): bool
    {
        return $this->settledOn !== null && $this->settledOn->lessThanOrEqualTo($this->dueOn);
    }
}
