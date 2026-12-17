# Keuangan's menus, and budget transfers that count once

## Context
The Drive's "Fitur Keuangan - Java Indo" document lists the menus Keuangan works with. The test
round of 5 Dec, run as Keuangan, found only Barang Rusak under Persediaan. Keuangan had no right on
any of these screens:

- the stock and catalogue screens
- quotations
- purchase returns
- vendor categories, price categories and the price and discount adjustments
- branches
- payment terms and tax codes

The same round found "Anggaran Januari 2026 −800.000.000" and "April 800.000.000" next to a single
200.000.000 Transfer Anggaran. The transfer had been saved four times. Each save moved the amount
again: `DocumentRepository::updated()` calls `applyEffects()` on every save, and
`BudgetTransfer::applyEffects()` added its amount on top of what it had already moved.

## Decisions (owner, 17 Dec)
- Keuangan reads every listed screen. It manages payment terms and tax codes, which are its own
  masters.
- Unchanged for Keuangan:
  - Stock work stays with Pembelian.
  - Prices stay with Pembelian and the Owner.
  - Cost stays hidden: no See cost right.
- Authorisation requests stay the Owner's. Keuangan only reads them.

## Changes
- `CentralGroupSeeder::matrix()`, Finance entry:
  - READ on Items & Services, Warehouses, Units, Item Categories, Item Brands, Stock by Warehouse,
    Minimum Stock, Order Fulfilment, Purchase Requisitions, Item Transfers, Inventory Adjustments,
    and the Stock Opname Orders and Results.
  - READ on Sales Quotations, Purchase Returns, Vendor Categories, Price Categories, Price &
    Discount Adjustments, the Price List, Customer Prices and Branches.
  - ALL on Payment Terms and Tax Codes.
  - `central:reshape-groups` applies this to an installed company.
- **Base edit:** `app/Models/Budgeting/BudgetTransfer.php`. The layer cannot reach
  `applyEffects()`, so the model changes:
  - A transfer remembers what its stored row moved; the `saving` event records it.
  - `applyEffects()` gives that back and moves what the transfer says now. Only the net change
    touches a line, so saving again with nothing changed moves nothing.
  - Every line that would give is checked before any line moves. A line may not fall below zero
    (`RuntimeException`, which the document pages show as "Cannot save" or "Cannot delete").
- `BooksModule::boot()`: a `BudgetLine` never takes a negative amount on the Budgets screen
  (`ValidationException` on `data.lines`). A line already below zero from before may still be
  raised.

## Live data
Fixing the code does not repair the January and April lines. The Owner sets them by hand, after
reading the transfer's history in the activity log.
