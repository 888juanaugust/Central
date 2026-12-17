<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

/** Purchase Order History (purchase-order-history). */
class PurchaseOrderHistory extends PurchasingReportPage
{
    public static function reportKey(): string
    {
        return 'purchase-order-history';
    }

    public static function title(): string
    {
        return __('Purchase Order History');
    }

    public static function description(): string
    {
        return __('Each purchase order dated in the period from order to payment: ordered and received quantity, the invoices made from it, what they paid and what is still owed.');
    }

    protected function rows(): array
    {
        return $this->reports()->orderHistory($this->period(), $this->vendor());
    }

    protected function columns(): array
    {
        return [
            static::date('trans_date', __('Date')),
            static::text('number', __('PO No.')),
            static::text('vendor', __('Vendor')),
            static::quantity('ordered', __('Ordered')),
            static::quantity('received', __('Received')),
            static::text('received_share', __('Received %'))->alignEnd(),
            static::money('ordered_value', __('Order value')),
            static::money('invoiced', __('Invoiced')),
            static::money('paid', __('Paid')),
            static::money('owed', __('Still owed')),
            static::text('invoices', __('Invoices')),
            static::text('status', __('Status')),
        ];
    }

    protected function exportHeaders(): array
    {
        return [__('Date'), __('PO No.'), __('Vendor'), __('Ordered'), __('Received'), __('Received %'), __('Order value'), __('Invoiced'), __('Paid'), __('Still owed'), __('Invoices'), __('Status')];
    }

    protected function exportRow(array $row): array
    {
        return array_map(fn (string $key) => $row[$key] ?? null, ['trans_date', 'number', 'vendor', 'ordered', 'received', 'received_share', 'ordered_value', 'invoiced', 'paid', 'owed', 'invoices', 'status']);
    }
}
