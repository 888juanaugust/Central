<?php

declare(strict_types=1);

namespace App\Domain\Imports;

use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Audit\Auditor;
use App\Domain\Imports\Contracts\ImportLayout;
use App\Domain\Imports\Contracts\RowImport;
use App\Domain\Numbering\NumberGenerator;
use App\Domain\Numbering\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\Shared\PlainError;
use App\Models\Company\Branch;
use App\Models\Company\PaymentTerm;
use App\Models\Inventory\Item;
use App\Models\Inventory\ItemBrand;
use App\Models\Inventory\ItemCategory;
use App\Models\Inventory\Unit;
use App\Models\Purchasing\Vendor;
use App\Models\Sales\Customer;
use App\Models\Sales\PriceCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

/**
 * Loads customers, vendors and items from a spreadsheet or CSV whose first
 * row names the columns (the template this class also writes). An import
 * only adds: a row whose number is already on file (or, without a number,
 * whose name is), or whose number an earlier row of the file named, is left
 * out and listed as a duplicate, the record on file as it was. A new number
 * is kept; a row without one is numbered from the series. Rows that fail are
 * reported, the rest are imported. A kind the company binds as
 * "imports.<kind>" (a RowImport) is read its own way: its columns, its
 * headings, its rows; a company may bind a kind the base does not hold.
 * A layout tagged "imports.layouts.<kind>" (an ImportLayout) that recognises
 * the file reads it instead of the template's header: a report another
 * system prints imports as it stands.
 */
final class MasterImporter
{
    public const KINDS = ['customers' => 'Customers', 'vendors' => 'Vendors', 'items' => 'Items'];

    public function __construct(private readonly NumberGenerator $numbers) {}

    /** @return list<string> the template's column names */
    public static function columns(string $kind): array
    {
        if (($custom = self::custom($kind)) !== null) {
            return $custom->columns();
        }

        return match ($kind) {
            'customers' => ['number', 'name', 'phone', 'email', 'bill_street', 'bill_city', 'bill_province', 'bill_zip_code', 'wp_number', 'wp_name', 'price_category', 'payment_term', 'credit_limit', 'notes'],
            'vendors' => ['number', 'name', 'phone', 'email', 'bill_street', 'bill_city', 'bill_province', 'bill_zip_code', 'wp_number', 'wp_name', 'payment_term', 'notes'],
            'items' => ['number', 'name', 'item_type', 'category', 'brand', 'unit', 'sell_price', 'purchase_price', 'min_stock', 'upc_no', 'item_tax_code', 'notes', 'aliases'],
            default => throw new RuntimeException(__('Nothing called :kind imports.', ['kind' => $kind])),
        };
    }

    /** The template as CSV text: the header row and one example. */
    public static function template(string $kind): string
    {
        $out = fopen('php://memory', 'r+');
        foreach (self::templateRows($kind) as $row) {
            fputcsv($out, $row, ',', '"', '\\');
        }
        rewind($out);
        $csv = stream_get_contents($out) ?: '';
        fclose($out);

        return $csv;
    }

    /** The template as an Excel workbook (.xlsx) at a temporary path, every cell as text: the header row in bold and one example. */
    public static function workbook(string $kind): string
    {
        $path = (tempnam(sys_get_temp_dir(), 'tpl') ?: sys_get_temp_dir().'/tpl'.uniqid()).'.xlsx';
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        [$header, $example] = self::templateRows($kind);
        $writer->addRow(Row::fromValues($header, (new Style)->setFontBold()));
        $writer->addRow(Row::fromValues($example));
        $writer->close();

        return $path;
    }

