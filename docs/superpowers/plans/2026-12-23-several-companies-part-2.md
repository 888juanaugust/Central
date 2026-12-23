# Several companies, part 2: shared customers and combined credit — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One customer record, the same in every company, and one credit check that counts the customer's debt in every company.

**Architecture:** Every company keeps its own `customers`, `customer_contacts` and `customer_addresses` tables. Their ids come from sequences in `shared`. Central's `CustomerMirror` copies each write to every other company's schema in the same transaction, with qualified table names and no change of the open company. Fields that point at a company's own master are matched there by business key; with no match the field is left empty, and the target company's activity log says so. `CreditCheck` sums the figures of every active company through a base seam, `CreditScope`. Central's binding reads each company by changing only the search path for the moment.

**Tech Stack:** Laravel 13, Filament 5, PostgreSQL 16 (sequences in schema `shared`, qualified `company_<slug>.table` names), PHPUnit on `central_test`.

**Spec:** `docs/superpowers/specs/2026-12-23-several-companies-design.md`, the sections "Shared customers" and "Combined credit", and the decisions and builder's calls they rest on. Part 1 (`docs/superpowers/plans/2026-12-23-several-companies.md`) is built on this branch.

## Global Constraints
- PostgreSQL 16 only; migrations are additive; a shipped migration is never edited.
- The base stays the base: every base file edited is named in the spec's "Base edits" (this plan adds `App\Domain\Sales\CreditCheck`, already listed, and its seam `App\Domain\Sales\CreditScope`).
- Invariants 1–9 hold inside each company. A mirrored customer row is a master, not a ledger; nothing here writes a ledger table.
- Every UI string goes through `__()`, with its Indonesian in `lang/id.json`; commit messages say what changed for the product only.
- Customer mail still says Javaindo; the portal stays the home company's.
- Tests run in company `test` (home) with `other` beside it, both migrated and empty of masters.

## Review Focus
- A customer saved by a quiet save (`saveQuietly`: team seats, salesperson, customer-type terms) must still reach every company. Task 1 has a test for each of the three.
- A rename of a category or a payment term in one company must rename the same row elsewhere, not add a second one. Task 2 has a test.
- Two companies drawing a customer number from their own series must not give the same number twice. The counters are kept level on every create. Task 1 has a test.
- The credit check must not count another company's order with the same id as the order being approved. `excludeOrderId` applies to the open company only. Task 5 has a test.
- A contact's birthday is told once, not once per company. `central:birthdays` runs once, in the home company. Task 4 has a test.

---

### Task 1: Customers are one record in every company

