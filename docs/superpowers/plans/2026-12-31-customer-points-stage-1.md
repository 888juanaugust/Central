# Customer points, stage 1: earning, returns, expiry and the staff screens — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A customer earns points on every invoice paid in full by its due date, loses them again for good goods returned, and staff see one balance for all companies. Nobody can use points yet.

**Architecture:** Two append-only tables in the `shared` schema hold the dated settings and the points ledger. `InvoicePoints` works out what an invoice should have given from its documents and writes only the difference; the posting service calls it whenever an invoice, receipt, giro or return is posted or withdrawn. The balance and the expiry are computed from the ledger for a date and stored nowhere.

**Tech Stack:** Laravel 13, Filament 5, PHP ^8.3, PostgreSQL 16, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-31-customer-points-design.md`, "Stages", stage 1. Stages 2 and 3 get their own plans after the Owner has signed off the stage before.

## Before Task 1
The accountant has confirmed the four points under "The books" in the spec. If point 4 is refused (a discount in one company for purchases in another), the balance becomes one per company: stop and change the spec first.

## Decided while planning, for the Owner to correct
The spec left these open. Task 9 writes them into it.
1. **A down payment counts from the day it was paid itself.** Central lets an invoice deduct a down payment nobody has paid yet; without this rule such an invoice would earn.
2. **Credit from goods returned on another invoice counts as money,** dated the day of that return. Credit from the invoice's own returned goods does not: an invoice settled by it alone earns nothing.
3. **Only goods earn.** Shipping and other charges on an invoice give no points.
4. **One screen, "Customer Points", holds the list and the settings.** While points are off only the Owner sees it, because that is where they are switched on.
5. **A new change of the settings replaces every planned change that starts on or after its date.** The form names what it replaces.
6. **Which date decides:** the rate goes by the invoice's date; the switch and the number of months by the day the invoice was settled; the return percentage by the return's date.
7. **Points taken back are never dated before the points were earned.** A return on 1 Nov for an invoice paid on 14 Nov takes its points back on 14 Nov.
8. **By hand, the Owner cannot remove more points than the balance.**

## Global Constraints
- Everything is under `app/Client`; no base file is edited in this stage.
- Money is BIGINT rupiah and points are whole numbers. Products of two amounts go through `Brick\Math\BigInteger`; no float anywhere.
- The two shared tables are never updated or deleted from; a trigger refuses it. A wrong row gets a reversing row.
- Nothing is posted to any company's books in this stage.
- Points last through their expiry date and are gone the day after.
- Every string goes through `__()` with its Indonesian in `lang/id.json`; every field, column and entry has an explicit label; buttons are verbs.
- Screens use the tokens of `docs/design/DESIGN.md`, Geist only, light and dark. The Owner approves pictures of a screen before it is built.
- Commit messages say what changed for the product, never which tool wrote them. Commits stay on the local branch; push and pull request only on the Owner's word.
- On the Owner's PC tests run against the throwaway PostgreSQL on port 55432, one run at a time. `php artisan erp:standard` output is never kept from there.

## Review Focus
1. A receipt saved again without a change, or a cost recalculation that posts an old invoice again, must not add a line to a shop's history (Task 4, `test_posting_the_same_documents_again_writes_nothing`).
2. The Owner changes the rate at 14:00, starting today, and an invoice was already paid at 10:00: that invoice follows the new rate, as the rule "from this date" says (Task 4, `test_a_change_starting_today_reaches_invoices_already_settled_today`).
3. An invoice settled by a down payment that was never paid earns nothing, and earns once the down payment is paid in time (Task 3, `test_an_unpaid_down_payment_settles_nothing`).
4. A return that names more pieces than the invoice sold, or an item the invoice does not have, takes back at most what the invoice gave (Task 5, `test_a_return_beyond_the_invoice_takes_back_no_more_than_it_gave`).
5. Points earned on 31 August that last six months end on 28 February, not in March (Task 2, `test_months_end_on_the_last_day_when_the_day_does_not_exist`).

## File Structure

| File | What it is for |
|---|---|
| `app/Client/database/shared/2027_01_02_000100_create_customer_points_tables.php` | the two shared tables and their guards |
| `app/Client/Models/CustomerPointSetting.php`, `CustomerPointEntry.php` | the rows |
| `app/Client/Domain/Points/PointTerms.php`, `PointSettings.php` | the settings in force on a date; saving a change |
| `app/Client/Domain/Points/PointLedger.php`, `PointRow.php` | the only writer of the ledger; the lock |
| `app/Client/Domain/Points/PointWallet.php`, `PointBalance.php` | balance and expiry for a date |
| `app/Client/Domain/Points/PointCorrections.php` | the Owner's correction |
| `app/Client/Domain/Points/InvoiceSettlement.php`, `SettledInvoice.php`, `SettledPiece.php`, `StoodDueDate.php` | when an invoice was settled, by what, and against which due date |
| `app/Client/Domain/Points/ReturnedGoods.php` | which goods of an invoice came back, good or damaged |
| `app/Client/Domain/Points/InvoicePoints.php`, `PointsWatch.php` | what an invoice gives; the posting hooks |
| `app/Client/Modules/PointsModule.php` | the module `central-points` |
| `app/Client/Filament/Pages/CustomerPoints.php`, `app/Client/Filament/Livewire/CustomerPointsTab.php` | the two screens, with a view each |
| `tests/Feature/Client/Points/*`, `tests/Feature/Client/Support/PointsFlow.php` | the tests and their helpers |

---

### Task 1: Dated settings in the shared schema

**Files:**
- Create: the shared migration, `CustomerPointSetting`, `PointTerms`, `PointSettings`, `PointsModule`
- Modify: `app/Client/Domain/Companies/SharedSchema.php` (`TABLES` gains `customer_point_settings`, `customer_point_entries`), `config/client.php` (`PointsModule::class` after `CollectionsModule::class`)
- Test: `tests/Feature/Client/Points/PointSettingsTest.php`

**Interfaces:**
- `customer_point_settings`: `id`, `starts_on` date indexed, `enabled` bool, `purchase_per_point` and `value_per_point` bigint null, `return_percent` smallint default 100, `months` smallint default 12, `created_by` → users restrict, null; `created_at`. Check: `not enabled or (purchase_per_point > 0 and value_per_point > 0)`.
- `customer_point_entries`: `id`, `customer_id` bigint (no foreign key: customers live in each company), `company_id` → companies restrict, `kind` varchar(12), `points` integer (check `<> 0`), `entry_date` date, `expires_on` date null, `lot` varchar(80), `source_type` varchar(40) null, `source_id` bigint null, `source_number` varchar(60) null, `rate` bigint null, `reason` varchar(255) null, `reverses_id` → itself, unique, null; `created_by` → users restrict, null; `created_at`. Indexes: (`customer_id`, `entry_date`), (`company_id`, `source_type`, `source_id`), `lot`.
- Both tables get a `BEFORE UPDATE OR DELETE` trigger that raises `<table> is append-only`, as in `2026_10_09_000300_create_stock_reservations_table.php`; the functions live in `shared`.
- `PointTerms` (readonly): `CarbonImmutable $startsOn, bool $enabled, ?int $purchasePerPoint, ?int $valuePerPoint, int $returnPercent, int $months`.
- `PointSettings` (scoped): `on(CarbonInterface|string $date): ?PointTerms` (the row with the highest id among those starting on or before the date), `isOn(CarbonInterface|string|null $date = null): bool`, `startedOn(): ?CarbonImmutable` (the first date on which the terms in force are enabled), `planned(): list<PointTerms>` (later starts still in force on their own date), `save(array $terms, User $by): CustomerPointSetting` (keys as the columns; clears what the service remembers; audit action `point_settings_changed` with `before` and `after`).

- [x] **Step 1: Write the failing tests.**
  - `test_points_are_off_until_the_owner_fills_in_both_amounts`: no row → `isOn()` false, `startedOn()` null; saving `enabled` with an empty rate or value throws and leaves no row.
  - `test_each_date_reads_the_terms_in_force_on_it`: saved on 1 Oct (rate 100_000) and, starting 1 Nov, rate 200_000 → `on('2026-10-31')->purchasePerPoint === 100_000`, `on('2026-11-01')->purchasePerPoint === 200_000`, `on('2026-09-30')` null.
  - `test_a_change_never_starts_in_the_past`: `starts_on` yesterday throws.
  - `test_a_later_change_replaces_the_planned_ones_from_its_date`: planned 1 Feb, then saved for 10 Jan → on 1 Feb the January terms, `planned()` holds January only.
  - `test_the_start_date_stays_when_points_are_switched_off_and_on_again`.
  - `test_only_the_owner_changes_them_and_the_log_holds_old_and_new`: a Finance user throws; the audit row holds both values.
  - `test_every_company_reads_the_same_settings`: saved with `test` open, read with `other` open.
  - `test_a_saved_setting_cannot_be_changed_or_deleted`: an `update` and a `delete` on the table each throw `QueryException`.
- [x] **Step 2: Run** `php artisan test --filter=PointSettingsTest`. Expected: FAIL, class not found.
- [x] **Step 3: Implement.** `save()` accepts `return_percent` 0–200 and `months` 1–120.
- [x] **Step 4: Run** the file, then `--filter='Compan|SharedIds|ModuleToggle'`. Expected: PASS.
- [x] **Step 5: Commit** "The Owner's settings for customer points, each from its date".

### Task 2: The ledger and the balance

**Files:**
- Create: `CustomerPointEntry`, `PointRow`, `PointLedger`, `PointBalance`, `PointWallet`, `PointCorrections`
- Modify: `PointsModule` (the delete guard)
- Test: `tests/Feature/Client/Points/PointWalletTest.php`

**Interfaces:**
- `PointLedger`: constants `EARNED = 'earned'`, `TAKEN_BACK = 'taken_back'`, `USED = 'used'`, `GIVEN_BACK = 'given_back'`, `CORRECTED = 'corrected'`; `lock(int $customerId): void` (`pg_advisory_xact_lock(hashtextextended('customer-points:' || id, 0))`, the same lock for every company); `live(): Builder` (rows neither reversed nor reversing); `write(PointRow $row): CustomerPointEntry`; `reverse(CustomerPointEntry $entry): void`; `replace(string $lot, list<PointRow> $wanted): void` (matches live rows of the lot by kind and source; leaves an equal one, else reverses it and writes the new one).
- `PointRow` (readonly): `int $customerId, int $companyId, string $kind, int $points, CarbonImmutable $on, string $lot, ?CarbonImmutable $expiresOn, ?string $sourceType, ?int $sourceId, ?string $sourceNumber, ?int $rate, ?string $reason`.
- A **lot** is what expires together. An invoice's lot is `"{company id}:sales_invoice:{invoice id}"`, a correction's is `"correction:{uuid}"`. Rows that take points carry the lot they take from.
- `PointWallet`: `of(int $customerId, ?CarbonImmutable $on = null): PointBalance`; `many(list<int> $customerIds, ?CarbonImmutable $on = null): array<int, PointBalance>` in one query.
- `PointBalance` (readonly): `int $points` (may be below zero), `list<array{lot: string, expires_on: CarbonImmutable, points: int}> $lots` (soonest first), `expiringWithin(int $days, CarbonImmutable $on): int`, `worth(?PointTerms $terms): int` (never below zero).
- `PointCorrections::make(Customer $customer, int $points, string $reason, User $by): CustomerPointEntry`: Owner only, a reason, not zero, never below a balance of zero; a positive one lasts the months in force today; audit action `points_corrected`.

How a balance is worked out for date D, the one algorithm the tests do not spell out:
1. Take the live rows dated up to D and sum them per lot. A lot above zero is points; a lot below zero is a debt, dated its last row.
2. Go through the lots above zero, soonest expiry first. Each first fills the debts dated on or before its expiry, oldest debt first.
3. The balance is what is left in lots whose expiry is D or later, less the debts still open.

- [x] **Step 1: Write the failing tests** (rows written through `PointLedger::write`).
  - `test_points_last_through_their_expiry_date`: 300 expiring 14 Nov 2027 → 300 on that day, 0 on the 15th.
  - `test_months_end_on_the_last_day_when_the_day_does_not_exist`: a correction of 10 on 31 Aug 2026 with 6 months expires 28 Feb 2027.
  - `test_a_balance_below_zero_is_filled_by_the_next_points`: lot A +300, −300 used, −40 taken back → −40; lot B +180 → 140; after B's expiry 0, not −40.
  - `test_points_taken_back_from_a_lot_already_expired_cost_nothing`.
  - `test_the_soonest_to_expire_fill_a_debt_first`: lots of 50 (March) and 50 (June), a correction of −30 → lots 20 and 50.
  - `test_one_balance_for_every_company`: a row written with `other` open counts with `test` open.
  - `test_a_reversed_row_counts_nowhere_and_the_ledger_refuses_change`.
  - `test_only_the_owner_corrects_and_never_below_zero`.
  - `test_many_customers_take_one_query`: `many()` for 30 customers runs one query.
  - `test_a_customer_with_points_is_not_deleted_in_any_company`: delete with `other` open throws `RecordInUse` naming "Customer Points"; so does a delete through `TeamCustomer`.
- [x] **Step 2: Run** `php artisan test --filter=PointWalletTest`. Expected: FAIL.
- [x] **Step 3: Implement.** `write`, `reverse` and `replace` run inside a transaction and take the lock themselves.
- [x] **Step 4: Run** the file, then `--filter='SharedCustomers|InUseDelete'`. Expected: PASS (four `InUseDeleteTest` failures are known on PostgreSQL 18).
- [x] **Step 5: Commit** "One balance of points per customer, with its expiry".

### Task 3: When an invoice was settled, and by what

**Files:**
- Create: `SettledPiece`, `SettledInvoice`, `StoodDueDate`, `InvoiceSettlement`, `ReturnedGoods` (`invoicesOf` only), `tests/Feature/Client/Support/PointsFlow.php`
- Test: `tests/Feature/Client/Points/InvoiceSettlementTest.php`

**Interfaces:**
- `InvoiceSettlement::read(SalesInvoice $invoice): SettledInvoice`.
- `SettledInvoice` (readonly): `?CarbonImmutable $settledOn` (null while open), `CarbonImmutable $dueOn`, `int $money`, `int $lowering` (discounts, write-offs and, from stage 2, points), `onTime(): bool`.
- `SettledPiece` (readonly): `string $by` (`MONEY`, `RETURNED`, `DISCOUNT`), `int $amount`, `CarbonImmutable $on`.
- `StoodDueDate::of(SalesInvoice $invoice): CarbonImmutable`: walks `document_revisions` in order, then the invoice's own `due_date` as a change made today. A change counts only when made on or before the due date that stood until then. With no revisions, the invoice's `due_date`.
- `ReturnedGoods::invoicesOf(SalesReturn $return): list<int>`: the source invoice; for a source delivery, the invoices with a line pulled from that delivery, by date then id; otherwise none.
- Pieces come from the active allocations of the invoice:
  - a receipt's line is dated the receipt's date; by cheque or giro, the day its giro cleared, and a giro outstanding or bounced gives nothing. Allocations of type `giro` are skipped;
  - the line's `discount` is a `DISCOUNT` piece;
  - return credits on the same receipt pay first the lines of their own invoices, then the other lines in order. Such a part is dated the return; it is `RETURNED` for the return's own invoice and `MONEY` for another;
  - a deducted down payment is `MONEY`, dated the later of the invoice's date and the day the down payment was itself fully paid (read the same way); not fully paid, it gives nothing.
- `settledOn` is the first date on which the pieces reach the invoice's `total`.
- `PointsFlow` (uses `OrderFlow`): `pointsOn(int $rate = 100_000, int $value = 1_000, string $from = '2026-10-01', array $more = [])` (saves on that day, then restores the clock), `billed(int $qty, string $due, int $price = 150_000): SalesInvoice`, `pay(SalesInvoice $invoice, string $on, ?int $amount = null, int $discount = 0, ?SalesReturn $credit = null): SalesReceipt`, `payByGiro(SalesInvoice $invoice, string $on): SalesReceipt`, `giveBack(SalesInvoice $invoice, int $qty, string $on, bool $damaged = false): SalesReturn`.

- [x] **Step 1: Write the failing tests** (invoice of 10 × 150_000: net 1_500_000, total 1_665_000, due 16 Nov 2026).
  - `test_paid_on_the_due_date_is_on_time_and_a_day_later_is_not`.
  - `test_two_payments_settle_on_the_day_of_the_last`.
  - `test_a_giro_counts_the_day_it_clears_whatever_the_company_rule`: with `GiroSettlesWhenCleared` on and off; cleared 16 Nov on time, 17 Nov late, outstanding and bounced → `settledOn` null.
  - `test_a_return_counts_on_its_own_date_when_finance_credits_it_later`: 1_332_000 paid 10 Nov, 2 pieces back 12 Nov, credited on a receipt of 5 Dec → settled 12 Nov, on time, `money === 1_332_000`.
  - `test_credit_from_another_invoice_is_money`.
  - `test_a_discount_and_a_write_off_lower_the_value`: 1_648_350 paid and 16_650 discount → `lowering === 16_650`.
  - `test_a_paid_down_payment_counts_from_the_invoice_date`.
  - `test_an_unpaid_down_payment_settles_nothing`: then paid on time → settled; paid late → late.
  - `test_moving_the_due_date_after_it_passed_changes_nothing`: moved on 20 Nov to 30 Nov → `dueOn` 16 Nov; moved on 10 Nov → `dueOn` 30 Nov.
- [x] **Step 2: Run** `php artisan test --filter=InvoiceSettlementTest`. Expected: FAIL.
- [x] **Step 3: Implement.** It only reads; it never uses `payment_status`.
- [x] **Step 4: Run** the file. Expected: PASS.
- [x] **Step 5: Commit** "Central knows whether an invoice was paid by its due date".

### Task 4: Invoices earn

**Files:**
- Create: `InvoicePoints`, `PointsWatch`
- Modify: `PointsModule::boot` (`postings->extend`, `postings->onUnpost`), `PointSettings::save` (refreshes from the start date)
- Test: `tests/Feature/Client/Points/EarningTest.php`

**Interfaces:**
- `InvoicePoints`: `wanted(SalesInvoice $invoice): list<PointRow>`; `refresh(int $invoiceId): void` (lock the customer, then `PointLedger::replace`; an invoice that is gone or not posted wants nothing); `refreshSince(CarbonImmutable $from): void` (this company's invoices dated from then, and those with an active allocation, a cleared giro or a return dated from then).
- `PointsWatch::touched(Posting $posting): void`, called by both hooks. Invoices by document type: `sales_invoice` itself; `sales_receipt` those in the posting's allocations, and those deducting a down payment it pays; `giro` those of its source receipt; `sales_return` those of `invoicesOf`, and those whose ledger lots hold a row of this return. It returns at once while `startedOn()` is null.
- Earned points: `floor(net × (total − lowering) / total / rate)`, with `net` the sum of the lines' `netAmount()`. Nothing when: late or open; dated before `startedOn()`; `isOn(settledOn)` false; `money` is 0; the result is 0. The row is dated `settledOn`, expires `settledOn` plus the months in force that day (`addMonthsNoOverflow`), and keeps the rate.

- [x] **Step 1: Write the failing tests** (rate 100_000).
  - `test_an_invoice_paid_on_time_earns_on_its_value_before_tax`: 15 points, dated the payment, expiring 12 months later, source number the invoice's.
  - `test_points_round_down_per_invoice`: 5 × 150_000 → 7.
  - `test_late_open_and_partly_paid_invoices_earn_nothing`.
  - `test_what_a_discount_settled_does_not_earn`: the 1 % discount of Task 3 → 14.
  - `test_shipping_and_other_charges_do_not_earn`: a charge of 500_000 on the invoice → still 15.
  - `test_nothing_before_the_start_nothing_while_off_and_nothing_afterwards_for_those`.
  - `test_opening_balances_never_earn`.
  - `test_each_invoice_uses_the_rate_of_its_own_date`: rate 100_000, then 200_000 from 1 Nov; an invoice of 31 Oct entered on 5 Nov → 15.
  - `test_a_change_starting_today_reaches_invoices_already_settled_today`: rate changed the same day to 300_000 → 5.
  - `test_a_receipt_changed_or_deleted_corrects_the_points`: deleted → balance 0; moved past the due date → 0; moved back → 15.
  - `test_posting_the_same_documents_again_writes_nothing`: `docs->updated` on the receipt and `postings->post` on the invoice leave the row count unchanged.
  - `test_a_cleared_giro_earns_and_a_bounced_one_does_not`.
  - `test_two_companies_with_the_same_invoice_id_keep_their_own_points`: a ledger row for `other`'s invoice of the same id stays when `test`'s is refreshed.
- [x] **Step 2: Run** `php artisan test --filter=EarningTest`. Expected: FAIL.
- [x] **Step 3: Implement.** `PointSettings::save` runs `refreshSince($startsOn)` in every active company through `CompanyContext::run`, in the same transaction.
- [x] **Step 4: Run** the file, then `--filter='GiroWhenCleared|SettlementClaim|SalesChain|StockLedger|Posting'`. Expected: PASS.
- [x] **Step 5: Commit** "An invoice paid by its due date gives the customer points".

### Task 5: Returned goods take points back

**Files:**
- Modify: `ReturnedGoods` (`of`), `InvoicePoints::wanted`
- Test: `tests/Feature/Client/Points/ReturnPointsTest.php`

**Interfaces:**
- `ReturnedGoods::of(SalesInvoice $invoice): list<array{return: SalesReturn, good_net: int}>`, by return date then id, posted returns only. Each return line takes pieces from the invoice's lines of the same item in line order, never more than they sold less what earlier returns took, valued at that invoice line's `netAmount()` per piece. A line into a warehouse with `scrap_warehouse` is damaged and counts zero (its pieces are still used up). A return from a delivery fills that delivery's invoices in the order of `invoicesOf`, each up to what it billed of that delivery.
- Points taken back, so that parts add up to the whole: with `S(n)` the sum over the first n returns of `good_net × percent in force on the return's date`, return n takes `floor(earned × S(n) / (net × 100)) − floor(earned × S(n−1) / (net × 100))`. The row is `TAKEN_BACK` in the invoice's lot, source the return, dated the later of the return and the earning.

- [x] **Step 1: Write the failing tests** (15 points earned; 10 pieces).
  - `test_good_goods_take_back_what_they_earned`: 2 pieces → −3, balance 12.
  - `test_a_return_before_the_payment_ends_the_same`: 12 again, and −3 dated the day of earning.
  - `test_damaged_goods_take_nothing_and_a_mixed_return_only_the_good`: through `ReturnClaims::verify` with both conditions.
  - `test_the_percentage_is_the_owners`: 150 → −4 for 2 pieces; 0 → no row.
  - `test_single_pieces_returned_one_by_one_add_up`: two returns of 1 piece → −1 and −2.
  - `test_everything_returned_leaves_nothing`: after payment → balance 0; before payment, settled by the credit alone → no rows.
  - `test_a_return_from_a_delivery_reaches_its_invoice`: also when the invoice is made after the return.
  - `test_a_return_without_a_document_changes_nothing`.
  - `test_a_return_beyond_the_invoice_takes_back_no_more_than_it_gave`: 12 pieces, and an item not on the invoice → −15 at most.
  - `test_a_return_changed_moved_to_another_invoice_or_deleted_corrects_both`.
  - `test_points_already_spent_leave_a_balance_below_zero`: a `USED` row of −15 first → −3.
- [x] **Step 2: Run** `php artisan test --filter=ReturnPointsTest`. Expected: FAIL.
- [x] **Step 3: Implement.**
- [x] **Step 4: Run** `--filter='Points|ReturnClaim|DamagedReturn'`. Expected: PASS.
- [x] **Step 5: Commit** "Good goods returned take their points back".

### Task 6: The nightly check covers points

**Files:**
- Modify: `app/Client/Domain/Ops/Integrity/LedgerIntegrity.php` (`POINTS = 'points'`, `points()` in `findings()`), `InvoicePoints` (`drift(): list<array{number: string, ledger: int, documents: int}>`)
- Test: `tests/Feature/Client/Points/PointIntegrityTest.php`

- [x] **Step 1: Write the failing tests.** `test_points_that_match_their_documents_are_clean`; `test_points_no_document_explains_are_named` (a stray `EARNED` row of 5 in an invoice's lot → one finding with the invoice's number, "ledger 20, documents 15"); `test_points_of_an_invoice_that_is_gone_are_named`; `test_another_company_s_points_are_left_to_its_own_sweep`.
- [x] **Step 2–4:** Run (fail), implement in chunks of 200 invoices dated from `startedOn()`, run with `--filter='PointIntegrity|Integrity|LaunchReadiness'` (pass).
- [x] **Step 5: Commit** "The nightly check compares points with their documents".

### Task 7: Pictures for the Owner

No code in the repository. The pictures are built outside it, on the real panel's header and stylesheet, in Indonesian, light and dark.

- [x] **Step 1: Draw** three pictures with example data: the Customer Points screen with the list and its three figures; the settings form with a planned change and the line on what it touches; the "Poin" tab with the history of the spec's sketch.
- [x] **Step 2: Send them and stop.** The Owner approves or changes them. Tasks 8 and 9 follow the approved pictures.

Approved by the Owner without changes, 31 Dec 2026, the words Didapat, Dipakai, Diambil and Dikembalikan included.

Found while drawing, for Task 8:
- The tab's wrapper is a grid; it needs `grid-template-columns: minmax(0, 1fr)`, or the history pushes the tab past the edge of a phone.
- A document that opens is written in `--ae-accent`. The panel's `primary` text colour is too dark on the dark theme.
- The settings open in a slide-over from a secondary button. Under the title stands the rate in force.
- On a phone the figures stand one below the other at full width, so that an amount such as Rp 340.000 stays on one line.

### Task 8: The Customer Points screen and the Poin tab

**Files:**
- Create: `app/Client/Filament/Pages/CustomerPoints.php`, `resources/views/client/pages/customer-points.blade.php`, `app/Client/Filament/Livewire/CustomerPointsTab.php`, `resources/views/client/livewire/customer-points-tab.blade.php`
- Modify: `CentralScreen` (`CustomerPoints = 'client__customer-points'`, label `Customer Points`, `Modul::Sales`, sort 24, `ScreenKind::Tool`), `CentralGroupSeeder` (`CentralScreen::CustomerPoints` in `$salesRead` and in Finance's read list), `CustomerPageTabs` (tab `points` after `credit`), `PointsModule` (`menuKeys`), `lang/id.json`
- Test: `tests/Feature/Client/Points/CustomerPointsScreenTest.php`; modify `tests/Feature/Client/RightsMatrixTest.php`

**Interfaces:**
- `CustomerPoints::canAccess()`: the screen's View right, and points on today or an administrator.
- The list, through `->records()` over `PointWallet::many()`: customers of `CustomerResource::getEloquentQuery()` that have ledger rows; columns Customer, Points, Worth, Ends within 30 days, Next expiry; sorted by points, most first; a row opens the customer. Figures above it, over the customers the user may see: unused points, their worth, ending within 30 days.
- Header action `settings`, administrators only: the fields of `PointSettings::save` and the start date (today by default). A live line reads "`:points` unused points are worth `:now` now and `:then` from `:date`", and one names the planned changes it replaces. Below the list, administrators see the settings with their dates and who made them.
- The tab: visible with the screen's right while points are on; figures balance, worth, next expiry; the live rows newest first with Date, What (Earned, Taken back, Used, Given back, Corrected), Company, Document or reason, Points, Expires. A document links only when its company is the open one and the user may open that screen. Header action `correct`, administrators only.
- Indonesian: Poin Pelanggan, Poin, Didapat, Diambil, Dipakai, Dikembalikan, Koreksi, Senilai, Berakhir dalam 30 hari.

- [x] **Step 1: Write the failing tests.**
  - `test_while_points_are_off_only_the_owner_finds_them`: Sales gets 403 on the screen, no tab and no tile; the Owner gets the screen.
  - `test_the_owner_switches_points_on_from_the_screen`: with an empty value the form refuses; filled in, `isOn()` is true.
  - `test_each_role_sees_its_own_customers`: Sales its own, Marketing and Finance all of theirs, Purchasing and Warehouse 403.
  - `test_the_list_shows_balance_worth_and_what_ends_soon`.
  - `test_the_history_names_the_other_company_and_does_not_link_there`.
  - `test_the_history_shows_no_reversed_lines`.
  - `test_the_owner_corrects_points_with_a_reason_and_others_cannot`.
  - `RightsMatrixTest`: `client__customer-points` is `view, print` for Sales, Marketing, Manager and Finance, and empty for Purchasing and Warehouse.
- [x] **Step 2: Run** the two files. Expected: FAIL.
- [x] **Step 3: Implement** to the approved pictures, with the `impeccable` skill loaded. Reuse `ae-report-figures`; every colour is a token.
- [x] **Step 4: Run** the two files, then `--filter='ScreenRoute|ShellMenu|ModuleToggle|IndonesianTranslation|TranslationGuard|CustomerPage'`. Open both screens in the browser, light and dark, at 1280 and 390 pixels wide.
- [x] **Step 5: Commit** "Staff see each customer's points, and the Owner sets them".

### Task 9: Documents, strings and the whole suite

**Files:**
- Modify: the spec ("Decided while planning", as the Owner left them), `CLAUDE.md` (points under business rules and several companies; the exception under "Not in v1"), `docs/ROADMAP.md` (a row; the exception under "Not planned"), `docs/standard/_notes/sales.md`, `docs/standard/sales.md`, `docs/standard/settings.md`, `docs/DEPLOY.md` (after this update: `central:reshape-groups` in each company gives the roles the new screen), `lang/id.json`

- [x] **Step 1: Run** `node tools/i18n/wrap-literals.mjs`, then `node tools/i18n/extract-strings.mjs id`, and translate what is empty.
- [x] **Step 2: Write the documents.** On the Owner's PC the two standard pages are written by hand after a neighbouring screen's section; `StandardDocsTest` on CI is the judge.
- [x] **Step 3: Run** Pint and the whole suite. Expected: only the failures known on that PC.
- [x] **Step 4: Commit** "Docs: customer points, stage 1", then stop for the Owner's sign-off. Points stay off on the server until stage 3 is signed off, so no shop earns before it can use its points.

## What stage 1 leaves ready
- **Stage 2, points on an order:** the kinds `USED` and `GIVEN_BACK`, one row per lot taken from; `PointLedger::lock` for two orders at once; `SettledPiece` gains `POINTS`, which counts in `lowering`.
- **Stage 3, the portal:** `PointWallet::of` and the live rows are all the shop's page needs.
