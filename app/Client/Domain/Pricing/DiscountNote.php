<?php

declare(strict_types=1);

namespace App\Client\Domain\Pricing;

use App\Client\Models\CustomerPriceRule;
use App\Domain\Currency\Currencies;
use App\Domain\Inventory\Units\UnitConverter;
use App\Domain\Sales\Contracts\Prices;
use App\Domain\Shared\Format;
use App\Models\Inventory\Item;
use App\Models\Sales\Customer;
use App\Models\Sales\PriceCategory;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use DateTimeInterface;
use Filament\Schemas\Components\Utilities\Get;
use InvalidArgumentException;

/**
 * Where a selling line's discount comes from, said under the line as it is
 * typed: the customer's own price rule (which may start at a quantity, so a
 * discount appears once the quantity reaches it), the tier's blanket
 * discount, the item's own discount, or the discount category. A discount
 * the pricing would not give (typed by hand) and a pulled line say nothing.
 */
final class DiscountNote
{
    public function __construct(private readonly Prices $prices) {}

    /** The note for a line being typed on a selling document, or null. */
    public function noteFor(Get $get): ?string
    {
        if (Currencies::isForeign($get('../../currency_id'))) {
            return null;
        }

        return $this->note(
            ['item_id' => $get('item_id'), 'unit_id' => $get('unit_id'), 'quantity' => $get('quantity'), 'discount_percent' => $get('discount_percent'), 'source_line_id' => $get('source_line_id')],
            filled($get('../../customer_id')) ? (int) $get('../../customer_id') : null,
            $get('../../trans_date') ?: null,
        );
    }

    /** @param  array{item_id: mixed, unit_id: mixed, quantity: mixed, discount_percent: mixed, source_line_id: mixed}  $line */
    public function note(array $line, ?int $customerId, DateTimeInterface|string|null $date = null): ?string
    {
        if ($customerId === null || filled($line['source_line_id'] ?? null) || ! filled($line['item_id'] ?? null)) {
            return null;
        }
        $discount = $this->decimal($line['discount_percent'] ?? null);
        $quantity = $this->decimal($line['quantity'] ?? null);
        if ($discount === null || ! $discount->isPositive() || $quantity === null || ! $quantity->isPositive()) {
            return null;
        }
        $customer = Customer::query()->find($customerId);
        $item = Item::query()->with('units', 'unit1')->find($line['item_id']);
        if ($customer === null || $item === null) {
            return null;
        }
        $unitId = (int) (($line['unit_id'] ?? null) ?: $item->unit1_id);
        try {
            $base = (string) $quantity->multipliedBy(UnitConverter::ratio($item, $unitId));
        } catch (InvalidArgumentException) {
            return null;
        }

        $resolved = $this->prices->resolve($customer, $item, $unitId, $date, $base);
        if (! BigDecimal::of($resolved['discount_percent'])->isEqualTo($discount)) {
            return null; // typed by hand: the selling-price guard judges it
        }

        return __('Discount :percent · :why', ['percent' => Format::percent((string) $discount), 'why' => $this->why($resolved, $customer, $item, $discount)]);
    }

    /** @param  array{source: string, reason?: string}  $resolved */
    private function why(array $resolved, Customer $customer, Item $item, BigDecimal $discount): string
    {
        $reason = PriceReason::tryFrom($resolved['reason'] ?? '');
        if ($reason === PriceReason::CustomerDiscount) {
            $rule = str_starts_with($resolved['source'], 'customer rule ')
                ? CustomerPriceRule::query()->find((int) substr($resolved['source'], strlen('customer rule ')))
                : null;
            $from = $rule !== null ? BigDecimal::of((string) $rule->min_base_quantity) : BigDecimal::zero();

            return $from->isGreaterThan(1)
                ? __('the customer\'s own price rule, from :quantity :unit', ['quantity' => Format::quantity((string) $from), 'unit' => $item->unit1?->name ?? ''])
                : __('the customer\'s own price rule');
        }
        if ($reason === PriceReason::TierDiscount) {
            $tier = PriceCategory::query()->find($customer->price_category_id);
            if ($tier !== null && BigDecimal::of((string) ($tier->blanket_discount_percent ?? '0'))->isEqualTo($discount)) {
                return __('tier :name', ['name' => $tier->name]);
            }
        }
        if (BigDecimal::of((string) ($item->default_discount ?? '0'))->isEqualTo($discount)) {
            return __('the item\'s own discount');
        }
        $category = PriceCategory::query()->find($customer->discount_price_category_id ?? $customer->price_category_id);

        return __('discount category :name', ['name' => $category?->name ?? '—']);
    }

    private function decimal(mixed $value): ?BigDecimal
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }
        try {
            return BigDecimal::of((string) $value);
        } catch (MathException) {
            return null;
        }
    }
}
