<?php

declare(strict_types=1);

namespace App\Client\Domain\Customers;

use App\Client\Domain\Companies\Company;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Brings one company level with another: every master behind the terms,
 * then every customer with its contacts and addresses. A new company starts
 * this way from the home company; central:share-customers runs it again for
 * a company that missed some. A company holding customers of its own (an id
 * or a number the source holds otherwise) is refused, never overwritten.
 */
final class CustomerCopy
{
    public function __construct(private readonly CustomerMirror $customers, private readonly TermsMirror $terms) {}

    /** @return array{masters: int, customers: int} */
    public function into(Company $target, Company $from): array
    {
        if ($target->schema === $from->schema) {
            return ['masters' => 0, 'customers' => 0];
        }
        $this->refuseOwnCustomers($target, $from);

        return DB::transaction(function () use ($target, $from): array {
            $masters = $this->terms->copyInto($target, $from->schema);
            $visited = [];
            $count = 0;
            foreach (DB::table("{$from->schema}.customers")->orderBy('id')->pluck('id') as $id) {
                $this->customers->pushTo((int) $id, $from->schema, $target, $visited);
                $count++;
            }

            return ['masters' => $masters, 'customers' => $count];
        });
    }

    private function refuseOwnCustomers(Company $target, Company $from): void
    {
        $own = DB::table("{$target->schema}.customers as t")
            ->leftJoin("{$from->schema}.customers as f", 'f.id', '=', 't.id')
            ->where(fn ($q) => $q->whereNull('f.id')->orWhereColumn('f.number', '!=', 't.number'))
            ->count();
        if ($own > 0) {
            throw new RuntimeException(__(':company keeps :count customer(s) of its own that :from does not hold under the same id and number. Nothing was copied.', ['company' => $target->name, 'count' => $own, 'from' => $from->name]));
        }
    }
}
