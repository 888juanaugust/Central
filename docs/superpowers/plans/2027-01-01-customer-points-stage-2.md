# Customer points, stage 2: points on an order, paying its invoice — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [x]`) syntax for tracking.

**Goal:** Staff put a customer's points on an order that waits for approval; the points leave the balance at once, pay the order's invoices, and come back when the order ends otherwise or the goods return.

**Architecture:** `SpentPoints` writes what an order uses and gets back to the shared ledger of stage 1; `OrderPoints` holds the rules and follows the order's approval. A `PointSettlement`, a document of Central's own beside each invoice and each return that gives points back, posts through the posting service and settles by an allocation, so `paid`, aging and commission need no change. Everything is worked out again from the documents whenever one is saved, decided or deleted.

**Tech Stack:** Laravel 13, Filament 5, PHP ^8.3, PostgreSQL 16, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-31-customer-points-design.md`, "Stages", stage 2. Stage 1 is in `main`. Stage 3 (the portal) gets its own plan after the Owner has signed off this one. Points stay switched off on the server until then.

## Decided while planning, for the Owner to correct
The spec left these open. Task 10 writes them into it.
1. **The value of a point on an order is that of the day its number was last typed.** Typing a number again after the Owner changed the value counts all points of the order at the new value. Once an invoice has used part of them, the order keeps its value.
2. **Points pay in whole points.** When a point is worth Rp 7.000 and the invoice Rp 1.665.000, 237 points pay Rp 1.659.000 and Rp 6.000 is left to pay in money.
3. **Points come back on the day it happens,** never dated earlier, and those that last longest come back first, as if the smaller number had been typed at once.
4. **What an order did not need comes back when all its goods are on invoices.** Nothing in Central closes an order of which the rest will never be delivered. Its points stay on it until staff lower, reject or delete it.
5. **A down payment goes first.** Points pay what is left of the invoice after it.
6. **An invoice for several orders uses the oldest order's points first,** up to the invoice's whole total.
7. **An invoice that waits for the Owner** (changed, or below cost) keeps its points reserved. They pay it once the Owner approves, dated the invoice's date, or the day of approval when that month is closed. For "paid on time" they always count from the invoice's date.
8. **A split order** shares its points by the totals of the pieces; the odd points stay on the first piece. The history shows them as given back on one order and used on the other.
9. **For returned goods** the points come back in proportion: the value of the goods with tax, against the invoice's total. Rounded up, so that points never turn into money. The rest of the return is credit in rupiah. Example: an invoice of Rp 1.665.000 paid with 340 points; goods of Rp 333.000 come back; the shop gets 68 points and Rp 265.000 credit.
10. **When the credit of a return was already used up** before its goods were invoiced, no points come back for it.
11. **An order moved to another customer** gives the points back to the first one.
12. **While points are switched off** nobody changes the points on an order. Those already on it still pay its invoice, or come back.
13. **The points field appears after the order is saved,** not while it is typed in, because only an order that waits for approval can have points.
14. **The portal's own order and invoice pages show points in stage 3,** together with the exchange. The PDF a shop downloads shows them from this stage.
15. **The account "Diskon Poin Pelanggan" gets number 4310,** beside Sales Discounts (4300), made the first time it is needed.

## Global Constraints
- Everything is under `app/Client`. Base edits, all named here: `app/Domain/Posting/Blockers/SettledBlocker.php`; one optional parameter on `SettlementService::hasAllocations`, which only that blocker calls; `resources/views/print/document.blade.php`. The spec names the first and the last; Task 10 adds the second.
- An order's or invoice's prices, discounts, tax base, tax and total never change because of points.
- Money is BIGINT rupiah, points are whole numbers; products of two amounts go through `Brick\Math\BigInteger`; no float.
- The amount is worked out on the server from the number of points. Nothing else about points is taken from the browser.
- `paid` comes only from allocations; nobody edits a points settlement.
- Shared tables stay append-only; a wrong row gets a reversing row.
- One order of locks, the one an approval takes by itself: the order's approval request, the order's row, the customer's points last.
- Every company keeps its own documents; only the ledger and the settings are shared.
- Every string goes through `__()` with its Indonesian in `lang/id.json`; every field, column and entry has an explicit label; buttons are verbs.
- Screens use the tokens of `docs/design/DESIGN.md`, Geist only, light and dark. The Owner approves pictures before a screen or print is built.
- Commit messages say what changed for the product, never which tool wrote them. Commits stay on the local branch; push and pull request only on the Owner's word.
- On the Owner's PC tests run against the throwaway PostgreSQL on port 55432, one run at a time. `php artisan erp:standard` output is never kept from there.

## Review Focus
1. The same number saved twice (a double click) writes no line and does not start the approval again (Task 1, `test_the_same_number_again_changes_nothing`).
2. An order with points is moved to another customer while it waits: the first customer gets the points back, the second loses none (Task 2, `test_an_order_moved_to_another_customer_gives_the_points_back_to_the_first`).
3. A down payment is deducted later from an invoice that points already paid: the points make room for it, and the invoice is never paid beyond its total (Task 4, `test_a_down_payment_added_later_goes_before_the_points`).
4. Finance changes an invoice twice before the Owner approves it: both saves work, and the points pay once (Task 4, `test_an_invoice_changed_twice_before_the_owner_approves`).
5. Goods returned on a delivery were credited on another invoice before their own invoice existed: that invoice is still made, and no points come back beyond the credit (Task 5, `test_credit_already_used_leaves_no_points_to_give_back`).

## File Structure

| File | What it is for |
|---|---|
| `app/Client/database/shared/2027_01_03_000100_add_gives_back_to_customer_point_entries.php` | which used line a given-back line belongs to |
| `app/Client/database/migrations/2027_01_03_000200_create_point_settlements_tables.php` | the settlements and their lines, in each company |
| `app/Client/config/points.php` | `discount_account` |
| `app/Client/Domain/Points/SpentPoints.php`, `PointsOnOrder.php` | the ledger's side of an order: use, give back, what stands |
| `app/Client/Domain/Points/OrderPoints.php` | the rules: who, when, how many; what a decision or change does |
| `app/Client/Domain/Points/PointSettlements.php`, `InvoicedOrders.php` | makes and withdraws the settlements; which orders an invoice bills |
| `app/Client/Domain/Points/PointsDecisions.php` | adds a listener to an approval type that is already registered |
| `app/Client/Models/PointSettlement.php`, `PointSettlementLine.php` | the document |
| `app/Client/Domain/Points/PointsOnPrint.php` | the rows under a printed total |
| `app/Client/Filament/Livewire/OrderPointsStrip.php` with its view, `resources/views/client/points/invoice.blade.php` | points on the order page and the invoice page |
| `tests/Feature/Client/Points/*` | the tests; `Support/PointsFlow.php` gains helpers |

---

### Task 1: Points on a waiting order

**Files:**
- Create: the shared migration, `PointsOnOrder`, `SpentPoints`, `OrderPoints`
- Modify: `PointRow` (last parameter `?int $givesBackId = null`, in `of()` and `columns()`), `CustomerPointEntry`, `PointsFlow`
- Test: `tests/Feature/Client/Points/OrderPointsTest.php`

**Interfaces:**
- `customer_point_entries.gives_back_id`: nullable, → itself, restrict, indexed.
- `PointsOnOrder` (readonly): `int $points` (used less given back to the shop), `int $taken` (by invoices; 0 until Task 3), `?int $value` (of one point; null when `points` is 0); `open(): int` (`points − taken`), `amount(): int` (`points × value`).
- `SpentPoints`: `on(list<int> $orderIds): array<int, PointsOnOrder>` in one query for the open company; `use(SalesOrder $order, int $points, int $value, ?User $by): void`; `giveBack(SalesOrder $order, int $points, SalesOrder|SalesReturn $source, string $reason): void`.
- Ledger rows. `USED`: one per lot, soonest expiry first, source the order, `rate` the value of a point. `GIVEN_BACK`: `gives_back_id` the used row, the longest-lasting lot first, source the order or the return, same `rate`, `reason` one of the codes `changed`, `rejected`, `deleted`, `lowered`, `invoiced`, `split`, `returned`. Both are dated today.
- Where a given-back row goes: the lot of the used row with its expiry, when that is 30 days away or more; else a lot of its own, `"back:{used row id}:{date}"`, expiring today plus 30 days.
- `OrderPoints::of(SalesOrder $order): PointsOnOrder`; `most(SalesOrder $order): int` (the smaller of balance plus the points on it, and `floor(total / value)`, with the value the order would get); `set(SalesOrder $order, int $points, User $by): PointsOnOrder`.
- `set()`, in one transaction: lock the order's current approval request, then the order's row; refuse unless points are on today, the order waits for approval, its currency is the base currency, and the user has the Edit right on Sales Orders; `DocumentRepository::beforeUpdate($order)` for the own-document, branch and date rules of any edit; lock the customer's points; refuse a number below 0, below `taken`, or above `most()`. With the value unchanged, or part already taken, only the difference is written; otherwise all open points come back and the new number is used at today's value. Then `ApprovalEngine::forget` and `sync`, `edited_by` of the new request set to the user, and audit action `order_points_changed` (with its label in `lang/{en,id}/status.php`) with before and after.
- `PointsFlow` gains `given(int $points, string $on = '2026-10-01', int $months = 12): void` (the Owner's correction on that day), `putOn(SalesOrder $order, int $points, ?User $by = null): PointsOnOrder`, `accepted(SalesOrder $order): SalesOrder` (approved by the marketing seat).

- [x] **Step 1: Write the failing tests** (an order of 10 × 150_000: total 1_665_000; value 1_000; 440 points unless said otherwise).
  - `test_points_leave_the_balance_at_once`: 100 → balance 340; `points === 100`, `amount() === 100_000`; the order's total, tax and lines are as before.
  - `test_no_more_than_the_balance_and_no_more_than_the_total`: 441 throws; with 2_000 points, 1_666 throws and 1_665 passes; −1 throws; nothing is written by a refusal.
  - `test_the_soonest_to_expire_are_used_first_and_the_longest_lasting_come_back_first`: lots of 50 (3 months) and 390 (12 months); 100 → rows −50 and −50; then 60 → +40 in the second lot with its own expiry.
  - `test_points_that_come_back_last_at_least_thirty_days`: a lot that expires in 10 days; taken off → expiry today plus 30; a lot already expired gives the same.
  - `test_points_are_used_on_their_last_day_and_not_a_day_later`.
  - `test_the_same_number_again_changes_nothing`: same row count, same approval request.
  - `test_a_number_typed_after_the_value_changed_counts_at_the_new_value`: 100 at 1_000; value 2_000 from the next day; 100 again → `amount() === 200_000`, balance 340.
  - `test_only_an_order_that_waits`: approved, rejected, and entered while Sales Order Approval is off each throw.
  - `test_nothing_while_points_are_off`.
  - `test_whoever_may_edit_the_order_puts_points_on_it_and_then_does_not_approve_it`: a user with View only throws; marketing puts points on → `canApprove` false for marketing, true for the Owner.
  - `test_two_orders_never_use_the_same_points`: 300 on an order in `test`, then 200 on one in `other` throws; 140 passes.
  - `test_two_companies_with_the_same_order_id_keep_their_own_points`.
- [x] **Step 2: Run** `php artisan test --filter=OrderPointsTest`. Expected: FAIL, class not found.
- [x] **Step 3: Implement.**
- [x] **Step 4: Run** the file, then `--filter='Points|SharedCustomers|Compan'`. Expected: PASS.
- [x] **Step 5: Commit** "Staff put a customer's points on an order that waits for approval".

### Task 2: The order's end, and its split

**Files:**
- Create: `PointsDecisions`
- Modify: `OrderPoints` (`decided`, `keepAtMost`, `share`), `OrderSplitter::execute`, `PointsModule::boot`
- Test: `tests/Feature/Client/Points/OrderPointsEndTest.php`

**Interfaces:**
- `PointsDecisions::listen(ApprovalEngine $approvals, string $model, Closure $told): void` registers the standing type of the model again with `$told(Model, ?ApprovalRequest)` after its own `changed`. `PointsModule` stands after `OrdersModule` in `config/client.php`, so Central's types are the ones extended.
- `OrderPoints::decided(SalesOrder $order, ?ApprovalRequest $request): void`, whether points are switched on or off:
  - request no longer the order's current one → throws `RuntimeException` ("`:number` was changed while it was being approved. Look at it again."), which undoes the approval. This check comes first and for every order; the rest is skipped for an order without points and while `OrderSplitter::isExecuting()` (new, static);
  - order now of another customer, or in a foreign currency → everything open comes back (`changed`);
  - waiting → at most `floor(total / value)` stays (`lowered`);
  - rejected → everything open comes back (`rejected`);
  - approved → the points stand.
- `keepAtMost(SalesOrder $order, int $points, string $reason): void`: gives back what is above the number, never what invoices took.
- `share(SalesOrder $order, list<SalesOrder> $pieces): void`, called by `OrderSplitter::execute` after the last piece is approved: each sibling gets `floor(open × its total / all totals)`, written as `GIVEN_BACK` (`split`) on the order and `USED` on the sibling in the same lot with the same expiry and value; then every piece keeps at most its own total.
- `SalesOrder::deleting` → everything comes back (`deleted`).

- [x] **Step 1: Write the failing tests.**
  - `test_a_rejected_order_gives_all_points_back`: balance 440 again; changed and sent again → 0 points on it.
  - `test_a_deleted_order_gives_all_points_back`.
  - `test_an_order_lowered_below_its_points_keeps_what_fits`: 1_600 points; 10 → 5 pieces (832_500) → 832 stay, 768 come back.
  - `test_an_order_changed_after_its_approval_waits_again_with_its_points`: and a new number may be set.
  - `test_an_order_moved_to_another_customer_gives_the_points_back_to_the_first`.
  - `test_approval_fixes_the_points`: `set` afterwards throws; the ledger has no new line.
  - `test_an_order_whose_points_changed_while_it_was_being_approved_is_not_approved`: `set` from inside an `ApprovalDecision::creating` listener → throws, the order still waits.
  - `test_a_split_order_shares_its_points_by_the_totals`: 6 and 4 pieces; 101 points → 61 and 40; balance unchanged by the split; `amount()` of the pieces adds up.
  - `test_points_on_an_order_come_back_also_while_points_are_off`.
- [x] **Step 2: Run** `php artisan test --filter=OrderPointsEndTest`. Expected: FAIL.
- [x] **Step 3: Implement.**
- [x] **Step 4: Run** the file, then `--filter='OrderSplit|SeatApproval|OrderApprovals|Reservation|Approval'`. Expected: PASS.
- [x] **Step 5: Commit** "Points come back when an order is rejected, deleted or lowered, and follow its split".

### Task 3: The points pay the invoice

**Files:**
- Create: the company migration, `config/points.php`, `PointSettlement`, `PointSettlementLine`, `InvoicedOrders`, `PointSettlements`
- Modify: `SettledBlocker`, `SettlementService::hasAllocations`, `SpentPoints::on` (`taken`), `SettledPiece` (`POINTS`), `InvoiceSettlement`, `PointsWatch`, `PointsModule` (`morphMap`, hooks), `ClientServiceProvider` (config), `lang/{en,id}/status.php` (`record.point_settlement`: "Points settlement", "Pelunasan dengan poin")
- Test: `tests/Feature/Client/Points/InvoicePaidWithPointsTest.php`

**Interfaces:**
- `point_settlements`: `id`, `source_type` varchar(40), `source_id` bigint, unique together; `number` (the source's), `customer_id` → customers restrict, `branch_id` null, `trans_date`, `amount` bigint, timestamps. `point_settlement_lines`: `point_settlement_id` cascade, `sales_order_id` → sales_orders restrict, `sales_invoice_id` null → sales_invoices restrict (the invoice, on a return's lines), `points` bigint, `value` bigint, `amount` bigint. Checks: `points > 0`, `amount = points * value`.
- `PointSettlement implements Postable` (`PostsToLedger`), morph name `point_settlement`. For an invoice: debit `PointSettlements::discountAccount()`, credit `Accounts::receivable($customer)`, one allocation on the invoice with `amount`, `discount` 0. For a return the reverse, with `−amount` on the return.
- `PointSettlements::discountAccount(): Account`: `firstOrCreate` on `config('points.discount_account')` (`'4310'`), name `Customer Points Discount`, type Revenue, as `DamagedGoods::lossAccount()`.
- `PointSettlements::follow(SalesInvoice|SalesReturn $document): void`: in a transaction under the customer's points lock, makes the settlement's lines what they should be now; deletes it when there are none; posts it when the document is approved and the posting differs, else withdraws the posting. It never throws for a document that waits. `withdraw(...)`: unposts and deletes. `takenFrom(list<int> $orderIds, ?SalesInvoice $except = null): array<int, int>`. `of(Model $document): ?PointSettlement`. A changed amount is in the activity log on the document: `points_settled`, before and after.
- The lines of an invoice: its orders from `InvoicedOrders::of(SalesInvoice $invoice): list<SalesOrder>` (lines pulled from an order, or from a delivery line pulled from one; the invoice's customer only; by date, then id). Each gives the smaller of its points less what other invoices took, and `floor(left / value)`, where `left` starts at the invoice's balance without this settlement (`SettlementService::balanceExcept`).
- Date: the document's, or today when `PeriodLock::isClosed()` for it.
- When it runs: on `DocumentRevision::created` for a sales invoice, except the revision of a delete (the repository writes it after posting and approval, also when an edit needs no new approval); on every decision, through `PointsDecisions`; on `SalesInvoice::deleting`, `withdraw`. A cost recalculation does neither.
- `SettledBlocker::followedBy(string $paymentType): void` (static list): allocations of these payment types do not lock the document. `hasAllocations(Model $document, array $exceptTypes = []): bool`.
- `InvoiceSettlement` adds a `POINTS` piece dated the invoice's date for what the posted settlement pays; `lowering` counts `POINTS` with `DISCOUNT`. `PointsWatch` works out the invoice again for a `point_settlement` posting.
- `PointsFlow` gains `invoicedFrom(SalesOrder $order, int $qty, string $on, ?string $due = null): SalesInvoice`.

- [x] **Step 1: Write the failing tests** (an accepted order of 10 × 150_000 with 100 points, invoiced in full).
  - `test_the_points_pay_the_invoice_on_its_date`: `paid_amount === 100_000`, balance 1_565_000, status partial; journal 4310 debit 100_000, receivable credit 100_000; the points on the order are all `taken`.
  - `test_the_invoice_its_tax_base_and_its_tax_are_those_without_points`: every amount column equals that of the same invoice without points; so does the faktur pajak export row.
  - `test_an_order_paid_whole_with_points`: 1_665 points → status paid, no receipt; it earns nothing.
  - `test_what_points_paid_does_not_earn`: the rest paid on time → 14 points, not 15.
  - `test_a_down_payment_goes_first`: 1_000 points and 1_000_000 deducted → 665 points pay 665_000.
  - `test_points_pay_in_whole_points`: value 7_000, 237 points → 6_000 open.
  - `test_the_commission_counts_what_points_paid`: basis `payment` → the same commission over the period as for the invoice paid in money.
  - `test_the_credit_check_counts_the_full_order_until_it_is_invoiced`: `openOrders` 1_665_000 before, `exposure` 1_565_000 after.
  - `test_points_alone_do_not_lock_the_invoice_and_a_receipt_does`.
  - `test_an_order_without_points_makes_no_settlement`.
- [x] **Step 2: Run** `php artisan test --filter=InvoicePaidWithPointsTest`. Expected: FAIL.
- [x] **Step 3: Implement.**
- [x] **Step 4: Run** the file, then `--filter='Points|SalesChain|Settlement|Posting|Commission|CreditCheck|PeriodLock|SharedSchema'`. Expected: PASS.
- [x] **Step 5: Commit** "An order's points pay its invoice".

### Task 4: Several invoices, and an invoice that changes

**Files:**
- Modify: `PointSettlements::follow`, `InvoicedOrders` (`isWhole`), `OrderPoints::decided`
- Test: `tests/Feature/Client/Points/InvoicesOfAnOrderTest.php`

**Interfaces:**
- `InvoicedOrders::isWhole(SalesOrder $order): bool`: for every order line, the base quantity on invoices reaches the base quantity ordered.
- After an invoice is followed, and after an order is approved again, each of its orders that `isWhole` keeps only what invoices took (`keepAtMost`, reason `invoiced`).
- A deleted or lowered invoice frees points for the order. The next invoice, or the next save of one, takes them; other open invoices are left alone. Points the shop already got back stay with the shop.

- [x] **Step 1: Write the failing tests** (an order of 10 with 1_000 points).
  - `test_the_first_invoice_takes_what_it_can_and_the_next_the_rest`: 4 pieces (666_000) → 666; 6 pieces → 334.
  - `test_what_no_invoice_needed_comes_back`: the down payment of Task 3 → 335 points back when all goods are invoiced, none while 1 piece is open.
  - `test_a_deleted_invoice_gives_its_points_back_to_the_order`: balance unchanged, `open()` 666, the next invoice takes them.
  - `test_an_invoice_changed_twice_before_the_owner_approves`: Finance lowers it to 5 pieces, then to 3 → no posted settlement, `paid_amount` 0; the Owner approves → 499 points pay 499_000 (total 499_500).
  - `test_a_rejected_invoice_is_not_paid_by_points`.
  - `test_an_invoice_approved_after_its_month_closed_is_paid_on_the_day_of_approval`: and it still counts as paid on its own date.
  - `test_a_down_payment_added_later_goes_before_the_points`.
  - `test_one_invoice_for_two_orders_takes_the_oldest_order_first`.
  - `test_an_order_lowered_to_what_was_invoiced_gives_the_rest_back_once_approved`.
  - `test_a_cost_recalculation_leaves_the_settlement_alone`: a back-dated purchase → same posting id.
- [x] **Step 2: Run** `php artisan test --filter=InvoicesOfAnOrderTest`. Expected: FAIL.
- [x] **Step 3: Implement.**
- [x] **Step 4: Run** the file, then `--filter='Points|OwnerAuthorization|SalesChain|Fulfilment|Recost'`. Expected: PASS.
- [x] **Step 5: Commit** "An order's points follow every invoice made from it".

### Task 5: Returned goods give points back

**Files:**
- Modify: `ReturnedGoods::of` (each row gains `value`), `PointSettlements::follow` (returns), `PointsModule::boot`
- Test: `tests/Feature/Client/Points/ReturnGivesPointsBackTest.php`

**Interfaces:**
- `ReturnedGoods::of()` rows become `array{return: SalesReturn, good_net: int, value: int}`; `value` is what the returned pieces cost on the invoice with tax (`netAmount() + tax_amount` per line, spread as `worth()` does), good, damaged and services alike. `good_net` keeps its meaning: rows are no longer left out when only services came back, and `InvoicePoints::wanted` gives the same as before.
- Points a return gives back, per line of the invoice's settlement, with `V(n)` the sum of `value` over the returns up to this one: `ceil(points × V(n) / invoice total)` less what earlier returns gave, never above the line's points. All lines together never exceed the return's balance without this settlement; what does not fit is left out, whole points.
- The return's settlement carries these lines and the ledger the same number as `GIVEN_BACK` with the return as source (`returned`), both only while the return is approved. When the number for an order changes, the return's rows for it are reversed and written again.
- `follow` runs for a return on its `DocumentRevision::created`, its decisions and `SalesReturn::deleting`; and for the returns of an invoice each time that invoice is followed or withdrawn, so a deleted invoice leaves no line that names it.

- [x] **Step 1: Write the failing tests** (the invoice of 1_665_000 with 340 points).
  - `test_all_goods_returned_give_all_points_back`: 340 points; open credit 1_325_000; 4310 back to 0.
  - `test_part_of_the_goods_gives_its_share`: 2 pieces → 68 points, credit 265_000.
  - `test_single_pieces_add_up_and_never_give_money_for_points`: 333 points; returns of 1 piece → 34, then 33; ten of them → 333.
  - `test_damaged_goods_give_the_points_back_too`: and take none of the earned ones.
  - `test_an_order_paid_whole_with_points_gives_no_credit_in_rupiah`.
  - `test_a_return_from_a_delivery_over_two_invoices`: each invoice's points in its own proportion.
  - `test_a_return_changed_or_deleted_takes_the_points_again`: already used → balance below zero.
  - `test_a_return_that_waits_for_approval_gives_nothing_yet`.
  - `test_points_back_last_at_least_thirty_days`.
  - `test_credit_already_used_leaves_no_points_to_give_back`.
  - `test_the_commission_falls_as_for_a_return_in_money`.
- [x] **Step 2: Run** `php artisan test --filter=ReturnGivesPointsBackTest`. Expected: FAIL.
- [x] **Step 3: Implement.**
- [x] **Step 4: Run** `--filter='Points|ReturnClaim|DamagedReturn|Commission'`. Expected: PASS.
- [x] **Step 5: Commit** "Goods paid with points give the points back when they return".

### Task 6: The nightly check covers used points

**Files:**
- Modify: `OrderPoints` (`drift(): list<array{number: string, ledger: int, documents: int}>`), `LedgerIntegrity::points()`
- Test: `tests/Feature/Client/Points/PointIntegrityTest.php`

- [x] **Step 1: Write the failing tests.** `test_orders_invoices_and_returns_that_agree_are_clean` (split, two invoices, one return); `test_points_left_on_a_rejected_or_deleted_order_are_named`; `test_an_order_whose_invoices_took_more_than_its_points_is_named`; `test_points_left_on_an_order_invoiced_whole_are_named`; `test_an_approved_invoice_whose_points_do_not_pay_it_is_named`; `test_a_return_whose_points_differ_from_its_settlement_is_named`; `test_another_company_s_orders_are_left_to_its_own_sweep`.
- [x] **Steps 2–4:** Run (fail), implement in chunks of 200 orders, run with `--filter='PointIntegrity|Integrity|LaunchReadiness'` (pass).
- [x] **Step 5: Commit** "The nightly check compares used points with orders, invoices and returns".

### Task 7: Pictures for the Owner

No code in the repository. Drawn outside it on the panel's own header, stylesheet and print view, in Indonesian, light and dark, wide and phone.

- [x] **Step 1: Draw** with the spec's figures (order Rp 2.500.000, 440 points, 100 on it):
  1. the order page while it waits: the strip under the order's total with balance, field, amount and what is left to pay; the same strip after approval, without the field;
  2. Order Approvals: the list with the points and what is left to pay, and the approval window;
  3. the invoice page: what points paid and what is open; and an invoice that waits for the Owner;
  4. the printed order and the printed invoice, with the points and what is left to pay under the total;
  5. the "Poin" tab with used and given-back lines.
- [x] **Step 2: Send them and stop.** The Owner approves or changes them. Tasks 8 and 9 follow the approved pictures.

### Task 8: The staff screens

**Files:**
- Create: `OrderPointsStrip`, `resources/views/client/livewire/order-points-strip.blade.php`, `resources/views/client/points/invoice.blade.php`
- Modify: `PointsModule::boot` (render hooks), `OrderApprovals`, `resources/views/client/pages/order-approval-plan.blade.php`, `CustomerPointsTab`, `lang/{en,id}/status.php` (`point_back`: the seven reason codes), `lang/id.json`
- Test: `tests/Feature/Client/Points/OrderPointsScreenTest.php`; modify `CustomerPointsScreenTest`, `OrderApprovalsPageTest`

**Interfaces:**
- The strip hangs on `PanelsRenderHook::PAGE_FOOTER_WIDGETS_BEFORE`, scoped to `EditSalesOrder`; its key holds the order's `updated_at`, so that it reads the order again after each save. `orderId` is a `#[Locked]` property, read through `SalesOrderResource::getEloquentQuery()`.
- Shown with the View right on Customer Points, while points are on or the order has points. The field and the button "Exchange points" (Tukar poin) show only when `set` would accept this user and order. The amount beside the field follows the typing; the server works it out again.
- The invoice page: a read-only row under the same hook, scoped to `EditSalesInvoice`, only when a settlement exists.
- Order Approvals: columns Points and To pay (one query for the page through `SpentPoints::on`), both hidden while no listed order has points; the approval window shows the same.
- The "Poin" tab: a sales order links as an invoice does; lines of one document, day, kind and reason show as one; under a given-back line stands its reason, under a used one who put the points on.

- [x] **Step 1: Write the failing tests.**
  - `test_staff_put_points_on_a_waiting_order_and_read_what_is_left_to_pay`.
  - `test_a_number_above_the_balance_is_refused_with_the_reason`.
  - `test_the_field_is_gone_after_approval_and_for_a_reader`: Finance reads the points, sees no field; calling the action anyway is refused.
  - `test_another_salesperson_s_order_is_not_reached_by_its_id`.
  - `test_a_warehouse_or_purchasing_user_sees_no_points`.
  - `test_nothing_shows_while_points_are_off_and_the_order_has_none`.
  - `test_order_approvals_shows_points_and_what_is_left_to_pay`.
  - `test_the_invoice_page_shows_what_points_paid`.
  - `test_the_history_shows_an_exchange_as_one_line_with_a_link_and_a_reason`.
- [x] **Step 2: Run** the three files. Expected: FAIL.
- [x] **Step 3: Implement** to the approved pictures, with the `impeccable` skill loaded; every colour a token.
- [x] **Step 4: Run** the three files, then `--filter='ScreenRoute|ShellMenu|ModuleToggle|IndonesianTranslation|TranslationGuard|RightsMatrix'`. Open the screens in the browser, light and dark, at 1280 and 390 pixels wide.
- [x] **Step 5: Commit** "Points on the order page, in Order Approvals and on the invoice".

### Task 9: The prints

**Files:**
- Create: `PointsOnPrint`
- Modify: `resources/views/print/document.blade.php` (after the `grand` row: `@foreach ($underTotal ?? [] as $row)`), `PointsModule::boot` (`View::composer('print.document', PointsOnPrint::class)`)
- Test: `tests/Feature/Client/Points/PointsOnPrintTest.php`

**Interfaces:**
- `PointsOnPrint::compose(View $view): void` gives `underTotal`, a `list<array{label: string, amount: string, strong: bool}>`: "Points (100)" with the amount below zero, and "To pay". Only for a sales order or sales invoice with points. An invoice's "To pay" is its total less down payment and points; money received is left out, as today.

- [x] **Step 1: Write the failing tests.** `test_a_printed_order_and_invoice_show_the_points_and_what_is_left_to_pay` (screen and PDF view, both languages); `test_the_invoice_mailed_and_the_one_in_the_portal_show_them_too`; `test_a_document_without_points_prints_as_before` (the same HTML with and without the module's composer); `test_a_print_shows_no_balance` (the shop's balance is nowhere on it).
- [x] **Steps 2–4:** Run (fail), implement to the approved picture, run with `--filter='Print|PointsOnPrint|TaxInvoice'` (pass). Look at one PDF of each.
- [x] **Step 5: Commit** "The printed order and invoice show the points and what is left to pay".

### Task 10: Documents, strings and the whole suite

**Files:**
- Modify: the spec ("Decided while planning stage 2", as the Owner left them; the base edit on `SettlementService`; the status line), `CLAUDE.md` (points pay an invoice; the settlement as the one payment no person records), `docs/ROADMAP.md` (row 13), `docs/standard/_notes/sales.md`, `docs/standard/sales.md`, `lang/id.json`

- [ ] **Step 1: Run** `node tools/i18n/wrap-literals.mjs`, then `node tools/i18n/extract-strings.mjs id`, and translate what is empty.
- [ ] **Step 2: Write the documents.** On the Owner's PC the standard pages are written by hand after a neighbouring screen's section; `StandardDocsTest` on CI is the judge.
- [ ] **Step 3: Run** Pint and the whole suite. Expected: only the failures known on that PC.
- [ ] **Step 4: Commit** "Docs: customer points, stage 2".

## After Task 10
1. One fresh review of the whole branch, with the Review Focus above; its findings are fixed in one pass, each with a test that failed first.
2. Stop for the Owner's sign-off of stage 2. Push and pull request only on the Owner's word, then the merge once its checks pass.

## What stage 2 leaves ready
- **Stage 3, the portal:** `OrderPoints::most` and `of` are what the shop's field needs. `set` gets a sibling for the shop's own exchange, which does not start the approval again and is not staff's change. The portal's order and invoice pages read `SpentPoints::on` and `PointSettlements::of`.
