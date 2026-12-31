<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Domain\Shared\Money;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesInvoiceDownPayment;
use App\Models\Sales\SalesReceipt;
use App\Models\Sales\SalesReturn;
use App\Models\Settlement\PaymentAllocation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The day an invoice was settled and what settled it, read from the receipts
 * that stand and the points. It does not follow the invoice's payment status, which answers
 * another question: a giro counts from the day the bank honoured it, whatever
 * the company's own rule says; a return from its own date, whenever Finance
 * gives its credit; a deducted down payment once it was itself paid.
 */
final class InvoiceSettlement
{
    public function __construct(private readonly StoodDueDate $dueDates, private readonly ReturnedGoods $returned) {}

    public function read(SalesInvoice $invoice): SettledInvoice
    {
        $pieces = $this->received($invoice);
        foreach ($invoice->downPayments()->with('downPayment')->get() as $use) {
            array_push($pieces, ...$this->deducted($use));
        }

        $from = $this->day($invoice->trans_date);
        // Points pay on the invoice's own date, whenever it was approved.
        $pieces[] = new SettledPiece(SettledPiece::POINTS, $this->paidWithPoints($invoice), $from);

        return new SettledInvoice(
            settledOn: $this->reached($pieces, (int) $invoice->total, $from),
            // The term counts from the delivery: an invoice made after it ran out can still be paid on its own day.
            dueOn: $this->dueDates->of($invoice)->max($from),
            money: $this->sum($pieces, SettledPiece::MONEY),
            lowering: $this->sum($pieces, SettledPiece::DISCOUNT) + $this->sum($pieces, SettledPiece::POINTS),
        );
    }

    private function paidWithPoints(SalesInvoice $invoice): int
    {
        return (int) PaymentAllocation::query()->active()->where('payment_type', 'point_settlement')
            ->where('receivable_type', $invoice->getMorphClass())->where('receivable_id', $invoice->getKey())->sum('amount');
    }

    /**
     * What receipts settled of a document.
     *
     * @return list<SettledPiece>
     */
    private function received(Model $document): array
    {
        $receipts = PaymentAllocation::query()->active()->where('payment_type', 'sales_receipt')
            ->where('receivable_type', $document->getMorphClass())->where('receivable_id', $document->getKey())
            ->distinct()->orderBy('payment_id')->pluck('payment_id');
        $pieces = [];
        foreach (SalesReceipt::query()->whereKey($receipts)->orderBy('id')->get() as $receipt) {
            array_push($pieces, ...$this->ofReceipt($receipt, $document));
        }

        return $pieces;
    }

    /** @return list<SettledPiece> */
    private function ofReceipt(SalesReceipt $receipt, Model $document): array
    {
        $receivedOn = $this->receivedOn($receipt);
        if ($receivedOn === null) {
            return [];
        }
        $lines = PaymentAllocation::query()->active()->where('payment_type', 'sales_receipt')->where('payment_id', $receipt->id)->orderBy('sort')->get();
        $credited = $this->credited($lines);
        $pieces = [];
        foreach ($lines as $line) {
            if ($line->receivable_type !== $document->getMorphClass() || (int) $line->receivable_id !== (int) $document->getKey()) {
                continue;
            }
            $byCredit = $credited[$line->id] ?? [];
            array_push($pieces, ...$byCredit);
            $pieces[] = new SettledPiece(SettledPiece::MONEY, $line->amount - array_sum(array_column($byCredit, 'amount')), $receivedOn);
            $pieces[] = new SettledPiece(SettledPiece::DISCOUNT, $line->discount, $receivedOn);
        }

        return array_values(array_filter($pieces, fn (SettledPiece $piece): bool => $piece->amount !== 0));
    }

    /** The day a receipt's money came; null for a giro the bank has not honoured. */
    private function receivedOn(SalesReceipt $receipt): ?CarbonImmutable
    {
        if (! $receipt->payment_method?->isCheque()) {
            return $this->day($receipt->trans_date);
        }
        $giro = $receipt->giro()->first();

        return $giro?->isCleared() ? $this->day($giro->settled_on) : null;
    }

    /**
     * What the returns credited on a receipt pay of its other lines, each from the day of the return: first the
     * invoices the goods came back from, then the rest in order, where it is worth what money is.
     *
     * @param  Collection<int, PaymentAllocation>  $lines
     * @return array<int, list<SettledPiece>> by the id of the line paid
     */
    private function credited(Collection $lines): array
    {
        $open = $lines->where('receivable_type', '!=', 'sales_return')->mapWithKeys(fn (PaymentAllocation $line): array => [$line->id => max(0, $line->amount)])->all();
        $credits = [];
        foreach ($lines->where('receivable_type', 'sales_return') as $line) {
            $return = SalesReturn::query()->find($line->receivable_id);
            if ($return !== null) {
                $credits[] = ['left' => -$line->amount - $line->discount, 'on' => $this->day($return->trans_date), 'own' => $this->returned->invoicesOf($return)];
            }
        }

        $paid = [];
        foreach ([SettledPiece::RETURNED, SettledPiece::MONEY] as $by) {
            foreach ($credits as &$credit) {
                foreach ($lines as $line) {
                    if ($by === SettledPiece::RETURNED && ! ($line->receivable_type === 'sales_invoice' && in_array((int) $line->receivable_id, $credit['own'], true))) {
                        continue;
                    }
                    $part = min($credit['left'], $open[$line->id] ?? 0);
                    if ($part > 0) {
                        $paid[$line->id][] = new SettledPiece($by, $part, $credit['on']);
                        $open[$line->id] -= $part;
                        $credit['left'] -= $part;
                    }
                }
            }
            unset($credit);
        }

        return $paid;
    }

    /**
     * A down payment deducted from the invoice, once the customer has paid it; a discount given on it counts here too.
     *
     * @return list<SettledPiece>
     */
    private function deducted(SalesInvoiceDownPayment $use): array
    {
        $downPayment = $use->downPayment;
        if ($downPayment === null || (int) $downPayment->total <= 0) {
            return [];
        }
        $pieces = $this->received($downPayment);
        $paidOn = $this->reached($pieces, (int) $downPayment->total, $this->day($downPayment->trans_date));
        if ($paidOn === null) {
            return [];
        }
        $discount = Money::mulDiv((int) $use->amount, $this->sum($pieces, SettledPiece::DISCOUNT), (int) $downPayment->total);

        return [new SettledPiece(SettledPiece::MONEY, (int) $use->amount - $discount, $paidOn), new SettledPiece(SettledPiece::DISCOUNT, $discount, $paidOn)];
    }

    /**
     * The first day the pieces reach the total, never before the document itself; null when they do not.
     *
     * @param  list<SettledPiece>  $pieces
     */
    private function reached(array $pieces, int $total, CarbonImmutable $from): ?CarbonImmutable
    {
        usort($pieces, fn (SettledPiece $a, SettledPiece $b): int => $a->on <=> $b->on);
        $settled = 0;
        foreach ([new SettledPiece(SettledPiece::MONEY, 0, $from), ...$pieces] as $piece) {
            $settled += $piece->amount;
            if ($settled >= $total) {
                return $piece->on->max($from);
            }
        }

        return null;
    }

    /** @param  list<SettledPiece>  $pieces */
    private function sum(array $pieces, string $by): int
    {
        return array_sum(array_map(fn (SettledPiece $piece): int => $piece->by === $by ? $piece->amount : 0, $pieces));
    }

    private function day(mixed $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay();
    }
}
