# Selling lines priced again on quantity (customer rules) and on unit

## Context
While typing a selling line (quotation, order, delivery, invoice, return), the form prices the line
again on a quantity or unit change **only when the item has `use_wholesale_price`**. See
`reprice()` in `app/Filament/Support/PricedDocumentForm.php`, called from the quantity and unit
fields' `afterStateUpdated`. Two bugs follow from that:

1. **Customer rules with a quantity break.** `CentralPrices` (`app/Client/Domain/Pricing/CentralPrices.php`)
   applies a customer's own rule (`CustomerPriceRule`, `min_base_quantity`, default 1) by quantity
   for every item. On a non-wholesale item the line keeps the price picked at quantity 1:
   - A discount rule ("10 % from 12") is silently lost.
   - A price rule ("Rp 95.000 from 12") makes `SellingPriceGuard` refuse the save for Sales:
     "priced at …; changing a selling price takes the right".
2. **Unit change.** Switching PCS → KARTON on a non-wholesale item keeps the PCS price. The guard
   then refuses the save for anyone without the change-selling-price right.

The owner asked for both fixes: quantity for customer rules, and unit for every item. Purchase
grids stay as they are. The suggested task card (`task_9bc74891`) is superseded, so dismiss it.

## Approach
**Base edit (named in the spec):** `app/Filament/Support/PricedDocumentForm.php`.
- Add `repriceSellingLinesWhen(?Closure $when)` next to `warnSellingLinesWith` and
  `noteSellingLinesWith`. The closure is `Closure(Item $item, Get $get, string $changed): bool`,
  where `$changed` is `'quantity'` or `'unit'`.
- `reprice()` takes `$changed` and whether the grid is a selling one (`$salesman`). It prices again
  when the item uses wholesale prices (as today), or when the grid is a selling grid and the
  installation's closure says so.
- The quantity and unit fields pass `'quantity'` and `'unit'`.
- Untouched: a pulled line (`source_line_id`) and a grid with no resolver still return early.

**Central:** new `app/Client/Domain/Pricing/LineRepricing.php`, method
`when(Item $item, Get $get, string $changed): bool`.
- `'unit'`: always true. The price per unit follows the unit, and `CentralPrices` scales it by the
  ratio.
- `'quantity'`: true when the customer (`../../customer_id`) has an in-force rule for the item, or a
  blanket rule, with `min_base_quantity > 1`, on the document's date (`../../trans_date`, else
  today). Reuse `CustomerPriceRule::inForce()`. Without such a rule a quantity change keeps the
  line's price, so a price typed by someone with the right is not overwritten.
- `app/Client/Modules/OrdersModule.php` registers it next to the warning and note closures.

The discount note from the last round (`DiscountNote`) then explains the discount as soon as the
quantity reaches the break.

## Tests
`tests/Feature/Client/Pricing/LineRepricingTest.php`: Livewire on `CreateSalesOrder` as the Sales
user, with `OrderFlow`, a published price list version and a non-wholesale item. Follow the
`DiscountNoteTest` setup.
- A discount rule from 12:
  - Quantity 12 sets discount 10, and the note shows.
  - Back to 11 sets it to 0.
- A price rule from 12: quantity 12 sets the unit price to 95.000, and the order saves with no
  guard refusal.
- With no break rule, the Owner types a price, changes the quantity, and the price stays.
- Unit change on a non-wholesale item with a carton unit:
  - PCS → carton sets the price to ratio × the PCS price, and Sales can save.
  - Back to PCS restores the PCS price.
- A pulled line keeps its price on a quantity change.

Existing wholesale tests stay green (they are part of the full suite).

## Docs
- `docs/standard/_notes/sales.md`: the line that says "an item that uses wholesale prices … is
  priced again when the quantity or unit changes" adds that Central prices a selling line again on
  every unit change, and on a quantity change when the customer has a rule that starts at a
  quantity. Then run `php artisan erp:standard`.
- Guide `docs/guide/src/13-pesanan-kas.md`, the Tips at about line 116 on wholesale prices: same
  addition in Indonesian. Then `npm run guide`.
- A short spec, `docs/superpowers/specs/2026-12-17-line-repricing-design.md`: this plan, naming the
  base edit.
- i18n tools: no new UI strings are expected. Run them anyway.

## Verification
- The new test is red before the change and green after.
- Full `php artisan test` in a clean worktree, **with nothing else touching `central_test` while it
  runs**. `vendor/bin/pint --test`.
- UI on the dev server, demo data:
  - Add a temporary customer rule from 12 and type 12 on a normal item: the discount and the note
    appear.
  - Switch a line to KARTON: the price scales.
  - Remove the temporary data after.
- `npm run smoke:shell` with the Owner on `en`, then restore `id`.
- Push fast-forward to `main` and `claude/keen-edison-2jlmom`. CI green.
- Live step: `git pull` and `deploy/deploy.sh` only. No migration, no seed.
