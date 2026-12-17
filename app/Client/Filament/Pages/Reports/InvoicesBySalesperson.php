<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

/** Sales Invoices by Salesperson (sales-invoices-by-salesperson). */
class InvoicesBySalesperson extends SalespersonReportPage
{
    public static function reportKey(): string
    {
        return 'sales-invoices-by-salesperson';
    }

    public static function title(): string
    {
        return __('Sales Invoices by Salesperson');
    }

    public static function description(): string
    {
        return __('The invoices dated in the period, under the salesperson of each, with tax base, VAT, total and what is still owed today.');
    }

    protected function view(): string
    {
        return 'invoices';
    }
}
