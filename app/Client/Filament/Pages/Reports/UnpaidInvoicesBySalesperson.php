<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

/** Unpaid Invoices by Salesperson (unpaid-invoices-by-salesperson). */
class UnpaidInvoicesBySalesperson extends SalespersonReportPage
{
    public static function reportKey(): string
    {
        return 'unpaid-invoices-by-salesperson';
    }

    public static function title(): string
    {
        return __('Unpaid Invoices by Salesperson');
    }

    public static function description(): string
    {
        return __("The invoices still owed at the period's end, under the salesperson of each, with the day each ages from, its due date and what is left to pay.");
    }

    protected function view(): string
    {
        return 'unpaid';
    }
}
