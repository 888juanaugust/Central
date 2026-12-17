<?php

declare(strict_types=1);

namespace App\Client\Domain\Pricing;

use App\Client\Models\CustomerPriceRule;
use App\Models\Inventory\Item;
use Brick\Math\BigDecimal;
use Filament\Schemas\Components\Utilities\Get;

/**
 * When a selling line typed by hand is priced again, beyond the base's
 * wholesale items: on every unit change, since the price per unit follows
 * the unit; and on a quantity change when the customer has a rule for the
 * item (or a blanket one) that starts at a quantity, since Central's pricing
 * takes the highest break the line reaches. Otherwise a quantity change
 * keeps the line's price, a typed one included.
 */
final class LineRepricing
{
    public function when(Item $item, Get $get, string $changed): bool
    {
        if ($changed === 'unit') {
            return true;
        }
        $customerId = $get('../../customer_id');
        if (! filled($customerId)) {
            return false;
        }

        return CustomerPriceRule::inForce((int) $customerId, (int) $item->id, $get('../../trans_date') ?: today())
            ->contains(fn (CustomerPriceRule $rule): bool => BigDecimal::of((string) $rule->min_base_quantity)->isGreaterThan(1));
    }
}
