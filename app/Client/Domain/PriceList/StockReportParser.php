<?php

declare(strict_types=1);

namespace App\Client\Domain\PriceList;

use Generator;
use RuntimeException;

/**
 * Reads the stock report the previous system prints per warehouse
 * (Kuantitas Barang per Gudang) as a price list: its banner rows are passed
 * over up to the heading row that names Kode Barang and Nama Barang; Kategori
 * Barang is written on the first row of each group only and is the brand
 * (MERK) of every row under it; the selling price is the one non-zero "Def.
 * Hrg. Jual" of the warehouses. The quantities are not read: stock comes in
 * with its cost through an adjustment, never from a price list. The item's
 * category, part number and carton are not in the report, so they stay as
 * they are on an item the company has, and the code is kept whole (an
 * asterisk, a space or a slash is part of it). No note is written, because a
 * row's notes become its item's notes.
 */
final class StockReportParser
{
    /** @return Generator<int, ParsedRow> */
    public function parse(string $path): Generator
    {
        $columns = null;
        $prices = [];
        $brand = null;
        $currentSheet = null;
        foreach (WorkbookRows::read($path) as [$sheet, $rowNumber, $cells]) {
            if ($sheet !== $currentSheet) {
                $currentSheet = $sheet;
                $brand = null;
            }
            $cells = array_values($cells);
            $normal = array_map(fn ($cell) => self::normal($cell), $cells);
            if (in_array('kode barang', $normal, true) && in_array('nama barang', $normal, true)) {
                $columns = [
                    'brand' => self::index($normal, 'kategori barang'),
                    'kode' => self::index($normal, 'kode barang'),
                    'nama' => self::index($normal, 'nama barang'),
                ];

                continue; // the heading row, or its repeat on a later page
            }
            if ($columns === null) {
                continue; // the report's banner: company, title, date, branches
            }
            $priceColumns = array_keys(array_filter($normal, fn (string $cell) => self::isPriceHeading($cell)));
            if ($priceColumns !== []) {
                $prices = $priceColumns;

                continue;
            }
            if ($prices === []) {
                throw new RuntimeException(__('No selling-price column under the heading row: the stock report needs its "Def. Hrg. Jual" columns.'));
            }

            $group = $columns['brand'] === null ? null : CellReader::upper($cells[$columns['brand']] ?? null);
            $brand = $group ?? $brand;
            $kode = CellReader::text($cells[$columns['kode']] ?? null);
            if ($kode === null && CellReader::text($cells[$columns['nama']] ?? null) === null) {
                continue; // a blank row, or a group's name alone on its row
            }

            yield $this->buildRow($sheet, $rowNumber, $cells, $columns, $prices, $brand, $kode);
        }
        if ($columns === null) {
            throw new RuntimeException(__('This is not a stock report: no row names Kode Barang and Nama Barang.'));
        }
    }

    /**
     * @param  list<mixed>  $cells
     * @param  array{brand: ?int, kode: int, nama: int}  $columns
     * @param  list<int>  $prices
     */
    private function buildRow(?string $sheet, int $rowNumber, array $cells, array $columns, array $prices, ?string $brand, ?string $kode): ParsedRow
    {
        $row = new ParsedRow(
            sheet: $sheet,
            rowNumber: $rowNumber,
            raw: array_map(fn ($c) => $c === null ? null : (string) $c, $cells),
            description: CellReader::text($cells[$columns['nama']] ?? null),
            satuanDasar: 'PCS', // only a new item takes it; the report never names a unit
        );
        if ($kode === null) {
            $row->blocker('kode_kosong', __('KODE is empty.'));
        } else {
            $row->kode = mb_strtoupper($kode);
        }
        if ($brand === null) {
            $row->blocker('merk_kosong', __('No Kategori Barang above this row to give it a brand.'));
        } else {
            $row->merk = $brand;
        }
        if ($row->description === null) {
            $row->blocker('nama_kosong', __('Nama Barang is empty.'));
        }

        $found = [];
        foreach ($prices as $column) {
            $harga = CellReader::parseHarga($cells[$column] ?? null);
            if ($harga !== null && $harga > 0) {
                $found[$harga] = true;
            }
        }
        $found = array_keys($found);
        if ($found === []) {
            $row->harga = 0;
            $row->blocker('harga_nol', __('No warehouse gives this item a selling price.'));
        } elseif (count($found) > 1) {
            sort($found);
            $row->harga = $found[0];
            $row->blocker('harga_ganda', __('The warehouses give different selling prices: :prices. Settle one.', ['prices' => implode(' / ', $found)]));
        } else {
            $row->harga = $found[0];
        }

        return $row;
    }

    private static function isPriceHeading(string $cell): bool
    {
        return (bool) preg_match('/^(def(ault)? )?(hrg|harga) jual/', $cell);
    }

    /** @param  list<string>  $normal */
    private static function index(array $normal, string $heading): ?int
    {
        $at = array_search($heading, $normal, true);

        return $at === false ? null : (int) $at;
    }

    private static function normal(mixed $cell): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(trim((string) ($cell ?? '')))));
    }
}
