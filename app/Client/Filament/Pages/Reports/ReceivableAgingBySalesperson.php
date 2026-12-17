<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

/** Receivable Aging by Salesperson (receivable-aging-by-salesperson). */
class ReceivableAgingBySalesperson extends SalespersonReportPage
{
    public static function reportKey(): string
    {
        return 'receivable-aging-by-salesperson';
    }

    public static function title(): string
    {
        return __('Receivable Aging by Salesperson');
    }

    public static function description(): string
    {
        return __("What each salesperson's customers owe at the period's end, spread by age in the buckets Preferences set.");
    }

    protected function view(): string
    {
        return 'aging';
    }
}
