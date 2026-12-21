# Imports only add; the employee import; notices stay until closed

## Context
With the customer list and the stock report as templates
(`2026-12-21-previous-system-exports-as-templates-design.md`), the owner asked for three things
before loading the previous system's data:

1. An employee (Karyawan) import in the layout of the previous system's employee list:
   No., Nama Lengkap, Sapaan, Posisi Jabatan, Email, Handphone, No. Telp. Bisnis, No. Telp. Rumah,
   No. WhatsApp, Kewarganegaraan, ID Karyawan, Tgl Masuk, No. KTP, Cabang, Departemen, Penjual,
   Catatan, Jalan, Kota, K.Pos, Provinsi, Negara, Dikenakan PPh 21, No. NPWP, Status Pekerja,
   Dikenakan PTKP, Status PTKP, Bulan Mulai Gajian, Tahun Mulai Gajian, Penghasilan Sebelumnya,
   PPh Sebelumnya, Nama Bank, Rekening Gaji, Atas Nama.
2. The item and customer imports add to what is on file and never replace it, and a duplicate in
   an import is reported.
3. Every notification is dismissed by a click.

## Decisions (owner, 21 Dec)
- **A record already on file is skipped and listed.** The row is not saved, the record stays as
  it is (no field, contact or address changes), and the result names the row, the number and the
  name on file. Only new numbers are added. A change to a record on file is made on its form.
- **Price list: new price, keep its data.** An item already in Barang takes the file's price in
  the new version; its name, brand, category, part number, vehicle, product type, carton unit and
  active flag stay. The review screen lists these items.

## Changes

### Add-only master imports
- **Base edit, named here:** `App\Domain\Imports\DuplicateRow` (new). The exception a row import
  throws for a record on file; `DuplicateRow::check($query, $number, $name)` matches the number
  case-insensitively or, when the row has none, the name.
- **Base edit, named here:** `RowImport::save()` returns `void` (it no longer says created or
  updated) and its docblock says an import only adds.
- **Base edit, named here:** `MasterImporter`:
  - `import()` returns `['created', 'duplicates', 'errors']`; `updated` is gone.
  - A number repeated later in the same file is a duplicate ("… appears earlier in this file, at
    row …"), without a query.
  - The base customer, vendor and item rows check `DuplicateRow` first and always create; a
    number the row gives is kept, a row without one takes the series' next.
  - The hint and the audit entry (created, duplicates, errors) say the same.
- **Base edit, named here:** `App\Filament\Support\MasterImportActions` (new). Download template
  and Import for a list screen, shared by the four lists; the result is three persistent
  notices: added, duplicates (warning) and refused (danger), each listing its first fifteen rows.
- **Base edit, named here:** `ListCustomers`, `ListVendors`, `ListItems` use those actions in place
  of their own; `ListEmployees` gains them.
- `CustomerImport` (Central's) only creates: a customer on file is a duplicate, its contacts and
  addresses untouched. The key-data guard is not reached (nothing on file changes). Its lookup and
  cell helpers move to `ReadsImportCells`, which `EmployeeImport` shares.

### Employee import (Central's layer)
- `App\Client\Domain\Imports\EmployeeImport`, bound as `imports.employees` in
  `ClientServiceProvider`. Its template is the owner's layout above, in that order.
- No. is read and not kept; Departemen is read and not kept (departments are off).
- Salutation from Bapak/Ibu/Nona and their short forms; dates d/m/Y, d-m-Y, Y-m-d; branch by code
  or name, Kantor Pusat the head office, and the user's branch limit; Ya/Tidak for Penjual, PPh 21
  and PTKP ("Dikenakan PTKP: Tidak" leaves the PTKP status empty); work status Tetap/Tidak tetap;
  PTKP TK/0 … K/3 in any spelling; the start month by number or name in either language; amounts
  through `Money::parse`, never negative.
- A bank is found by name, name without "Bank", the short name in brackets or the SWIFT code. The
  bank list has no screen (it is the seeded list), so a bank not on it is added under the name
  written, once.
- The national ID, tax ID and salary account are written through the model's `encrypted` casts,
  as the form writes them, with the form's lengths (30, 30, 50).

### Price list
- `PriceListPublisher::upsertItem()` creates an item that is not on file (with its carton unit)
  and leaves one on file as it is. The version line, the item's cached `sell_price` and the row's
  `item_id` are written as before.
- `ImportDiff` stores `existing_items`, the count of non-blocked rows whose KODE is in Barang;
  the review lists up to 200 of them (`ViewPriceListImport::existingItems()`) under "… items
  already in Barang". The review's format line reads `formatLabel()`, so the stock report shows
  its own name.

### Notices stay until closed
- `ClientServiceProvider::boot()` sets `Notification::configureUsing(fn ($n) => $n->persistent())`:
  every Filament notice of the panel and the portal waits for its ×.
- **Base edit, named here:** `resources/js/shell/workspace.js`, the workspace's own notice (a tab
  limit) is persistent too.

## Tests
- `EmployeeImportTest`: the template is the owner's headings; every field of a row, the personal
  numbers encrypted at rest; duplicates by ID, by a repeat in the file and by name; an unknown bank
  added once; each bad cell refused with its row; the Employees screen imports and its notices are
  persistent.
- `CustomerImportTest`, `PrintingAndImportTest`, `AccessControlTest`: a row on file is a
  duplicate and changes nothing; given numbers are kept; vendors and items too.
- `PriceListImportTest`: an item on file keeps its name, brand and carton; the review counts and
  lists it.

## Docs
- Guide: UC 11.6 (add-only, the three notices), UC 11.7 (importing employees), 12 (existing items
  keep their data, the review list), 10 (notices stay until closed).
- Standard notes: sales, inventory, company.
