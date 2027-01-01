# Sales

Module group `sales`. 27 screens in the standard menu.

## Behaviours

- The chain is quotation → order → delivery (partial or several) → invoice (from one or several deliveries, or direct) → receipt. Fulfilment status (waiting, partial, processed, closed) is derived from quantities; "Pull" picks open upstream documents of the customer, "Process" opens the next document prefilled.
- Central prices every selling line through one source (customer rules first, always): the customer's own rules on Customer Prices (a price or a discount, for one item or every item, from a quantity, between dates; the item's rule before the blanket one, the highest reached quantity break first), then the tier's rules for the item (the price category's adjustments and item prices), then the tier's blanket discount (a field on the price category, or the item's larger own discount), then the list price of the price list version in force on the document's date, last the base's item price; an item nothing prices is unpriced and its order cannot be approved. At approval every order line is stamped with its reason and the version it came from; the price itself was fixed when the line was saved.
- Prices are typed freely by those with the right; otherwise they come from the customer's price category and the price adjustments in force on the document's date. Discount adjustments come from the customer's discount category (a price category), else their price category. An item that uses wholesale prices takes the highest quantity break its line reaches and is priced again when the quantity or unit changes (Central: every selling line typed by hand is priced again when its unit changes, and when its quantity changes while the customer has a price rule for the item, or a blanket one, that starts at a quantity; otherwise a quantity change keeps the line's price); an item with a minimum sale quantity is not sold below it.
- Receipts propose the payment term's early-payment discount when paid within its discount days (on the open balance, tax included); the same holds for vendor payments. Discounts per line and per document; other charges to any account; tax included or excluded per document.
- The order's approval, when the Sales Order Approval rule is on, follows the approval rules and the credit check: amount limit (open receivables plus open orders), age limit, and the company's freeze days.
- Central: every customer has a team, one sales and one marketing seat (Customer Teams), assigned by an administrator and audited; the sales works in the customer's branch, the marketing sees every branch. An order is approved by the customer's marketing seat or an administrator (Order Approvals); Sales never approves; a customer with no seat yet follows the base's approval rules. Approval under the Sales Order Approval rule reserves the order's goods in their warehouses in the stock reservations ledger (append-only, signed rows); a delivery pulled from the order consumes the hold, a delivery from another warehouse releases it, an unposted delivery gives it back, an edit that reopens the approval releases it, and goods held for other orders never leave. Nothing expires. An order whose goods sit in several warehouses is refused by the ordinary approve button and split from Order Approvals, where the plan is shown first: the home warehouse first, then the branch's other warehouses, then the rest by what they hold; the parent keeps the home share (or moves to the first warehouse that ships, renumbered in that branch), each other warehouse gets a sibling order in its branch (`split_parent_id`), and every piece is approved, credit-checked and reserved in one transaction, or none is.
- Central: money and stock move on two keys. A settlement claim (Settlement Claims) is the customer's sales or marketing seat's word, or the Owner's, that an invoice was paid, in whole or in part, and where, when and how — within the balance, one filed claim per invoice; Finance, never the filer, verifies it into a sales receipt in Finance's name that settles the invoice, or rejects it with a note. A return claim (Return Claims) is the customer's sales or marketing seat's word, or the Owner's, that goods of an invoice come back to a warehouse and why, never more than was invoiced less what came back already; Inventory, never the filer, verifies it into a sales return in Inventory's name — only then does stock move and the customer get the credit. Filing is a view-create-print right; the Update right on the claim's screen is the verifier's key, and the Owner included never verifies what they filed.
- Central: an unpaid invoice older than the notice days (Business Rules; 120 for Central) is told once, by email in the company's language, to the customer and the active sales and marketing seats — the balance, the age and the day the account freezes — each night (`central:debt-notices`); the row is written before the mail, so nothing is sent twice. The freeze (strictly after the freeze days, 150) is the credit check at order approval and lifts the moment the invoice is paid. Collections lists the unpaid invoices a user chases (a seat's own customers, Finance's branch) with age, balance, the aging state, the last contact and the promise, bucketed by what to do today (promised for today, promise missed, overdue with no promise); a contact records how the customer was reached and what came of it; a promise needs a day ahead and moves no money — it is kept when receipts after the contact settle what was promised, missed when the day passes without that. A settlement claim is filed from the same row.
- Central's buyer portal (`/portal`): the company's customers sign in on their own guard with logins staff invite from Buyer Accounts, or with Invite a buyer on the customer's own form (prefilled from its first contact with an email, naming who already signs in; shown for an active customer to whoever may create on Buyer Accounts) (a signed set-password link, valid an hour, used once; deactivated and reactivated by staff; every step on the record). The home offers the last order again with the quantities editable, the open invoices with due dates and balances, and the last orders; above every page sit the free credit, what the buyer owes and what is on order, with a banner naming the day the account freezes, or that it is frozen. The catalogue shows every item on sale with the buyer's own price (ask us when nothing prices it) and whether the company's warehouses have it, as a badge, never a number: a buyer's branch is the admin's choice and goods ship from wherever they sit. The cart keeps lines in the item's units with no price stored; the estimate prices it today from the customer's rules. Checkout makes a sales order awaiting approval in the Portal system user's name with the buyer's login on it, numbered in the customer's branch, every quantity derived from the item and every price from the customer's rules on the server; a frozen account, an unpriced line or an empty cart refuses, and the amount limit is marketing's to judge at approval. Orders and invoices are the buyer's own; the order, the surat jalan and the invoice download as PDF from signed, short-lived links, for approved documents only. Untouched carts are pruned after 90 days. A buyer files a return claim from an approved invoice of their own, within the terms of sale's claim days (three, Monday to Saturday, counted from the acceptance): what is wrong (damaged, short delivered, wrong item sent), the quantity of each line within what may still come back, a note, and one to five photos kept on the private disk. It is a real return claim in the Portal system user's name with the buyer on it, decided by Purchasing's key like any other; the customer's sales and marketing seats are told (the link only to a seat that may open Return Claims), the claim's page shows the buyer and the photos through signed links to staff with the view right, and the portal's Claims page lists the customer's claims with their status.
- Deliveries move stock out at the moving average cost; the invoice moves goods delivered to cost of sales. Down payments carry their own tax and are deducted on the invoice. Returns refer to an invoice (or none), bring goods back and issue a credit automatically; the goods come back at the cost they left with on that invoice, or at the item's last purchase price, as Preferences choose, credited to the item's cost of sales account or a fixed account, and saving a return again re-costs it unless Preferences say to keep its first cost. Invoice exchange records the handing of invoices to the customer for payment scheduling.
- Customers carry billing, shipping and tax addresses, contacts, a category, a price and a discount category, a default salesperson, payment term and discount, tax identity for the tax invoice, credit limits (own or the parent's), and opening receivables.
- Shared customers (Central, several companies): a customer is the same record in every company, with the same ID and number, its contacts and addresses. A save or delete in one company is written to every other company at once, or not at all. Its links to a company's own lists are found there by name (category, customer type by code, price and discount category, payment term), by code (branch, currency), by the login (salesperson), by number (accounts) or by kind and name (number series); with no match the company's default is taken where a new customer form has one (category, price category, payment term, the default branch, the base currency), else the field is left empty, and the receiving company's activity log says so. Customer categories and types, price and discount categories and payment terms are kept alike the same way when saved; each company keeps its own defaults, and a delete stays in its company. A key-data change waits for the Owner where it was made and reaches the other companies once approved. A customer that any company uses (its documents or opening balances) cannot be deleted; the refusal names the company. Customer numbers count on together, so two companies never give one number to two customers. A new company starts with every customer and the terms behind them; `central:share-customers` brings a company level again. Buyer accounts, customer price rules and collection contacts stay with their company. The sales and marketing seats travel with the customer, but a seat counts only in a company where its holder is in Sales or Marketing.
- Combined credit (Central, several companies): the credit check adds up what the customer owes, what is on order and the oldest unpaid invoice in every active company; the notice and freeze days are the open company's Business Rules. A freeze earned in one company stops a sale in every company and lifts the moment that invoice settles. Order Approvals, the order form's credit line and the portal's credit strip name the companies holding the debt. Debt notices stay with the company whose invoice aged.
- Customer import (Central): the template is an .xlsx in the layout of the customer list the previous system exports (Daftar Pelanggan: its headings in its order, then the fields only Central keeps), so that export imports as it stands; its other columns are passed over, "-" is blank, [Semua Cabang] is every branch, Kantor Pusat the head office and C.O.D the 0-day term. A customer category or price category the list has not seen is added for a user who may add one. Each column is also read under its field name, the form's labels in both languages and other common headings (No. Pelanggan, Telepon, Batas Kredit…). An import only adds: a row whose number is already on file (any case), or without a number whose name is, or whose number came earlier in the same file, is not imported and the customer stays as it was; such rows are listed as duplicates, apart from the rows refused. A new number is kept; a row without one takes the series' next free number. A row brings one contact person and one other delivery address. A payment term is found by name or by its days. A credit limit of 0 is no limit. A customer type copies its terms, and the credit columns take "see credit data". A bad cell refuses its whole row, named by row, column and value. The import's result is three notices, each closed by a click: how many were added, the duplicates and the rows refused (the first fifteen of each listed). Vendors and items import the same way: only added, a number or name on file listed as a duplicate.
- A customer's opening balances (the Opening balance tab) are the invoices still open at the data start date. Each is a document of its own: it posts on the data start date (Dr receivable / Cr Opening Balance Equity), keeps its own invoice and due dates for aging, is settled by receipts like an invoice, and is locked once payments are applied to it. Entering one needs the back-date right, and a customer holding any cannot be deleted. `php artisan erp:post-opening-balances` posts rows saved before this release.
- Check-ins, commissions and targets (the Sales extras module) are off by default.
- Central: a check-in carries up to three photos of the visit (JPEG, PNG or WebP), for example from a timestamp camera app; the phone makes each one smaller before it is sent. A saved photo stays, later ones are added below it, and all of them go when the check-in is deleted. The list counts them and opens them with the time each was received, also for staff who only read check-ins; they are kept on the private disk and open through signed links. A photo is optional unless Business Rules asks for one on a new check-in.
- The commission statement (on the Salesman Commissions screen) shows what each salesperson earned in a period: net sales of the invoice lines that name them less their return lines, on the invoice's date or as customers pay (Preferences), each payment counting its share of the invoice. A rule applies when active and in force, covering the salesperson and meeting its requirement (sales value or quantity in a range, or once per quantity block); it pays a percentage of sales or gross profit, or a fixed amount. Commission levels are kept on the rule but not used, as employees carry no level. Nothing is posted.
- A sales target's Progress tab shows, per line, the quantity and net value sold within the target's dates and branch (less returns) for its item, category, salesperson or month, against the target.
- With departments or projects on, quotations, orders, deliveries, invoices, returns, down payments and receipts carry a department and a project on the header and on every line and charge. A line's own wins; a line that names none, and the document's own legs (receivable or payable, tax, down payments), take the header's. A document made from another, or a line pulled from one, keeps its source's tags; the income statement filtered by a department shows its revenue and cost of sales.
- "Discount on the total" is spread over the lines in proportion; each line's revenue, cost, commission and the sales reports are net of its share.
- In a foreign currency (Multiple currencies on and a foreign currency active): a customer's currency opens their documents in it, at the rate on the document's date from the Currencies screen; the rate (and, for VAT, the Minister of Finance's tax rate) can be changed per document. Prices, charges, down payments and receipts are typed in the document's currency and kept beside the rupiah amounts, which are the document's at its rate and are what the ledger, tax and reports read; VAT is computed in rupiah at the tax rate. Lines are pulled only from documents in the same currency, and a document made from another keeps its currency. A receipt settles documents in its own currency only; the receivable leaves at the value it was booked at and the difference to what was received is a realised exchange gain or loss (Preferences → Accounts). A giro in a foreign currency is refused.
- Customer Types (Central) are the kinds of customer (seeded Bengkel, Toko Sparepart, Distributor) and the terms each trades on: a price tier whose adjustments and blanket discount are the type's promo, a payment term for the due days of its invoices, and a credit age limit of its own; the company's notice and freeze days stay the same for every type. Setting or changing a customer's type copies the type's terms onto the customer, overwriting what was there (a blank term on the type leaves the customer's own); "Re-apply type terms" does it again for every customer of the type. Every copy is logged with the values before and after.
- An invoice ages (Central) from the acceptance, the day its goods were delivered to the customer: the date of the surat jalan its lines come from, stamped on the invoice when it is made; goods that left with the invoice itself (straight from an order, or with no order) age from the invoice's own date. The due date is the payment term counted from that day, and the notice, the freeze, the collection desk, the AR aging report and the invoice list's age all count from it.
- Delivery Watch (Central): thirty days after an order was approved (`client.orders.watch_days`), `central:delivery-watch` reports it once, in one morning digest to every active administrator and the customer's marketing seat, by bell and by mail: delivered, partly delivered with the delivery numbers, or not yet delivered and which warehouse holds the goods. Nothing is released; the admin rejects or edits the order. The screen lists every accepted order past the watch days with what became of its goods and when it was reported, and opens an order for someone who may open it; the calendar marks the day an undelivered order crosses the line.
- Prints (Central): the delivery prints as the Surat Jalan (item code, quantity, unit, item name, the expedition and the delivery's note in the box, Collected by / Checked and packed by / Warehouse head signature, who printed it and when; no price; three labelled copies) or as the Surat Pengantar slip (the mark and phone, number and date, Tuan/Toko and the delivery address, the vehicle and its plate, the package counts by kind, the goods, Penerima / Hormat kami); the Invoice Exchange prints as the Tanda Terima Faktur (the invoices handed over, their dates, due dates and amounts, the collect date, Handed over by / Received by). A print layout may name its own template; the base's page stays the default. The warehouse enters the expedition (Ekspedisi, the Shipping Methods master), the vehicle, the plate, the package counts, a note and a goods description at Deliver; the delivery keeps the order's expedition, FOB and ship date. Deliveries number SJ-.
- One page per customer (Central): a saved customer's page carries, after its own tabs, Orders (its sales orders: number, date, approval, status, total), Invoices (its sales invoices: number, date, due date, status, age, total, what is still owed; a status filter), Credit (the limit, what it owes in every company, approved orders not yet invoiced, what is left, the oldest unpaid invoice, and whether it stands good, at notice, over the limit or frozen; only with "see credit data") and Claims (its settlement, return and expense claims in one list). Each lists only what the user may open on that document's own screen, within its branches and seat, loads when opened, and opens a row in its own tab for someone who may open that document (a salesperson reads an invoice's row, and Finance an order's, without a link); the menus stay. A Sales login reads only the customers whose sales seat it holds and the new ones not yet given one; another salesperson's customer is neither listed nor opened. Marketing, Finance, Purchasing and the Owner read every customer of their branches.
- Birthdays (Central): a customer's contact person carries a birth date, personal data under UU PDP, exported with the customer's other data and never mailed to the customer. Three days before and on the day, `central:birthdays` (once, in the home company, since every company holds the same contacts) sends the customer's team and the administrators a bell and a mail, once per contact and year for each; the calendar shows the birthday to whoever may open Customers, within their branches.
- A sale below cost (Central): a selling line whose net price per base unit, after the line's and the document's discount and before tax, is under the moving-average cost of its item at the warehouse it ships from on the document's date shows "Di bawah modal" under its amount as it is typed (with the cost only for a user with the cost right). An order with such a line is approved only by an administrator (the Owner), whoever holds the marketing seat; Order Approvals marks it. An invoice with such a line waits for the Owner's approval unless the line carries the price and discount of an approved order line it comes from; until then it cannot be printed. The Owner's own entry is the Owner's decision: an order the Owner entered or last changed may be approved by its seat, and an invoice the Owner entered or last changed is approved on save.
- Stock under the line (Central): a selling line typed by hand whose quantity, with the document's other lines of the same item at the same warehouse, is more than the free stock there (on hand less what approved orders hold; an order being edited counts its own holds back) shows "Stok bebas 4 PCS di Gudang Jakarta" or "Tidak ada stok bebas di …" under its amount, with what other warehouses have free. Only quantities: no cost, no right needed. A line pulled from an order or a surat jalan, and an item that keeps no stock, say nothing. The order still saves; stock is held when it is approved.
- Where a discount comes from (Central): under a selling line typed by hand whose discount is the one the pricing gives, a plain grey note names its origin: the customer's own price rule (with "from 12 PCS" when the rule starts at a quantity, which is why a discount can appear only once a quantity is typed), the tier's blanket discount with the tier's name, the item's own discount, or the discount category. A discount typed by hand and a pulled line say nothing.
- Salespeople (Central): every active Sales login is a salesperson (Penjual): its employee is found by the link, else by the same email, else made from the login (name, email, first branch, numbered in the employee series), and follows the login's active switch. Assigning a customer's sales seat also makes that seat the customer's salesperson, so the customer's lines default to it; `central:salespeople` (nightly, and after a staff import) links new Sales logins and fills an empty salesperson from the sales seat.
- My Sales (Central): a sales or marketing seat's own receivables and sales, in the four views of the salesperson reports (unpaid invoices, receivable aging, sales invoices, commission per invoice). A sales seat reads the invoices of the customers it sits on within its branches and those naming it on a line; a marketing seat those of the customers it sits on; each reads only its own commission and never cost. The Owner reads every salesperson's, with the filter.
- Manager (Central, REV-003): the head of sales in its branches, a role of its own (`role_key` manager). It reads, and prints, every screen Sales and Marketing read or work on, and holds no other right anywhere, with "see credit data" its only special right: it approves, files, verifies, prices and records nothing, and sees no cost. A salesperson's branch is its team: the Manager reads the customers, documents, claims and collections of its branches (the Owner sets them on the user, as for any login; holding every branch, it heads every salesperson); on My Sales it reads the salespeople of its branches (and those tied to none), with a filter among them and their commission, never their gross profit; the Sales Report shows it its branches' sales with the By salesperson chart. Its home shortcuts start with the Sales Report and My Sales.
- A revised sales invoice (Central): when anyone but the Owner changes a sales invoice after its first save in a way that asks for approval again (date, branch, customer, amount or lines), the invoice waits for the Owner; it cannot be printed or settled until the Owner approves, and no one else may approve it. The revision is asked for by whoever made it, so the Owner who entered the invoice may approve someone else's change. A user who may not delete a posted document has Ask the Owner to delete on the invoice, with a reason; the request goes to Authorization Requests.
- Customer points (Central): a customer earns points on an invoice paid in full by its due date, on the value of its goods before tax and after discounts (a service item earns nothing), in whole points; a giro counts from the day it clears, a down payment from the day it was itself paid, and a discount or write-off on the receipt lowers the value in proportion. One day late earns nothing. An invoice due before its own date may still be paid on that date. A due date changed after it passed does not count, except to correct it on the day it was entered. Goods returned in good condition take back the points they earned, times the Owner's percentage; damaged goods take nothing; a balance may go below zero and the next points fill it. There is one balance for every company, and each line of the history names its company and document; only a document of the open company that the user may read opens from there. Points are worked out from the documents whenever an invoice, a receipt, a giro, a down payment or a return is saved, changed or deleted, and they expire after the number of months in the settings. Customer Points lists each customer with points, what they are worth, what ends within 30 days and the next expiry, for the customers the user may see, each a link to the customer for whoever may open that page; its figures add up the balances above zero. The Owner alone changes the settings there (the switch, the purchases for one point, what a point is worth, the percentage taken back on a return, the months points last): a change starts today or later, replaces every planned change from its date on, and stays in the history. The Points tab on the customer shows the balance and the history, and the Owner corrects a balance there with a reason. Sales and Marketing see their own customers, the Manager its branches, Finance and the Owner all; Purchasing and Warehouse see none. While points are off only the Owner finds the screen and nobody the tab. A customer with a portal login sees and exchanges its points there; staff do it for the others on an order.
- Points on an order (Central): while an order waits for its approval, whoever may change it types on the order page how many of the customer's points to exchange, at the shop's word and after the order is saved; at most the balance, and at most what the order costs. The points leave the balance at once, those that expire first before the others, at the value of that day, and the page shows what is left to pay; prices, discounts, tax and the order's total do not change. Each change starts the approval again and whoever made it does not approve the order. Order Approvals shows the points and what is left to pay under the total and in the approval's window. Once the order is approved the number is fixed. The points come back to the customer when the order is rejected or deleted, in part when its total falls below them or when all its goods are invoiced for less; an order split by warehouse shares them over its pieces by their totals. Points that come back keep their expiry date, or last 30 days when less than that is left. An order in a foreign currency takes no points, and while points are off nobody changes those already on an order.
- Points in the portal (Central): while points are on, the buyer portal has a Points page (the balance, what it is worth, what ends next, the history, and how points work in the numbers of the settings of that day), a line with the balance on the home, and on the page of an order that waits for approval the same field staff have. The shop exchanges points there by itself, changes the number or takes them off until the order is approved; this does not start the approval again, and of an exchange and an approval made at the same moment the first one stands. After an order is placed the message offers the exchange when there is something to exchange. The shop's history names the staff who exchanged points for it, never why the Owner corrected a balance; the staff's history says when the customer did it in the portal. The portal has the main company's orders only. The terms of sale on the public site get a section on points, with the numbers of the settings, from the day the Owner switches points on or plans the day.
- Points on an invoice (Central): an invoice made from an order with points is paid with them on its own date, in whole points, after a down payment it deducts and up to what is left to pay; what it does not need stays on the order for its next invoice. Nobody records this: it is worked out again whenever the invoice or its order changes, it does not stop the invoice from being changed or deleted, and for an invoice that waits for the Owner the points are only kept. The books move the amount from the receivable to Customer Points Discount (4310), and the customer statement shows it as a line of its own. The part paid with points counts for paying on time and for the salesperson's commission, and earns no new points. Goods that come back from such an invoice give back points in proportion, rounded up, and the rest as credit in rupiah. The invoice page, the invoice in the portal, and the printed order and invoice show the points and what is left to pay under the total; a printed sales return shows the points given back and what is left as credit.

## Screens

- [Order Approvals](#order-approvals)
- [Delivery Watch](#delivery-watch)
- [Settlement Claims](#settlement-claims)
- [Collections](#collections)
- [Customer Points](#customer-points)
- [Return Claims](#return-claims)
- [My Sales](#my-sales) (not reproduced)
- [Sales Quotations](#sales-quotations)
- [Sales Orders](#sales-orders)
- [Delivery Orders](#delivery-orders)
- [Sales Down Payments](#sales-down-payments)
- [Sales Invoices](#sales-invoices)
- [Sales Receipts](#sales-receipts)
- [Sales Returns](#sales-returns)
- [Invoice Exchanges](#invoice-exchanges)
- [Customer Categories](#customer-categories)
- [Price Categories](#price-categories)
- [Customers](#customers)
- [Price & Discount Adjustments](#price-discount-adjustments)
- [Salesman Commissions](#salesman-commissions)
- [Sales Targets](#sales-targets)
- [e-Commerce Links](#e-commerce-links) (not reproduced)
- [Check-ins](#check-ins)
- [Customer Prices](#customer-prices)
- [Customer Types](#customer-types)
- [Customer Teams](#customer-teams)
- [Buyer Accounts](#buyer-accounts)

## Order Approvals

Menu key `client__order-approvals` · module `central-orders`

### List

**Columns:** Customer · Order No. · Date · Branch · Total · Free credit · Price · Stock

**Actions:** Approve · Reject · Open order

## Delivery Watch

Menu key `client__delivery-watch` · module `central-orders`

### List

**Columns:** Number · Customer · Accepted on · Age (days) · Goods · Delivered / ordered · Held in · Reported on

**Filters:** Goods

**Actions:** Open order

## Settlement Claims

Menu key `client__settlement-claims` · module `central-claims`

### List

**Columns:** Invoice · Customer · Amount · Filed by · Filed · Status · Decided by

**Filters:** Status

**Actions:** Open claim

### Form

**Section: The invoice**

| Field | Column | Type | Required |
|---|---|---|---|
| Customer | `customer_id` | select | yes |
| Invoice | `sales_invoice_id` | select | yes |
| Amount received | `amount` | number | yes |
| How the money was handed over | `account` | textarea | yes |

## Collections

Menu key `client__collections` · module `central-collections`

### List

**Columns:** Customer · Invoice · Date · Due · Age · Balance · Aging · To do · Last contact · Promise · Giro in hand

**Filters:** To do

**Actions:** Record contact · History · File a settlement claim

## Customer Points

Menu key `client__customer-points` · module `central-points`

### List

**Columns:** Customer · Points · Worth · Ends within 30 days · Next expiry

## Return Claims

Menu key `client__return-claims` · module `central-claims`

### List

**Columns:** Invoice · Customer · Warehouse · Lines · Reason · Filed by · Filed · Status

**Filters:** Status

**Actions:** Open claim

### Form

**Section: The invoice**

| Field | Column | Type | Required |
|---|---|---|---|
| Customer | `customer_id` | select | yes |
| Invoice | `sales_invoice_id` | select | yes |
| Back to warehouse | `warehouse_id` | select | yes |
| Reason | `reason` | textarea | yes |

**Section: What comes back**

**Line grid "Lines":** Invoice line · Quantity · Condition

## My Sales

Menu key `client__my-sales` · module `central-salespeople`

Not reproduced: a vendor service of the original product.

## Sales Quotations

Menu key `customer__sales-quotation` · module `sales`

### List

**Columns:** Number · Date · Customer · Notes · Status · Total · Approval

**Filters:** Trans date · Ordered by · Printed

**Actions:** Approve · Reject · Edit · Create order · Print

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Ordered by | `customer_id` | select | yes |
| Date | `trans_date` | date | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Number format | `series_id` | select |  |
| Number | `number` | text |  |
| Currency | `currency_id` | select |  |
| Rate | `exchange_rate` | number |  |
| Tax rate (KMK) | `tax_exchange_rate` | number |  |

#### Tab: Line items

**Line grid "Line items":** Item · Quantity · Unit · Unit price · Disc % · Amount · Tax · Salesperson · Processed · Department · Project · Memo

| Field | Column | Type | Required |
|---|---|---|---|
| Total | `totals` | computed |  |

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Payment term | `payment_term_id` | select |  |
| Branch | `branch_id` | select |  |
| Department | `department_id` | select |  |
| Project | `project_id` | select |  |
| Address | `to_address` | textarea |  |
| Notes | `description` | textarea |  |
| Taxable | `taxable` | toggle |  |
| Prices include tax | `inclusive_tax` | toggle |  |
| Discount on the total (%) | `discount_percent` | number |  |

#### Tab: Other charges

**Line grid "Other charges":** Charge · Amount · Department · Project · Description

## Sales Orders

Menu key `customer__sales-order` · module `sales`

### List

**Columns:** Number · Date · Customer · Notes · Approval · Status · Total

**Filters:** Trans date · Ordered by · Approval · Printed

**Actions:** Edit · Approve · Reject · Deliver · Invoice · Print

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Ordered by | `customer_id` | select | yes |
| Date | `trans_date` | date | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Order No. format | `series_id` | select |  |
| Order No. | `number` | text |  |
| Currency | `currency_id` | select |  |
| Rate | `exchange_rate` | number |  |
| Tax rate (KMK) | `tax_exchange_rate` | number |  |

#### Tab: Line items

**Line grid "Line items":** Item · Quantity · Unit · Unit price · Disc % · Amount · Tax · Warehouse · Salesperson · Processed · Department · Project · Memo

| Field | Column | Type | Required |
|---|---|---|---|
| Total | `totals` | computed |  |

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Payment term | `payment_term_id` | select |  |
| PO number | `po_number` | text |  |
| Branch | `branch_id` | select |  |
| Department | `department_id` | select |  |
| Project | `project_id` | select |  |
| Address | `to_address` | textarea |  |
| Notes | `description` | textarea |  |
| Taxable | `taxable` | toggle |  |
| Prices include tax | `inclusive_tax` | toggle |  |
| Discount on the total (%) | `discount_percent` | number |  |
| Ship date | `ship_date` | date |  |
| Shipping method | `shipment_id` | select |  |
| FOB | `fob_id` | select |  |

#### Tab: Other charges

**Line grid "Other charges":** Charge · Amount · Department · Project · Description

**Actions:** Pull from quotations

## Delivery Orders

Menu key `customer__delivery-order` · module `sales`

### List

**Columns:** Number · Date · Customer · Shipping method · Notes · Status · Approval

**Filters:** Trans date · Ship to · Shipping method

**Actions:** Approve · Reject · Edit · Invoice · Print

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Ship to | `customer_id` | select | yes |
| Date | `trans_date` | date | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Delivery No. format | `series_id` | select |  |
| Delivery No. | `number` | text |  |
| Shipping method | `shipment_id` | select |  |
| Currency | `currency_id` | select |  |
| Rate | `exchange_rate` | number |  |
| Tax rate (KMK) | `tax_exchange_rate` | number |  |

#### Tab: Line items

**Line grid "Line items":** Item · Quantity · Unit · Warehouse · Salesperson · Processed · Department · Project · Memo

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Branch | `branch_id` | select |  |
| Department | `department_id` | select |  |
| Project | `project_id` | select |  |
| PO number | `po_number` | text |  |
| FOB | `fob_id` | select |  |
| Address | `to_address` | textarea |  |
| Notes | `description` | textarea |  |

**Actions:** Pull from orders

## Sales Down Payments

Menu key `customer__sales-downpayment` · module `sales`

### List

**Columns:** Number · Date · Customer · Notes · Status · Age (days) · Total

**Filters:** Trans date · Customer · Printed

**Actions:** Edit · Receive payment

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Customer | `customer_id` | select | yes |
| Date | `trans_date` | date | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Invoice No. format | `series_id` | select |  |
| Invoice No. | `number` | text |  |
| Currency | `currency_id` | select |  |
| Rate | `exchange_rate` | number |  |
| Tax rate (KMK) | `tax_exchange_rate` | number |  |

#### Tab: Down payment

| Field | Column | Type | Required |
|---|---|---|---|
| Down payment | `amount` | number | yes |
| PO number | `po_number` | text |  |
| Tax | `tax_code_id` | select |  |
| Taxable | `taxable` | toggle |  |
| Prices include tax | `inclusive_tax` | toggle |  |

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Branch | `branch_id` | select |  |
| Department | `department_id` | select |  |
| Project | `project_id` | select |  |
| Payment term | `payment_term_id` | select |  |
| Address | `to_address` | textarea |  |
| Notes | `description` | textarea |  |

#### Tab: Payment info

| Field | Column | Type | Required |
|---|---|---|---|
| Paid | `paid` | computed |  |
| Deducted on invoices | `used` | computed |  |

## Sales Invoices

Menu key `customer__sales-invoice` · module `sales`

### List

**Columns:** Number · Date · Customer · Notes · Status · Age (days) · Total · NSFP · Printed · Approval

**Filters:** Trans date · Customer · Printed

**Actions:** Approve · Reject · Edit · Receive payment · Print

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Customer | `customer_id` | select | yes |
| Date | `trans_date` | date | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Invoice No. format | `series_id` | select |  |
| Invoice No. | `number` | text |  |
| Currency | `currency_id` | select |  |
| Rate | `exchange_rate` | number |  |
| Tax rate (KMK) | `tax_exchange_rate` | number |  |

#### Tab: Line items

**Line grid "Line items":** Item · Quantity · Unit · Unit price · Disc % · Amount · Tax · Warehouse · Salesperson · Department · Project · Memo

| Field | Column | Type | Required |
|---|---|---|---|
| Total | `totals` | computed |  |

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Payment term | `payment_term_id` | select |  |
| PO number | `po_number` | text |  |
| Due date | `due_date` | date |  |
| Tax invoice serial (NSFP) | `nsfp` | text |  |
| Branch | `branch_id` | select |  |
| Department | `department_id` | select |  |
| Project | `project_id` | select |  |
| Address | `to_address` | textarea |  |
| Notes | `description` | textarea |  |
| Taxable | `taxable` | toggle |  |
| Prices include tax | `inclusive_tax` | toggle |  |
| Discount on the total (%) | `discount_percent` | number |  |
| Ship date | `ship_date` | date |  |
| Shipping method | `shipment_id` | select |  |
| FOB | `fob_id` | select |  |

#### Tab: Other charges

**Line grid "Other charges":** Charge · Amount · Department · Project · Description

#### Tab: Down payments

**Line grid "Down payments":** Down payment · Amount deducted

#### Tab: Payment info

| Field | Column | Type | Required |
|---|---|---|---|
| Tax invoice emails | `tax_invoice_mails` | computed |  |
| Paid | `paid` | computed |  |

**Actions:** Pull from deliveries · Pull from orders

## Sales Receipts

Menu key `customer__sales-receipt` · module `sales`

### List

**Columns:** Number · Date · Cheque No. · Cheque date · Customer · Bank · Notes · Credit used · Giro · Amount received

**Filters:** Trans date · Cheque date · Method · Bank · Received from

**Actions:** Edit · Giro cleared · Giro bounced · Print

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Received from | `customer_id` | select | yes |
| Bank | `bank_account_id` | select | yes |
| Payment method | `payment_method` | select | yes |
| Payment date | `trans_date` | date | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Voucher No. format | `series_id` | select |  |
| Voucher No. | `number` | text |  |
| Amount received | `amount_preview` | computed |  |
| Currency | `currency_id` | select |  |
| Rate | `exchange_rate` | number |  |
| Use credit notes | `use_credit` | toggle |  |
| Cheque / giro No. | `cheque_no` | text |  |
| Cheque date | `cheque_date` | date |  |

#### Tab: Invoices

**Line grid "Line items":** Invoice · Invoice date · Invoice total · Open balance · Pay · Discount · Discount account

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Branch | `branch_id` | select |  |
| Department | `department_id` | select |  |
| Project | `project_id` | select |  |
| Notes | `description` | textarea |  |

**Actions:** Pull every open document

## Sales Returns

Menu key `customer__sales-return` · module `sales`

### List

**Columns:** Number · Date · Customer · Return from · Notes · Credit used · Total · Approval

**Filters:** Trans date · Customer · Return from · Printed

**Actions:** Approve · Reject · Edit · Print

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Customer | `customer_id` | select | yes |
| Date | `trans_date` | date | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Return No. format | `series_id` | select |  |
| Return No. | `number` | text |  |
| Return from | `return_type` | select | yes |
| Document | `source_key` | select |  |
| Currency | `currency_id` | select |  |
| Rate | `exchange_rate` | number |  |
| Tax rate (KMK) | `tax_exchange_rate` | number |  |

#### Tab: Line items

**Line grid "Line items":** Item · Quantity · Unit · Unit price · Disc % · Amount · Tax · Warehouse · Salesperson · Department · Project · Memo

| Field | Column | Type | Required |
|---|---|---|---|
| Total | `totals` | computed |  |

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Branch | `branch_id` | select |  |
| Department | `department_id` | select |  |
| Project | `project_id` | select |  |
| Address | `to_address` | textarea |  |
| Notes | `description` | textarea |  |
| Taxable | `taxable` | toggle |  |
| Prices include tax | `inclusive_tax` | toggle |  |
| Discount on the total (%) | `discount_percent` | number |  |

#### Tab: Other charges

**Line grid "Other charges":** Charge · Amount · Department · Project · Description

**Actions:** Pull the lines of the document

## Invoice Exchanges

Menu key `customer__exchange-invoice` · module `sales`

### List

**Columns:** Customer · Date · Exchange date · Number · Status · Invoice total

**Filters:** Trans date · Collect date · Customer

**Actions:** Print · Edit

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Customer | `customer_id` | select | yes |
| Date | `trans_date` | date | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Number format | `series_id` | select |  |
| Number | `number` | text |  |
| Exchange date | `collect_date` | date | yes |
| Due date | `due_date` | date | yes |

#### Tab: Invoices

**Line grid "Line items":** Invoice · Invoice date · Due

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Notes | `description` | textarea |  |

## Customer Categories

Menu key `customer__customer-category` · module `sales`

### List

**Columns:** Category name · Default

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Category name | `name` | text | yes |
| Sub-category of | `parent_id` | select |  |
| Default category | `is_default` | toggle |  |

## Price Categories

Menu key `customer__price-category` · module `sales`

### List

**Columns:** Notes · Category name · Discount (%) · Default

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Category name | `name` | text | yes |
| Notes | `notes` | textarea |  |
| Discount on every item (%) | `blanket_discount_percent` | number |  |
| Default level | `is_default` | toggle |  |

## Customers

Menu key `customer__customer` · module `sales`

### List

**Columns:** Name · Primary contact · Customer ID · Discount · Credit limit · Credit left · Category · Customer type · Price category · Discount category · Tax address · Branch · Address · Payment term

**Filters:** Active · Category · Branch

**Actions:** Edit · Delete

### Form

**Section: General**

| Field | Column | Type | Required |
|---|---|---|---|
| Name | `name` | text | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Customer ID format | `series_id` | select |  |
| Customer ID | `number` | text |  |
| Category | `category_id` | select |  |
| Work phone | `work_phone` | text |  |
| Mobile | `mobile_phone` | text |  |
| WhatsApp | `whatsapp` | text |  |
| Email | `email` | text |  |
| Fax | `fax` | text |  |
| Website | `website` | text |  |
| Used in branch | `branch_id` | select |  |
| Active | `is_active` | toggle |  |

#### Tab: Billing address

**Fieldset: Billing address**

| Field | Column | Type | Required |
|---|---|---|---|
| Street | `bill_street` | textarea |  |
| City | `bill_city` | text |  |
| Postcode | `bill_zip_code` | text |  |
| Province | `bill_province` | text |  |
| Country | `bill_country` | text |  |

#### Tab: Contacts

**Line grid "Contacts":** Full name · Position · Email · Mobile · Birthday

#### Tab: Shipping

| Field | Column | Type | Required |
|---|---|---|---|
| Same as the billing address | `ship_same_as_bill` | toggle |  |

**Fieldset: Shipping address**

| Field | Column | Type | Required |
|---|---|---|---|
| Street | `ship_street` | textarea |  |
| City | `ship_city` | text |  |
| Postcode | `ship_zip_code` | text |  |
| Province | `ship_province` | text |  |
| Country | `ship_country` | text |  |

**Line grid "Other delivery addresses":** Address

#### Tab: Sales

| Field | Column | Type | Required |
|---|---|---|---|
| Customer type | `customer_type_id` | select |  |
| Price category | `price_category_id` | select |  |
| Discount category | `discount_price_category_id` | select |  |
| Default salesperson | `salesman_id` | select |  |
| Payment term | `payment_term_id` | select |  |
| Default discount (%) | `default_sales_disc` | number |  |
| Currency | `currency_id` | select |  |
| Default invoice description | `default_invoice_desc` | text |  |

**Fieldset: Accounts**

| Field | Column | Type | Required |
|---|---|---|---|
| Receivable | `receivable_account_id` | select |  |
| Down payments | `down_payment_account_id` | select |  |
| Sales | `sales_account_id` | select |  |
| Item discounts | `item_discount_account_id` | select |  |
| Cost of goods sold | `cogs_account_id` | select |  |
| Sales returns | `sales_return_account_id` | select |  |
| Sales discounts | `sales_discount_account_id` | select |  |

#### Tab: Tax

| Field | Column | Type | Required |
|---|---|---|---|
| Invoice totals include tax by default | `default_inc_tax` | toggle |  |
| Tax ID type | `wp_type` | select |  |
| Tax ID number | `wp_number` | text |  |
| Taxpayer name | `wp_name` | text |  |
| Business location ID (NITKU) | `nitku` | text |  |
| Country code | `country_tax_code` | text |  |
| Transaction type | `document_code` | select |  |
| Tax invoices go to | `tax_invoice_email` | text |  |
| Tax address is the billing address | `tax_same_as_bill` | toggle |  |

**Fieldset: Tax address**

| Field | Column | Type | Required |
|---|---|---|---|
| Street | `tax_street` | textarea |  |
| City | `tax_city` | text |  |
| Postcode | `tax_zip_code` | text |  |
| Province | `tax_province` | text |  |
| Country | `tax_country` | text |  |

#### Tab: Opening balance

**Line grid "Opening balances":** Invoice date · Due date · Amount · Payment term · Number · Description · Open

#### Tab: Other

**Fieldset: Credit limit**

| Field | Column | Type | Required |
|---|---|---|---|
| Credit limit | `credit_limit_mode` | radio |  |
| Parent customer | `parent_customer_id` | select |  |
| Block when an invoice is older than | `credit_limit_age_enabled` | toggle |  |
| days | `credit_limit_age_days` | number |  |
| Block when receivables and open orders exceed | `credit_limit_amount_enabled` | toggle |  |
| amount | `credit_limit_amount` | number |  |

| Field | Column | Type | Required |
|---|---|---|---|
| Default warehouse | `default_warehouse_id` | select |  |
| Notes | `notes` | textarea |  |

#### Tab: Orders

**Embedded list:** Customer Orders

#### Tab: Invoices

**Embedded list:** Customer Invoices

#### Tab: Credit

**Embedded list:** Customer Credit

#### Tab: Points

**Embedded list:** Customer Points Tab

#### Tab: Claims

**Embedded list:** Customer Claims

## Price & Discount Adjustments

Menu key `inventory__sellingprice-adjustment` · module `sales`

### List

**Columns:** Number · Effective from · Price category · Notes · Ends on · Adjustment type · Active

**Filters:** Trans date · Active · Price category · Adjustment type

**Actions:** Edit

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Price category | `price_category_id` | select | yes |
| Adjustment type | `sales_adjustment_type` | select | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Number format | `series_id` | select |  |
| Number | `number` | text |  |
| Effective from | `trans_date` | date | yes |
| Ends on | `end_date` | date |  |
| Active | `is_active` | toggle |  |

#### Tab: Line items

**Line grid "Line items":** Item · Unit · From quantity · New value

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Notes | `description` | textarea |  |

## Salesman Commissions

Menu key `company__salesman-commission` · module `sales-extras` · switched by Preferences → Features → Sales extras: check-ins, commissions, targets

### List

**Columns:** Notes · Rule name · In force · Gain · Active

**Filters:** Active

**Actions:** Edit · Delete

### Form

#### Tab: Commission

| Field | Column | Type | Required |
|---|---|---|---|
| Rule name | `name` | text | yes |
| In force | `active_period` | radio |  |
| From | `from_date` | date |  |
| Until | `to_date` | date |  |
| Salespeople | `salesman_scope` | radio |  |
| Chosen salespeople | `salesmen` | checkbox list |  |
| Applies to levels | `levels` | checkbox list |  |

**Fieldset: Requirement**

| Field | Column | Type | Required |
|---|---|---|---|
| Requirement | `requirement` | radio |  |
| From | `requirement_from` | number |  |
| To | `requirement_to` | number |  |
| Per quantity | `requirement_qty` | number |  |

**Fieldset: Gain**

| Field | Column | Type | Required |
|---|---|---|---|
| Commission is | `gain_type` | select | yes |
| Percent | `gain_value` | number | yes |
| Amount (Rp) | `gain_amount` | number | yes |
| % of | `gain_basis` | select |  |

#### Tab: Other

| Field | Column | Type | Required |
|---|---|---|---|
| Notes | `notes` | textarea |  |
| Active | `is_active` | toggle |  |

## Sales Targets

Menu key `budget-target__sales-target` · module `sales-extras` · switched by Preferences → Features → Sales extras: check-ins, commissions, targets

### List

**Columns:** From · Until · Year · Target name · Branch · Target type

**Filters:** Target type

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Target name | `name` | text | yes |
| Target type | `target_type` | select | yes |
| Branch sales | `branch_id` | select |  |
| From | `from_date` | date |  |
| Until | `to_date` | date | yes |

#### Tab: Targets

**Line grid "Line items":** For · Quantity · Value

#### Tab: Progress

| Field | Column | Type | Required |
|---|---|---|---|
| Progress | `progress` | computed |  |

#### Tab: Notes

| Field | Column | Type | Required |
|---|---|---|---|
| Notes | `notes` | textarea |  |
| Analyst | `analyst_name` | text |  |

## e-Commerce Links

Menu key `customer__ecommerce-setting` · module `sales`

Not reproduced: a vendor service of the original product.

## Check-ins

Menu key `customer__sales-check-in` · module `sales-extras` · switched by Preferences → Features → Sales extras: check-ins, commissions, targets

### List

**Columns:** Date · Number · Customer (at check-in) · Salesperson · Transaction · Location · Photos

**Filters:** Trans date · Salesperson

**Actions:** Edit · Take an order

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Checked in at | `checked_in_at` | date and time | yes |
| Enter the number by hand | `manual_number` | toggle |  |
| Number format | `series_id` | select |  |
| Number | `number` | text |  |
| Customer | `customer_id` | select |  |
| Customer name at check-in | `customer_name` | text | yes |
| Salesperson | `salesman_id` | select | yes |
| Order taken | `sales_order_id` | select |  |
| Latitude | `latitude` | number |  |
| Longitude | `longitude` | number |  |
| Notes | `notes` | textarea |  |
| Saved photos | `saved_photos` | computed |  |
| Photos of the visit | `photos` | file |  |

## Customer Prices

Menu key `client__customer-prices` · module `central-price-list`

### List

**Columns:** Customer · Item · From qty · Price · Discount (%) · Effective from · Effective until · Reason · Active

**Filters:** Customer · Active

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Customer | `customer_id` | select | yes |
| Item | `item_id` | select |  |
| From quantity (base units) | `min_base_quantity` | number | yes |
| Price per base unit | `price` | number |  |
| Discount (%) | `discount_percent` | number |  |
| Effective from | `effective_from` | date |  |
| Effective until | `effective_until` | date |  |
| Reason | `reason` | text | yes |
| Active | `is_active` | toggle |  |

## Customer Types

Menu key `client__customer-types` · module `central-customers`

### List

**Columns:** Code · Name · Price tier · Payment term · Age limit (days) · Customers · Active

**Filters:** Active

**Actions:** Edit · Re-apply type terms · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Code | `code` | text | yes |
| Name | `name` | text | yes |
| Price tier (the promo) | `price_category_id` | select |  |
| Payment term | `payment_term_id` | select |  |
| Block when an invoice is older than (days) | `credit_limit_age_days` | number |  |
| Description | `description` | text |  |
| Active | `is_active` | toggle |  |

## Customer Teams

Menu key `client__teams` · module `central-orders`

### List

**Columns:** Customer No. · Customer · Branch · Sales seat · Marketing seat

**Filters:** Sales seat · Marketing seat · Team complete

**Actions:** Assign team

## Buyer Accounts

Menu key `client__buyer-accounts` · module `central-portal`

### List

**Columns:** Customer · Name · Email · Invited · Last sign-in · Active

**Filters:** Customer · Active

**Actions:** Edit · Send invitation · Set password · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Customer | `customer_id` | select | yes |
| Name | `name` | text | yes |
| Email | `email` | text | yes |
| Phone | `phone` | text |  |

