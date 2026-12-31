<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Models\CustomerPointSetting;
use Carbon\CarbonImmutable;

/** The settings of customer points in force from a date. */
final readonly class PointTerms
{
    public function __construct(
        public CarbonImmutable $startsOn,
        public bool $enabled,
        /** Rupiah of purchases before tax that give one point. */
        public ?int $purchasePerPoint,
        /** Rupiah one point takes off what a customer pays. */
        public ?int $valuePerPoint,
        /** Of the points returned goods earned, the percentage taken back. */
        public int $returnPercent,
        /** How long points last, from the day they are earned. */
        public int $months,
    ) {}

    public static function of(CustomerPointSetting $setting): self
    {
        return new self($setting->starts_on, $setting->enabled, $setting->purchase_per_point, $setting->value_per_point, $setting->return_percent, $setting->months);
    }

    /** @return array<string, mixed> as the activity log keeps them */
    public function toArray(): array
    {
        return [
            'starts_on' => $this->startsOn->toDateString(), 'enabled' => $this->enabled, 'purchase_per_point' => $this->purchasePerPoint,
            'value_per_point' => $this->valuePerPoint, 'return_percent' => $this->returnPercent, 'months' => $this->months,
        ];
    }
}
