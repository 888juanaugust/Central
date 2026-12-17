# Drive gaps, round 2: salesperson reports, Owner authorisation, purchasing reports, stock hint

## Context
A second check of the team's Drive (nothing newer than 7 Dec) left seven missing features. The
owner chose four to build now; the long payment terms wait.

- **Salesperson reports.** The Drive's finance wish list asks for unpaid invoices, receivable aging,
  invoices and commission per invoice, all per salesperson. It also reports that "Marketing 01" is
  missing from the Penjual list: line salespeople are Karyawan flagged as salesman, not logins.
  Finance and the Owner see every salesperson. Each Sales or Marketing user sees their own
  customers only.
- **Fitur Otoritas.** Deleting an invoice and revising data need the Owner. Owner chose both
  meanings of "revisi": a revised sales invoice, and key data of a customer or an item.
- **Purchasing reports.** Down payments and their use, the history of each purchase order, open
  orders per item, and a list or detail view of purchase documents.
- **Stock hint.** Tester note of 5 Dec: no warning about stock while typing an order. Today
  stock is checked only at approval.

Order of work: D (smallest) first, then A, C, B. Each part is one commit, pushed fast-forward to
`main` and `claude/keen-edison-2jlmom`.

## D. Stock hint on selling lines
- New `app/Client/Domain/Stock/StockHint.php`, `warningFor(Get $get): ?string`.
  - Skip a line when `source_line_id` is filled (pulled from an order or delivery), the item is
    not stocked, or the quantity is empty.
  - Base quantity comes from the line's unit ratio. Reuse the helpers in `BelowCost`
    (`warehouseFor`, base quantity) by making them public static, or move them into a small
    shared `LineContext`.
  - Free stock: `Reservations::available($item, $warehouse)`. When an existing order line is
    edited, add back that line's own hold (`Reservations::heldSum` for the line).
  - When the base quantity is above free stock, the hint reads "Free stock :qty :unit at
    :warehouse". When there is none: "No free stock at :warehouse". Also show "elsewhere
    :qty" from `availableAnywhere()` when other warehouses hold it (no cost shown, no right needed).
- `app/Client/Modules/OrdersModule.php`: the single `warnSellingLinesWith` closure joins the
  `BelowCost` warning and the stock hint with " · ". `PricedDocumentForm` is unchanged.
- Tests: `tests/Feature/Client/Stock/StockHintTest.php` covers short stock, enough stock, an
  edited order counting its own hold, pulled lines skipped, a non-stock item skipped, and both
  warnings joined.

## A. Salespeople linked to logins, salesperson reports, "My sales"
**Link logins to Penjual**
- Central migration `employees.user_id`: nullable, unique, FK to users, null on delete.
- New `app/Client/Domain/Sales/SalesPeople.php`:
  - `forUser(User)`: finds the employee by `user_id`, else by the same email. Else it creates
    one through the base's numbering: name and email from the login, `is_salesman`, the user's
    first branch. It keeps `is_active` in step with the login. Audited.
  - `sync()`: does this for every login in the Sales role (`CentralGroups::SALES`). It then fills
    an empty `customers.salesman_id` from the sales seat's employee. Idempotent.
- `TeamAssigner`: setting a sales seat also sets `customer.salesman_id` from that seat's
  employee, inside the same audited change. The line's Penjual then defaults right.
- `User::saved` (in the new module) runs `forUser` for an active Sales login.
- Command `central:salespeople` (calls `sync()`), scheduled daily at 06:40. `ImportStaffCommand`
  calls it at the end.

**Reports (Finance and Owner, in the catalogue)**
- Base edit, named here: `app/Filament/Pages/Reports/ReportRegistry.php::every()` also globs
  `app/Client/Filament/Pages/Reports/*.php` (namespace `App\Client\Filament\Pages\Reports`).
- Base edit, named here: `app/Domain/Sales/CommissionCalculator.php` gets a public
  `documents($from, $until, $basis)`. It returns each invoice's and each return's share of sales,
  quantity and profit per salesperson, from the same `invoiced()`/`paid()` walk; `statement()`
  then sums it. One source of figures, so nothing drifts.
- New `app/Client/Domain/Reports/SalespersonReports.php`, every method taking an optional
  salesperson and a scope closure:
  - The salesperson of an invoice is its first line's `salesman_id`, else the customer's
    `salesman_id`.
  - Balances come from `SettlementService::balanceAsOf`. The aging start is
    `AgingDate::issued`, so it is the same as the credit check.
  - `unpaid(asOf)`, `aging(asOf)`, `invoices(Period)`, `commission(Period)`. Aging buckets are
    Current, 1–30, 31–60, 61–90, 91–120, 121–150 and over 150 days past due, the last two matching
    the notice and freeze days. Commission takes each salesperson's total from `statement()` and
    spreads it over their documents by share of sales (largest remainder, so it adds up).
