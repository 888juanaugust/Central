<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Domain\Companies\CompanyContext;
use App\Domain\Shared\Enums\ItemType;
use App\Models\CashBank\Giro;
use App\Models\GeneralLedger\Posting;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesInvoiceDownPayment;
use App\Models\Sales\SalesInvoiceLine;
use App\Models\Sales\SalesReturn;
use App\Models\Settlement\PaymentAllocation;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EntryBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The points an invoice of the open company gives its customer, less those of
 * the goods that came back. Worked out from the documents every time one of
 * them changes, and written to the ledger where that says something else.
 */
final class InvoicePoints
{
    public function __construct(
        private readonly PointLedger $ledger,
        private readonly PointSettings $settings,
        private readonly InvoiceSettlement $settlement,
        private readonly ReturnedGoods $returned,
        private readonly CompanyContext $companies,
    ) {}

    /** What an invoice gives expires together, and is told apart from another company's invoice of the same id. */
    public static function lot(int $companyId, int $invoiceId): string
    {
        return "{$companyId}:sales_invoice:{$invoiceId}";
    }

    /** The invoice a lot is of; null for points that came from elsewhere. */
    public static function invoiceOf(string $lot): ?int
    {
        return preg_match('/^\d+:sales_invoice:(\d+)$/', $lot, $found) === 1 ? (int) $found[1] : null;
    }

    /** Goods earn; a service on the invoice (freight, a repair) does not. */
    public static function earns(SalesInvoiceLine $line): bool
    {
        return $line->item?->item_type !== ItemType::Service;
    }

    /** @return list<PointRow> what the ledger should hold for the invoice */
    public function wanted(SalesInvoice $invoice): array
    {
        $started = $this->settings->startedOn();
        if ($started === null || $invoice->trans_date->lessThan($started) || ! $this->isPosted($invoice)) {
            return [];
        }
        $settled = $this->settlement->read($invoice);
        if (! $settled->onTime() || $settled->money <= 0) {
            return [];
        }
        $terms = $this->settings->on($settled->settledOn);
        if ($terms === null || ! $terms->enabled) {
            return [];
        }
        // The rate of the invoice's own date; one dated while points were off and no rate stood takes the day's.
        $rate = (int) ($this->settings->on($invoice->trans_date)->purchasePerPoint ?? $terms->purchasePerPoint);
        $net = $invoice->lines()->with('item')->get()->filter(self::earns(...))->sum(fn (SalesInvoiceLine $line): int => $line->netAmount());
        $earned = $this->earned($net, (int) $invoice->total, $settled->lowering, $rate);
        if ($earned <= 0) {
            return [];
        }
        $row = fn (string $kind, int $points, CarbonImmutable $on, SalesInvoice|SalesReturn $source, ?CarbonImmutable $expiresOn = null, ?int $rate = null): PointRow => new PointRow(
            customerId: (int) $invoice->customer_id,
            companyId: $this->companyId(),
            kind: $kind,
            points: $points,
            on: $on,
            lot: self::lot($this->companyId(), (int) $invoice->id),
            expiresOn: $expiresOn,
            sourceType: $source->getMorphClass(),
            sourceId: (int) $source->id,
            sourceNumber: $source->number,
            rate: $rate,
        );

        $rows = [$row(PointLedger::EARNED, $earned, $settled->settledOn, $invoice, $settled->settledOn->addMonthsNoOverflow($terms->months), $rate)];
        $returned = BigInteger::zero();
        $taken = 0;
        foreach ($this->returned->of($invoice) as ['return' => $return, 'good_net' => $goodNet]) {
            $on = CarbonImmutable::parse($return->trans_date);
            $returned = $returned->plus(BigInteger::of($goodNet)->multipliedBy($this->settings->on($on)->returnPercent ?? $terms->returnPercent));
            // Rounded on all that came back so far: pieces returned one by one take what they would have taken together.
            $sofar = $returned->multipliedBy($earned)->dividedBy(BigInteger::of($net)->multipliedBy(100), RoundingMode::Floor)->toInt();
            if ($sofar > $taken) {
                $rows[] = $row(PointLedger::TAKEN_BACK, $taken - $sofar, $on->max($settled->settledOn), $return);
                $taken = $sofar;
            }
        }

        return $rows;
    }

