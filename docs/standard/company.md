# Company

Module group `company`. 21 screens in the standard menu.

## Behaviours

- The company's name, address, tax ID and phone are preferences printed on every document; the base currency's symbol prefixes every amount.
- Branches tag documents and journal lines inside one set of books; every document carries a branch (the user's default branch to start) and reports filter by branch. One default branch always exists; the Branches screen shows when Multiple branches is on.
- Departments and projects are optional (each its own switch under Preferences → Features, off to start). Departments form a tree, each inside a parent or at the top; a project names an optional customer, start and end dates and a status (planned, active, finished, cancelled). Both tag documents and their journal lines (fixed assets, transfers and opening balances excepted); a department or project in use cannot be deleted, only deactivated or finished. Switched off, the pickers and filters go and the tags already booked stay.
- Tax codes carry a rate and the accounts for tax on sales and purchases; a code may compute its base as a fraction of the price (the 12 % VAT whose base is 11/12 of the price is the seeded default). Prices on a document are entered including or excluding tax, per document.
- Payment terms name a due period in days, an early-payment discount and its window; chosen per customer or vendor and per document.
- Shipping methods and FOB terms are masters chosen on orders and deliveries.
- Employees are the salespeople named on sales documents, customers and commissions. The Employees list imports (Central) the employee list in the previous system's layout (No., Nama Lengkap, Sapaan … Rekening Gaji, Atas Nama: personal data, employment, home address, income tax and the salary account; No. counts the rows and Departemen is not kept). An import only adds: an ID Karyawan on file, a name on file for a row without one, or an ID repeated in the file is listed as a duplicate and that employee stays as it was. A new ID is kept, a row without one is numbered from the series; Bapak/Ibu/Nona read as the salutations, TK/0 … K/3 as the PTKP status (left empty when PTKP does not apply), a bank by its name, short name or SWIFT code (one not on the list is added); the national ID, tax ID and account number are stored encrypted. The monthly pay is set on the form. With the payroll module on, an employee's Pay tab holds the salary components paid every month and their amounts, BPJS participation (health; employment: old-age savings, work accident and death; pension) and the work-accident rate of their risk group; the Income tax tab holds the PTKP status, the month tax counting starts and any net income and tax from an earlier employer that year; an exit date ends payroll after that month. Salary components each name an income kind (salary, allowances, overtime, bonus, employer-paid insurance, employee contributions, deductions), which decides whether it is taxed, on which A1 row it falls, and whether it is paid, deducted or owed to a fund.
- Recurring transactions make their document (journal voucher, payment or receipt) on schedule; memorized transactions are templates filled in by hand. The calendar shows what falls due: receivables, payables, maturing giros, recurring runs, notes and month end, by month, by week, or as an agenda of the next 30 days.
- Month-end process closes months in order; a closed month refuses any addition, change or deletion dated in it, on the old and the new date of an edit; reopening takes a special right and is audited.
- The activity log is the append-only record of who did what, with the document's revisions before and after each change. An entry's details read field by field, named as the screens name them, with the value before and after (dates, yes/no and amounts formatted); a hidden or encrypted value is never logged.
- Currencies carry their decimals (none for the rupiah, two for the dollar) and a table of rates, each from a date: rupiah per one unit, and the Minister of Finance's weekly rate for VAT when it differs. A document takes the latest rate on or before its date. Foreign currencies are offered on documents only while Multiple currencies is on and a foreign currency is active; without one, nothing on any screen changes.
- Two names (Central): staff see the system as Central; customers see the trading name (the Website screen's short name, Javaindo to start) on the public site, in the buyer portal and in the mail sent to them. The legal name from Preferences stays on printed documents, the legal pages and the about page.
- Website (Central) is where the Owner overrides what the public site says (on a phone its tabs run across the top of the form): contact details, the about texts, the partners, the roadmap, the questions and answers of the home page's FAQ and the values the legal pages cite, each in Bahasa Indonesia and English. An FAQ answer may say :credit_days and :claim_days; the site fills in the default payment term's days and the claim days of the terms of sale. A value left as written in the client config is not stored; a changed one is, and every change is audited with the value before and after. A text in two languages is stored a language at a time: the language left as written, or emptied, is not stored and follows the config when that changes. The public site reads the stored value first and the config otherwise; the two legal pages stay Indonesian whatever the visitor chose.
- Website (Central) is where the Owner overrides what the public site says: contact details, the about texts, the partners, the roadmap and the values the legal pages cite, each in Bahasa Indonesia and English. A value left as written in the client config is not stored; a changed one is, and every change is audited with the value before and after. A text in two languages is stored a language at a time: the language left as written, or emptied, is not stored and follows the config when that changes. The public site reads the stored value first and the config otherwise; the two legal pages stay Indonesian whatever the visitor chose. "Cloudflare in front of the site", on the Legal tab, is off until the Owner switches it on, before the site goes through Cloudflare: the privacy policy then names Cloudflare as a processor, says that traffic may pass through data centres outside Indonesia and lists the cookie of its check on the sign-in pages.
- Website Images (Central) holds the pictures the public home page shows: a promo is a slide of the carousel with a title, a text and a link, its image an Instagram post (best 1080 × 1350 px, 4:5) shown whole and carrying no price; a live promo takes the carousel from the product categories. A photo goes in the gallery with its caption. An image shows while active and within its dates, in its order; the file lives on the public disk under promo/.
- Notices (Central): every notice the panel shows (saved, refused, an import's result) stays on screen until it is closed with its ×; none fades on its own.
- The bell (Central): the staff panel shows database notifications, polled every minute; a module's reminders (the delivery watch, counts due, birthdays, the month to close) arrive there and by mail in the company's language, to the administrators, a customer's team or a role. A module may add its own kinds of event to the Calendar; they join the legend.
- Several companies (Central): one Central keeps several companies, each with books of its own (items, customers, stock, documents, ledgers, preferences, files) in a PostgreSQL schema of its own; the logins live once, in the shared schema. After signing in, a login assigned to several companies chooses one on the Choose company page (each card shows its access groups there); a login with one company goes straight in, and one with none is told to ask the Owner. "Switch company" in the profile menu, above "Sign out", leads back to the choice; the topbar names the company open, and a page left open from another company runs nothing and reloads. The public site and the buyer portal are always the home company's. Queued work runs in the company that queued it; each module's scheduled tasks run once per company, the server's own (the heartbeat, the health sweep, the nightly dump) once in the home company. Opening a company is written to its activity log.
- Companies (Central, the Owner's alone) lists the companies with their staff count. New company sets one up as a first install does (details, base currency, the optional modules, the defaults and Central's access groups) under a short name fixed once created. Each company's name, logo and whether it is open for work can change; the home company stays open. Its Staff tab chooses the logins that may enter it; an administrator enters every company. Each assignment and removal is written to the activity log of the company concerned, and a login taken off keeps its name on its history there. The Users screen of a company lists its own logins, and a login made there joins it; access groups, branches and warehouses are per company, while name, email, password and the active switch belong to the login.
- Year-end Close (Central) is a lock, not a posted closing entry. The Owner closes a fiscal year once its checklist stands: every month of the year is closed, depreciation is posted for every month an active asset was in use, the year's two semester count sheets are approved, and the ledger integrity sweep finds nothing; the screen shows each item's state and what is still open. A month inside a closed year never reopens on the Month-end Process; the Owner reopens the year first, with a reason, latest year first. Closing and reopening are audited. The balance sheet keeps computing retained earnings from the books as the base does, so no jurnal penutup is posted. Finance reads the screen.
- The month to close (Central): when the next month to close is more than ten days past (`central:books-reminder`, every morning), Finance and the administrators get a bell and a mail pointing at the Month-end Process, once per month. The calendar marks the fiscal year's end for whoever may open the Month-end Process.
- The public home page (Central) is a stack of parts cartons. The first carries the heading and a shipping label a visitor fills in (business name, city, kind of business, the groups of parts wanted) and sends as a WhatsApp message; the site keeps none of it. Below it: the Owner's live promotions and the eight groups of spare parts as hanging notebook sheets in a row that moves by itself, who the company serves, the three steps to an account, what a buyer gets in the portal beside a picture of the reorder card (parts and quantities, never an amount), the Owner's photos, the FAQ, and a WhatsApp button on every page while a WhatsApp number is set. No page names a branch: the Contact page shows each active branch by its address, phone and map link, and one with none of them does not show. A cookie notice says once that the site sets technical cookies only; its acknowledgement stays in the browser's local storage.
- Authorization Requests (Central, Permintaan Otorisasi): what staff ask the Owner to allow, and the decisions. A delete of a sales invoice is asked from the invoice (Ask the Owner to delete, with a reason). A change by anyone but the Owner to the key data of a customer (name, tax ID fields, branch, type, categories, default discount, payment term, credit limit fields, parent, salesperson, active) or of an item (code, name, base unit, brand, category, tax, active, a unit's ratio) is held back as the record saves: the rest of the edit saves, the key fields keep their values and a request is filed with each field's value before and after (encrypted at rest; the activity log names the fields only). The Owner sees every request and approves or rejects it, never one the Owner filed; anyone else sees their own and may withdraw it while it waits. An approved delete runs as the Owner, so the period lock, the blockers and the settled check still hold, and a refusal leaves the request waiting. An approved change is written only while the data still reads as it did when it was asked; otherwise it goes stale and must be asked again. The requester and the Owner are told in the bell. Above the list, the sales invoices waiting for the Owner, with the reason (below cost or revised). A request or an invoice opens its record only for someone who may open it.

## Screens

- [Currencies](#currencies)
- [Branches](#branches)
- [Departments](#departments)
- [Projects](#projects)
- [Tax Codes](#tax-codes)
- [Payment Terms](#payment-terms)
- [Shipping Methods](#shipping-methods)
- [FOB Terms](#fob-terms)
- [Salary Components](#salary-components)
- [Employees](#employees)
- [Recurring Transactions](#recurring-transactions)
- [Month-end Process](#month-end-process)
- [Authorization Requests](#authorization-requests)
- [Contacts](#contacts)
- [Memorized Transactions](#memorized-transactions)
- [Calendar](#calendar)
- [Activity Log](#activity-log)
- [Companies](#companies)
- [Website](#website)
- [Website Images](#website-images)
- [Year-end Close](#year-end-close)

## Currencies

Menu key `company__currency` · module `company` · switched by Preferences → Features → Multiple currencies

### List

**Columns:** Symbol · Code · Country / Name · Base · Decimals · Rate today · Active

**Filters:** Active

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Code | `code` | text | yes |
| Symbol | `symbol` | text | yes |
| Name | `name` | text | yes |
| Country | `country` | text |  |
| Decimals | `decimals` | number | yes |
| Base currency | `is_base` | toggle |  |
| Active | `is_active` | toggle |  |

**Line grid "Exchange rates":** From · Rate · Tax rate (KMK)

## Branches

Menu key `company__branch` · module `company` · switched by Preferences → Features → Multiple branches

### List

**Columns:** Active · Branch code · Name · Phone number · Users · Default

**Filters:** Active

**Actions:** Edit · Delete

### Form

#### Tab: General

| Field | Column | Type | Required |
|---|---|---|---|
| Branch code | `code` | text | yes |
| Name | `name` | text | yes |
| Phone number | `phone_number` | text |  |
| Address | `address` | textarea |  |
| Latitude | `latitude` | number |  |
| Longitude | `longitude` | number |  |
| Default branch | `is_default` | toggle |  |
| Active | `is_active` | toggle |  |

#### Tab: Tax info

| Field | Column | Type | Required |
|---|---|---|---|
| Business location ID (NITKU) | `nitku` | text |  |

#### Tab: Users

| Field | Column | Type | Required |
|---|---|---|---|
| Available to all users | `used_all_user` | toggle |  |
| Users | `users` | checkbox list |  |

## Departments

Menu key `company__department` · module `departments` · switched by Preferences → Features → Departments

### List

**Columns:** Code · Name · Part of · Active

**Filters:** Active

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Code | `code` | text | yes |
| Name | `name` | text | yes |
| Part of | `parent_id` | select |  |
| Active | `is_active` | toggle |  |

## Projects

Menu key `company__project` · module `projects` · switched by Preferences → Features → Projects

### List

**Columns:** Code · Name · Customer · Starts · Ends · Status

**Filters:** Status

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Code | `code` | text | yes |
| Name | `name` | text | yes |
| Customer | `customer_id` | select |  |
| Starts | `start_date` | date |  |
| Ends | `end_date` | date |  |
| Status | `status` | select | yes |
| Notes | `notes` | textarea |  |

## Tax Codes

Menu key `company__tax` · module `company`

### List

**Columns:** Description · Tax type · Rate · Burden · Default · Active

**Filters:** Tax type · Active

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Tax type | `tax_type` | select | yes |
| Description | `description` | text | yes |
| Rate (%) | `rate_percent` | number | yes |

**Fieldset: Tax base**

| Field | Column | Type | Required |
|---|---|---|---|
| Numerator | `dpp_numerator` | number | yes |
| Denominator | `dpp_denominator` | number | yes |

| Field | Column | Type | Required |
|---|---|---|---|
| Sales tax account | `sales_tax_account_id` | select | yes |
| Purchase tax account | `purchase_tax_account_id` | select | yes |
| Default tax code | `is_default` | toggle |  |
| Active | `is_active` | toggle |  |

## Payment Terms

Menu key `company__payment-term` · module `company`

### List

**Columns:** Name · Discount · Discount period (days) · Due (days) · Notes · Active · Default

**Filters:** Active

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Name | `name` | text | yes |

**Fieldset: Early payment discount**

| Field | Column | Type | Required |
|---|---|---|---|
| If paid within (days) | `discount_days` | number | yes |
| Discount (%) | `discount_percent` | number | yes |

| Field | Column | Type | Required |
|---|---|---|---|
| Due in (days) | `due_days` | number | yes |
| Notes | `memo` | textarea |  |
| Default term | `is_default` | toggle |  |
| Active | `is_active` | toggle |  |

## Shipping Methods

Menu key `company__shipment` · module `company`

### List

**Columns:** Name · Contact person · Phone number · Address · Active

**Filters:** Active

**Actions:** Edit · Delete

### Form

#### Tab: General

| Field | Column | Type | Required |
|---|---|---|---|
| Name | `name` | text | yes |
| Contact person | `pic_name` | text |  |
| Phone number | `pic_phone_number` | text |  |

#### Tab: Other info

| Field | Column | Type | Required |
|---|---|---|---|
| Address | `address` | textarea |  |
| Active | `is_active` | toggle |  |

## FOB Terms

Menu key `company__freeonboard` · module `company`

### List

**Columns:** Name

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Name | `name` | text | yes |

## Salary Components

Menu key `company__employee-fee` · module `payroll` · switched by Preferences → Features → Payroll entries and salary components

### List

**Columns:** Name · Component kind · Expense account · Active

**Filters:** Active · Component kind

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Name | `name` | text | yes |
| Component kind | `fee_type` | select | yes |
| Expense account | `expense_account_id` | select | yes |
| Active | `is_active` | toggle |  |

## Employees

Menu key `company__employee` · module `company`

### List

**Columns:** Name · Position · Email · Mobile · Employee ID · PTKP · Employment · Sales · Open payroll

**Filters:** Active · Salesperson · Employment status

**Actions:** Edit · Delete

### Form

**Section: Personal data**

| Field | Column | Type | Required |
|---|---|---|---|
| Salutation | `salutation` | select |  |
| Full name | `name` | text | yes |
| National ID (NIK) | `nik_no` | text |  |
| Email | `email` | text |  |
| Mobile | `mobile_phone` | text |  |
| Work phone | `work_phone` | text |  |
| Home phone | `home_phone` | text |  |
| WhatsApp | `whatsapp` | text |  |
| Website | `website` | text |  |
| Nationality | `nationality` | text |  |

**Section: Employment**

| Field | Column | Type | Required |
|---|---|---|---|
| Enter the number by hand | `manual_number` | toggle |  |
| Employee ID format | `series_id` | select |  |
| Employee ID | `number` | text |  |
| Position | `position` | text |  |
| Join date | `join_date` | date |  |
| Exit date | `exit_date` | date |  |
| Branch | `branch_id` | select |  |
| Salesperson: may be named on sales documents | `is_salesman` | toggle |  |
| Active | `is_active` | toggle |  |
| Notes | `notes` | textarea |  |

#### Tab: Address

**Fieldset: Home address**

| Field | Column | Type | Required |
|---|---|---|---|
| Street | `street` | textarea |  |
| City | `city` | text |  |
| Postcode | `zip_code` | text |  |
| Province | `province` | text |  |
| Country | `country` | text |  |

#### Tab: Income tax

| Field | Column | Type | Required |
|---|---|---|---|
| Withhold income tax (Art. 21) | `withhold_income_tax` | toggle |  |
| Tax ID (NPWP) | `npwp_no` | text |  |
| Employment status | `work_status` | select |  |
| Non-taxable income status (PTKP) | `tax_status` | select |  |
| Tax counted from month | `start_month_payment` | select |  |
| year | `start_year_payment` | select |  |
| Net income from an earlier employer this year | `previous_income` | number |  |
| Tax withheld by that employer | `previous_tax` | number |  |

#### Tab: Monthly pay

**Line grid "Paid every month":** Component · Amount

| Field | Column | Type | Required |
|---|---|---|---|
| BPJS Health | `bpjs_health` | toggle |  |
| BPJS Employment (JHT, JKK, JKM) | `bpjs_employment` | toggle |  |
| Pension (JP) | `jp_participant` | toggle |  |
| Work accident rate (JKK) | `jkk_rate` | select |  |

#### Tab: Salary account

| Field | Column | Type | Required |
|---|---|---|---|
| Bank | `bank_id` | select |  |
| Bank account number | `bank_account` | text |  |
| Account holder | `bank_account_name` | text |  |

## Recurring Transactions

Menu key `company__recurring` · module `company`

### List

**Columns:** Category · Name · Document · Frequency · Next run · Last run · Runs · Status

**Filters:** Document · Category · Status

**Actions:** Edit · Run now · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Name | `name` | text | yes |
| Category | `category` | text |  |
| Document | `transaction_type` | select | yes |
| Frequency | `frequency` | select | yes |
| Next run | `next_run_on` | date | yes |
| Until | `end_on` | date |  |
| Status | `status` | select | yes |

**Section: Template**

| Field | Column | Type | Required |
|---|---|---|---|
| Description on the document | `template.description` | text |  |
| Cash / Bank | `template.bank_account_id` | select |  |
| Payee | `template.payee` | text |  |
| Payer | `template.payer` | text |  |

**Line grid "Lines":** Account · Debit · Credit · Amount · Memo

## Month-end Process

Menu key `company__period-end` · module `company`

### List

**Columns:** Month · Status · Closed on · By · Notes

**Filters:** Year · Month

**Actions:** Reopen

## Authorization Requests

Menu key `client__authorizations` · module `central-authorizations`

### List

**Columns:** Asked on · Request type · For · Details · Asked by · Status · Decided

**Filters:** Status · Request type

**Actions:** Approve · Reject · Withdraw · Open record

## Contacts

Menu key `company__contact` · module `company`

### List

**Columns:** Full name · Type · Company · Email · Mobile

**Filters:** Type

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Full name | `name` | text | yes |
| Type | `contact_type` | select | yes |
| Company | `company` | text |  |
| Position | `position` | text |  |
| Email | `email` | text |  |
| Mobile | `mobile_phone` | text |  |
| Work phone | `work_phone` | text |  |
| Notes | `notes` | textarea |  |

## Memorized Transactions

Menu key `company__memorize-transaction` · module `company`

### List

**Columns:** Name · Document · Users

**Filters:** Document

**Actions:** Use · Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Name | `name` | text | yes |
| Document | `transaction_type` | select |  |
| All users | `used_all_user` | toggle |  |
| Users | `users` | checkbox list |  |

## Calendar

Menu key `company__calendar` · module `company`

A read-only screen with its own layout.

## Activity Log

Menu key `company__audit` · module `company`

### List

**Columns:** Transaction date · Reference · Action · Transaction type · Timestamp · User · Email · IP address

**Filters:** Date · Logged · Transaction type · User · Action

**Actions:** View

## Companies

Menu key `client__companies` · module `central-companies`

### List

**Columns:** Logo · Name · Short name · Staff · Open for work

**Actions:** Edit

### Form

#### Tab: Company

| Field | Column | Type | Required |
|---|---|---|---|
| Name | `name` | text | yes |
| Short name | `slug` | text |  |
| Logo | `logo_path` | file |  |
| Open for work | `is_active` | toggle |  |

#### Tab: Staff

| Field | Column | Type | Required |
|---|---|---|---|
| Logins that may enter this company | `staff` | checkbox list |  |

## Website

Menu key `client__website` · module `central-site`

### Filters and inputs

#### Tab: Contact

| Field | Column | Type | Required |
|---|---|---|---|
| Phone | `contact.phone` | text |  |
| WhatsApp | `contact.whatsapp` | text |  |
| Email | `contact.email` | text |  |
| Head office city | `contact.city` | text |  |
| Business hours (Bahasa Indonesia) | `contact.hours.id` | text |  |
| Business hours (English) | `contact.hours.en` | text |  |

#### Tab: About

| Field | Column | Type | Required |
|---|---|---|---|
| Short name | `short_name` | text |  |
| Tagline (Bahasa Indonesia) | `tagline.id` | text |  |
| Tagline (English) | `tagline.en` | text |  |
| Summary (Bahasa Indonesia) | `summary.id` | textarea |  |
| Summary (English) | `summary.en` | textarea |  |
| Profile (Bahasa Indonesia) | `profile.id` | textarea |  |
| Profile (English) | `profile.en` | textarea |  |

#### Tab: Partners

**Line grid "Partners":** Name · Country · Since · Field (Bahasa Indonesia) · Field (English) · Notes (Bahasa Indonesia) · Notes (English)

#### Tab: Roadmap

**Line grid "Roadmap":** Title (Bahasa Indonesia) · Title (English) · Status · Notes (Bahasa Indonesia) · Notes (English)

#### Tab: FAQ

**Line grid "Questions":** Question (Bahasa Indonesia) · Question (English) · Answer (Bahasa Indonesia) · Answer (English)

#### Tab: Legal

**Section: Identity**

| Field | Column | Type | Required |
|---|---|---|---|
| Entity | `legal.entity` | text |  |
| NIB | `legal.nib` | text |  |
| Established | `legal.established` | text |  |

**Section: Privacy policy**

| Field | Column | Type | Required |
|---|---|---|---|
| Effective since | `legal.privacy.effective_since` | date |  |
| Version | `legal.privacy.version` | text |  |
| Privacy email | `legal.privacy.email` | text |  |
| Correction within (hours) | `legal.privacy.correction_hours` | number |  |
| Breach notice within (hours) | `legal.privacy.breach_notice_hours` | number |  |
| Server location | `legal.privacy.server_location` | text |  |
| Cloudflare in front of the site | `legal.privacy.cloudflare` | toggle |  |

**Section: Terms of sale**

| Field | Column | Type | Required |
|---|---|---|---|
| Effective since | `legal.terms.effective_since` | date |  |
| Version | `legal.terms.version` | text |  |
| Late fee (% per month) | `legal.terms.late_fee_percent_per_month` | number |  |
| Claim within (working days) | `legal.terms.claim_days` | number |  |
| Dispute forum | `legal.terms.dispute_forum` | text |  |

## Website Images

Menu key `client__site-images` · module `central-site`

### List

**Columns:** Image · Kind · Title · Show from · Show until · Order · Active

**Filters:** Kind

**Actions:** Edit · Delete

### Form

| Field | Column | Type | Required |
|---|---|---|---|
| Kind | `kind` | select | yes |
| Image | `image_path` | file | yes |
| Title (Bahasa Indonesia) | `title.id` | text | yes |
| Title (English) | `title.en` | text | yes |
| Text (Bahasa Indonesia) | `text.id` | textarea |  |
| Text (English) | `text.en` | textarea |  |
| Link | `link` | text |  |
| Order | `sort` | number |  |
| Show from | `show_from` | date |  |
| Show until | `show_until` | date |  |
| Active | `is_active` | toggle |  |

## Year-end Close

Menu key `client__year-end` · module `central-books`

A read-only screen with its own layout.