    /** @return array{0: list<string>, 1: list<string>} the header row (a company's own headings when it binds the kind) and one example */
    private static function templateRows(string $kind): array
    {
        $custom = self::custom($kind);
        if ($custom !== null) {
            return [$custom->header(), $custom->example()];
        }

        $example = match ($kind) {
            'customers' => ['', 'Acme Trading', '021-555123', 'acme@example.test', 'Jl. Raya 1', 'Jakarta', 'DKI Jakarta', '12345', '01.234.567.8-901.000', 'Acme Trading Ltd', 'Default', 'Net 30', '25000000', ''],
            'vendors' => ['', 'Contoso Supplies', '021-555999', 'sales@contoso.test', 'Jl. Industri 9', 'Bekasi', 'Jawa Barat', '17510', '02.345.678.9-012.000', 'Contoso Supplies', 'Net 30', ''],
            'items' => ['', 'Widget Alpha 1234', 'inventory', 'Spare Parts', 'Alpha', 'PCS', '150000', '100000', '10', '', '', '', 'alpha widget, widget 1234'],
            default => [],
        };

        return [self::columns($kind), $example];
    }

    /** What the import screen says about the file, then about each other layout the kind reads. */
    public static function hint(string $kind): string
    {
        $hint = self::custom($kind)?->hint()
            ?? __('The first row names the columns, as in the template. An import only adds: a row whose number is already on file (or, without a number, whose name is) is left out and listed, the record as it was. A new number is kept; a row without one is numbered from the series.');

        return implode(' ', [$hint, ...array_map(fn (ImportLayout $layout) => $layout->hint(), self::layouts($kind))]);
    }

    /** @return array{created: int, duplicates: list<string>, errors: list<string>} */
    public function import(string $kind, string $path, ?int $userId = null): array
    {
        $columns = self::columns($kind);
        $custom = self::custom($kind);
        $rows = $this->rows($path);
        if ($rows === []) {
            throw new RuntimeException(__('The file holds no rows under a header.'));
        }
        // Another layout the kind reads (a report another system prints), else the template's.
        $layout = null;
        foreach (self::layouts($kind) as $candidate) {
            if ($candidate->recognises($rows)) {
                $layout = $candidate;
                break;
            }
        }
        $records = $layout !== null ? $layout->read($path, $userId) : $this->records($rows, $columns, $custom);

        $result = ['created' => 0, 'duplicates' => [], 'errors' => []];
        $seen = []; // the numbers this file has added, by the row that added them
        foreach ($records as $record) {
            // A company's own import sees only the columns the file has.
            $row = $custom !== null ? $record['values'] : array_merge(array_fill_keys($columns, ''), array_intersect_key($record['values'], array_flip($columns)));
            $label = __('Row :row (:name)', ['row' => $record['row'], 'name' => ($row['name'] ?? '') ?: '?']);
            $number = mb_strtolower(trim((string) ($row['number'] ?? '')));
            try {
                if ($record['refused'] !== null) {
                    throw new RuntimeException($record['refused']);
                }
                if ($number !== '' && isset($seen[$number])) {
                    throw new DuplicateRow(__(':number appears earlier in this file, at row :row; not imported.', ['number' => $row['number'], 'row' => $seen[$number]]));
                }
                DB::transaction(function () use ($kind, $custom, $row, $userId): void {
                    $custom !== null ? $custom->save($row, $userId) : match ($kind) {
                        'customers' => $this->customer($row, $userId),
                        'vendors' => $this->vendor($row, $userId),
                        'items' => $this->item($row, $userId),
                    };
                });
                $result['created']++;
                if ($number !== '') {
                    $seen[$number] = $record['row'];
                }
            } catch (DuplicateRow $e) {
                $result['duplicates'][] = $label.': '.$e->getMessage();
            } catch (\Throwable $e) {
                $result['errors'][] = $label.': '.PlainError::text($e);
            }
        }
        Auditor::log('imported', null, $kind, ['created' => $result['created'], 'duplicates' => count($result['duplicates']), 'errors' => count($result['errors'])]
            + ($layout !== null ? ['layout' => class_basename($layout)] : []));

        return $result;
    }

