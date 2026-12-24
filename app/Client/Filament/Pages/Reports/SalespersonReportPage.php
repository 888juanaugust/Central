<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages\Reports;

use App\Client\Domain\Reports\SalespersonReports;
use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Reports\AgingBuckets;
use App\Filament\Pages\Reports\ReportPage;
use App\Models\Company\Employee;
use Closure;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Builder;

/**
 * The receivables and sales of each salesperson (Penjual), in four views:
 * unpaid invoices, receivable aging, invoices, and commission per document.
 * The catalogue's pages show one view each for every salesperson; My Sales
 * shows the four for the seat's own customers.
 */
abstract class SalespersonReportPage extends ReportPage
{
    public const VIEWS = ['unpaid', 'aging', 'invoices', 'commission'];

    /** unpaid, aging, invoices or commission */
    abstract protected function view(): string;

    public static function group(): string
    {
        return 'Sales';
    }

    /** @return array<string, string> */
    public static function viewLabels(): array
    {
        return ['unpaid' => __('Unpaid invoices'), 'aging' => __('Receivable aging'), 'invoices' => __('Sales invoices'), 'commission' => __('Commission per invoice')];
    }

    protected function defaultFilters(): array
    {
        return parent::defaultFilters() + ['salesman_id' => null];
    }

    protected function extraFilters(): array
    {
        return [
            Select::make('salesman_id')->label(__('fields.salesman'))->placeholder(__('All salespeople'))
                ->options(fn () => Employee::query()->where('is_salesman', true)->orderBy('name')->pluck('name', 'id'))
                ->native(false)->live(),
        ];
    }

    protected function salesman(): ?int
    {
        return filled($this->filters['salesman_id'] ?? null) ? (int) $this->filters['salesman_id'] : null;
    }

    /** @return (Closure(Builder): void)|null the invoices the reader may see; null: all */
    protected function scope(): ?Closure
    {
        return null;
    }

    /** @return list<int>|null the salespeople whose commission the reader may see; null: all */
    protected function commissionOf(): ?array
    {
        return null;
    }

    /** Gross profit says what the goods cost, so it shows only with the cost right. */
    protected function showsProfit(): bool
    {
        return HakAkses::canSpecial(HakKhusus::SeeCost);
    }

    protected function rows(): array
    {
        $reports = app(SalespersonReports::class);
        $period = $this->period();

        return match ($this->view()) {
            'unpaid' => $reports->unpaid($period->untilDate(), $this->salesman(), $period->branchId, $this->scope()),
            'aging' => $reports->aging($period->untilDate(), $this->salesman(), $period->branchId, $this->scope()),
            'invoices' => $reports->invoices($period, $this->salesman(), $this->scope()),
            default => $reports->commission($period, $this->salesman(), $this->scope(), $this->commissionOf()),
        };
    }

    protected function columns(): array
    {
        $group = static::text('group', __('fields.salesman'))->weight(fn (array $record) => ($record['is_heading'] ?? false) ? 'bold' : null);

        return match ($this->view()) {
            'unpaid' => [
                $group,
                static::date('trans_date', __('Date')),
                static::text('number', __('Invoice No.')),
                static::text('customer', __('Customer')),
                static::date('accepted', __('Ages from')),
                static::date('due_date', __('Due date')),
                static::text('days', __('Days'))->alignEnd(),
                static::money('total', __('Total')),
                static::money('paid', __('Paid')),
                static::money('balance', __('Balance')),
            ],
            'aging' => [
                $group,
                static::text('customer', __('Customer')),
                static::text('invoices', __('Open'))->alignEnd(),
                ...array_map(fn (array $bucket) => static::money($bucket['key'], $bucket['label']), AgingBuckets::all()),
                static::money('total', __('Total')),
                static::text('oldest_days', __('Oldest (days)'))->alignEnd(),
            ],
            'invoices' => [
                $group,
                static::date('trans_date', __('Date')),
                static::text('number', __('Invoice No.')),
                static::text('customer', __('Customer')),
                static::money('amount', __('Tax base')),
                static::money('tax', __('VAT')),
                static::money('total', __('Total')),
                static::money('balance', __('Balance')),
                static::text('status', __('Status')),
            ],
            default => array_values(array_filter([
                $group,
                static::date('trans_date', __('Date')),
                static::text('number', __('Document No.')),
                static::text('kind', __('Document')),
                static::text('customer', __('Customer')),
                static::money('sales', __('Sales')),
                $this->showsProfit() ? static::money('profit', __('Gross profit')) : null,
                static::money('commission', __('Commission')),
                static::money('balance', __('Balance')),
                static::money('commission_paid', __('Commission, paid')),
                static::money('commission_unpaid', __('Commission, not yet paid')),
            ])),
        };
    }

    protected function exportHeaders(): array
    {
        return match ($this->view()) {
            'unpaid' => [__('fields.salesman'), __('Date'), __('Invoice No.'), __('Customer'), __('Ages from'), __('Due date'), __('Days'), __('Total'), __('Paid'), __('Balance')],
            'aging' => [__('fields.salesman'), __('Customer'), __('Open'), ...array_column(AgingBuckets::all(), 'label'), __('Total'), __('Oldest (days)')],
            'invoices' => [__('fields.salesman'), __('Date'), __('Invoice No.'), __('Customer'), __('Tax base'), __('VAT'), __('Total'), __('Balance'), __('Status')],
            default => array_values(array_filter([__('fields.salesman'), __('Date'), __('Document No.'), __('Document'), __('Customer'), __('Sales'), $this->showsProfit() ? __('Gross profit') : null, __('Commission'), __('Customer paid'), __('Balance'), __('Commission, paid'), __('Commission, not yet paid')])),
        };
    }

    protected function exportRow(array $row): array
    {
        $name = ($row['is_heading'] ?? false) || ($row['is_total'] ?? false) ? $row['group'] : $row['salesman'];
        $get = fn (string $key) => $row[$key] ?? null;

        return match ($this->view()) {
            'unpaid' => [$name, $get('trans_date'), $get('number'), $get('customer'), $get('accepted'), $get('due_date'), $get('days'), $get('total'), $get('paid'), $get('balance')],
            'aging' => [$name, $get('customer'), $get('invoices'), ...array_map(fn (array $bucket) => $get($bucket['key']), AgingBuckets::all()), $get('total'), $get('oldest_days')],
            'invoices' => [$name, $get('trans_date'), $get('number'), $get('customer'), $get('amount'), $get('tax'), $get('total'), $get('balance'), $get('status')],
            default => array_values(array_merge([$name, $get('trans_date'), $get('number'), $get('kind'), $get('customer'), $get('sales')], $this->showsProfit() ? [$get('profit')] : [], [$get('commission'), $get('customer_paid'), $get('balance'), $get('commission_paid'), $get('commission_unpaid')])),
        };
    }
}