- Four pages under `app/Client/Filament/Pages/Reports/`, group Sales, each with a Salesperson
  filter (`Employee::salesmen()`) and subtotal rows per salesperson:
  `UnpaidInvoicesBySalesperson`, `ReceivableAgingBySalesperson`, `InvoicesBySalesperson`,
  `CommissionDetail`. The pattern is `app/Filament/Pages/Reports/SalesBySalesperson.php`.

**"My sales" for Sales and Marketing**
- New screen key `CentralScreen::MySales` (`client__my_sales`), owned by a new
  `app/Client/Modules/SalespeopleModule.php` (always on; it also holds the command, the
  `User::saved` hook and the schedule). Registered in `config/client.php`.
- `app/Client/Filament/Pages/MySales.php` extends `ReportPage`, with `menuKey()` = MySales. It
  is not in the Reports folder, so it is not in the catalogue. A "Show" select picks one of the
  four views; the columns follow the view.
- The scope is the same rule the claims use (`ReturnClaim::visibleTo`):
  - A Sales user sees customers whose `sales_user_id` is them, or invoices whose salesperson is
    their own employee, within their branches.
  - A Marketing user sees customers whose `marketing_user_id` is them.
  - The commission view shows only the user's own employee. Without a linked employee it says
    there is no commission.
  - No cost and no other person's commission ever reaches the page.
- `CentralGroupSeeder`: grants View on MySales to Sales and Marketing.
- Tests:
  - Linking: a new Sales login appears in `Employee::salesmen()`, the sync is idempotent, a
    team seat sets `salesman_id`.
  - Report figures against seeded invoices: partial payment, aging buckets, commission adding
    up to the statement.
  - Scope: Sales sees only their own, Marketing only their own, Finance all.
  - Access: Sales gets 403 on the catalogue reports and 200 on My sales.

## C. Purchasing reports (catalogue, group Purchasing; Finance and Owner)
Four pages under `app/Client/Filament/Pages/Reports/`, with their queries in
`app/Client/Domain/Reports/PurchasingReports.php`. Models are in `app/Models/Purchasing`.
- `PurchaseDownPayments`: each down payment in the period, with number, date, vendor, amount,
  used (sum of `PurchaseInvoiceDownPayment`), remaining, and the invoices it was used on.
- `PurchaseOrderHistory`: each PO in the period with ordered, received (goods-receipt lines
  pulled from it), invoiced, paid (allocations on those invoices), outstanding and status.
  Vendor filter.
- `OpenPurchaseOrdersByItem`: per item, ordered, received, open quantity and open amount,
  number of POs, and the oldest open PO date. It builds on `TradeReports::openPurchaseOrders`
  data and groups by item.
- `PurchaseDocuments`: a "Document" select (purchase orders, goods receipts, purchase invoices,
  purchase returns) and a "Detail" toggle. The list has one row per document: number, date,
  vendor, branch, amount, VAT, total, status. The detail has one row per line: item code, name,
  quantity, unit, unit price, amount.
- Tests: one seeded chain (PO, partial receipt, invoice with a down payment deducted, partial
  payment, a return) checked on each report. Branch limit respected.

