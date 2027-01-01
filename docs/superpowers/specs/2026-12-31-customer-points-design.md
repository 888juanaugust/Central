# Customer points

Status: approved by the Owner, 31 Dec 2026; the Owner gave the accountant's confirmation of the four
points under "The books" the same day. All three stages are built (1 Jan 2027); the Owner switches
points on.

## Intent
Sales asked for points for customers: points that add to a shop's discount (REV-013), and points that
are reduced when goods come back in good condition (REV-014). The aim, as we read it, is that a shop
keeps buying here rather than elsewhere, and pays on time.

Points work like airline miles. They belong to the customer's account, not to a company. A shop earns
them when it pays an invoice in full by its due date. After placing a later order, and before marketing
approves it, the shop exchanges points for an amount off that order. The points leave its balance at
once and come back if the order is cancelled. They are never exchanged for goods or money.

Points are close to the promo engine that v1 leaves out. Building them is the Owner's exception to
that rule; the rule stays for everything else, and `CLAUDE.md` and `docs/ROADMAP.md` say so when this
is built.

## Decisions (Owner, 31 Dec 2026)
- **Discount only.** No goods, no money.
- **Exchanged on an order that waits for marketing's approval.** The points are deducted at that moment
  and come back when the order is cancelled. This replaces the earlier choice of using them when
  Finance records the payment.
- **The customer applies for it.**
- **Points are bound to the customer.** It does not matter in which company they were earned or in which
  they are used.
- **The rate and the value are the Owner's settings,** empty at first. Nobody earns until both are
  filled in and points are switched on.
- **Only an invoice paid on time earns.** A giro counts on the day it clears.
- **What a return takes back is a setting.**
- **Points expire after 12 months, and the number of months is a setting.**
- **The salesperson keeps the commission** on the part of an invoice paid with points.

## Rules

### Settings (the Owner's, one set for all companies)
| Setting | At first | Meaning |
|---|---|---|
| Customer points | off | The switch. It refuses to go on while the rate or the value is empty. |
| Purchases for one point (Rp) | empty | Rp 100.000 gives one point for each full Rp 100.000 before tax. |
| One point is worth (Rp) | empty | Rp 1.000 takes Rp 1.000 off what the shop pays. |
| Points taken back on a return (%) | 100 | Of the points the returned goods earned. 100 is exactly those, 150 adds half as a penalty, 0 takes nothing. |
| Points last (months) | 12 | Counted from the day they are earned. |

- Every change starts on a date, today or later, and the earlier settings are kept with their dates.
  Each document uses the settings in force on its own date, so a late entry or a correction gives the
  same points as if it had been made on time.
- **Counts from:** the day points are first switched on. Invoices dated before it never earn.
- An invoice settled while points are off never earns, also after they are switched on again.
- Only the Owner changes them; every change is in the activity log with the old and the new value.

### Earning
- An invoice earns when it is settled in full and nothing was open at the end of its due date, counting:
  - money received by then, a giro from the day it cleared, whatever the company's own giro rule says;
  - a down payment deducted from the invoice;
  - returns dated by then, on whatever later day Finance applies their credit;
  - points used on it, and discounts given on receipts by then.
- One day late earns nothing. Moving the due date after it has passed does not make the invoice on
  time.
- It earns on its value before tax, after discounts. Whatever was settled by points, by a discount on
  the receipt or by a write-off lowers that value in proportion. An invoice for which no money came
  earns nothing.
- Points are whole numbers, rounded down per invoice.
- They are dated the day the invoice became settled. For a return credited later, that is the day of
  the return.
- Opening balances never earn.

### Using, on a waiting order
- The order must be placed and waiting for approval. Not before (the cart), not after marketing
  approved it.
- The shop types how many points it wants to exchange; the amount in rupiah stands beside it. At most
  its balance, and at most the order's total.
- **The points leave the balance at once,** with the value of that day. No other order can use them.
- While the order waits, the shop may change the number or take all points off again.
- The points that expire first are used first.
- Marketing sees the points on the order and what is left to pay, and approves or rejects the order as
  a whole. Approval fixes the points.
- **The points come back** in full when the order is rejected or deleted, and in part when the order
  is lowered below the points on it, or when it ends without everything being invoiced. A rejected
  order that is changed and sent again starts without points.
- Points that come back keep the expiry date they had. When that has passed or is less than 30 days
  away, they last 30 days from the day they come back.
- An order changed after its approval waits again, as today. Its points stay on it and may be changed
  while it waits.