    /**
     * The template's records: the first row names the columns, each later row not blank is one.
     *
     * @param  list<array<int, mixed>>  $rows
     * @param  list<string>  $columns
     * @return list<array{row: int, values: array<string, string>, refused: null}>
     */
    private function records(array $rows, array $columns, ?RowImport $custom): array
    {
        $headings = array_shift($rows);
        $header = $custom !== null
            ? array_map(fn ($c) => $custom->column((string) $c) ?? '', $headings)
            : array_map(fn ($c) => strtolower(trim((string) $c)), $headings);
        if (! in_array('name', $header, true)) {
            throw new RuntimeException(__('The header needs a "name" column; see the template.'));
        }

        $records = [];
        foreach ($rows as $i => $cells) {
            // Two headings for one column keep the one filled.
            $values = [];
            foreach ($header as $k => $name) {
                if (in_array($name, $columns, true) && ($values[$name] ?? '') === '') {
                    $values[$name] = isset($cells[$k]) ? trim((string) $cells[$k]) : '';
                }
            }
            if (implode('', $values) !== '') {
                $records[] = ['row' => $i + 2, 'values' => $values, 'refused' => null];
            }
        }

        return $records;
    }

    /** @return list<ImportLayout> the other layouts a kind reads, as the company tags them */
    private static function layouts(string $kind): array
    {
        return array_values(iterator_to_array(app()->tagged('imports.layouts.'.$kind), false));
    }

    private function customer(array $row, ?int $userId): void
    {
        $this->require($row, ['name']);
        DuplicateRow::check(Customer::query(), $row['number'], $row['name']);
        $data = [
            'name' => $row['name'], 'work_phone' => $row['phone'] ?: null, 'email' => $row['email'] ?: null,
            'bill_street' => $row['bill_street'] ?: null, 'bill_city' => $row['bill_city'] ?: null, 'bill_province' => $row['bill_province'] ?: null, 'bill_zip_code' => $row['bill_zip_code'] ?: null,
            'wp_number' => $row['wp_number'] ?: null, 'wp_name' => $row['wp_name'] ?: null, 'wp_type' => $row['wp_number'] ? 'npwp' : null, 'notes' => $row['notes'] ?: null,
            'price_category_id' => $this->lookup(PriceCategory::class, $row['price_category'] ?? '', 'price category') ?? PriceCategory::query()->where('is_default', true)->value('id'),
            'payment_term_id' => $this->lookup(PaymentTerm::class, $row['payment_term'] ?? '', 'payment term') ?? PaymentTerm::default()?->id,
        ];
        if (($row['credit_limit'] ?? '') !== '') {
            $this->assertSpecial(HakKhusus::SeeCreditData, __('A credit limit takes the "see credit data" right.'));
            $data['credit_limit_amount_enabled'] = true;
            $data['credit_limit_amount'] = $this->money($row['credit_limit']);
        }
        Customer::query()->create($data + ['number' => $this->number(TransactionType::Customer, $row, $userId), 'branch_id' => $this->branch(), 'is_active' => true]);
    }

    private function vendor(array $row, ?int $userId): void
    {
        $this->require($row, ['name']);
        DuplicateRow::check(Vendor::query(), $row['number'], $row['name']);
        $data = [
            'name' => $row['name'], 'work_phone' => $row['phone'] ?: null, 'email' => $row['email'] ?: null,
            'bill_street' => $row['bill_street'] ?: null, 'bill_city' => $row['bill_city'] ?: null, 'bill_province' => $row['bill_province'] ?: null, 'bill_zip_code' => $row['bill_zip_code'] ?: null,
            'wp_number' => $row['wp_number'] ?: null, 'wp_name' => $row['wp_name'] ?: null, 'wp_type' => $row['wp_number'] ? 'npwp' : null, 'notes' => $row['notes'] ?: null,
            'payment_term_id' => $this->lookup(PaymentTerm::class, $row['payment_term'] ?? '', 'payment term') ?? PaymentTerm::default()?->id,
        ];
        Vendor::query()->create($data + ['number' => $this->number(TransactionType::Vendor, $row, $userId), 'branch_id' => $this->branch(), 'is_active' => true]);
    }

