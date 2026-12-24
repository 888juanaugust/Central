<?php

declare(strict_types=1);

namespace App\Client\Domain\Reports;

use App\Domain\Reports\AgingBuckets;
use App\Domain\Reports\Period;
use App\Domain\Sales\CommissionCalculator;
use App\Domain\Sales\Contracts\AgingDate;
use App\Domain\Settlement\SettlementService;
use App\Models\Company\Employee;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The receivables and sales of each salesperson (Penjual): what their
 * customers still owe, how old it is, what they invoiced and what commission
 * each document earned. An invoice belongs to the salesperson of its first
 * line, else to the customer's salesperson. Balances are the settlement's, as
 * at the day asked; an invoice ages from the day the credit check counts from.
 * Every method takes a scope that narrows the invoices (a seat's own customers)
 * and a salesperson to keep.
 */
final class SalespersonReports
{
    /** @var array<int, string>|null */
    private ?array $names = null;

    public function __construct(
        private readonly SettlementService $settlement,
        private readonly AgingDate $agingDate,
        private readonly CommissionCalculator $commissions,
    ) {}

    /**
     * Invoices open as at the day, grouped by salesperson.
     *
     * @param  (Closure(Builder): void)|null  $scope
     * @return list<array<string, mixed>>
     */
    public function unpaid(string $asOf, ?int $salesmanId = null, ?int $branchId = null, ?Closure $scope = null): array
    {
        $rows = [];
        foreach ($this->open($asOf, $salesmanId, $branchId, $scope) as $entry) {
            /** @var SalesInvoice $invoice */
            $invoice = $entry['invoice'];
            $rows[] = [
                'id' => 'i'.$invoice->id,
                'salesman_id' => $entry['salesman_id'],
                'salesman' => $entry['salesman'],
                'trans_date' => $invoice->trans_date?->toDateString(),
                'number' => $invoice->number,
                'customer' => $invoice->customer?->name ?? '—',
                'accepted' => $this->agingDate->issued($invoice)->toDateString(),
                'due_date' => $invoice->due_date?->toDateString(),
                'days' => $entry['days'],
                'total' => (int) $invoice->total,
                'paid' => (int) $invoice->total - $entry['balance'],
                'balance' => $entry['balance'],
            ];
        }

        return $this->grouped($rows, ['total', 'paid', 'balance']);
    }

    /**
     * The open balance of each customer of each salesperson by age, as the
     * receivable aging spreads it (the company's buckets and basis).
     *
     * @param  (Closure(Builder): void)|null  $scope
     * @return list<array<string, mixed>>
     */
    public function aging(string $asOf, ?int $salesmanId = null, ?int $branchId = null, ?Closure $scope = null): array
    {
        $buckets = array_column(AgingBuckets::all(), 'key');
        $byCustomer = [];
        foreach ($this->open($asOf, $salesmanId, $branchId, $scope) as $entry) {
            $invoice = $entry['invoice'];
            $key = ($entry['salesman_id'] ?? 0).':'.$invoice->customer_id;
            $byCustomer[$key] ??= ['id' => 'c'.$key, 'salesman_id' => $entry['salesman_id'], 'salesman' => $entry['salesman'], 'customer' => $invoice->customer?->name ?? '—', 'invoices' => 0]
                + array_fill_keys($buckets, 0) + ['total' => 0, 'oldest_days' => 0];
            $byCustomer[$key]['invoices']++;
            $byCustomer[$key][AgingBuckets::keyFor($entry['days'])] += $entry['balance'];
            $byCustomer[$key]['total'] += $entry['balance'];
            $byCustomer[$key]['oldest_days'] = max($byCustomer[$key]['oldest_days'], $entry['days']);
        }
        $rows = array_values($byCustomer);
        usort($rows, fn ($a, $b) => [$a['salesman'], $b['total']] <=> [$b['salesman'], $a['total']]);

        return $this->grouped($rows, ['invoices', ...$buckets, 'total'], max: 'oldest_days');
    }

    /**
     * The invoices dated in the period, with what is still owed on them today.
     *
     * @param  (Closure(Builder): void)|null  $scope
     * @return list<array<string, mixed>>
     */
    public function invoices(Period $period, ?int $salesmanId = null, ?Closure $scope = null): array
    {
        $invoices = $this->query($period->branchId, $scope)
            ->whereBetween('trans_date', [$period->fromDate(), $period->untilDate()])
            ->orderBy('trans_date')->orderBy('number')->get();
        $rows = [];
        foreach ($invoices as $invoice) {
            [$id, $name] = $this->salespersonOf($invoice);
            if ($salesmanId !== null && $id !== $salesmanId) {
                continue;
            }
            $balance = $this->settlement->balance($invoice);
            $rows[] = [
                'id' => 'i'.$invoice->id,
                'salesman_id' => $id,
                'salesman' => $name,
                'trans_date' => $invoice->trans_date?->toDateString(),
                'number' => $invoice->number,
                'customer' => $invoice->customer?->name ?? '—',
                'amount' => (int) $invoice->dpp_total,
                'tax' => (int) $invoice->tax_total,
                'total' => (int) $invoice->total,
                'balance' => $balance,
                'status' => $balance <= 0 ? __('Paid') : ($balance < (int) $invoice->total ? __('Partly paid') : __('Unpaid')),
            ];
        }
        usort($rows, fn ($a, $b) => [$a['salesman'], $a['trans_date'], $a['number']] <=> [$b['salesman'], $b['trans_date'], $b['number']]);

        return $this->grouped($rows, ['amount', 'tax', 'total', 'balance']);
    }

    /**
     * The commission each document earned its salesperson in the period: the
     * salesperson's commission on the commission statement, spread over the
     * invoices and returns that made their sales by each one's share (the
     * rows add up to the statement). Only documents within the scope show,
     * and only the salespeople asked for.
     *
     * @param  (Closure(Builder): void)|null  $scope
     * @param  list<int>|null  $only  the salespeople to show (a seat sees only their own)
     * @return list<array<string, mixed>>
     */
    public function commission(Period $period, ?int $salesmanId = null, ?Closure $scope = null, ?array $only = null): array
    {
        $totals = collect($this->commissions->statement($period->from, $period->until))->keyBy(fn (array $r) => (int) $r['salesman_id']);
        $documents = collect($this->commissions->documents($period->from, $period->until))
            ->filter(fn (array $d) => $d['salesman_id'] !== null)
            ->filter(fn (array $d) => $salesmanId === null || $d['salesman_id'] === $salesmanId)
            ->filter(fn (array $d) => $only === null || in_array($d['salesman_id'], $only, true));
        $invoices = SalesInvoice::query()->with('customer')->whereKey($documents->where('type', 'sales_invoice')->pluck('id')->unique()->all())->get()->keyBy('id');
        $returns = SalesReturn::query()->with('customer')->whereKey($documents->where('type', 'sales_return')->pluck('id')->unique()->all())->get()->keyBy('id');
        $visible = $scope === null ? null : $this->query($period->branchId, $scope)->whereKey($invoices->keys()->all())->pluck('id')->flip();
        $names = Employee::query()->whereKey($documents->pluck('salesman_id')->unique()->all())->pluck('name', 'id');

        $rows = [];
        foreach ($documents->groupBy('salesman_id') as $id => $docs) {
            $commission = (int) ($totals[(int) $id]['commission'] ?? 0);
            $shares = $this->spread($commission, $docs->pluck('sales')->all());
            foreach ($docs->values() as $i => $doc) {
                $document = $doc['type'] === 'sales_invoice' ? $invoices[$doc['id']] ?? null : $returns[$doc['id']] ?? null;
                if ($document === null || ($period->branchId !== null && (int) $document->branch_id !== $period->branchId)) {
                    continue;
                }
                if ($visible !== null && ($doc['type'] !== 'sales_invoice' || ! $visible->has($doc['id']))) {
                    continue;
                }
                // Whether the customer has paid the invoice in full, today: its commission is then in hand;
                // otherwise it waits on the balance. A return settles at once.
                $isInvoice = $doc['type'] === 'sales_invoice';
                $balance = $isInvoice ? max(0, $document->balance()) : null;
                $settled = ! $isInvoice || $document->payment_status === 'paid' || $balance === 0;
                $rows[] = [
                    'id' => $doc['type'].$doc['id'].'-'.$id,
                    'salesman_id' => (int) $id,
                    'salesman' => $names[(int) $id] ?? '?',
                    'trans_date' => $document->trans_date?->toDateString(),
                    'number' => $document->number,
                    'kind' => $isInvoice ? __('Invoice') : __('Return'),
                    'customer' => $document->customer?->name ?? '—',
                    'sales' => $doc['sales'],
                    'profit' => $doc['profit'],
                    'commission' => $shares[$i],
                    'customer_paid' => $isInvoice ? ($settled ? __('Paid in full') : __('Not yet paid')) : '—',
                    'balance' => $balance,
                    'commission_paid' => $settled ? $shares[$i] : 0,
                    'commission_unpaid' => $settled ? 0 : $shares[$i],
                ];
            }
        }
        usort($rows, fn ($a, $b) => [$a['salesman'], $a['trans_date'], $a['number']] <=> [$b['salesman'], $b['trans_date'], $b['number']]);

        return $this->grouped($rows, ['sales', 'profit', 'commission', 'balance', 'commission_paid', 'commission_unpaid']);
    }

    /**
     * The salesperson an invoice belongs to: its first line's, else its customer's.
     *
     * @return array{0: int|null, 1: string}
     */
    public function salespersonOf(SalesInvoice $invoice): array
    {
        $id = $invoice->lines->sortBy('sort')->first()?->salesman_id ?? $invoice->customer?->salesman_id;
        $id = $id !== null ? (int) $id : null;

        return [$id, $id !== null ? ($this->names()[$id] ?? '?') : __('No salesperson')];
    }

    /**
     * The invoices open at the day, with their salesperson, balance and age.
     *
     * @return Collection<int, array{invoice: SalesInvoice, salesman_id: int|null, salesman: string, balance: int, days: int}>
     */
    private function open(string $asOf, ?int $salesmanId, ?int $branchId, ?Closure $scope): Collection
    {
        $past = $asOf < today()->toDateString();
        $basis = AgingBuckets::defaultBasis();
        $day = CarbonImmutable::parse($asOf);
        $invoices = $this->query($branchId, $scope)
            ->where('trans_date', '<=', $asOf)
            ->when(! $past, fn (Builder $q) => $q->where('payment_status', '!=', 'paid'))
            ->orderBy('trans_date')->orderBy('number')->get();

        $out = collect();
        foreach ($invoices as $invoice) {
            [$id, $name] = $this->salespersonOf($invoice);
            if ($salesmanId !== null && $id !== $salesmanId) {
                continue;
            }
            $balance = $past ? $this->settlement->balanceAsOf($invoice, $asOf) : $this->settlement->balance($invoice);
            if ($balance <= 0) {
                continue;
            }
            $reference = CarbonImmutable::parse($basis === 'due_date' && $invoice->due_date ? $invoice->due_date : $this->agingDate->issued($invoice));
            $out->push(['invoice' => $invoice, 'salesman_id' => $id, 'salesman' => $name, 'balance' => $balance, 'days' => (int) $reference->diffInDays($day, false)]);
        }

        return $out->sortBy(fn (array $e) => [$e['salesman'], $e['invoice']->trans_date?->toDateString(), $e['invoice']->number])->values();
    }

    /** @param  (Closure(Builder): void)|null  $scope */
    private function query(?int $branchId, ?Closure $scope): Builder
    {
        return SalesInvoice::query()
            ->with(['customer', 'lines' => fn ($q) => $q->select('id', 'sales_invoice_id', 'salesman_id', 'sort')])
            ->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($scope, fn (Builder $q) => $scope($q));
    }

    /**
     * Rows under a heading per salesperson, each salesperson closed by their
     * totals, and a grand total at the end.
     *
     * @param  list<array<string, mixed>>  $rows  sorted by salesperson
     * @param  list<string>  $sums
     * @return list<array<string, mixed>>
     */
    private function grouped(array $rows, array $sums, ?string $max = null): array
    {
        if ($rows === []) {
            return [];
        }
        $out = [];
        $grand = array_fill_keys($sums, 0) + ($max !== null ? [$max => 0] : []);
        foreach (collect($rows)->groupBy('salesman', preserveKeys: false) as $salesman => $group) {
            $out[] = ['id' => 'h'.count($out), 'salesman' => $salesman, 'group' => $salesman, 'is_heading' => true];
            $subtotal = array_fill_keys($sums, 0) + ($max !== null ? [$max => 0] : []);
            foreach ($group as $row) {
                $out[] = $row + ['group' => ''];
                foreach ($sums as $key) {
                    $subtotal[$key] += (int) $row[$key];
                }
                if ($max !== null) {
                    $subtotal[$max] = max($subtotal[$max], (int) $row[$max]);
                }
            }
            foreach ($sums as $key) {
                $grand[$key] += $subtotal[$key];
            }
            if ($max !== null) {
                $grand[$max] = max($grand[$max], $subtotal[$max]);
            }
            $out[] = ['id' => 't'.count($out), 'salesman' => $salesman, 'group' => __('Total :name', ['name' => $salesman]), 'is_total' => true] + $subtotal;
        }
        $out[] = ['id' => 'grand', 'salesman' => '', 'group' => __('Grand total'), 'is_total' => true] + $grand;

        return $out;
    }

    /**
     * An amount spread over parts in proportion, whole rupiah, adding up
     * exactly (the largest remainders take the rupiah left over).
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    private function spread(int $amount, array $weights): array
    {
        $total = array_sum($weights);
        if ($weights === [] || $total <= 0) {
            return array_map(fn () => 0, $weights);
        }
        $shares = [];
        $fractions = [];
        foreach ($weights as $i => $weight) {
            $exact = BigDecimal::of($amount)->multipliedBy($weight)->dividedBy($total, 8, RoundingMode::HalfUp);
            $shares[$i] = $exact->toScale(0, RoundingMode::Floor)->toInt();
            $fractions[$i] = (string) $exact->minus($shares[$i]);
        }
        $left = $amount - array_sum($shares);
        uasort($fractions, fn (string $a, string $b) => BigDecimal::of($b)->compareTo($a));
        foreach (array_keys($fractions) as $i) {
            if ($left <= 0) {
                break;
            }
            $shares[$i]++;
            $left--;
        }

        return $shares;
    }

    /** @return array<int, string> */
    private function names(): array
    {
        return $this->names ??= Employee::query()->pluck('name', 'id')->all();
    }
}