**Files:**
- Create: `app/Client/database/shared/2026_12_24_000100_create_customer_sequences.php` (sequences `shared.customer_id_seq`, `shared.customer_contact_id_seq`, `shared.customer_address_id_seq`)
- Create: `app/Client/database/migrations/2026_12_24_000100_share_customer_ids.php` (each company: the three tables' `id` default `nextval('shared.<seq>')`; each sequence `setval` to the greatest id seen so far)
- Create: `app/Client/Domain/Customers/CustomerMirror.php`
- Modify: `app/Client/Domain/Companies/CompaniesServiceProvider.php` (listeners), `app/Client/Domain/Teams/TeamAssigner.php`, `app/Client/Domain/Sales/SalesPeople.php`, `app/Client/Domain/Customers/CustomerTypeTerms.php` (push after the quiet save)
- Test: `tests/Feature/Client/Companies/SharedCustomersTest.php`

**Interfaces:**
- Produces: `CustomerMirror::push(Customer $customer): void` (writes the row and its contacts and addresses to every other company, mapped); `CustomerMirror::remove(Customer $customer): void` (deletes it elsewhere, or throws `App\Domain\Shared\RecordInUse` naming the company and the screen); `CustomerMirror::targets(): Collection<Company>` (every company but the open one); `CustomerMirror::quietly(callable $fn): mixed` (no mirroring inside, for the mirror's own writes and the copy in Task 3).
- Matching, per target schema: `category_id` by `customer_categories.name`; `customer_type_id` by `customer_types.code`; `price_category_id` and `discount_price_category_id` by `price_categories.name`; `discount_category_id` by `discount_categories.name`; `payment_term_id` by `payment_terms.name`; `branch_id` by `branches.code`, else by name; `default_warehouse_id` by `warehouses.name`; `currency_id` by `currencies.code`; `salesman_id` by `employees.user_id` of the source employee's login; the seven account columns by `accounts.no`; `series_id` by `document_series` (`transaction_type`, `name`); `parent_customer_id`, `sales_user_id` and `marketing_user_id` as they are. When nothing matches, the field is left empty and the target gets an audit row `customer_mirrored` with meta `{from: <company name>, unmatched: [columns]}`.
- Counters: on create, for a numbered customer, each target series that matches takes, per `period_key`, the greater of its own `last_value` and the source's.

- [ ] **Step 1: Write the failing tests.** Every test runs in `test`, then reads `company_other.*` tables directly.
  - `test_a_customer_made_in_one_company_is_in_every_company`: same id, number, name, credit limit; `payment_term_id` points at `other`'s payment term of the same name. Make `Net 30` in both first.
  - `test_a_change_and_its_contacts_and_addresses_follow`: rename the customer, add a contact, delete an address. `other` shows the same rows, with the same contact ids.
  - `test_an_unmatched_master_is_left_empty_and_logged_where_it_landed`: a category only `test` has; `other` gets null and a `customer_mirrored` audit row listing `category_id`.
  - `test_quiet_saves_still_reach_every_company`: `TeamAssigner::assign`, `SalesPeople` re-pointing the salesperson, and `CustomerTypeTerms::applyToAll` each leave `other` equal.
  - `test_a_customer_used_in_another_company_is_not_deleted`: an invoice-like row in `company_other.sales_invoices`, or an opening balance there. `SafeDelete::run` returns false, and the message names "Other Company". Both rows are still there.
  - `test_key_data_waits_for_the_owner_before_it_reaches_other_companies`: a Marketing login changes the credit limit. `other` keeps the old limit until the Owner approves the request, then has the new one.
  - `test_two_companies_never_give_one_number_twice`: series `Customer` in both schemas. Create in `test`, then in `other` (open `other`). The second customer's number is the next one.
- [ ] **Step 2: Run** `php artisan test --filter=SharedCustomersTest`. Expected: FAIL, because nothing is mirrored.
- [ ] **Step 3: Implement the migrations and `CustomerMirror`.** Listen to `saved` and `deleted` on `Customer`, `TeamCustomer`, `CustomerContact` and `CustomerAddress`. A child event pushes its customer's children only. Write with `DB::table("{$schema}.customers")->upsert(...)`. Delete the target's children that the source no longer has. A `deleted` customer is removed in each target. A foreign-key refusal there becomes `RecordInUse` with the place "<screen> (<company>)". Check `opening_balances` by `party_type`/`party_id` before deleting. Call `push()` after each of the three quiet saves.
- [ ] **Step 4: Run** the test file and `--filter='Customer|Team|SalesPeople|Import'`. Expected: PASS.
- [ ] **Step 5: Commit** "A customer is the same in every company".

### Task 2: The masters behind a customer's terms are kept alike

**Files:**
- Create: `app/Client/Domain/Customers/TermsMirror.php`
- Modify: `app/Client/Domain/Companies/CompaniesServiceProvider.php`
- Test: `tests/Feature/Client/Companies/SharedCustomersTest.php`

**Interfaces:**
- Produces: `TermsMirror::push(Model $master): void` for `CustomerCategory` (key `name`), `CustomerType` (key `code`), `PriceCategory` (key `name`), `DiscountCategory` (key `name`) and `PaymentTerm` (key `name`). Each is upserted in every other company by its original key, so a rename moves the row. Its own foreign keys are mapped by name, as in Task 1. A delete is not mirrored: a master in use elsewhere stays, and a test says so.
- [ ] **Step 1: Tests.**
  - `test_a_payment_term_made_or_renamed_in_one_company_is_the_same_elsewhere`: `Net 45` → `Net 50`; `other` has one row, named `Net 50`, with the new days.
  - `test_a_customer_type_maps_its_price_category_and_term_by_name`.
- [ ] **Step 2–4:** Run (fail), implement (listeners on `saved` only), run (pass).
- [ ] **Step 5: Commit** "The terms behind a customer are the same in every company".

### Task 3: A new company starts from the home company's customers

**Files:**
- Create: `app/Client/Domain/Customers/CustomerCopy.php`, `app/Client/Console/ShareCustomers.php` (`central:share-customers {--from=} {--overwrite}`)
- Modify: `app/Client/Domain/Companies/CompanyCreator.php` (after the install: copy from the home company), `app/Client/Domain/Companies/CompaniesServiceProvider.php` (command)
- Test: `tests/Feature/Client/Companies/SharedCustomersTest.php`, `tests/Feature/Client/Companies/CreateCompanyTest.php`

**Interfaces:**
- Produces: `CustomerCopy::into(Company $target, Company $from): array{masters: int, customers: int}`. It copies the terms masters (Task 2's upsert), then every customer with its children (Task 1's `push`, aimed at one target), parents before children. A customer already there is left alone unless `$overwrite`. It returns the counts.
- [ ] **Step 1: Tests.**
  - `test_creating_a_company_brings_every_customer_and_its_terms` (`CreateCompanyTest`).
  - `test_share_customers_fills_a_company_that_missed_some` (the command, run twice, adds nothing the second time).
- [ ] **Step 2–4:** Run, implement, run.
- [ ] **Step 5: Commit** "A new company starts with every customer".

### Task 4: A seat counts where its holder works, and a birthday is told once

**Files:**
- Modify: `app/Client/Domain/Teams/TeamAssigner.php` (`holdsSeat`: the holder is in the Sales or Marketing group of the open company; `holdsApprovalSeat`: in its Marketing group, or an administrator), `app/Client/Domain/Companies/CompanySchedule.php` (`central:birthdays` joins `ONCE`)
- Test: `tests/Feature/Client/Companies/SharedCustomersTest.php`, `tests/Feature/Client/Companies/CompanyRunnersTest.php`

- [ ] **Step 1: Tests.**
  - `test_a_marketing_seat_approves_only_where_it_is_marketing`: the seat's holder is Marketing in `test` and Sales in `other`. In `other`, `holdsApprovalSeat` is false and an administrator's is true.
  - `test_birthdays_are_told_once` (the schedule holds `central:birthdays` once, without `--in-company`).
- [ ] **Step 2–4:** Run, implement, run (with `--filter='Seat|Team|OrderApproval|Claim|Schedule|Runners'`).
- [ ] **Step 5: Commit** "A customer's seat counts where its holder works".

### Task 5: Credit counts every company

**Files:**
- Create: `app/Domain/Sales/CreditScope.php` (base: the open company only), `app/Client/Domain/Credit/CompaniesCreditScope.php`, `app/Client/Domain/Credit/CombinedCredit.php`
- Modify: `app/Domain/Sales/CreditCheck.php` (`exposure`, `openOrders`, `oldestUnpaidDays` through the scope), `app/Client/Domain/Companies/CompanyContext.php` (`readIn(Company, callable): mixed`: the search path alone, then back), `app/Client/Domain/Companies/CompaniesServiceProvider.php` (binding), `app/Client/Filament/Pages/OrderApprovals.php` and `app/Client/Portal/Domain/CreditStrip.php` plus its view (name the companies holding debt)
- Test: `tests/Feature/Client/Companies/CombinedCreditTest.php`

**Interfaces:**
- Produces: `CreditScope::each(callable $fn): list<mixed>`. It calls `$fn(bool $here)` once per company counted: the base calls it once, with `true`. Central calls it for each active company, `true` for the open one, inside `readIn`. `CombinedCredit::elsewhere(Customer $customer): list<array{company: string, exposure: int}>`: the debt held by other active companies, non-zero only.
- `CreditCheck`: `exposure` sums; `openOrders` sums and applies `excludeOrderId` only when `$here`; `oldestUnpaidDays` takes the largest. The aging basis and the notice and freeze days stay the open company's.
- [ ] **Step 1: Tests.**
  - `test_exposure_and_open_orders_add_up_every_company`: an invoice in `test` plus an opening balance in `other` (made with `other` open).
  - `test_an_order_with_the_same_id_elsewhere_is_still_counted`.
  - `test_a_freeze_in_one_company_stops_a_sale_in_another_and_lifts_when_it_settles`: an invoice past 150 days in `other`; `assert()` in `test` throws; after its settlement, nothing throws.
  - `test_the_approval_list_names_the_company_holding_debt`.
- [ ] **Step 2–4:** Run, implement, run (with `--filter='Credit|OrderApproval|Portal|Cart|Checkout'`).
- [ ] **Step 5: Commit** "Credit counts the customer's debt in every company".

### Task 6: Docs, strings and the whole suite

**Files:**
- Modify: the spec ("As built in part 2": `CreditCheck`/`CreditScope`, the deviations: unmatched fields left empty, master deletes not mirrored, birthdays once), `CLAUDE.md` (several companies: shared customers, combined credit), `docs/standard/_notes/sales.md` (then `php artisan erp:standard`), `docs/guide/src/` (customers and credit chapters, UC 20.11), `docs/DEPLOY.md` (`central:share-customers`), `lang/id.json`.
- [ ] **Step 1:** Run `node tools/i18n/wrap-literals.mjs`, then `node tools/i18n/extract-strings.mjs id`, and translate what is left.
- [ ] **Step 2:** Run `vendor/bin/pint`, `php artisan erp:standard` and `npm run guide`.
- [ ] **Step 3:** Run `php artisan test`, alone. Expected: every test passes.
- [ ] **Step 4: Commit** "Docs: shared customers and combined credit". Push, then ask for one review of the whole branch.