    /** Makes the ledger say what the invoice's documents say now; an invoice that is gone gives nothing. */
    public function refresh(int $invoiceId): void
    {
        DB::transaction(function () use ($invoiceId): void {
            // Held before anything is read: of two receipts posted at once, the second waits here and then sees the first.
            $customerId = SalesInvoice::query()->whereKey($invoiceId)->value('customer_id');
            if ($customerId !== null) {
                $this->ledger->lock((int) $customerId);
            }
            $invoice = SalesInvoice::query()->find($invoiceId);
            $this->ledger->replace(self::lot($this->companyId(), $invoiceId), $invoice === null ? [] : $this->wanted($invoice));
        });
    }

    /** The invoices of the open company a change of the settings from a date can reach. */
    public function refreshSince(CarbonImmutable $from): void
    {
        $day = $from->toDateString();
        $receipts = PaymentAllocation::query()->active()->where('payment_type', 'sales_receipt')->where(fn ($query) => $query
            ->where('trans_date', '>=', $day)
            ->orWhereIn('payment_id', Giro::query()->select('source_id')->where('source_type', 'sales_receipt')->where('status', Giro::CLEARED)->where('settled_on', '>=', $day)));

        $invoices = SalesInvoice::query()->where('trans_date', '>=', $day)->pluck('id')->all();
        array_push($invoices, ...$this->settledBy($receipts->toBase()));
        foreach (SalesReturn::query()->where('trans_date', '>=', $day)->orderBy('id')->get() as $return) {
            array_push($invoices, ...$this->returned->invoicesOf($return));
        }
        foreach (array_unique(array_map(intval(...), $invoices)) as $id) {
            $this->refresh($id);
        }
    }

    /**
     * The invoices of the open company the ledger gives other points for than their documents do. Changes nothing.
     *
     * @return list<array{number: string, ledger: int, documents: int}>
     */
    public function drift(): array
    {
        $standing = fn (): EntryBuilder => $this->ledger->live()->where('company_id', $this->companyId())->whereIn('kind', PointLedger::FROM_DOCUMENTS);
        $ledger = $standing()->groupBy('lot')->selectRaw('lot, sum(points) as points')->pluck('points', 'lot')->map(fn ($points): int => (int) $points)->all();
        $found = [];
        $started = $this->settings->startedOn();
        if ($started !== null) {
            SalesInvoice::query()->where('trans_date', '>=', $started->toDateString())->chunkById(200, function (Collection $invoices) use (&$ledger, &$found): void {
                foreach ($invoices as $invoice) {
                    $lot = self::lot($this->companyId(), (int) $invoice->id);
                    $documents = array_sum(array_map(fn (PointRow $row): int => $row->points, $this->wanted($invoice)));
                    if (($ledger[$lot] ?? 0) !== $documents) {
                        $found[] = ['number' => (string) $invoice->number, 'ledger' => $ledger[$lot] ?? 0, 'documents' => $documents];
                    }
                    unset($ledger[$lot]);
                }
            });
        }
        // What is left belongs to no invoice that can earn: one that is gone, or dated before points started.
        foreach (array_filter($ledger) as $lot => $points) {
            $found[] = ['number' => (string) ($standing()->where('lot', $lot)->where('source_type', 'sales_invoice')->value('source_number') ?? $lot), 'ledger' => $points, 'documents' => 0];
        }

        return $found;
    }

    /**
     * The invoices some allocations settle, themselves or through a down payment they deduct.
     *
     * @return list<int>
     */
    public function settledBy(Builder $allocations): array
    {
        $of = fn (string $type): array => (clone $allocations)->where('receivable_type', $type)->distinct()->pluck('receivable_id')->all();

        return array_values(array_unique(array_map(intval(...), [...$of('sales_invoice'), ...$this->deducting($of('sales_down_payment'))])));
    }

    /**
     * @param  list<int|string>  $downPayments
     * @return list<int> the invoices that deduct them
     */
    public function deducting(array $downPayments): array
    {
        return SalesInvoiceDownPayment::query()->whereIn('sales_down_payment_id', $downPayments)->distinct()->pluck('sales_invoice_id')->map(fn ($id): int => (int) $id)->all();
    }

    /** One point for every full rate of the value before tax, less the share that was settled without money. */
    private function earned(int $net, int $total, int $lowering, int $rate): int
    {
        if ($rate <= 0 || $total <= 0) {
            return 0;
        }

        return BigInteger::of($net)->multipliedBy($total - $lowering)->dividedBy(BigInteger::of($total)->multipliedBy($rate), RoundingMode::Floor)->toInt();
    }

    private function isPosted(SalesInvoice $invoice): bool
    {
        return Posting::active()->where('posting_key', $invoice->postingKey())->exists();
    }

    private function companyId(): int
    {
        return (int) $this->companies->current()?->id;
    }
}
