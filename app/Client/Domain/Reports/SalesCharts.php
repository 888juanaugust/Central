<?php

declare(strict_types=1);

namespace App\Client\Domain\Reports;

use App\Domain\Reports\Period;
use App\Domain\Shared\Format;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesInvoiceLine;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Sales Report's figures: the sales invoices of a period, before VAT
 * (each line's amount less its share of the header discount, as Product
 * Analytics counts them), added up by month, by item, by brand, by category
 * and by salesperson (the line's, else the customer's, as the salesperson
 * reports attribute them). A scope narrows them to a seat's own invoices
 * (SeatScope) or a Manager's branches (SalesManager).
 * Returns are not deducted: they are their own report.
 *
 * A row is ['key', 'label', 'amount' (rupiah), 'quantity' (base units, scale 4)].
 */
final class SalesCharts
{
    public const MEASURES = ['value', 'quantity'];

    /** Who a line's sale counts for: the line's salesperson, else the customer's. */
    private const SALESPERSON = 'COALESCE(sales_invoice_lines.salesman_id, customers.salesman_id)';

    private const SUMS = 'SUM(sales_invoice_lines.amount - sales_invoice_lines.header_discount) AS amount, SUM(sales_invoice_lines.base_quantity) AS quantity';

    /**
     * @param  array{brand_id?: int|string|null, category_id?: int|string|null, salesman_id?: int|string|null}  $filters
     * @return array{amount: int, invoices: int, customers: int, items: int}
     */
    public function totals(Period $period, array $filters = [], ?Closure $scope = null): array
    {
        $row = $this->lines($period, $filters, $scope)
            ->selectRaw('COALESCE(SUM(sales_invoice_lines.amount - sales_invoice_lines.header_discount), 0) AS amount, COUNT(DISTINCT sales_invoices.id) AS invoices, COUNT(DISTINCT sales_invoices.customer_id) AS customers, COUNT(DISTINCT sales_invoice_lines.item_id) AS items')
            ->toBase()->first();

        return ['amount' => (int) $row->amount, 'invoices' => (int) $row->invoices, 'customers' => (int) $row->customers, 'items' => (int) $row->items];
    }

    /**
     * Every month of the period, in order, a month without a sale at nought.
     *
     * @return list<array{key: string, label: string, amount: int, quantity: string}>
     */
    public function byMonth(Period $period, array $filters = [], ?Closure $scope = null): array
    {
        $sold = $this->lines($period, $filters, $scope)
            ->selectRaw("to_char(sales_invoices.trans_date, 'YYYY-MM') AS month, ".self::SUMS)
            ->groupByRaw("to_char(sales_invoices.trans_date, 'YYYY-MM')")
            ->toBase()->get()->keyBy('month');
        $spansYears = $period->from->year !== $period->until->year;
        $rows = [];
        for ($month = $period->from->startOfMonth(); $month <= $period->until; $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $label = mb_substr(Format::monthName((int) $month->month), 0, 3).($spansYears ? ' '.$month->format('y') : '');
            $rows[] = $this->row($key, $label, $sold[$key] ?? null);
        }

        return $rows;
    }

    /**
     * The items sold, the best first by the measure ('value' or 'quantity'); all of them, or the first $limit.
     *
     * @return list<array{key: string, label: string, number: string, amount: int, quantity: string}>
     */
    public function items(Period $period, array $filters = [], ?Closure $scope = null, string $measure = 'value', ?int $limit = null): array
    {
        $rows = $this->lines($period, $filters, $scope)
            ->selectRaw('items.id AS key, items.number, items.name, '.self::SUMS)
            ->groupBy('items.id', 'items.number', 'items.name')
            ->toBase()->get()
            ->map(fn (object $r) => ['number' => (string) $r->number] + $this->row((string) $r->key, (string) $r->name, $r))
            ->all();

        return $this->ranked($rows, $measure, $limit);
    }

