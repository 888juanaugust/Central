<?php

declare(strict_types=1);

namespace App\Client\Domain\Pricing;

use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Currency\Currencies;
use App\Domain\Documents\LineCalculator;
use App\Domain\Inventory\Costing\CostEngine;
use App\Domain\Inventory\Units\UnitConverter;
use App\Domain\Shared\Format;
use App\Models\Inventory\Item;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\Customer;
use App\Models\Sales\DeliveryLine;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesOrderLine;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

/**
 * A sale below cost (the team's "jual rugi"): a line whose net price per base
 * unit, after the line's and the document's discount and before tax, is under
 * the moving-average cost of its item at the warehouse it ships from, on the
 * document's date. The line shows a warning as it is typed; an order with such
 * a line is approved only by the Owner, and so is an invoice whose line was not
 * already priced so on an approved order. Cost itself reaches only a user with
 * the cost right; everyone else reads "below cost".
 */
final class BelowCost
{
    public function __construct(private readonly CostEngine $costs) {}

    /**
     * The lines of a saved order, invoice or quotation that sell below cost.
     *
     * @return list<array{line: Model, net: BigDecimal, cost: BigDecimal}>
     */
    public function ofDocument(Model $document): array
    {
        if (Currencies::isForeign($document->getAttribute('currency_id'))) {
            return []; // a foreign price is not compared with a rupiah cost here
        }
        $lines = $document->lines()->with('item')->orderBy('sort')->get();
        if ($lines->isEmpty()) {
            return [];
        }
        $computed = LineCalculator::compute(
            $lines->map(fn (Model $l) => ['quantity' => (string) $l->quantity, 'unit_price' => (string) $l->unit_price, 'discount_percent' => (string) ($l->discount_percent ?? 0), 'discount_amount' => (int) ($l->discount_amount ?? 0), 'tax_code_id' => $l->tax_code_id])->values()->all(),
            (bool) $document->getAttribute('taxable'),
            (bool) $document->getAttribute('inclusive_tax'),
            (string) ($document->getAttribute('discount_percent') ?? 0),
            (int) ($document->getAttribute('discount_amount') ?? 0),
        );
        $fallback = $this->warehouseFor($document->getAttribute('customer_id'));
        $date = $document->getAttribute('trans_date');
        $below = [];
        foreach ($lines->values() as $i => $line) {
            $check = $this->check($line->item, (string) $line->base_quantity, (int) $computed['lines'][$i]['net_amount'], $line->warehouse_id ?? $fallback, $date);
            if ($check !== null) {
                $below[] = ['line' => $line] + $check;
            }
        }

        return $below;
    }

    /** The lines of an invoice below cost that no approved order had already priced the same way: what still needs the Owner. */
    public function uncoveredOnInvoice(SalesInvoice $invoice): array
    {
        return array_values(array_filter($this->ofDocument($invoice), fn (array $row) => ! $this->coveredByOrder($row['line'])));
    }

    /** The warning for a line being typed on a sales document (null when it is not below cost, or the form is not a sale). */
    public function warningFor(Get $get): ?string
    {
        $customerId = $get('../../customer_id');
        $item = filled($get('item_id')) ? Item::query()->find($get('item_id')) : null;
        if (! filled($customerId) || $item === null || Currencies::isForeign($get('../../currency_id'))) {
            return null;
        }
        $quantity = (string) ($get('quantity') ?: '0');
        if (! BigDecimal::of($quantity)->isPositive()) {
            return null;
        }
        $base = (string) BigDecimal::of($quantity)->multipliedBy(UnitConverter::ratio($item->load('units'), (int) ($get('unit_id') ?: $item->unit1_id)));
        $computed = LineCalculator::compute(
            [['quantity' => $quantity, 'unit_price' => (string) ($get('unit_price') ?: '0'), 'discount_percent' => (string) ($get('discount_percent') ?: '0'), 'tax_code_id' => $get('tax_code_id')]],
            (bool) $get('../../taxable'), (bool) $get('../../inclusive_tax'), (string) ($get('../../discount_percent') ?: '0'),
        );
        $check = $this->check($item, $base, (int) $computed['lines'][0]['net_amount'], $get('warehouse_id') ?: $this->warehouseFor((int) $customerId), $get('../../trans_date') ?: today());

        return $check === null ? null : $this->words($check['cost'], auth()->user());
    }

    /** "Below cost", with the cost per base unit only for a user who may see it. */
    public function words(BigDecimal $cost, ?User $user): string
    {
        return $user !== null && app(HakAkses::class)->allowsSpecial($user, HakKhusus::SeeCost)
            ? __('Below cost (:cost)', ['cost' => Format::number($cost->toScale(0, RoundingMode::HalfUp)->toInt())])
            : __('Below cost');
    }

    /** @return array{net: BigDecimal, cost: BigDecimal}|null */
    private function check(?Item $item, string $baseQuantity, int $netAmount, ?int $warehouseId, mixed $date): ?array
    {
        if ($item === null || ! ($item->item_type?->isStocked() ?? false) || $warehouseId === null) {
            return null;
        }
        $base = BigDecimal::of($baseQuantity);
        if (! $base->isPositive()) {
            return null;
        }
        $cost = BigDecimal::of($this->costs->costAt((int) $item->id, (int) $warehouseId, $date ?? today()));
        if (! $cost->isPositive()) {
            return null; // no cost known yet (nothing ever came in): nothing to compare with
        }
        $net = BigDecimal::of($netAmount)->dividedBy($base, 4, RoundingMode::HalfUp);

        return $net->isLessThan($cost) ? ['net' => $net, 'cost' => $cost] : null;
    }

    /** The warehouse a line ships from when it names none: the customer's own, else the default. */
    public function warehouseFor(?int $customerId): ?int
    {
        return ($customerId ? Customer::query()->whereKey($customerId)->value('default_warehouse_id') : null) ?? Warehouse::default()?->id;
    }

    /** A line taken (straight or through its surat jalan) from an approved order line at the same price and discount. */
    private function coveredByOrder(Model $line): bool
    {
        $orderLineId = match ($line->source_line_type) {
            'sales_order_line' => $line->source_line_id,
            'delivery_line' => DeliveryLine::query()->whereKey($line->source_line_id)->where('source_line_type', 'sales_order_line')->value('source_line_id'),
            default => null,
        };
        $orderLine = $orderLineId ? SalesOrderLine::query()->with('salesOrder')->find($orderLineId) : null;
        if ($orderLine === null || $orderLine->salesOrder?->approval_status !== SalesOrder::APPROVED) {
            return false;
        }

        return BigDecimal::of((string) $line->unit_price)->isGreaterThanOrEqualTo((string) $orderLine->unit_price)
            && BigDecimal::of((string) ($line->discount_percent ?? 0))->isLessThanOrEqualTo((string) ($orderLine->discount_percent ?? 0));
    }
}