- **Orders the portal does not show.** The portal has Javaindo's orders only, those entered by staff
  included. For an order in another company, or a shop without a portal login, whoever may edit the
  order puts the points on it, at the shop's word. The shop's history names who did it. That person
  does not approve the order, as with any other change to an order.
- In a company where orders need no approval there is no waiting order, so no points are used there.
  Central has the approval on.

### From the order to the invoice
- The order's prices, discounts, tax and total do not change. Under the total stand the points and what
  is left to pay.
- When the order is invoiced, its points pay the invoice up to the invoice's total, on the invoice's
  date. What is left goes to the order's next invoice.
- An order split by warehouse shares its points over the pieces in proportion to their totals, in whole
  points.
- An invoice that is changed or deleted gives its points back to the order, not to the shop, and the
  next invoice takes them.
- The credit check goes on counting the order's full total until the invoice exists.

### Returns
Two things happen, and they are separate.

1. **Points the goods earned** are taken back (REV-014):
   - goods in good condition: the points those goods earned, times the setting, rounded down;
   - damaged goods: nothing;
   - good or damaged is what Purchasing decides on the return claim; for a return entered directly it
     is the warehouse each line goes into (a damaged-goods warehouse means damaged);
   - the order of events does not matter: a return before the invoice is paid gives the same points in
     the end as one after it. An invoice that earns nothing has nothing taken back;
   - when the points were already used, the balance goes below zero and the next points fill it. The
     shop is never billed for it.
2. **Points that paid for the goods** come back as points, not as credit in rupiah, for good and damaged
   goods alike. A shop that returns all goods of an invoice of Rp 2.500.000, paid with 340 points and
   Rp 2.160.000, gets 340 points and a credit of Rp 2.160.000. Without this rule a return would turn
   points into money.

A return made from a delivery is traced to the invoice of that delivery. A return that names neither an
invoice nor a delivery changes no points.

### Commission
With commission counted on the amount actually paid, the part paid with points counts as paid, on the
invoice's date. A return lowers it as today. Commission on the invoiced amount does not change.

### Correcting
Only the Owner adds or removes points by hand, with a reason. It is in the activity log.

## Several companies
The several-companies design keeps every company's data apart, customers excepted. Points become the
second exception, by the Owner's decision above.

- One balance, one history and one set of settings for all companies. Each line names the company and
  the document it comes from.
- The discount is a cost of the company whose order it is used on. The companies settle nothing between
  them, and there is no report of it; the ledger names the company of every line, so one can be made
  later.
- Points earned in a company that is later made inactive stay in the balance.

## What people see

The shop, on its own waiting order in the portal:

```
Pesanan SO-2612-0034                      Menunggu persetujuan
Total pesanan                             Rp 2.500.000
Poin Anda: 440 (senilai Rp 440.000)
Tukar poin   [ 100 ]                     -Rp   100.000   [ Tukar poin ]
Yang dibayar                              Rp 2.400.000
```

The shop, a "Poin" page in the portal and a line on the home:

```
Poin Anda   340   senilai Rp 340.000
200 poin berakhir 14 Nov 2027

14 Nov 2026   Didapat        Javaindo       SI-2610-0021 lunas tepat waktu   +300
14 Des 2026   Didapat        Perusahaan B   SI-2611-0032 lunas tepat waktu   +180
18 Des 2026   Diambil        Perusahaan B   Retur RJ-2612-0004                -40
20 Des 2026   Dipakai        Javaindo       SO-2612-0031                     -100
21 Des 2026   Dikembalikan   Javaindo       SO-2612-0031 ditolak             +100
22 Des 2026   Dipakai        Javaindo       SO-2612-0034                     -100
```

Marketing, in Order Approvals (Persetujuan Pesanan), beside credit and stock:

```
SO-2612-0034   Total Rp 2.500.000   Poin 100 (-Rp 100.000)   Dibayar Rp 2.400.000
```

Staff:
- the points on the order page, with the same field while the order waits;
- a "Poin" tab on the customer page: the balance, what it is worth, and the same history;
- a "Poin Pelanggan" list under Sales: each customer's points, their value, what expires within 30
  days, and the total value of all unused points. That total is the discount still owed to shops. The
  Owner opens the settings from here.

The printed order and invoice, and the invoice in the portal, show the points and what is left to pay
under the total.

Who sees them: whoever may open the customer. Sales and Marketing see their own customers, the Manager
its branches, Finance and the Owner all. Purchasing and Warehouse see none. A document of another
company is named, and opens only for staff assigned to that company, after switching to it.

Points show nowhere while the switch is off. Switched off again, the balances are kept, nothing is
earned or used, points on orders already placed stay on them, and expiry goes on counting.

