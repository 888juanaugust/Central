# The previous system's exports as the import templates

## Context
After the customer import was widened (`2026-12-21-wide-customer-import-design.md`), the owner
shared two files exported from the previous system and asked that they be the templates:

- **Daftar Pelanggan**, the customer list: 79 columns, one row per customer (635 rows).
- **Kuantitas Barang per Gudang**, the stock report per warehouse: four banner rows, a heading row
  with one name per warehouse over two columns, a row under it naming the quantity and the
  selling price ("Def. Hrg. Jual Sa") of each, then one row per item (9,808 items). Kategori Barang
  stands only on the first row of each of its 46 groups, and the groups are brands.

The files hold real customers and real prices; nothing from them is copied into the repository.
The tests build made-up files in the same layouts.

## Decisions (owner, 21 Dec)
- The customer template **is** the Daftar Pelanggan layout, and that export imports as it is.
- The stock report becomes an upload format of the price list (**catalogue + prices**): the items
  and their selling price go through the usual review, diff and approval as a new version. The
  quantities are not read; stock comes in later with a cost, through a stock adjustment
  (invariant 1: postings come from documents).
- **Net 120** becomes a seeded payment term: 245 customers of the export are on "net 120". Due 120
  days after acceptance, its customers get the debt notice on the due day and are frozen 30 days
  after it (credit notice 120 / freeze 150 days, unchanged). No longer term is added.
- The canonical price list format stays the export format (CLAUDE.md, Price list).

## Changes

### Customer template
- **Base seam, named here:** `RowImport::header()` (new): the template's heading row, one heading
  per column, each read back as its column.
- **Base edit, named here:** `MasterImporter`:
  - `template()` writes the bound import's `header()` and `example()` when there is one.
  - `workbook($kind)` (new) writes the same rows as an .xlsx: a CSV with commas opens as one
    column in an Excel set to Indonesian.
- **Base edit, named here:** `ListCustomers`. **Download template** sends
  `daftar-pelanggan-template.xlsx`.
- `CustomerImport` (Central's):
  - Its columns follow the export's order: ID Pelanggan, Nama, Kategori, Kontak, No. Telp. Bisnis,
    … Gudang Default. Then come the fields only Central keeps: WhatsApp, Aktif, Jenis Pelanggan,
    the contact's details, the full shipping and tax addresses, the tax-invoice email and
    Pelanggan Induk.
  - The export's other columns are passed over: No. (it only counts the rows), Mata Uang Utama,
    Konsinyasi, the accounts, the opening balance columns, Karakter/Angka/Tanggal, Nomor VA,
    Default Penjual 2–5 and Detail Transaksi.
  - "No." is therefore no longer read as the customer number.
  - "-" is a blank cell.
  - **Branches:** "[Semua Cabang]" is every branch (none). "Kantor Pusat" (or "pusat", "head
    office") is the default branch unless a branch has that name. Any other branch is found by
    code or name, so GUDANG B and MAKASSAR must exist as branches before the import.
  - **Payment terms:** "C.O.D" is the 0-day term. "net 90" and similar read by their days, as
    before.
  - **Jenis Dokumen:** "CTAS_INVOICE" is a tax invoice and "DIGUNGGUNG" is aggregated. The
    "CTAS_" prefix is dropped first.
  - **New categories:** a customer category (Kategori: the export's regions) or a price category
    (Kategori Harga / Diskon) the list has not seen is added by name. This needs a user who holds
    Create on that screen, or the console. Otherwise the row is refused, as before.

### Stock report as a price list
- `PriceListImport::STOCK` ("stock"). The upload form offers it as a third format, and the list
  shows each import's format. The `format` column already holds 12 characters.
- `StockReportParser`:
  - It passes over the banner up to the row naming Kode Barang and Nama Barang.
  - It takes the price columns from the cells under the heading row that start with
    "Def. Hrg. Jual". One warehouse's price sits a column further right; this is read too.
  - Kategori Barang carries down its group as MERK.
  - The code is kept whole and upper-cased: an asterisk, a space or a slash is part of it. It is
    not split, unlike the supplier workbook.
  - Nama Barang is the description.
  - The price is the one non-zero selling price across the warehouses. None, or two different
    ones, blocks the row.
  - KATEGORI, PART_NUMBER and QTY_PER_CTN are left empty, so an item the company has keeps them.
  - No note is written, because a row's notes become its item's notes.
  - A file without the heading row fails with the reason.
- `PriceListPublisher`:
  - A row without a carton (only the stock report's) keeps the item's carton from the list in
    force, else 1.
  - Brand and category lookups are cached for the length of one publish.
- The publish action allows ten minutes. The full report took about 55 seconds to publish and 13
  to parse on a development machine. PHP's usual 30-second limit would cut it off. A cut-off
  rolls back the whole publish, so nothing is half-published.

### Audit log reference
- **Base edit, named here:** `Auditor::log` caps the reference at the column's 120 characters. An
  item's reference is its number and its name. Item names reach 200 characters, and the report has
  names of up to 170, so saving such an item failed with "value too long".

## Before the import on the live company
- Deploy, then seed Net 120:
  `php artisan db:seed --class="App\Client\Seeders\PaymentTermSeeder" --force`.
- Create the branches the export names (GUDANG B, MAKASSAR) under the same names.
- Two customers in the export have a fax number longer than the column's 30 characters. Those
  rows are refused with the reason; shorten the fax in the file.
- The 33 items without a selling price in any warehouse stay blocked until they get one.

## Tests
- `CustomerImportTest`:
  - The template is the export's heading row, and each heading reads back.
  - The workbook download imports as it stands.
  - A made-up file with all 79 headings of the export imports three customers. It checks "-",
    the branches, Net 120, C.O.D, the document codes, the credit limits and the new categories.
  - A user without Create cannot add a category.
- `PriceListImportTest`:
  - A made-up stock report covers: the banner, the brand fill-down, codes with "*", spaces and
    "/", a fractional price, no price, two prices, a name over 120 characters, the carton carried
    from the list in force, and no stock movement.
  - A file without the heading row fails.
- `PaymentTermsTest`: Net 120 is seeded once, and is shorter than the freeze.
