<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Models\CustomerPointEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * The only writer of the customer points ledger, which every company shares.
 * A row is never changed: one that turns out wrong is reversed by a row that
 * names it, and neither counts any more. Every write holds the customer's
 * lock, the same one in every company, so two documents of one customer
 * never work from the same balance.
 */
final class PointLedger
{
    public const EARNED = 'earned';

    public const TAKEN_BACK = 'taken_back';

    public const USED = 'used';

    public const GIVEN_BACK = 'given_back';

    public const CORRECTED = 'corrected';

    /** The kinds an invoice and its returns give: worked out again whenever a document changes. */
    public const FROM_DOCUMENTS = [self::EARNED, self::TAKEN_BACK];

    /** Holds the customer's points, in every company, until the transaction ends. */
    public function lock(int $customerId): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('The points of a customer are locked inside a transaction.');
        }
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["customer-points:{$customerId}"]);
    }

    /** @return Builder<CustomerPointEntry> the rows that count: neither reversed nor reversing */
    public function live(): Builder
    {
        $query = CustomerPointEntry::query();

        return $query->whereNull($query->qualifyColumn('reverses_id'))->whereNotExists(fn ($reversal) => $reversal
            ->selectRaw('1')->from($query->getModel()->getTable().' as reversal')->whereColumn('reversal.reverses_id', $query->qualifyColumn('id')));
    }

    public function write(PointRow $row, ?User $by = null): CustomerPointEntry
    {
        if ($row->points > 0 && $row->expiresOn === null) {
            throw new InvalidArgumentException('Points that are given have a day they expire.');
        }

        return DB::transaction(function () use ($row, $by): CustomerPointEntry {
            $this->lock($row->customerId);

            return CustomerPointEntry::query()->create($row->columns() + ['created_by' => $by?->getKey() ?? auth('web')->id()]);
        });
    }

    public function reverse(CustomerPointEntry $entry): void
    {
        DB::transaction(function () use ($entry): void {
            $this->lock($entry->customer_id);
            CustomerPointEntry::query()->create(['points' => -$entry->points, 'reverses_id' => $entry->id, 'created_by' => auth('web')->id()] + PointRow::of($entry)->columns());
        });
    }

    /**
     * Makes the documents' rows of a lot what they should be: a row that stands as wanted stays, any other is
     * reversed, and what is missing is written. Points used from the lot, given back or corrected are left alone.
     *
     * @param  list<PointRow>  $wanted
     */
    public function replace(string $lot, array $wanted): void
    {
        DB::transaction(function () use ($lot, $wanted): void {
            $standing = fn (): Builder => $this->live()->where('lot', $lot)->whereIn('kind', self::FROM_DOCUMENTS);
            // An invoice given to another customer moves its points: both are held, in one order everywhere.
            $customers = array_unique([...$standing()->pluck('customer_id')->all(), ...array_map(fn (PointRow $row): int => $row->customerId, $wanted)]);
            sort($customers);
            array_map($this->lock(...), $customers);

            $rows = $standing()->orderBy('id')->get();
            $missing = [];
            foreach ($wanted as $row) {
                $same = $rows->search(fn (CustomerPointEntry $entry): bool => PointRow::of($entry)->columns() === $row->columns());
                if ($same === false) {
                    $missing[] = $row;
                } else {
                    $rows->forget($same);
                }
            }
            foreach ($rows as $entry) {
                $this->reverse($entry);
            }
            foreach ($missing as $row) {
                $this->write($row);
            }
        });
    }
}