## The books
- Nothing is posted when points are earned, taken back, put on an order or expire.
- When points pay an invoice: receivable down, and an account of their own, "Diskon Poin Pelanggan",
  beside Sales Discounts, up by the same amount. A return that gives points back posts the reverse. The
  Owner reads on that account what the program costs each company.
- The invoice, its tax base and its VAT do not change.

**For the accountant to confirm before any code:**
1. points are a way of paying, so the VAT and the faktur pajak stay on the full price;
2. unused points are not booked as a debt, only shown as a total;
3. no income tax is to be withheld on the benefit;
4. a company may give the discount for purchases made in another company, with nothing settled between
   the two.

## Approaches
1. **On the waiting order, paying the invoice (chosen).** The shop uses its points when it orders, and
   sees at once what it will pay. The order keeps its prices; the points become a payment when the
   invoice is made. Splitting, part deliveries, the price checks and the tax stay as they are, and
   one point is worth exactly its rupiah.
2. **On the waiting order, lowering the price.** The shop sees the same. But a discount in rupiah is
   lost today when an order is split or invoiced in parts, the checks on discounts need exceptions, the
   salesperson's commission falls, and VAT falls with the price, so a point is worth more or less than
   its rupiah depending on the customer's tax terms.
3. **At payment.** Chosen first, replaced by the Owner: the shop would see the benefit only when it
   pays, and Finance would have to enter it.
4. **Levels.** Points move a shop to a better discount category. Points are never used, which is what
   was asked for.

## How it is built
- A module of its own, `central-points`, in `app/Client`, hidden while the switch is off.
- **In the shared schema** (`app/Client/database/shared`), because every company reads and writes them:
  - the dated settings;
  - **the points ledger,** `customer_point_entries`: customer, company, kind (earned, taken back, used,
    given back, corrected), points with their sign, date, expiry date, the document it comes from, the
    rate or value of the day, who did it, and for a use the earned entry it takes from (one row for
    each).
- The ledger is append-only, guarded by the database as the stock reservations are: a change is written
  as a reversing row and a new one. Corrections of one document's entries show as their net; points used
  and given back show as two lines, as in the sketch.
- Earned and taken-back entries come from documents: posting, changing or deleting an invoice, a receipt
  or a return, and a giro clearing or bouncing, works out again the entries of the invoices it touches
  and writes the difference in the same transaction. Used and given-back entries follow the order. Only
  a correction is entered by a person.
- Balance and expiry are worked out from the ledger for a date; no job expires anything and no balance
  is stored.
- Putting points on an order takes a lock on the order and a lock on the customer's points that all
  companies share, checks the balance, the total and that the order still waits, and works out the
  amount on the server, whatever the browser sent. Marketing's approval takes the same lock, so an order
  is never approved with points that change under it.
- **The points settlement:** a document of Central's own, one per invoice (and per return that gives
  points back), made and withdrawn by Central with the invoice and never edited by a person. It posts
  through the posting service and settles the invoice by an allocation, so `paid` still comes only from
  settlement. Its allocation is an amount, not a discount, so commission counts it with no change to the
  calculation.
- A change of points on an order by staff counts as a change of the order for approval.
- A customer with points entries is kept: the delete is refused in every company, as for one with
  documents.
- The nightly integrity sweep compares each company's entries with what its documents give, and the
  points on each order with its invoices.
