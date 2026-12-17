<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

/** Purchase Down Payments and their Use (purchase-down-payment-use). */
class PurchaseDownPaymentUse extends PurchasingReportPage
{
    public static function reportKey(): string
    {
        return 'purchase-down-payment-use';
    }

    public static function title(): string
    {
        return __('Purchase Down Payments and their Use');
    }

    public static function description(): string
    {
        return __('Each down payment to a vendor dated in the period: how much, how much was paid, how much the purchase invoices have used, what is left and on which invoices.');
    }

    protected function rows(): array
    {
        return $this->reports()->downPayments($this->period(), $this->vendor());
    }

    protected function columns(): array
    {
        return [
            static::date('trans_date', __('Date')),
            static::text('number', __('Down payment No.')),
            static::text('vendor', __('Vendor')),
            static::money('total', __('Amount')),
            static::money('paid', __('Paid')),
            static::money('used', __('Used')),
            static::money('left', __('Left')),
            static::text('used_on', __('Used on')),
        ];
    }

    protected function exportHeaders(): array
    {
        return [__('Date'), __('Down payment No.'), __('Vendor'), __('Amount'), __('Paid'), __('Used'), __('Left'), __('Used on')];
    }

    protected function exportRow(array $row): array
    {
        return [$row['trans_date'] ?? null, $row['number'] ?? null, $row['vendor'] ?? null, $row['total'] ?? null, $row['paid'] ?? null, $row['used'] ?? null, $row['left'] ?? null, $row['used_on'] ?? null];
    }
}
