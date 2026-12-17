<?php

declare(strict_types=1);

namespace App\Client\Domain\Stock;

use App\Client\Domain\Pricing\BelowCost;
use App\Client\Models\StockReservation;
use App\Domain\Inventory\Units\UnitConverter;
use App\Domain\Shared\Format;
use App\Models\Inventory\Item;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\SalesOrder;
use Brick\Math\BigDecimal;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Livewire\Livewire;

/**
 * The stock a selling line can count on, shown under the line as it is typed
 * (the team asked for it on the order: until now stock was checked only when
 * the order was approved). Free stock is what is on hand at the line's
 * warehouse less what approved orders hold there; an order being edited counts
 * its own holds back. The lines of the document asking for the same item at
 * the same warehouse are added up. Quantities only: no cost, no right needed.
 * A line pulled from an order or a surat jalan says nothing, because its goods
 * were held or have left already.
 */
final class StockHint
{
    public function __construct(private readonly Reservations $reservations, private readonly BelowCost $belowCost) {}

    /** The hint for a line being typed on a selling document, or null when the stock covers it. */
    public function warningFor(Get $get): ?string
    {
        $component = Livewire::current();
        $document = $component instanceof EditRecord ? $component->getRecord() : null;

        return $this->hint(
            ['item_id' => $get('item_id'), 'unit_id' => $get('unit_id'), 'quantity' => $get('quantity'), 'warehouse_id' => $get('warehouse_id'), 'source_line_id' => $get('source_line_id')],
            filled($get('../../customer_id')) ? (int) $get('../../customer_id') : null,
            array_values((array) ($get('../../lines') ?? [])),
            $document,
        );
    }

    /**
     * @param  array{item_id: mixed, unit_id: mixed, quantity: mixed, warehouse_id: mixed, source_line_id: mixed}  $line
     * @param  list<array<string, mixed>>  $lines  every line of the document, this one included
     */
    public function hint(array $line, ?int $customerId, array $lines, ?Model $document = null): ?string
    {
        if (filled($line['source_line_id'] ?? null) || ! filled($line['item_id'] ?? null)) {
            return null;
        }
        $item = Item::query()->with('units', 'unit1')->find($line['item_id']);
        if ($item === null || ! ($item->item_type?->isStocked() ?? false) || $this->baseQuantity($item, $line)->isLessThanOrEqualTo(0)) {
            return null;
        }
        $warehouseId = filled($line['warehouse_id'] ?? null) ? (int) $line['warehouse_id'] : $this->belowCost->warehouseFor($customerId);
        $warehouse = $warehouseId !== null ? Warehouse::query()->find($warehouseId) : null;
        if ($warehouse === null) {
            return null;
        }

        $wanted = BigDecimal::zero();
        foreach ($lines as $other) {
            $otherWarehouse = filled($other['warehouse_id'] ?? null) ? (int) $other['warehouse_id'] : $this->belowCost->warehouseFor($customerId);
            if ((int) ($other['item_id'] ?? 0) === (int) $item->id && $otherWarehouse === $warehouseId && ! filled($other['source_line_id'] ?? null)) {
                $wanted = $wanted->plus($this->baseQuantity($item, $other));
            }
        }
        $wanted = BigDecimal::max($wanted, $this->baseQuantity($item, $line));

        $here = BigDecimal::of($this->reservations->available((int) $item->id, $warehouseId));
        $free = $here->plus($this->ownHold($document, (int) $item->id, $warehouseId));
        if ($wanted->isLessThanOrEqualTo($free)) {
            return null;
        }
        $elsewhere = BigDecimal::of($this->reservations->availableAnywhere((int) $item->id))->minus($here);
        $unit = $item->unit1?->name ?? '';
        $words = $free->isPositive()
            ? __('Free stock :quantity :unit at :warehouse', ['quantity' => Format::quantity((string) $free), 'unit' => $unit, 'warehouse' => $warehouse->name])
            : __('No free stock at :warehouse', ['warehouse' => $warehouse->name]);

        return $elsewhere->isPositive()
            ? $words.' · '.__(':quantity elsewhere', ['quantity' => Format::quantity((string) $elsewhere)])
            : $words;
    }

    /** What the order being edited holds of the item at the warehouse already: it is this order's own. */
    private function ownHold(?Model $document, int $itemId, int $warehouseId): BigDecimal
    {
        if (! $document instanceof SalesOrder || ! $document->exists) {
            return BigDecimal::zero();
        }
        $held = BigDecimal::of((string) (StockReservation::query()->where('sales_order_id', $document->id)->where('item_id', $itemId)->where('warehouse_id', $warehouseId)->sum('quantity') ?: '0'));

        return $held->isPositive() ? $held : BigDecimal::zero();
    }

    /** @param  array<string, mixed>  $line */
    private function baseQuantity(Item $item, array $line): BigDecimal
    {
        $quantity = (string) ($line['quantity'] ?? '') ?: '0';
        if (! is_numeric($quantity)) {
            return BigDecimal::zero();
        }
        try {
            $ratio = UnitConverter::ratio($item, (int) (($line['unit_id'] ?? null) ?: $item->unit1_id));
        } catch (InvalidArgumentException) {
            return BigDecimal::zero();
        }

        return BigDecimal::of($quantity)->multipliedBy($ratio);
    }
}
