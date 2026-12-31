<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Models\GeneralLedger\Posting;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\DeliveryLine;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesInvoiceLine;
use App\Models\Sales\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What came back of an invoice, and what of it can be sold again. A return
 * names its invoice, or a delivery: then the pieces belong to the invoices
 * made from that delivery, the earliest first, each up to what it billed of
 * it. Goods into a damaged-goods warehouse are damaged.
 */
final class ReturnedGoods
{
    /** @return list<int> the invoices a return belongs to, by their dates; none for a return that names no document */
    public function invoicesOf(SalesReturn $return): array
    {
        if (! $return->source_id) {
            return [];
        }

        return match ($return->source_type) {
            'sales_invoice' => [(int) $return->source_id],
            'delivery' => $this->billedFrom([(int) $return->source_id]),
            default => [],
        };
    }

    /**
     * The invoices whose returned goods are shared out together: those made from the same deliveries, once goods
     * came back on one of these. Any other invoice stands alone.
     *
     * @return list<int>
     */
    public function sharing(int $invoiceId): array
    {
        $invoices = [$invoiceId];
        do {
            $known = count($invoices);
            $deliveries = $this->deliveriesOf($invoices);
            if (SalesReturn::query()->where('source_type', 'delivery')->whereIn('source_id', $deliveries)->doesntExist()) {
                return $invoices;
            }
            $invoices = $this->billedFrom($deliveries);
        } while (count($invoices) > $known);

        return $invoices;
    }

    /**
     * What came back of an invoice, by the dates of the returns: the value before tax, as the invoice charged it, of
     * the pieces in good condition. Never more pieces than the invoice sold.
     *
     * @return list<array{return: SalesReturn, good_net: int}>
     */
    public function of(SalesInvoice $invoice): array
    {
        $invoices = $this->sharing((int) $invoice->id);
        $returns = $this->returnsOf($invoices);
        if ($returns->isEmpty()) {
            return [];
        }
        $sold = $this->sold($invoices);
        $damaged = Warehouse::query()->where('scrap_warehouse', true)->pluck('id')->all();

        $found = [];
        foreach ($returns as $return) {
            $goodNet = null;
            foreach ($return->lines as $line) {
                $left = BigDecimal::of((string) $line->base_quantity);
                foreach ($sold as &$from) {
                    $ofThis = $return->source_type === 'delivery' ? $from['delivery'] === (int) $return->source_id : $from['invoice'] === (int) $return->source_id;
                    $taken = BigDecimal::min($left, $from['left']);
                    if (! $ofThis || $from['item'] !== (int) $line->item_id || ! $taken->isPositive()) {
                        continue;
                    }
                    $before = $this->worth($from);
                    $from['left'] = $from['left']->minus($taken);
                    $left = $left->minus($taken);
                    if ($from['invoice'] === (int) $invoice->id) {
                        $goodNet = (int) $goodNet + (in_array($line->warehouse_id, $damaged, true) ? 0 : $before - $this->worth($from));
                    }
                }
                unset($from);
            }
            if ($goodNet !== null) {
                $found[] = ['return' => $return, 'good_net' => $goodNet];
            }
        }

        return $found;
    }

    /**
     * What an invoice line's pieces still with the customer are worth: worked out on what is left, so that pieces
     * returned one by one add up to the whole line.
     *
     * @param  array{net: int, sold: BigDecimal, left: BigDecimal}  $line
     */
    private function worth(array $line): int
    {
        return $line['left']->multipliedBy($line['net'])->dividedBy($line['sold'], 0, RoundingMode::Ceiling)->toInt();
    }

    /**
     * The lines of the invoices that earn, in the order returned pieces fill them.
     *
     * @param  list<int>  $invoices
     * @return list<array{invoice: int, delivery: ?int, item: int, net: int, sold: BigDecimal, left: BigDecimal}>
     */
    private function sold(array $invoices): array
    {
        $documents = $this->posted(SalesInvoice::query())->whereIn('id', $invoices)->with('lines.item')->orderBy('trans_date')->orderBy('id')->get();
        $deliveries = DeliveryLine::query()->whereIn('id', $documents->pluck('lines')->flatten()->where('source_line_type', 'delivery_line')->pluck('source_line_id'))->pluck('delivery_id', 'id');
        $sold = [];
        foreach ($documents as $document) {
            foreach ($document->lines as $line) {
                $pieces = BigDecimal::of((string) $line->base_quantity);
                if ($pieces->isPositive() && InvoicePoints::earns($line)) {
                    $delivery = $line->source_line_type === 'delivery_line' ? $deliveries->get($line->source_line_id) : null;
                    $sold[] = ['invoice' => (int) $document->id, 'delivery' => $delivery === null ? null : (int) $delivery, 'item' => (int) $line->item_id, 'net' => $line->netAmount(), 'sold' => $pieces, 'left' => $pieces];
                }
            }
        }

        return $sold;
    }

    /**
     * @param  list<int>  $invoices
     * @return Collection<int, SalesReturn>
     */
    private function returnsOf(array $invoices): Collection
    {
        return $this->posted(SalesReturn::query())
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('source_type', 'sales_invoice')->whereIn('source_id', $invoices))
                ->orWhere(fn (Builder $query) => $query->where('source_type', 'delivery')->whereIn('source_id', $this->deliveriesOf($invoices))))
            ->with('lines')->orderBy('trans_date')->orderBy('id')->get();
    }

    /**
     * @param  list<int>  $deliveries
     * @return list<int> the invoices with a line made from one of them, by date
     */
    private function billedFrom(array $deliveries): array
    {
        return SalesInvoice::query()
            ->whereIn('id', SalesInvoiceLine::query()->select('sales_invoice_id')->where('source_line_type', 'delivery_line')
                ->whereIn('source_line_id', DeliveryLine::query()->select('id')->whereIn('delivery_id', $deliveries)))
            ->orderBy('trans_date')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * @param  list<int>  $invoices
     * @return list<int>
     */
    private function deliveriesOf(array $invoices): array
    {
        return DeliveryLine::query()
            ->whereIn('id', SalesInvoiceLine::query()->select('source_line_id')->whereIn('sales_invoice_id', $invoices)->where('source_line_type', 'delivery_line'))
            ->distinct()->pluck('delivery_id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * @template T of SalesInvoice|SalesReturn
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private function posted(Builder $query): Builder
    {
        $model = $query->getModel();

        return $query->whereIn($model->getQualifiedKeyName(), Posting::active()->select('document_id')->where('document_type', $model->getMorphClass()));
    }
}
