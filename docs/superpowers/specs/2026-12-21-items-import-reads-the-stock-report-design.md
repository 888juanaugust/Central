# The items import reads the stock report per warehouse

## Context
The owner uploaded the previous system's stock report per warehouse (Kuantitas Barang per Gudang)
on Items → Import and was refused: "The header needs a "name" column; see the template." The
report is already a Price List format (`2026-12-21-previous-system-exports-as-templates-design.md`),
but the owner asked for the items import to read the same file, so new items can be loaded from
Barang & Jasa directly.

## Decisions
- **The items import recognises the report by itself.** No format choice on the import modal:
  a first sheet with a row holding Kode Barang and Nama Barang (within its first twenty rows) is
  read as the stock report; anything else is read as the template, as before.
- **The report reads as the price list reads it**, through the same `StockReportParser`: the code
  whole, the name, Kategori Barang as the brand carried down its group, the one non-zero
  Def. Hrg. Jual of the warehouses, rounded to rupiah. PCS is the unit; no category, part number or
  carton (the report has none). Quantities are never read.
- **The price is the item's own selling price.** No price list version, so no diff, safety brake or
  history; where a list version names the item later, its price comes first (`CentralPrices`). The
  guide points to Daftar Harga when the catalogue should become the list in force.
- **Add-only, as every master import.** A code on file, or repeated in the file, is a duplicate
  and changes nothing.
- **Refusals.** A row without a code or a name, or with different prices in two warehouses, is
  refused with its row number. A row whose every price is zero is imported without a price (the
  price list blocks it; here an item without a price is still an item). A row without a brand is
  imported without one.
- **Brands.** Matched by name without regard to case; a new one is added when the user may create
  on the Item Brands screen. Without that right the base lookup refuses the row
  ("The brand … does not exist").

## Changes
- **Base edit, named here:** `App\Domain\Imports\Contracts\ImportLayout` (new). Another layout a
  kind's import reads: `recognises($rows)` on the first sheet's rows, `read($path, $userId)` yields
  `row`, `values` (the template's columns) and `refused`, and `hint()` for the import screen.
  Layouts are tagged in the container as `imports.layouts.<kind>`.
- **Base edit, named here:** `MasterImporter`:
  - `import()` asks the kind's tagged layouts first and reads the template's records otherwise
    (`records()`, the former header logic, unchanged).
  - A layout's `refused` is an error of that row; its values pass through the same save and the
    same duplicate checks as a template row.
  - The audit entry names the layout used; `hint()` appends each layout's hint.
- **Base edit, named here:** `MasterImportActions`: the import raises the PHP time limit to
  fifteen minutes and the memory limit to 512 MB for the request (a limit already higher, or none,
  stays), since ten thousand rows take more than the defaults: about 80 seconds and a peak near
  100 MB, the sheet being read once to recognise its layout and once to import it.
- `App\Client\Domain\Imports\StockReportItems` (Central's): the layout, tagged
  `imports.layouts.items` in `ClientServiceProvider`.
- Migration `2026_12_21_000100_add_lower_case_lookup_indexes_to_masters` (Central's): indexes on
  `lower(number)` and `lower(name)` of items, customers, vendors and employees. `DuplicateRow`
  compares without regard to case; without them each row scanned the whole table, and a
  ten-thousand-row report had not finished after four minutes. With them: 9,808 items in about 76
  seconds.

## Tests
- `StockReportItemImportTest`: the report is recognised; new items are created with code, name,
  brand and rounded price; a brand on file matched without regard to case, a new one added; an item
  without a price; refused rows (two prices, no code) and a repeat in the file listed with their
  rows; no stock movement and no price list version; the audit names the layout; a second run lists
  every row as a duplicate. A user without the right to create brands has the row refused and no
  brand made. The Items screen's Import takes the report as it is, raises the memory limit and keeps
  no file.
- The template path stays covered by `PrintingAndImportTest`, `AccessControlTest` and
  `CustomerImportTest`.

## Docs
- Guide: UC 11.8 (importing items, the stock report, items import or Daftar Harga); UC 11.4's
  opening and carton rule brought in line with the add-only price list; 12 points to UC 11.8.
- Standard note: inventory. CLAUDE.md: the price list paragraph.