    /** @return list<array{key: string, label: string, amount: int, quantity: string}> */
    public function byBrand(Period $period, array $filters = [], ?Closure $scope = null, string $measure = 'value'): array
    {
        return $this->grouped('item_brands', 'brand_id', __('No brand'), $period, $filters, $scope, $measure);
    }

    /** @return list<array{key: string, label: string, amount: int, quantity: string}> */
    public function byCategory(Period $period, array $filters = [], ?Closure $scope = null, string $measure = 'value'): array
    {
        return $this->grouped('item_categories', 'category_id', __('No category'), $period, $filters, $scope, $measure);
    }

    /**
     * By salesperson: the line's salesperson, else the customer's; a sale that names none under "No salesperson".
     *
     * @return list<array{key: string, label: string, amount: int, quantity: string}>
     */
    public function bySalesperson(Period $period, array $filters = [], ?Closure $scope = null, string $measure = 'value'): array
    {
        $rows = $this->lines($period, $filters, $scope)
            ->leftJoin('employees', 'employees.id', '=', DB::raw(self::SALESPERSON))
            ->selectRaw('employees.id AS key, employees.name, '.self::SUMS)
            ->groupBy('employees.id', 'employees.name')
            ->toBase()->get()
            ->map(fn (object $r) => $this->row((string) ($r->key ?? 'none'), (string) ($r->name ?? __('No salesperson')), $r))
            ->all();

        return $this->ranked($rows, $measure, null);
    }

    /** @return list<array{key: string, label: string, amount: int, quantity: string}> */
    private function grouped(string $table, string $column, string $none, Period $period, array $filters, ?Closure $scope, string $measure): array
    {
        $rows = $this->lines($period, $filters, $scope)
            ->leftJoin($table, "{$table}.id", '=', "items.{$column}")
            ->selectRaw("{$table}.id AS key, {$table}.name, ".self::SUMS)
            ->groupBy("{$table}.id", "{$table}.name")
            ->toBase()->get()
            ->map(fn (object $r) => $this->row((string) ($r->key ?? 'none'), (string) ($r->name ?? $none), $r))
            ->all();

        return $this->ranked($rows, $measure, null);
    }

    private function lines(Period $period, array $filters, ?Closure $scope): Builder
    {
        $query = SalesInvoiceLine::query()
            ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_lines.sales_invoice_id')
            ->join('items', 'items.id', '=', 'sales_invoice_lines.item_id')
            ->leftJoin('customers', 'customers.id', '=', 'sales_invoices.customer_id')
            ->whereBetween('sales_invoices.trans_date', [$period->fromDate(), $period->untilDate()])
            ->when($period->branchId, fn (Builder $q, int $id) => $q->where('sales_invoices.branch_id', $id))
            ->when($filters['brand_id'] ?? null, fn (Builder $q, $id) => $q->where('items.brand_id', (int) $id))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $id) => $q->where('items.category_id', (int) $id))
            ->when($filters['salesman_id'] ?? null, fn (Builder $q, $id) => $q->whereRaw(self::SALESPERSON.' = ?', [(int) $id]));
        // Not through when(): it would call the scope itself, on the lines.
        if ($scope !== null) {
            $invoices = SalesInvoice::query()->select('sales_invoices.id');
            $scope($invoices);
            $query->whereIn('sales_invoices.id', $invoices);
        }

        return $query;
    }

    /** @return array{key: string, label: string, amount: int, quantity: string} */
    private function row(string $key, string $label, ?object $sums): array
    {
        return [
            'key' => $key, 'label' => $label,
            'amount' => (int) ($sums->amount ?? 0),
            'quantity' => (string) BigDecimal::of((string) ($sums->quantity ?? 0))->toScale(4),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>> the largest first, the label settling a tie
     */
    private function ranked(array $rows, string $measure, ?int $limit): array
    {
        usort($rows, fn (array $a, array $b) => ($measure === 'quantity'
            ? BigDecimal::of($b['quantity'])->compareTo($a['quantity'])
            : $b['amount'] <=> $a['amount']) ?: strcmp($a['label'], $b['label']));

        return $limit === null ? $rows : array_slice($rows, 0, $limit);
    }
}
