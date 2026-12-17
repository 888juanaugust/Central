<?php

declare(strict_types=1);

namespace App\Client\Domain\Authorization;

use App\Models\Inventory\Item;
use App\Models\Inventory\ItemUnit;
use App\Models\Sales\Customer;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * The key data of a customer and of an item: the fields a member of staff
 * other than the Owner changes only with the Owner's authorisation. A unit
 * row's conversion ratio counts for its item, keyed `units.<row id>.ratio`.
 */
final class KeyData
{
    /** @return array<string, string> field → label */
    public static function fields(Model $model): array
    {
        return match (true) {
            $model instanceof Customer => [
                'name' => __('Name'),
                'wp_type' => __('Tax ID type'),
                'wp_number' => __('Tax ID (NPWP)'),
                'wp_name' => __('Name on the tax ID'),
                'nitku' => __('NITKU'),
                'branch_id' => __('fields.branch'),
                'customer_type_id' => __('Customer type'),
                'category_id' => __('Category'),
                'price_category_id' => __('Price category'),
                'discount_category_id' => __('Discount category'),
                'discount_price_category_id' => __('Discount price category'),
                'default_sales_disc' => __('Default discount %'),
                'payment_term_id' => __('fields.payment_term'),
                'credit_limit_mode' => __('Credit limit mode'),
                'credit_limit_age_enabled' => __('Credit limit by age'),
                'credit_limit_age_days' => __('Credit limit age (days)'),
                'credit_limit_amount_enabled' => __('Credit limit by amount'),
                'credit_limit_amount' => __('Credit limit amount'),
                'parent_customer_id' => __('Parent customer'),
                'salesman_id' => __('fields.salesman'),
                'is_active' => __('fields.is_active'),
            ],
            $model instanceof Item => [
                'number' => __('Item code'),
                'name' => __('Name'),
                'unit1_id' => __('Base unit'),
                'brand_id' => __('Brand'),
                'category_id' => __('Category'),
                'tax1_id' => __('Tax'),
                'is_active' => __('fields.is_active'),
            ],
            $model instanceof ItemUnit => ['ratio' => __('Ratio')],
            default => [],
        };
    }

    /** A value as it is compared and kept in a request: a string, or null. */
    public static function stored(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    /** The label of a field in a request on this subject, units included. */
    public static function label(Model $subject, string $field): string
    {
        if (str_starts_with($field, 'units.')) {
            $unit = ItemUnit::query()->with('unit')->find((int) explode('.', $field)[1]);

            return __('Ratio of :unit', ['unit' => $unit?->unit?->name ?? '?']);
        }

        return self::fields($subject)[$field] ?? $field;
    }

    /** A stored value as a person reads it: the name behind an id, Yes or No, the label of a type. */
    public static function display(Model $subject, string $field, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (in_array($field, ['is_active', 'credit_limit_age_enabled', 'credit_limit_amount_enabled'], true)) {
            return $value === '1' ? __('Yes') : __('No');
        }
        if (str_ends_with($field, '_id')) {
            $relation = Str::camel(Str::beforeLast($field, '_id'));
            if ($subject->isRelation($relation) && ($related = $subject->{$relation}()) instanceof BelongsTo) {
                $model = $related->getRelated()->newQuery()->find($value);
                if ($model !== null) {
                    return (string) ($model->getAttribute('name') ?? $model->getAttribute('number') ?? $value);
                }
            }
        }

        return $value;
    }
}
