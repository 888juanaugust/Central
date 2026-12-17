# Drive gaps, round 3: long terms, discount reason, invite from the customer form

## Context
Round 2 (stock hint, salesperson reports, purchasing reports, Owner authorisation) is live on
`main` at `3199f06`. From the Drive re-check, these remain:

- **Item 13. Long payment terms.** Keuangan wants terms of 60, 90 and 120–150 days. The owner
  chose to add **Net 60 and Net 90 only**. A 120–150 day term would freeze a customer before the
  invoice is due (notice at 120, freeze after 150, from delivery), so it is not added.
- **Item 16a. A 10 % discount appeared after typing a quantity.** In the code this comes from data:
  - the customer's own price rule (it can start at a quantity break),
  - the tier's blanket discount,
  - the item's own discount,
  - a discount-category adjustment.

  The owner chose to **show the reason under the line**, so staff see where a discount comes from.
- **Item 16b. The customer form has no "Undang pembeli" button.** Today invitations start only
  from Buyer Accounts.
- **Item 14. Distance category (Kota Besar / Kabupaten).** Leave this as data. The Owner makes
  two price categories with their discounts. No code.
- **Items 1–4.** These need the owner, not code: the Rp8.000.000 opening journal, which system
  keeps the books, the customer data cleanup, and virtual-account payment. Repeat them in the
  final reply.

Three parts, each its own commit: E, F, G. Push fast-forward to `main` and
`claude/keen-edison-2jlmom` after one full green suite.

## E. Net 60 and Net 90
- New `app/Client/Seeders/PaymentTermSeeder.php`, modelled on
  `database/seeders/Defaults/PaymentTermSeeder.php`.
  - It runs `firstOrCreate` by name: `Net 60` (due 60) and `Net 90` (due 90).
  - Both are active, not default, and carry a short memo.
  - It is idempotent.
- `app/Client/Modules/CustomersModule.php::defaultSeeders()` returns it next to `CustomerTypeSeeder`.
- Test `tests/Feature/Client/PaymentTermsTest.php`:
  - The seeder makes both terms, and a second run adds nothing.
  - An invoice on Net 90 is due 90 days after its acceptance (`AgingDate`).
  - Notice and freeze stay at 120 and 150 (`CreditCheck`).
- Guide: the masters chapter names the terms. Appendix `40` gets a live-server step.

## F. Discount reason under a selling line
- **Base edit, named in the spec:** `app/Filament/Support/PricedDocumentForm.php`.
  - Add `noteSellingLinesWith(?Closure)` beside `warnSellingLinesWith`.
  - `amountCell()` renders the warning (`ae-line-warning`, red, as today), then the note
    (`ae-line-note`).
  - In `resources/css/filament/admin/theme.css`, `.ae-line-note` matches the warning's size, uses
    the `--ae-muted` token, and has normal weight. Check both themes.
- New `app/Client/Domain/Pricing/DiscountNote.php`, method `noteFor(Get $get): ?string`.
  - Return null when there is no customer or item, the line discount is 0, the line is pulled
    (`source_line_id`), or the currency is foreign (as in `BelowCost::warningFor`).
  - Compute the base quantity from the unit ratio (`UnitConverter::ratio`), as in
    `BelowCost::warningFor`.
  - Resolve through the `Prices` seam (`CentralPrices::resolve`) for the customer, item, unit,
    date and base quantity. When the resolved discount differs from the line's, the discount was
    typed by hand: no note (`SellingPriceGuard` judges it).
  - Otherwise pick the words by reason:
    - `CustomerDiscount`: "Discount :pct % · customer's own price rule". Add "from :qty :unit"
      (the base unit) when the rule's `min_base_quantity` > 0. This explains "after typing a
      quantity". The rule id comes from the source `customer rule {id}`.
    - `TierDiscount`, discount equal to the price category's `blanket_discount_percent`:
      "Discount :pct % · tier :name".
    - Otherwise, discount equal to `item.default_discount`: "Discount :pct % · the item's own
      discount".
    - Otherwise: "Discount :pct % · discount category :name". This is the customer's
      `discount_price_category_id`, else its price category.