- **Base edits:** `SettledBlocker` (`followedBy`: a settlement that follows the invoice by itself does not
  stop the invoice from being changed), with an optional parameter on
  `SettlementService::hasAllocations` that only this blocker passes; `TradeReports`
  (`alsoOnStatement`: a module adds what it settles to the customer statement); and
  `resources/views/print/document.blade.php` (a place for a module's rows under the total).

## Goals
- A shop and the staff see the same balance and can read where each point came from and went.
- A shop uses its points by itself on an order in the portal.
- The Owner sees at any time what unused points are worth and what used points cost each company.
- A mistake in a document, once corrected, corrects the points without anyone touching them.

## Non-goals
- Goods or money for points; points in the cart or on an invoice already issued; vouchers; levels; a
  birthday bonus.
- A portal for companies other than Javaindo; settling between the companies.
- The shop cancelling its own order in the portal: it cannot today, and this does not add it.
- Messages to shops about points earned or about to expire.
- Moving points between shops.
- Points for sales made before the start date.

## Anti-goals (a failure even if it works)
- Points used twice, or used beyond the balance, by two orders at the same time, in one company or in
  two.
- Points lost when an order is rejected, deleted, split, lowered or never invoiced.
- Points turned into money or rupiah credit by a return.
- An invoice's amount or tax changed by points.
- A shop reading a balance that differs from what it can use.
- Anything of another company shown beyond its name, the document number, the date and the points.

## Calls made here, for the Owner to correct
- Points pay the invoice; they do not lower the price, so VAT stays on the full price.
- Points that paid for returned goods come back as points.
- Staff put points on orders the portal does not show.
- The companies settle nothing between them, and there is no report of it.
- The 30 days that points last at least after they come back.
- The shop types points, not rupiah.
- A changed value of a point counts for all unused points from its start date, not for points already on
  an order. The screen says how many unused points it touches before it saves.
- A changed number of months counts for points earned from its start date; an expiry date already shown
  to a shop stays.
- An invoice settled partly by a discount or a write-off still earns, on the rest.
- Points may pay a whole order, and there is no smallest number.
- The history in the portal names the company of each line, so a shop reads there that the companies
  belong together.
- The terms of sale on the public site get a short section on points, in Indonesian, before the switch
  goes on; the Owner approves the text.

## Decided while planning stage 1, for the Owner to correct
1. **A down payment counts from the day it was paid itself.** Central lets an invoice deduct a down
   payment nobody has paid yet; without this rule such an invoice would earn.
2. **Credit from goods returned on another invoice counts as money,** dated the day of that return.
   Credit from the invoice's own returned goods does not: an invoice settled by it alone earns nothing.
3. **Only goods earn.** Shipping and other charges on an invoice give no points.
4. **One screen, "Customer Points", holds the list and the settings.** While points are off only the
   Owner sees it, because that is where they are switched on.
5. **A new change of the settings replaces every planned change that starts on or after its date.** The
   form names what it replaces.
6. **Which date decides:** the rate goes by the invoice's date; the switch and the number of months by
   the day the invoice was settled; the return percentage by the return's date.
7. **Points taken back are never dated before the points were earned.** A return on 1 Nov for an
   invoice paid on 14 Nov takes its points back on 14 Nov.
8. **By hand, the Owner cannot remove more points than the balance.**

## Decided while building stage 1, for the Owner to correct
- **Dates.** A payment or return dated before the invoice counts from the invoice's own date. An invoice
  dated while points were off, but settled while they are on, earns at the rate of its own date, or at
  the rate of the day it was settled when none stood then. A return dated before the first settings
  uses the percentage of the day the invoice was settled.
- **The due date is never before the invoice itself.** The term counts from the delivery, so an invoice
  without a term, or made after its term ran out, is due before its own date; it earns when it is paid
  on its own date.
- **A due date typed wrong** may be put right on the day it was entered, even when it has passed. A day
  later the rule on moving it after it passed holds, and that invoice earns nothing.
- **Services do not earn.** A line whose item is a service (freight, a repair) counts as a charge.
- **Discounts.** A discount given on a down payment's receipt lowers, in proportion, the value of the
  invoice that deducts it.
- **Returns.** Goods returned on a delivery are shared out over the invoices of that delivery, together
  with the returns made on those invoices themselves, by date, so no piece is taken back twice. Above
  100 percent a full return takes back more than the invoice gave.
- **Settings.** A correction needs settings to exist, for the length of its expiry. A change of the
  settings works out again the invoices of active companies only. The settings form opens with today's
  settings and starts today, so saving it replaces what was planned; the form says so. Moved to a later
  date, it also ends what was planned before that date, unless it is entered again; the form says that
  too.
- **The screens.** The totals above the list count the balances above zero; a customer below zero is
  listed with the negative number. The Points tab is hidden while points are off, for the Owner too.
  The history of the settings keeps replaced and ended changes, each with its state.
- **The nightly check** compares the sum of each invoice's points with its documents, not the date or
  expiry of each line. It runs in `central:integrity` and its mail; the Operations screen and Launch
  Readiness show the books only, and a difference in points does not stop the closing of a year.

## Decided while planning stage 2, for the Owner to correct
The Owner approved these without changes on 1 Jan 2027.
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

## Decided while building stage 2, for the Owner to correct
- **Who may put points on an order:** whoever may change that order. A salesperson's own order takes
  them from that salesperson or the Owner; Marketing changes no orders, so it sees the points only. The
  strip on the order page shows to those who may open the order, its customer and Customer Points.
- **An order that is lowered** keeps what its total has room for, also in a company where orders need no
  approval. An approved order that is changed waits again and keeps its points until it is approved,
  even when its invoices did not need them all.
- **Returns** share an invoice's points in the order in which Finance settled them; those settled at
  once, before their invoice, share them by date. A return's points come back on the day of the return,
  or of its invoice when that is later. When the credit of an earlier return was used up, a later one
  still gives its own share only. A return whose month is closed since stays as it is. Goods of an
  invoice that waits for the Owner give back the points kept for it. When a receipt that used a return's
  credit is deleted, or its giro bounces, the credit that comes free is points again as far as points
  paid for the goods.
- **The customer statement** shows what points paid, and what a return gave back, as lines of their own;
  without them its balance would be too high.
- **The screens.** In Order Approvals the points and what is left to pay stand under the total, so that
  the credit beside it stays in view. The order page says who exchanged the points, at what value they
  count when the Owner has changed it since, and why a number is refused while it is typed. A customer
  with nothing to exchange gets a sentence instead of the field. The invoice shows other payments
  beside the points, so that its figures add up. In the history a document is a link only for someone
  who may open it.
- **The prints.** The order and the invoice show the points and what is left to pay; a down payment the
  invoice deducts is taken off first. The receipt for handed-over invoices ("Tanda Terima Faktur")
  says nothing of points; the print of a sales return does since stage 3.
- **The nightly check** names an order that holds more points than its total has room for, fewer than its
  invoices took, or any at all once it is rejected, gone or invoiced whole; an invoice or a return whose
  settlement differs from its lines; a return that gave back other points than its goods and its credit
  give now; and points given back with no settlement behind them. It repairs nothing.

## Decided while building stage 3
The Owner decided the first three on 1 Jan 2027; the rest is for the Owner to correct.
- **The screens of the portal** were built without pictures to approve first.
- **The printed sales return** shows both: the points given back and the credit left in rupiah.
- **The Owner may approve** an order on which the Owner put points, once a salesperson has changed it
  after that, as with any other change to an order.
- **The shop's own exchange does not start the approval again.** The shop is not staff, so nobody's
  approval is its own, and points change neither the credit check nor the total marketing decides on. Of
  an exchange and an approval made at the same moment the first one stands.
- **Typing the same number again changes nothing,** also when the balance fell below zero since because
  goods came back.
- **The shop's history** names the staff who exchanged points for it. Of a correction it shows the points
  and the date, not the reason or the name.
- **After an order is placed** the message offers the exchange when the shop has something to exchange.
  The cart itself says nothing of points.
- **The terms of sale** get their section, "Poin pelanggan", last but one, so that the sections before it
  keep their numbers. It appears by itself when points are on or the day is planned, with the numbers in
  force and those planned, and goes when they are switched off. The version of the terms is the Owner's to
  raise on the Website screen.
- **Changed rules for points** go by the days of the documents (decided in stage 1, number 6), not by the
  version of the terms on the day an order is confirmed. The section on points says so, because section 13
  of the terms says otherwise for everything else.
- **The Points page names the day points started,** since an invoice dated before it never earns.
- **An invoice that points do not pay yet** says in the portal only that the points are kept for it, and
  what would be left to pay. That it waits for the Owner, or was rejected, is for staff to read.

## Tests
- **Earning:** on time, a day late, in parts, by giro cleared before and after the due date, a down
  payment, part paid with points, a receipt discount, a write-off, a return credited late, a due date
  moved after it passed, an opening balance, before the start date, while switched off, rounding.
- **Using:** up to the balance and the order's total, changed and taken off while waiting, refused once
  approved, oldest first, expiry on the day, two orders at once, an approval at the same moment, another
  customer's order refused, a number of points forged by the browser.
- **Coming back:** rejected, deleted, lowered, ended with part not invoiced, sent again after a
  rejection, and the expiry of what comes back.
- **To the invoice:** one invoice, several, a split order, an invoice changed and deleted, an invoice
  smaller than the points, the journal, the tax unchanged, paid status, commission.
- **Returns:** before and after payment, good, damaged and mixed, from an invoice, from a delivery, from
  neither, each value of the setting, a balance below zero, goods paid partly and wholly with points.
- **Companies:** earned in one and used in another, two orders at once in two companies, an inactive
  company, a delete refused, who may open what.
- **The rest:** each setting changed on a date, corrections, rights per role, whoever put the points on
  does not approve, the switch, the ledger guarded against change, and each screen in both languages.

## Stages
1. The ledger, the settings, earning, returns and expiry, with the customer tab and the list. Sign-off.
2. Points on an order by staff, in the approval, paying the invoice, on returns and on the prints.
   Sign-off.
3. The portal: the exchange on a waiting order and the "Poin" page; the terms of sale section and the
   staff guide. Sign-off, then the switch.
