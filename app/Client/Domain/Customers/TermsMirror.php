<?php

declare(strict_types=1);

namespace App\Client\Domain\Customers;

use App\Client\Domain\Companies\Company;
use App\Client\Models\CustomerType;
use App\Models\Company\PaymentTerm;
use App\Models\Sales\CustomerCategory;
use App\Models\Sales\DiscountCategory;
use App\Models\Sales\PriceCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The masters behind a shared customer's terms are kept alike in every
 * company: customer categories, customer types, price and discount
 * categories and payment terms. Saving one writes it to every other company,
 * found there by its key as it stood before the save, so a rename renames
 * the same row. Each company keeps its own defaults, and a delete stays in
 * its company: a master another company still uses is left there.
 */
final class TermsMirror
{
    /** @var array<string, array{0: string, 1: array<string, string>}> model => [its table, its links to other masters] */
    private const MASTERS = [
        PaymentTerm::class => ['payment_terms', []],
        PriceCategory::class => ['price_categories', []],
        DiscountCategory::class => ['discount_categories', []],
        CustomerCategory::class => ['customer_categories', ['parent_id' => 'customer_categories']],
        CustomerType::class => ['customer_types', ['price_category_id' => 'price_categories', 'payment_term_id' => 'payment_terms']],
    ];

    /** Columns a company keeps for itself. */
    private const OWN = ['id', 'is_default'];

    public function __construct(private readonly CompanyMasters $masters, private readonly CustomerMirror $customers) {}

    public static function listen(): void
    {
        foreach (array_keys(self::MASTERS) as $model) {
            $model::saved(fn (Model $master) => app(self::class)->push($master));
        }
    }

    /** Writes the master as the open company holds it to every other company. */
    public function push(Model $master): void
    {
        if (! Mirroring::on()) {
            return;
        }
        [$table, $links] = self::MASTERS[$master::class];
        $from = CustomerMirror::openSchema();
        $row = DB::table("{$from}.{$table}")->where('id', $master->getKey())->first();
        if ($row === null) {
            return;
        }
        // The key it was known by before this save: a rename moves the same row.
        $before = (object) array_merge((array) $row, array_intersect_key($master->getOriginal(), array_flip(CompanyMasters::keysOf($table))));
        foreach ($this->customers->targets($from) as $company) {
            $this->write($table, $links, $row, $before, $from, $company->schema);
        }
    }

    /**
     * Writes every master behind the terms from schema $from into one company,
     * a category's parent before the category.
     *
     * @return int how many rows were written
     */
    public function copyInto(Company $target, string $from): int
    {
        $written = 0;
        foreach (self::MASTERS as [$table, $links]) {
            $rows = DB::table("{$from}.{$table}")->orderBy('id')->get();
            if ($table === 'customer_categories') {
                $rows = $rows->sortBy(fn ($row) => $this->depth($rows->keyBy('id')->all(), $row))->values();
            }
            foreach ($rows as $row) {
                $this->write($table, $links, $row, $row, $from, $target->schema);
                $written++;
            }
        }

        return $written;
    }

    /** @param  array<string, string>  $links */
    private function write(string $table, array $links, object $row, object $before, string $from, string $to): void
    {
        $values = array_diff_key((array) $row, array_flip(self::OWN));
        foreach ($links as $column => $linked) {
            $values[$column] = $this->masters->find($linked, $values[$column], $from, $to, false)[0];
        }
        $existing = $this->masters->byKey($table, $before, $from, $to) ?? $this->masters->byKey($table, $row, $from, $to);
        if ($existing !== null) {
            DB::table("{$to}.{$table}")->where('id', $existing)->update($values);

            return;
        }
        DB::table("{$to}.{$table}")->insert($values + (in_array('is_default', array_keys((array) $row), true) ? ['is_default' => false] : []));
    }

    /** @param  array<int, object>  $byId */
    private function depth(array $byId, object $row): int
    {
        $depth = 0;
        while ($row->parent_id !== null && isset($byId[$row->parent_id]) && $depth < 20) {
            $row = $byId[$row->parent_id];
            $depth++;
        }

        return $depth;
    }
}