    private function item(array $row, ?int $userId): void
    {
        $this->require($row, ['name']);
        DuplicateRow::check(Item::query(), $row['number'], $row['name']);
        $unit = $row['unit'] !== '' ? Unit::query()->where('name', $row['unit'])->first() : Unit::query()->orderBy('id')->first();
        if ($unit === null) {
            throw new RuntimeException(__('Unit ":unit" is not on the Units screen.', ['unit' => $row['unit']]));
        }
        $data = [
            'name' => $row['name'], 'item_type' => in_array($row['item_type'], ['inventory', 'service', 'non_inventory'], true) ? $row['item_type'] : 'inventory',
            'category_id' => $this->lookup(ItemCategory::class, $row['category'] ?? '', 'item category'),
            'brand_id' => $this->lookup(ItemBrand::class, $row['brand'] ?? '', 'brand'),
            'unit1_id' => $unit->id,

            'min_stock' => $row['min_stock'] !== '' ? (float) str_replace(',', '.', $row['min_stock']) : 0,
            'upc_no' => $row['upc_no'] ?: null, 'item_tax_code' => $row['item_tax_code'] ?: null, 'notes' => $row['notes'] ?: null,
            'aliases' => trim((string) ($row['aliases'] ?? '')) ?: null,
        ];
        // A price column left empty keeps the price there is; a purchase price is a cost.
        if (($row['sell_price'] ?? '') !== '') {
            $data['sell_price'] = $this->money($row['sell_price']);
        }
        if (($row['purchase_price'] ?? '') !== '') {
            $this->assertSpecial(HakKhusus::SeeCost, __('A purchase price takes the "see cost" right.'));
            $data['purchase_price'] = $this->money($row['purchase_price']);
        }
        Item::query()->create($data + ['number' => $this->number(TransactionType::Item, $row, $userId), 'is_active' => true]);
    }

    private function assertSpecial(HakKhusus $right, string $message): void
    {
        if (auth()->user() !== null && ! app(HakAkses::class)->allowsSpecial(auth()->user(), $right)) {
            throw new RuntimeException($message);
        }
    }

    /** A new record goes in the user's default branch (the company's default from the console). */
    private function branch(): ?int
    {
        return (auth()->user() !== null ? Branch::defaultFor(auth()->user()) : Branch::default())?->id;
    }

    /** The company's own reading of a kind, when it binds one. */
    private static function custom(string $kind): ?RowImport
    {
        return app()->bound('imports.'.$kind) ? app('imports.'.$kind) : null;
    }

    /** @return list<array<int, mixed>> */
    private function rows(string $path): array
    {
        return SpreadsheetReader::rows($path);
    }

    private function lookup(string $model, string $name, string $what): ?int
    {
        if ($name === '') {
            return null;
        }
        $id = $model::query()->where('name', $name)->value('id');
        if ($id === null) {
            throw new RuntimeException(__('The :what ":name" does not exist; add it first or leave the column blank.', ['what' => $what, 'name' => $name]));
        }

        return (int) $id;
    }

    private function money(string $text): int
    {
        return Money::parse($text === '' ? 0 : $text);
    }

    private function require(array $row, array $fields): void
    {
        foreach ($fields as $field) {
            if (($row[$field] ?? '') === '') {
                throw new RuntimeException(__('":field" is required.', ['field' => $field]));
            }
        }
    }

    /** The row's own number, kept as the form's "enter the number by hand" keeps it; else the series' next. */
    private function number(TransactionType $type, array $row, ?int $userId): string
    {
        if ($row['number'] !== '') {
            return $row['number'];
        }
        $user = $userId ? User::query()->find($userId) : auth()->user();
        $series = $this->numbers->defaultSeries($type, $user) ?? throw new RuntimeException(__('No number series for :type.', ['type' => $type->getLabel()]));

        return $this->numbers->next($series, CarbonImmutable::today());
    }
}
