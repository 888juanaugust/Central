<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

use App\Client\Domain\Reports\PurchasingReports;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;

/** Purchase Documents (purchase-documents): orders, goods receipts, invoices or returns, as a list or line by line. */
class PurchaseDocuments extends PurchasingReportPage
{
    public static function reportKey(): string
    {
        return 'purchase-documents';
    }

    public static function title(): string
    {
        return __('Purchase Documents');
    }

    public static function description(): string
    {
        return __('The purchase orders, goods receipts, purchase invoices or purchase returns dated in the period: one row per document, or each line with the detail.');
    }

    protected function defaultFilters(): array
    {
        return parent::defaultFilters() + ['document' => 'purchase_order', 'detail' => false];
    }

    protected function extraFilters(): array
    {
        return [
            Select::make('document')->label(__('Document'))->options(PurchasingReports::documentLabels())->selectablePlaceholder(false)->native(false)->live(),
            ...parent::extraFilters(),
            Toggle::make('detail')->label(__('Line by line'))->live()->inline(false),
        ];
    }

    private function document(): string
    {
        $document = (string) ($this->filters['document'] ?? 'purchase_order');

        return in_array($document, PurchasingReports::DOCUMENTS, true) ? $document : 'purchase_order';
    }

    private function detail(): bool
    {
        return (bool) ($this->filters['detail'] ?? false);
    }

    protected function rows(): array
    {
        return $this->reports()->documents($this->document(), $this->period(), $this->detail(), $this->vendor());
    }

    protected function columns(): array
    {
        $head = [static::date('trans_date', __('Date')), static::text('number', __('Document No.')), static::text('vendor', __('Vendor'))];

        return $this->detail()
            ? [...$head, static::text('code', __('Item code')), static::text('item', __('Item')), static::quantity('quantity', __('Quantity')), static::text('unit', __('Unit')),
                static::quantity('unit_price', __('Unit price')), static::money('dpp', __('Tax base')), static::money('tax', __('VAT')), static::money('total', __('Total'))]
            : [...$head, static::text('branch', __('Branch')), static::money('dpp', __('Tax base')), static::money('tax', __('VAT')), static::money('total', __('Total')), static::text('status', __('Status'))];
    }

    protected function exportHeaders(): array
    {
        return $this->detail()
            ? [__('Date'), __('Document No.'), __('Vendor'), __('Item code'), __('Item'), __('Quantity'), __('Unit'), __('Unit price'), __('Tax base'), __('VAT'), __('Total')]
            : [__('Date'), __('Document No.'), __('Vendor'), __('Branch'), __('Tax base'), __('VAT'), __('Total'), __('Status')];
    }

    protected function exportRow(array $row): array
    {
        $keys = $this->detail()
            ? ['trans_date', 'number', 'vendor', 'code', 'item', 'quantity', 'unit', 'unit_price', 'dpp', 'tax', 'total']
            : ['trans_date', 'number', 'vendor', 'branch', 'dpp', 'tax', 'total', 'status'];

        return array_map(fn (string $key) => $row[$key] ?? null, $keys);
    }
}
