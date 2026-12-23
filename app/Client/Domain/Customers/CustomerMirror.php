<?php

declare(strict_types=1);

namespace App\Client\Domain\Customers;

use App\Client\Domain\Companies\Company;
use App\Client\Models\TeamCustomer;
use App\Domain\Access\MenuRegistry;
use App\Domain\Shared\RecordInUse;
use App\Models\Sales\Customer;
use App\Models\Sales\CustomerAddress;
use App\Models\Sales\CustomerContact;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A customer is one record in every company: the same id, number and data,
 * with its contacts and addresses. Whatever saves a customer in the open
 * company is written to every other company in the same transaction, so a
 * change lands everywhere or nowhere. The links to a company's own masters
 * are matched there by their business key (CompanyMasters); a link with no
 * match takes that company's default, and its activity log says so. A
 * customer is deleted only where no company uses it. Portal logins, price
 * rules and collection contacts stay with their company.
 *
 * The mirror writes with qualified table names (company_x.customers) and
 * never changes which company is open, so no model event fires for its own
 * writes. A quiet save (saveQuietly) fires none either: its caller pushes.
 */
final class CustomerMirror
{
    /** @var list<string> the child tables that travel with a customer */
    public const CHILDREN = ['customer_contacts', 'customer_addresses'];

    /** Opening balances name their party by type and id, with no foreign key. */
    private const OPENINGS = 'opening_balances';

    public function __construct(private readonly CompanyMasters $masters) {}

    /** Wires the mirror to every save and delete of a customer and its children. */
    public static function listen(): void
    {
        foreach ([Customer::class, TeamCustomer::class] as $model) {
            $model::saved(fn (Customer $customer) => app(self::class)->push($customer));
            $model::deleting(fn (Customer $customer) => app(self::class)->refuseWhileUsed($customer));
            $model::deleted(fn (Customer $customer) => app(self::class)->removeElsewhere($customer));
        }
        foreach ([CustomerContact::class, CustomerAddress::class] as $model) {
            $model::saved(fn ($child) => app(self::class)->pushChildren((int) $child->customer_id));
            $model::deleted(fn ($child) => app(self::class)->pushChildren((int) $child->customer_id));
        }
    }

    /** @return Collection<int, Company> every company but the one whose tables are open */
    public function targets(?string $from = null): Collection
    {
        $from ??= self::openSchema();

        return Company::query()->where('schema', '!=', $from)->orderBy('sort')->orderBy('id')->get();
    }

    /** Writes the customer as the open company holds it to every other company. */
    public function push(Customer $customer): void
    {
        if (! Mirroring::on()) {
            return;
        }
        $from = self::openSchema();
        foreach ($this->targets($from) as $company) {
            $this->pushTo((int) $customer->getKey(), $from, $company);
        }
    }

    /** Writes a customer's contacts and addresses as the open company holds them to every other company. */
    public function pushChildren(int $customerId): void
    {
        if (! Mirroring::on()) {
            return;
        }
        $from = self::openSchema();
        foreach ($this->targets($from) as $company) {
            if (! DB::table("{$company->schema}.customers")->where('id', $customerId)->exists()) {
                $this->pushTo($customerId, $from, $company);

                continue;
            }
            $this->children($customerId, $from, $company->schema);
        }
    }

    /**
     * Writes customer $id of schema $from, with its children, into one company,
     * its links matched there.
     *
     * @param  array<int, true>  $visited  the customers already written in this call (a parent before its child)
     */
    public function pushTo(int $id, string $from, Company $target, array &$visited = []): void
    {
        if (isset($visited[$id])) {
            return;
        }
        $visited[$id] = true;
        $to = $target->schema;
        $row = DB::table("{$from}.customers")->where('id', $id)->first();
        if ($row === null) {
            return;
        }
        $row = (array) $row;
        $before = DB::table("{$to}.customers")->where('id', $id)->first();

        $unmatched = [];
        foreach (CompanyMasters::CUSTOMER_LINKS as $column => $table) {
            [$mapped, $found] = $this->masters->find($table, $row[$column], $from, $to);
            if (! $found && ($before === null || (string) $before->{$column} !== (string) $mapped)) {
                $unmatched[] = $column;
            }
            $row[$column] = $mapped;
        }
        $parent = $row['parent_customer_id'];
        if ($parent !== null && ! DB::table("{$to}.customers")->where('id', $parent)->exists()) {
            $this->pushTo((int) $parent, $from, $target, $visited);
        }

        $taken = DB::table("{$to}.customers")->where('number', $row['number'])->where('id', '!=', $id)->value('name');
        if ($taken !== null) {
            throw ValidationException::withMessages(['data.number' => __('Customer number :number is already used in :company, by :name.', ['number' => $row['number'], 'company' => $target->name, 'name' => $taken])]);
        }

        DB::table("{$to}.customers")->upsert([$row], ['id'], array_values(array_diff(array_keys($row), ['id'])));
        $this->children($id, $from, $to);
        if ($before === null) {
            $this->levelCounters($from, $to);
        }
        if ($unmatched !== []) {
            $this->note($row, $from, $to, $unmatched);
        }
    }

