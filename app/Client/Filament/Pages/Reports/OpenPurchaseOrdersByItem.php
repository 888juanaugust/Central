<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

/** Open Purchase Orders by Item (open-purchase-orders-by-item). */
class OpenPurchaseOrdersByItem extends PurchasingReportPage
{
    public static function reportKey(): string
    {
        return 'open-purchase-orders-by-item';
    }

    public static function title(): string
    {
        return __('Open Purchase Orders by Item');
    }

    public static function description(): string
    {
        return __('What is still on order per item, from the open purchase orders dated in the period: ordered, received, still to come and its value, how many orders and the oldest.');
    }

    protected function rows(): array
    {
        return $this->reports()->openByItem($this->period(), $this->vendor());
    }

    protected function columns(): array
    {
        return [
            static::text('code', __('Item code')),
            static::text('name', __('Item')),
            static::quantity('ordered', __('Ordered')),
            static::quantity('received', __('Received')),
            static::quantity('open', __('Still to come')),
            static::money('value', __('Value')),
            static::text('orders', __('Orders'))->alignEnd(),
            static::date('oldest', __('Oldest order')),
        ];
    }

    protected function exportHeaders(): array
    {
        return [__('Item code'), __('Item'), __('Ordered'), __('Received'), __('Still to come'), __('Value'), __('Orders'), __('Oldest order')];
    }

    protected function exportRow(array $row): array
    {
        return array_map(fn (string $key) => $row[$key] ?? null, ['code', 'name', 'ordered', 'received', 'open', 'value', 'orders', 'oldest']);
    }
}