- `app/Client/Modules/OrdersModule.php` registers the note next to the existing warning closure.
- Test `tests/Feature/Client/Pricing/DiscountNoteTest.php`. It feeds a line array, the way
  `StockHint::hint` is tested, or splits `noteFor` into a `note(array $line, …)` that is easy to
  test. Cases:
  - A customer rule from 12 PCS: no note at 11, the note with "from 12 PCS" at 12.
  - A tier blanket discount.
  - The item's own discount.
  - A typed discount gets no note.
  - A pulled line gets no note.
  - Plus one Livewire render of the order create page: the note shows under the amount, and the
    below-cost warning shows beside it.

## G. "Invite a buyer" (Undang pembeli) on the customer form
- **Base edit, named in the spec:** new `app/Filament/Support/RecordPages.php` with
  `addHeaderAction(string $page, Closure $make)` and `headerActions(string $page)`. It is the
  same pattern as `DocumentPages::addHeaderAction`, but keyed by page class.
  - `app/Filament/Resources/Sales/Customers/Pages/EditCustomer.php::getHeaderActions()` spreads
    `RecordPages::headerActions(self::class)` before `PersonalDataAction` and Delete.
- `app/Client/Modules/PortalModule.php::boot()` registers the action for `EditCustomer`.
  - Label "Invite a buyer" (already translated "Undang pembeli").
  - The modal has name, email and phone. They are prefilled from the first `customer_contacts`
    row with an email, else the customer's own name and email.
  - The modal description lists the customer's existing portal logins.
  - It calls `App\Client\Portal\Domain\BuyerAccounts::invite()`.
  - On a `RuntimeException` it shows the "Cannot invite" danger notification, as
    `ManageBuyerAccounts` does. On success it shows "Invitation sent to :email".
  - It is visible when `BuyerAccountResource::canCreate()` and the customer is active.
- Test `tests/Feature/Client/Portal/InviteFromCustomerTest.php` (`Mail::fake`):
  - Livewire on `EditCustomer`: the action creates the `CustomerUser` and queues the invitation.
  - It is hidden for a role without Create on Buyer Accounts.
  - An inactive customer or a used email is refused with the message.
- Docs:
  - Guide `18-portal.md` (also from the customer form) and `11-master` (customer page button).
  - Notes in `docs/standard/_notes/` (customers section), then `php artisan erp:standard`.

## Shared
- The spec `docs/superpowers/specs/2026-12-17-drive-gaps-round-3-design.md` copies this plan and
  names both base edits (`PricedDocumentForm` note slot, `RecordPages`).
- i18n: `node tools/i18n/wrap-literals.mjs`, then `node tools/i18n/extract-strings.mjs id`, then
  Indonesian for new keys in `lang/id.json`.
- Guide screenshots: the discount note on an order line and the invite modal on the customer form,
  demo data only (`tools/guide/capture.mjs`). Then `npm run guide`.

## Verification
- New tests first, red then green. Then the full `php artisan test` in the clean worktree, one run
  at a time.
- `vendor/bin/pint --test`, the guard tests (Translation, Indonesian, StandardDocs, ShellMenu,
  Footprint), `composer audit`, `npm audit`.
- UI on the dev server (`php artisan serve --port 8000`, demo data):
  - The note on a line with a tier discount, light and dark, Indonesian.
  - The invite modal on a customer.
  - `npm run smoke:shell` with the Owner on `en`, then restore `id`.
- CI green on the pushed head (`gh api repos/888juanaugust/Central/commits/<sha>/check-runs`).
- Live steps for the owner:
  - `git pull`, then `deploy/deploy.sh`.
  - `php artisan db:seed --class="App\Client\Seeders\PaymentTermSeeder" --force`.
  - No migration and no new rights.
