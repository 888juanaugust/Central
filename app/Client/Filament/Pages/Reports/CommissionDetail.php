<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

/** Commission per Invoice (commission-per-invoice). */
class CommissionDetail extends SalespersonReportPage
{
    public static function reportKey(): string
    {
        return 'commission-per-invoice';
    }

    public static function title(): string
    {
        return __('Commission per Invoice');
    }

    public static function description(): string
    {
        return __("The commission of the period on the commission statement, spread over the invoices and returns that made each salesperson's sales by their share.");
    }

    protected function view(): string
    {
        return 'commission';
    }
}
