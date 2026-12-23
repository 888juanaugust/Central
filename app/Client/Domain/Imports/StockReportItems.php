<?php

declare(strict_types=1);

namespace App\Client\Domain\Imports;

use App\Client\Domain\PriceList\StockReportParser;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Domain\Imports\Contracts\ImportLayout;
use App\Models\Inventory\ItemBrand;
use App\Models\User;

/**
 * The items import reads the stock report the previous system prints per
 * warehouse (Kuantitas Barang per Gudang) as it stands, read as the price
 * list reads it (StockReportParser): Kode Barang is the item's code, Nama
 * Barang its name, Kategori Barang its brand, the one non-zero "Def. Hrg.
 * Jual" of the warehouses its own selling price, PCS its unit. The quantities
 * are not read: stock comes in with its cost through an adjustment. A brand
 * not yet on file is added for a user who may add one; an item no warehouse
 * prices comes in without a price; a row without a code or a name, or whose
 * warehouses price it differently, is refused. No price list version is
 * written: that is the Price List's upload of the same file.
 */
final class StockReportItems implements ImportLayout
{
    /** How far down the heading row may stand under the report's banner. */
    private const BANNER_ROWS = 20;

    public function __construct(private readonly StockReportParser $parser) {}

    public function recognises(array $rows): bool
    {
        foreach (array_slice($rows, 0, self::BANNER_ROWS) as $cells) {
            $normal = array_map(fn ($cell) => trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) ($cell ?? '')))), array_values($cells));
            if (in_array('kode barang', $normal, true) && in_array('nama barang', $normal, true)) {
                return true;
            }
        }

        return false;
    }

    public function read(string $path, ?int $userId): iterable
    {
        $user = $userId !== null ? User::query()->find($userId) : auth()->user();
        $brands = []; // the report's brand → the name on file ('' when it may not be added)
        foreach ($this->parser->parse($path) as $row) {
            $refused = collect($row->issues)->whereIn('code', ['kode_kosong', 'nama_kosong', 'harga_ganda'])->pluck('message')->implode(' ');
            $brand = $row->merk === null ? '' : ($brands[mb_strtolower($row->merk)] ??= $this->brand($row->merk, $user));

            yield [
                'row' => $row->rowNumber,
                'values' => [
                    'number' => (string) $row->kode,
                    'name' => (string) $row->description,
                    'brand' => $brand,
                    'unit' => 'PCS',
                    'sell_price' => ($row->harga ?? 0) > 0 ? (string) $row->harga : '',
                ],
                'refused' => $refused !== '' ? $refused : null,
            ];
        }
    }

    public function hint(): string
    {
        return __('The stock report per warehouse (Kuantitas Barang per Gudang) reads as it is: Kode Barang is the code, Nama Barang the name, Kategori Barang the brand (added when new), the one non-zero Def. Hrg. Jual the selling price and PCS the unit. Its quantities are not read, and no price list version is written.');
    }

    /** The brand as it is on file, whatever its case; a new one is added for a user who may add one, else left for the row to refuse. */
    private function brand(string $name, ?User $user): string
    {
        $found = ItemBrand::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->value('name');
        if ($found !== null) {
            return (string) $found;
        }
        if ($user !== null && ! app(HakAkses::class)->allows($user, MenuKey::ItemBrands, Hak::Create)) {
            return $name; // the import refuses the row: the brand does not exist
        }

        return (string) ItemBrand::query()->create(['name' => mb_substr($name, 0, 100)])->name;
    }
}
