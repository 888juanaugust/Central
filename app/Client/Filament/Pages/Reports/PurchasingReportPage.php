<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

use App\Client\Domain\Reports\PurchasingReports;
use App\Filament\Pages\Reports\ReportPage;
use App\Models\Purchasing\Vendor;
use Filament\Forms\Components\Select;

/** A purchasing report of Central's: the period, the branch and a vendor to keep. */
abstract class PurchasingReportPage extends ReportPage
{
    public static function group(): string
    {
        return 'Purchasing';
    }

    protected function defaultFilters(): array
    {
        return parent::defaultFilters() + ['vendor_id' => null];
    }

    protected function extraFilters(): array
    {
        return [
            Select::make('vendor_id')->label(__('Vendor'))->placeholder(__('All vendors'))
                ->options(fn () => Vendor::query()->orderBy('name')->pluck('name', 'id'))
                ->searchable()->native(false)->live(),
        ];
    }

    protected function vendor(): ?int
    {
        return filled($this->filters['vendor_id'] ?? null) ? (int) $this->filters['vendor_id'] : null;
    }

    protected function reports(): PurchasingReports
    {
        return app(PurchasingReports::class);
    }
}
