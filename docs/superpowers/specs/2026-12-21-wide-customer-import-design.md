# Customer import with every field of the form

## Context
The team compared the customers on Central with the data in the previous system and found Central
holds less. The customer form has every field the team keeps: contacts with birthdays, shipping and
tax addresses, customer type, salesperson, default discount, NITKU, credit limits by amount and by
age, parent customer, default warehouse. The import (Pelanggan → Download template → Import)
covered only fourteen of them: number, name, phone, email, the billing address, NPWP and its name,
price category, payment term, credit limit and notes. Anything else had to be typed customer by
customer.

The Drive's "Revisi Sales" (21 Dec 2026), item 5, asks that imports take CSV and the old system's
format. No export file from the old system has been shared yet, so the import reads the headings
such exports commonly use, in Indonesian and English, as well as the template's own names.

## Decision (owner, 21 Dec)
Widen the customer import now, before an export file arrives.

## Changes
- **Base seam, named here:** `App\Domain\Imports\Contracts\RowImport` (new). A company binds its own
  reading of an import kind in the container as `imports.<kind>`. `MasterImporter` then takes that
  kind's columns, template example, headings and row saving from it:
  - `columns()`, `template()` and the new `hint()` ask the binding first.
  - `import()` maps each heading through `column()`. It hands `save()` only the columns the file
    has. When two headings fill one column, the filled cell wins.
  - With nothing bound, the base behaves as before (vendors and items are unchanged).
  - A refused row reads "Row :row (:name): …" through `__()`, so it shows in Indonesian too.
- **Base edit, named here:** `ListCustomers`. The import field's helper text comes from
  `MasterImporter::hint('customers')`.
- `App\Client\Domain\Imports\CustomerImport` (Central's, bound by `CustomersModule`) reads 52
  columns in the form's order:
  - **General:** number, name, category, phones, email, fax, website, branch (code or name),
    active.
  - **Billing address.**
  - **One contact person:** name, position, email, mobile and birthday.
  - **Shipping address and another delivery address.**
  - **Sales:** customer type (code or name), price category, discount category, salesperson
    (number or name), payment term, default discount, invoice description.
  - **Tax:** prices include tax, tax ID type, NPWP or NIK, taxpayer name, NITKU, country code,
    transaction type, tax-invoice email, tax address.
  - **Other:** credit limit, credit days, parent customer (number or name), default warehouse,
    notes.
  - Each column is also read under the form's labels in both languages and under common
    export headings: Nama, No. Pelanggan, Telepon, HP, Kota, Kode Pos, NPWP, Syarat Pembayaran,
    Batas Kredit, Batas Umur Piutang, Gudang, Catatan and so on. Headings are compared in lower
    case, letters and digits only, so "No. Pelanggan", "no pelanggan" and an Excel byte-order mark
    all read the same. Comma, semicolon and tab files read as before (`SpreadsheetReader`), and so
    does .xlsx.
- **Rules of a row:**
  - A row whose number exists updates that customer. Only cells that hold something change it; a
    missing column or a blank cell keeps what is stored. A field is cleared on the form. (The
    base cleared fields from blank cells.)
  - A number not yet used is kept, as the form's "Enter the number by hand" keeps it. A row
    without a number takes the series' next number that no customer holds.
  - A new customer gets the form's defaults for whatever the row leaves out:
    - the user's default branch, active, the default category, price category and payment term
    - same-as-billing shipping and tax addresses, country code IDN
    - the inclusive-tax preference
  - A contact person is found again by name. A second row for the same customer adds the next
    contact, and a re-import adds no duplicate. Another delivery address is added once.
  - A payment term is found by name. Failing that, a number of days ("30", "30 Hari") finds the
    one active term due then without an early-payment discount.
  - A credit limit of 0 switches the amount check off, as exports write "no limit". Credit days of
    0 switch the age check off. A parent customer sets the mode to "shared with a parent".
  - Yes/no cells read ya/tidak, yes/no, 1/0, aktif/nonaktif. Birthdays read 17/04/1985,
    17-04-1985, 17.04.1985 or Y-m-d, never a day ahead.
  - Every refusal names the row, the column and the value. A row is one transaction, so a bad
    contact cell leaves nothing of its row behind.
- **The form's rules hold, through the same model events:**
  - Key data waits for the Owner (`KeyDataGuard`).
  - A customer type copies its terms over the row's (`CustomerTypeTerms`).
  - The credit columns take "see credit data".
  - Updating takes the update right and the customer's branch. A branch given must be one the
    user works in.
- Team seats stay on Tim Pelanggan (the Owner's, through `TeamAssigner`). Opening balances stay on
  the form's tab, because they post. Per-customer accounts and currency are not imported: Central
  uses the defaults and one currency.

## Tests
- `tests/Feature/Client/CustomerImportTest.php`:
  - the template and headings
  - an Indonesian, semicolon-separated export creating two customers with every field
  - an update filling only filled cells, adding contacts once, and the parent customer
  - one refusal per kind of bad cell, with rollback
  - rights: credit data, branch, key data waiting for the Owner, the Owner's own change
- `PrintingAndImportTest` (template header start) and `AccessControlTest` (rows written by column
  name) follow the wider template.

## Docs
- Guide `11-master.md`: UC 11.6, importing customers. Then `npm run guide`.
- `docs/standard/_notes/sales.md`: the import line. Then `php artisan erp:standard`.