## B. Owner authorisation (Fitur Otoritas)
**Revised sales invoice waits for the Owner.** The change is in the invoice `ApprovalType`
already registered in `OrdersModule`:
- `requiredFor`: below cost (today's rule) **or** a revision. A revision means the invoice has
  an earlier, superseded approval request, so it was changed after its first save. Either way
  it is required only when the last changer (`updated_by`, else `created_by`) is not an
  administrator. The Owner's own entry or change is the Owner's decision. This also ends
  today's deadlock where the Owner's own below-cost invoice could not be approved by anyone.
  Only stored data is read, never the signed-in user, because `pending()` re-reads governance
  when someone opens the page.
- `beforeApprove`: refuses a non-administrator on a revision, as it does for below cost.
- `changed` hook: when a revision request opens, `requested_by` becomes the reviser. The Owner
  who entered the invoice may then approve someone else's revision without the segregation
  rule blocking it.
- Effect, through existing base checks: a revised invoice waiting for approval cannot print
  (`PrintJob`) or be settled (`AllocationLedger`) until the Owner approves.
- Same exemption for orders in `SeatApproval::assertNotBelowCost`: an order whose below-cost
  line the Owner entered may be approved by its marketing seat.

**Delete and master changes: `Permintaan Otorisasi`**
- Central migration and model `AuthorizationRequest` (`authorization_requests`):
  - kind (`delete_invoice`, `customer_change`, `item_change`), subject morph, subject label.
  - changes: a field → {from, to} map with an `encrypted:array` cast, because an NPWP may be in
    it.
  - reason, status (waiting, approved, rejected, withdrawn, stale), requested_by, decided_by,
    decided_at, decision note.
  - Every step goes through `Auditor::log`.
- `app/Client/Domain/Authorization/Authorizations.php`:
  - `askDelete()`, `askChange()`, `approve()`, `reject()`, `withdraw()`.
  - Only an administrator decides, and never on a request they filed.
  - Approving a delete runs `DocumentRepository::delete()` as the Owner, so the guard's period
    lock, blockers and settled checks still apply. A refusal leaves the request waiting with the
    message.
  - Approving a change locks the subject. When the current values still equal "from", it writes
    "to" through a normal `save()`, so the base audit runs. Otherwise it marks the request stale:
    "changed since; ask again".
  - Filing notifies the Owner; a decision notifies the requester, both through Central's
    `Notify`.
- **Master changes:** `Customer::saving` and `Item::saving` listeners act on an existing
  record, saved by a signed-in staff user who is not an administrator, when a key field is
  dirty:
  - They put the key fields back to their stored values and file one `customer_change` or
    `item_change` request holding the changes.
  - The rest of the edit saves. A warning notification lists the fields waiting for the Owner.
  - `saveQuietly` writes (price list publishing, posting caches) and console runs are not
    affected.
  - The module boots before `CustomersModule`, so the customer-type terms copy does not run on
    a reverted type.
  - Customer key fields: name, NPWP/wp fields, nitku, branch, customer type, category, price
    and discount category, default discount, payment term, credit limit fields, parent customer,
    salesperson, active.
  - Item key fields: code (number), name, base unit, brand, category, tax, active; plus
    `ItemUnit` ratio changes on an existing unit row.
- **Delete request on the invoice:**
  - Base edit, named here: `App\Filament\Support\DocumentPages` gets
    `addHeaderAction(Closure)` / `headerActions(Model)`. `EditDocument::getHeaderActions()`
    spreads them before the delete action.
  - Central adds "Ask the Owner to delete" (reason required). It shows on a sales invoice for a
    user without `DeletePostedTransactions`, while no request is waiting.
- **Screen:** `CentralScreen::Authorizations` (`client__authorizations`) and the page
  `app/Client/Filament/Pages/Authorizations.php` in a new `AuthorizationModule` (always on).
  - The table lists requests with changes from → to, reason, filer and date.
  - The Owner gets Approve and Reject; the filer gets Withdraw.
  - Others see only their own requests.
  - A header table widget lists sales invoices waiting for the Owner, with the reason (below
    cost / revised) and a link to each.
  - `CentralGroupSeeder`: View for Finance, Marketing and Purchasing.
- Tests:
  - Revision: staff edit sends the invoice to waiting, it cannot print, Marketing cannot
    approve, the Owner approves, the Owner's own edit passes, and there is no deadlock.
  - Owner below-cost invoice is approved on save.
  - Delete: a request is filed, the Owner approves and it is deleted. A settled invoice stays
    blocked. The filer cannot decide.
  - Customer and item changes: key fields are held back and other fields save. Approve
    applies the change, a stale request refuses, reject leaves it unchanged. NPWP is not in
    plaintext in the DB or the audit.
  - Owner edits apply directly. Price list publish is unaffected.

## Shared changes per part
- i18n: `node tools/i18n/wrap-literals.mjs`, `node tools/i18n/extract-strings.mjs id`,
  Indonesian for every new key in `lang/id.json`.
- New screens: `CentralScreen` cases with `modul()`/`sort()`, a module entry in
  `config/client.php`, `ShellMenu`/`ScreenRoute`/`ModuleToggle` green, `RightsMatrixTest`
  updated.
- `docs/standard/_notes/` (sales, purchasing, settings), then `php artisan erp:standard`.
- `CLAUDE.md`:
  - Roles table: Sales and Marketing "My sales".
  - Hard rules: Owner authorisation for invoice revision and delete, and customer and item key
    data.
  - Order flow: the below-cost exemption for the Owner's own entry.
- Guide: the reports chapter, the roles and screens appendices (`40`, `42`), and a new section
  on Permintaan Otorisasi. Then `npm run guide`.

## Verification
- Per part: new tests first, then the full `php artisan test` (one run at a time),
  `vendor/bin/pint --test`, the guard tests (Translation, Indonesian, StandardDocs, ShellMenu,
  ScreenRoute, Footprint, RightsMatrix), `composer audit`, `npm audit`.
- UI: `npm run smoke:shell`. Look at screenshots of the stock hint on an order line, My sales as
  a Sales user, the Authorizations page and the invoice "Ask the Owner to delete" modal, light and
  dark, Indonesian. Demo data only.
- CI green on the pushed head (`gh api repos/888juanaugust/Central/commits/<sha>/check-runs`).
- Live steps to give the owner afterwards:
  - `git pull`, then `deploy/deploy.sh` (runs the two migrations).
  - `php artisan central:reshape-groups` (new screen rights).
  - `php artisan central:salespeople` (links Sales logins, fills Penjual).
