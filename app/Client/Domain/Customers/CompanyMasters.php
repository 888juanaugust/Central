<?php

declare(strict_types=1);

namespace App\Client\Domain\Customers;

use Illuminate\Support\Facades\DB;

/**
 * Finds, in another company, the row of a company's own master that a
 * shared record points at. Each company keeps its own categories, terms,
 * branches, warehouses, accounts and salespeople with ids of its own, so a
 * row is known across companies by its business key: a category, a price
 * or discount category and a payment term by name, a customer type by code,
 * a branch by code (else by name), a warehouse by name, a currency by code,
 * a salesperson by the login linked to it, an account by its number and a
 * number series by its kind and name. Where nothing matches, the company's
 * default is taken where a new customer form would take one, else nothing.
 */
final class CompanyMasters
{
    /** @var array<string, string> a customer's column => the master table it points at */
    public const CUSTOMER_LINKS = [
        'category_id' => 'customer_categories',
        'customer_type_id' => 'customer_types',
        'price_category_id' => 'price_categories',
        'discount_price_category_id' => 'price_categories',
        'discount_category_id' => 'discount_categories',
        'payment_term_id' => 'payment_terms',
        'branch_id' => 'branches',
        'default_warehouse_id' => 'warehouses',
        'currency_id' => 'currencies',
        'salesman_id' => 'employees',
        'series_id' => 'document_series',
        'receivable_account_id' => 'accounts',
        'down_payment_account_id' => 'accounts',
        'sales_account_id' => 'accounts',
        'item_discount_account_id' => 'accounts',
        'cogs_account_id' => 'accounts',
        'sales_return_account_id' => 'accounts',
        'sales_discount_account_id' => 'accounts',
    ];

    /** @var array<string, array{0: list<string>, 1: string|null}> table => [its key columns, the column marking its default] */
    private const KEYS = [
        'customer_categories' => [['name'], 'is_default'],
        'customer_types' => [['code'], null],
        'price_categories' => [['name'], 'is_default'],
        'discount_categories' => [['name'], null],
        'payment_terms' => [['name'], 'is_default'],
        'branches' => [['code'], 'is_default'],
        'warehouses' => [['name'], null],
        'currencies' => [['code'], 'is_base'],
        'employees' => [['user_id'], null],
        'document_series' => [['transaction_type', 'name'], null],
        'accounts' => [['no'], null],
    ];

    /**
     * The id, in schema $to, of the row $id of $table in schema $from, and
     * whether it was found by its key (true too when there was nothing to find).
     *
     * @return array{0: int|null, 1: bool}
     */
    public function find(string $table, int|string|null $id, string $from, string $to): array
    {
        if ($id === null || $id === '') {
            return [null, true];
        }
        [$keys, $default] = self::KEYS[$table];
        $source = DB::table("{$from}.{$table}")->where('id', $id)->first();
        if ($source !== null) {
            $match = $this->byKey($table, $source, $keys, $to);
            if ($match !== null) {
                return [$match, true];
            }
        }

        return [$default === null ? null : $this->defaultOf($table, $default, $to), false];
    }

    /** The id of the row in schema $to known by the same key as $source, or null. */
    public function byKey(string $table, object $source, ?array $keys, string $to): ?int
    {
        $keys ??= self::KEYS[$table][0];
        if ($table === 'branches' && blank($source->code ?? null)) {
            $keys = ['name']; // a branch without a code is known by its name
        }
        $query = DB::table("{$to}.{$table}");
        foreach ($keys as $key) {
            if (($source->{$key} ?? null) === null) {
                return null; // a salesperson linked to no login, say: nothing to know it by
            }
            $query->where($key, $source->{$key});
        }
        $id = $query->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** @return list<string> the key columns of a master table */
    public static function keysOf(string $table): array
    {
        return self::KEYS[$table][0];
    }

    private function defaultOf(string $table, string $flag, string $schema): ?int
    {
        $id = DB::table("{$schema}.{$table}")->where($flag, true)->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }
}
