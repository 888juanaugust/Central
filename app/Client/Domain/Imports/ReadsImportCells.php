<?php

declare(strict_types=1);

namespace App\Client\Domain\Imports;

use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Domain\Numbering\NumberGenerator;
use App\Domain\Numbering\TransactionType;
use App\Domain\Shared\Locales;
use App\Models\Company\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * How Central's imports read a cell: a record by its code or name, a branch
 * in the words of the previous system's exports, yes or no, a label in
 * either language, a date as people write it, a length the column holds,
 * and the series' next free number. The class holds a NumberGenerator as
 * $numbers.
 *
 * @property-read NumberGenerator $numbers
 */
trait ReadsImportCells
{
    /** @var array<string, array<string, ?int>> each table's text columns and their length */
    private array $lengths = [];

    /**
     * The one record whose column reads as the cell, case aside; the columns are tried in turn (a code before a name).
     *
     * @param  list<string>  $columns
     */
    private function find(Builder $query, string $value, string $what, array $columns = ['name']): int
    {
        return $this->lookup($query, $value, $what, $columns) ?? throw $this->missing($what, $value);
    }

    /**
     * Like find, but null when nothing reads as the cell.
     *
     * @param  list<string>  $columns
     */
    private function lookup(Builder $query, string $value, string $what, array $columns = ['name']): ?int
    {
        foreach ($columns as $column) {
            $ids = (clone $query)->whereRaw('lower('.$column.') = ?', [mb_strtolower($value)])->limit(2)->pluck($query->getModel()->getQualifiedKeyName());
            if ($ids->count() > 1) {
                throw new RuntimeException(__('More than one :what reads ":name"; use its code or number.', ['what' => $what, 'name' => $value]));
            }
            if ($ids->count() === 1) {
                return (int) $ids->first();
            }
        }

        return null;
    }

    private function missing(string $what, string $value): RuntimeException
    {
        return new RuntimeException(__('The :what ":name" does not exist; add it first or leave the column blank.', ['what' => $what, 'name' => $value]));
    }

    /**
     * A category found by name, or added when the user may add one on its screen: the export's
     * categories (regions, price levels) come in with the customers that name them. Audited as
     * a record of its own.
     *
     * @param  class-string<Model>  $model
     */
    private function findOrAdd(string $model, string $value, string $what, MenuKey $screen, ?User $user): int
    {
        $id = $this->lookup($model::query(), $value, $what);
        if ($id !== null) {
            return $id;
        }
        if ($user !== null && ! app(HakAkses::class)->allows($user, $screen, Hak::Create)) {
            throw $this->missing($what, $value);
        }

        return (int) $model::query()->create(['name' => $this->fit((new $model)->getTable(), 'name', $value, $what)])->getKey();
    }

    /** A branch by code or name; "[Semua Cabang]" is every branch (none), and "Kantor Pusat" the default branch unless one is called so. */
    private function branch(string $value): ?int
    {
        $read = self::normal($value);
        if (in_array($read, ['semua cabang', 'all branches'], true)) {
            return null;
        }
        $id = $this->lookup(Branch::query(), $value, __('branch'), ['code', 'name']);
        if ($id === null && in_array($read, ['kantor pusat', 'pusat', 'head office'], true)) {
            $id = Branch::query()->where('is_default', true)->value('id');
        }

        return $id ?? throw $this->missing(__('branch'), $value);
    }

    private function yes(string $value, string $column): bool
    {
        return match (self::normal($value)) {
            'y', 'ya', 'yes', '1', 'true', 'aktif', 'active', 'benar' => true,
            'n', 'tidak', 'no', '0', 'false', 'non aktif', 'nonaktif', 'tidak aktif', 'inactive', 'salah' => false,
            default => throw new RuntimeException(__('":value" in :column is not yes or no.', ['value' => $value, 'column' => $column])),
        };
    }

    /**
     * The case whose label, in English or Indonesian, reads as the cell.
     *
     * @template T of \BackedEnum
     *
     * @param  list<T>  $cases
     * @return T|null
     */
    private function byLabel(array $cases, string $read): ?\BackedEnum
    {
        foreach ($cases as $case) {
            foreach (['en', 'id'] as $locale) {
                if (self::normal(Locales::using($locale, fn () => $case->getLabel())) === $read) {
                    return $case;
                }
            }
        }

        return null;
    }

    /** A date as a workbook gives it (Y-m-d) or as people write it (17/04/2020, 17-04-2020, 17.04.2020); null when it reads as none, or lies ahead and may not. */
    private function date(string $value, bool $future = false): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return ! $future && CarbonImmutable::instance($date)->isAfter(CarbonImmutable::today()) ? null : $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** The cell, refused when longer than the column holds. */
    private function fit(string $table, string $attribute, string $value, string $column): string
    {
        $this->lengths[$table] ??= collect(Schema::getColumns($table))
            ->mapWithKeys(fn (array $c) => [$c['name'] => preg_match('/\((\d+)\)/', (string) $c['type'], $m) === 1 ? (int) $m[1] : null])
            ->all();
        $limit = $this->lengths[$table][$attribute] ?? null;
        if ($limit !== null && mb_strlen($value) > $limit) {
            throw new RuntimeException(__(':column holds at most :max characters.', ['column' => $column, 'max' => $limit]));
        }

        return $value;
    }

    /**
     * The series' next number that no record holds.
     *
     * @param  class-string<Model>  $model
     */
    private function nextNumber(TransactionType $type, string $model, ?int $userId): string
    {
        $user = $userId ? User::query()->find($userId) : auth()->user();
        $series = $this->numbers->defaultSeries($type, $user)
            ?? throw new RuntimeException(__('No number series for :type.', ['type' => $type->getLabel()]));

        // A number typed by hand (an old system's, kept) may sit where the series runs: it is passed over.
        for ($try = 0; $try < 1000; $try++) {
            $number = $this->numbers->next($series, CarbonImmutable::today());
            if (! $model::query()->where('number', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException(__('The :type number series has no free number near its counter; move the counter on the numbering screen.', ['type' => $type->getLabel()]));
    }

    /** A heading or a word as it is compared: lower case, letters and digits, single spaces. */
    private static function normal(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
    }
}
