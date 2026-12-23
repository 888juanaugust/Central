<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Domain\Shared\Format;
use Illuminate\Support\Str;

/**
 * An activity log entry's details as a person reads them: one row per field,
 * named as the screens name it, with the value before and after the change
 * (dates, yes/no and amounts formatted), instead of the stored JSON.
 */
final class AuditDetails
{
    private const MONEY = ['total', 'amount', 'price', 'limit', 'balance', 'discount_amount', 'tax', 'tax_base', 'credit_limit'];

    /**
     * @param  array<string, mixed>|null  $meta
     * @return array{changes: list<array{field: string, before: string, after: string}>, values: list<array{field: string, value: string}>}
     */
    public static function rows(?array $meta): array
    {
        $meta ??= [];
        $before = is_array($meta['before'] ?? null) ? $meta['before'] : [];
        $after = is_array($meta['after'] ?? null) ? $meta['after'] : [];

        $changes = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            $changes[] = [
                'field' => self::label((string) $key),
                'before' => array_key_exists($key, $before) ? self::value((string) $key, $before[$key]) : '—',
                'after' => array_key_exists($key, $after) ? self::value((string) $key, $after[$key]) : '—',
            ];
        }

        $values = [];
        foreach ($meta as $key => $value) {
            if (in_array($key, ['before', 'after'], true) && is_array($value)) {
                continue;
            }
            $values[] = ['field' => self::label((string) $key), 'value' => self::value((string) $key, $value)];
        }

        return ['changes' => $changes, 'values' => $values];
    }

    /** The rows as a small table, every value escaped. */
    public static function html(?array $meta): ?string
    {
        $rows = self::rows($meta);
        if ($rows['changes'] === [] && $rows['values'] === []) {
            return null;
        }

        $html = '';
        if ($rows['changes'] !== []) {
            $html .= '<table class="ae-audit-details"><thead><tr><th>'.e(__('Field')).'</th><th>'.e(__('Before')).'</th><th>'.e(__('After')).'</th></tr></thead><tbody>';
            foreach ($rows['changes'] as $row) {
                $html .= '<tr><td>'.e($row['field']).'</td><td>'.e($row['before']).'</td><td>'.e($row['after']).'</td></tr>';
            }
            $html .= '</tbody></table>';
        }
        if ($rows['values'] !== []) {
            $html .= '<table class="ae-audit-details"><tbody>';
            foreach ($rows['values'] as $row) {
                $html .= '<tr><td>'.e($row['field']).'</td><td>'.e($row['value']).'</td></tr>';
            }
            $html .= '</tbody></table>';
        }

        return $html;
    }

    /** The field's name on the screens: the shared field labels first, else the column name made readable. */
    public static function label(string $key): string
    {
        $grouped = 'fields.'.$key;
        $label = __($grouped);
        if (is_string($label) && $label !== $grouped) {
            return $label;
        }
        // A column no screen names reads as itself, words apart ("sales user" for sales_user_id).
        $readable = str_replace('_', ' ', Str::snake(preg_replace('/_id$/', '', $key) ?? $key));

        // A name that is also a translation group ("validation") gives the whole group: such a name stays as it is.
        $translated = __($readable);

        return is_string($translated) ? $translated : $readable;
    }

    public static function value(string $key, mixed $value): string
    {
        return match (true) {
            $value === null, $value === '' => '—',
            is_bool($value) => $value ? __('Yes') : __('No'),
            is_array($value) => self::listOf($value),
            is_int($value) && in_array($key, self::MONEY, true) => Format::number($value),
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)/', $value) === 1 => Format::dateTime($value),
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 => Format::date($value),
            default => (string) $value,
        };
    }

    /** @param  array<mixed>  $value */
    private static function listOf(array $value): string
    {
        if (array_is_list($value)) {
            return implode(', ', array_map(fn ($v) => is_scalar($v) || $v === null ? (string) ($v ?? '—') : (json_encode($v, JSON_UNESCAPED_UNICODE) ?: ''), $value));
        }

        return implode('; ', array_map(fn ($k, $v) => self::label((string) $k).': '.self::value((string) $k, $v), array_keys($value), $value));
    }
}
