<?php

namespace Tests\Feature\Client\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Builds the workbooks the price list tests feed the parsers: one or more named sheets of rows, in a scratch file. */
trait Workbooks
{
    /** @var list<string> */
    private array $scratchFiles = [];

    /**
     * @param  array<string, list<list<mixed>>>  $sheets  sheet name → rows
     */
    protected function workbook(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pl').'.xlsx';
        $this->scratchFiles[] = $path;
        $writer = new Writer;
        $writer->openToFile($path);
        $first = true;
        foreach ($sheets as $name => $rows) {
            $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName((string) $name);
            $first = false;
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
            }
        }
        $writer->close();

        return $path;
    }

    /** The supplier's layout: MOBIL, PART NUMBER, DESCRIPTION, QTY/CTN, KODE, HARGA, MERK. */
    protected function supplierHeader(): array
    {
        return ['MOBIL', 'PART NUMBER', 'DESCRIPTION', 'QTY/CTN', 'KODE', 'HARGA', 'MERK'];
    }

    protected function supplierRow(string $kode, int|string|null $harga = 100_000, ?string $merk = 'YUHOLI', int|string|null $qty = 12, string $description = 'Widget', string $mobil = 'AVANZA', string $partNumber = 'PN-1'): array
    {
        return [$mobil, $partNumber, $description, $qty, $kode, $harga, $merk];
    }

    /** A supplier workbook with a banner, a category title and the rows given. */
    protected function supplierWorkbook(array $rows, string $category = 'HYDRAULIC PART', string $sheet = 'YUHOLI'): string
    {
        return $this->workbook([$sheet => [['PRICE LIST 2026'], [$category], $this->supplierHeader(), ...$rows]]);
    }

    protected function canonicalWorkbook(array $rows): string
    {
        return $this->workbook(['Sheet1' => [['KODE', 'MERK', 'KATEGORI', 'TIPE_PRODUK', 'MOBIL', 'PART_NUMBER', 'DESCRIPTION', 'QTY_PER_CTN', 'SATUAN_DASAR', 'HARGA', 'AKTIF', 'CATATAN'], ...$rows]]);
    }

    protected function canonicalRow(string $kode, int|string|null $harga = 100_000, string $aktif = 'Y', string $merk = 'YUHOLI', string $kategori = 'HYDRAULIC PART', int|string|null $qty = 12, string $satuan = 'PCS', string $description = 'Widget'): array
    {
        return [$kode, $merk, $kategori, 'FRONT WHEEL', 'AVANZA', 'PN-1', $description, $qty, $satuan, $harga, $aktif, ''];
    }

    /**
     * The stock report per warehouse as the previous system prints it: four banner rows, the heading
     * row with a name per warehouse over two columns, the row under it saying which is the quantity
     * and which the selling price (one warehouse's price a column further right, as in the report),
     * and Kategori Barang only on the first row of each group.
     *
     * @param  list<array{0: ?string, 1: string, 2: string, 3: list<int|float|null>}>  $rows  group, code, name, a price per warehouse
     */
    protected function stockReport(array $rows): string
    {
        $header = ['Kategori Barang', 'Kode Barang', 'Nama Barang', null, null, 'GUDANG UTARA', null, 'GUDANG SELATAN', null, 'GUDANG TIMUR', null, null, 'GUDANG BARAT', null];
        $sub = [null, null, null, null, null, 'Kuantitas', 'Def. Hrg. Jual Sa', 'Kuantitas', 'Def. Hrg. Jual Sa', 'Kuantitas', null, 'Def. Hrg. Jual Sa', 'Kuantitas', 'Def. Hrg. Jual Sa'];
        $lines = [[null, null, null, null, 'CV. CONTOH'], [null, null, null, null, 'Kuantitas Barang per Gudang'], [null, null, null, null, 'Per Tgl. 21 Des 2026'], [null, null, null, null, 'Cabang : Pusat, Gudang : GUDANG UTARA, ...'], $header, $sub];
        foreach ($rows as [$group, $code, $name, $prices]) {
            [$north, $south, $east, $west] = $prices + [null, null, null, null];
            $lines[] = [$group, $code, $name, null, null, 5, $north ?? 0, 0, $south ?? 0, 2, null, $east ?? 0, 0, $west ?? 0];
        }

        return $this->workbook(['Kuantitas Barang per Gudang' => $lines]);
    }

    protected function tearDownWorkbooks(): void
    {
        foreach ($this->scratchFiles as $file) {
            @unlink($file);
        }
    }
}