    /** Refuses the delete while any other company uses the customer, naming the company and the screens. */
    public function refuseWhileUsed(Customer $customer): void
    {
        if (! Mirroring::on()) {
            return;
        }
        $places = [];
        foreach ($this->targets() as $company) {
            foreach ($this->placesIn($company, (int) $customer->getKey()) as $place) {
                $places[] = __(':place in :company', ['place' => $place, 'company' => $company->name]);
            }
        }
        if ($places !== []) {
            throw new RecordInUse($customer, $places);
        }
    }

    /** Deletes the customer, and with it its children, in every other company. */
    public function removeElsewhere(Customer $customer): void
    {
        if (! Mirroring::on()) {
            return;
        }
        foreach ($this->targets() as $company) {
            DB::table("{$company->schema}.customers")->where('id', $customer->getKey())->delete();
        }
    }

    /** The schema whose tables the connection reads now: the open company's. */
    public static function openSchema(): string
    {
        return (string) DB::selectOne('SELECT current_schema() AS name')->name;
    }

    /** Makes the customer's contacts and addresses in $to the same as in $from. */
    private function children(int $id, string $from, string $to): void
    {
        foreach (self::CHILDREN as $table) {
            $rows = DB::table("{$from}.{$table}")->where('customer_id', $id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
            DB::table("{$to}.{$table}")->where('customer_id', $id)->whereNotIn('id', array_column($rows, 'id'))->delete();
            if ($rows !== []) {
                DB::table("{$to}.{$table}")->upsert($rows, ['id'], array_values(array_diff(array_keys($rows[0]), ['id'])));
            }
        }
    }

    /**
     * A customer numbered in one company is numbered in every company: each
     * customer series of the same format moves its counters up to where the
     * source's stand, so the next customer anywhere takes the next number.
     */
    private function levelCounters(string $from, string $to): void
    {
        DB::statement(<<<SQL
            INSERT INTO {$to}.document_counters (document_series_id, period_key, last_value)
            SELECT ts.id, fc.period_key, fc.last_value
            FROM {$from}.document_counters fc
            JOIN {$from}.document_series fs ON fs.id = fc.document_series_id AND fs.transaction_type = 'customer'
            JOIN {$to}.document_series ts ON ts.transaction_type = 'customer' AND ts.pattern = fs.pattern
            ON CONFLICT (document_series_id, period_key)
            DO UPDATE SET last_value = GREATEST({$to}.document_counters.last_value, EXCLUDED.last_value)
            SQL);
    }

    /** @return list<string> the screens of a company whose records still point at the customer */
    private function placesIn(Company $company, int $id): array
    {
        $references = DB::select(<<<'SQL'
            SELECT c.conrelid::regclass::text AS table_name, a.attname AS column_name
            FROM pg_constraint c
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
            WHERE c.contype = 'f' AND c.confrelid = ?::regclass AND c.confdeltype IN ('r', 'a')
            ORDER BY 1, 2
            SQL, ["{$company->schema}.customers"]);

        $places = [];
        foreach ($references as $reference) {
            if (DB::table($reference->table_name)->where($reference->column_name, $id)->exists()) {
                $places[] = $this->label(Str::afterLast($reference->table_name, '.'));
            }
        }
        $morph = (new Customer)->getMorphClass();
        if (DB::table("{$company->schema}.".self::OPENINGS)->where('party_type', $morph)->where('party_id', $id)->exists()) {
            $places[] = $this->label(self::OPENINGS);
        }

        return array_values(array_unique($places));
    }

    private function label(string $table): string
    {
        return app(MenuRegistry::class)->menuKeyForTable($table)?->label() ?? Str::headline($table);
    }

    /**
     * The receiving company's activity log notes the links it could not match.
     *
     * @param  array<string, mixed>  $row
     * @param  list<string>  $columns
     */
    private function note(array $row, string $from, string $to, array $columns): void
    {
        DB::table("{$to}.audit_logs")->insert([
            'user_id' => auth('web')->id(),
            'action' => 'customer_mirrored',
            'document_type' => (new Customer)->getMorphClass(),
            'document_id' => $row['id'],
            'reference' => mb_substr(trim($row['number'].' '.$row['name']), 0, 120),
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'meta' => json_encode(['from' => Company::query()->where('schema', $from)->value('name'), 'unmatched' => $columns]),
            'created_at' => now(),
        ]);
    }
}
