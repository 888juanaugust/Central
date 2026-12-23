# Several companies in one Central

## Intent
The Owner runs four companies. Each is its own business with its own books: its own items, stock,
vendors, employees, price lists, documents, numbering, ledger and reports. They sell to the same
customers. Staff work for one or several of them. Today one Central installation is one company, so
four companies would mean four installations, four sign-ins and four copies of every customer.

The Owner wants one Central: sign in once, choose the company to work in, switch company without
signing out, and assign each staff login to the companies (one or several) the person works for.
Later, the buyer portal is to show one catalogue of all four companies' items; this project does not
build that catalogue, but must not stand in its way.

## Decisions (Owner, 23 Dec 2026)
- **Four fully separate companies.** Every master, document, ledger, number series, preference,
  branch, warehouse, access group and report belongs to one company. Nothing of one company is seen
  or changed from another, except the customers below.
- **Customers are shared, whole.** One customer record, identity and trading terms alike (number,
  name, tax identity, addresses, contacts, category, payment term, credit limit, price and discount
  category, sales and marketing seats, salesperson, default warehouse), is the same in all four
  companies. Invoices, receipts, returns, orders and receivables stay in each company's own books.
- **Credit is combined.** The credit limit and the debt notice and freeze (120 / 150 days) count
  the customer's debt in all four companies together: what is owed to one company uses the same
  limit, and an invoice past the freeze day in any company stops new sales in every company until it
  settles.
- **Staff are assigned by the Owner,** to one or more companies, with their access groups set per
  company (Sales in one, Finance in another is allowed).
- **Choosing a company.** After signing in, a person assigned to several companies lands on a
  "Choose company" page; one assigned to a single company goes straight in. The profile menu has
  "Switch company" next to "Sign out". The workspace shows which company is open.
- **The public site and the buyer portal stay Javaindo's.** They read and write Javaindo's company
  only.
- **Companies 2–4 are new.** They start from Javaindo's customers; each company enters its own
  opening debts. No other customer list is brought in, so no merge step is needed.
- **Customer mail says Javaindo** from every company (debt notices, the tax invoice email), from the
  same mailbox. Printed documents carry each company's own legal name and letterhead.

### Calls made by the builder, Owner to confirm
- **The Owner is the login's.** `access_type = administrator` stays on the login: an administrator
  is the Owner in every company and is assigned to every company, new ones included. Only an
  administrator opens the Companies screen. A company has no local administrator of its own.
- **The masters behind a customer's terms are kept alike too.** Customer categories, customer types,
  price categories, discount categories and payment terms are copied from Javaindo into a new company
  and, like customers, a change to one of them in any company is written to every company (matched
  by name). Re-applying a customer type's terms therefore applies in every company, as one shared
  customer should.
- **Branch, warehouse, salesperson and accounts stay each company's structure.** A customer's branch,
  default warehouse, salesperson and receivable and other accounts are matched in each company by
  branch or warehouse code, by the employee of the same login and by account number; with no match,
  the company's default.
- **One team per customer.** The sales and marketing seats are logins, the same in every company. A
  seat counts in a company only where its holder is assigned with the matching role; elsewhere the
  customer's orders there are approved by the Owner. The branch rule for the sales seat is checked in
  the company where the Owner assigns it.
- **One company at a time per browser.** Every page carries the company it was made for; a request
  from a page of another company (a tab left open across a switch) is refused and the page reloads
  into the open company. Two companies side by side need two browsers.

## Goals
- One sign-in, one choice page, a switch that never needs a sign-out.
- Each company's data isolated by the database itself, not by a filter someone can forget.
- Today's Javaindo data becomes company 1 unchanged: every document, number, posting, audit row and
  file stays as it is.
- The Owner creates the other companies from the panel, set up as a fresh installation is today.
- Shared customers and combined credit as decided above.

## Non-goals
- The portal catalogue of all four companies' items, ordering from several companies at once, and
  portal accounts spanning companies (later; see "Later: the four-company catalogue").
- Consolidated financial statements across companies, inter-company sales or stock transfers.
- Different public sites or buyer portals per company.
- Shared items, vendors, employees or price lists.

## Anti-goals (a failure even if it works)
- Any screen, report, export, job, mail or file showing or changing one company's data while another
  company is open (customers excepted).
- Javaindo's live data damaged or renumbered by the move.
- A customer change written to some companies and not others, or debt counted twice in a credit
  check.
- A queued job or a scheduled command running against the wrong company.

## Constraints
- PostgreSQL 16 only; tests run on PostgreSQL. Migrations are additive; shipped ones are never
  edited.
- Invariants 1–9 of CLAUDE.md hold inside each company exactly as today. A branch stays a tag in its
  company's one set of books.
- The base stays the base: tenancy lives in `app/Client`; every base file edited is named in this
  spec (see "Base edits").
- Staff sign in only with an address on `STAFF_EMAIL_DOMAIN`, as today.
- Single VPS; deploy is `deploy/deploy.sh`; nightly `pg_dump` backups.

## Approaches
1. **A schema per company in one database (chosen).** One PostgreSQL database holds a `shared`
   schema (companies, staff logins, assignments, sessions) and one schema per company holding every
   table Central has today, built by the same migrations. The connection's `search_path` is set to
   `<company schema>, shared` for the request, job or command, so all existing code runs unchanged
   and can only reach the open company's tables. A transaction can still write to several schemas
   at once, which shared customers need, and one query can read every company, which combined
   credit and the later catalogue need. One backup covers all.
2. **A database per company.** The same isolation, but customer changes across four databases cannot
   be one transaction, combined credit needs four connections per check, and the later catalogue
   cannot be one query. Rejected for the shared customers.
3. **A company column on every table.** About 205 tables, every query, unique index, number series
   and report filtered by company; one forgotten filter leaks data between companies. Months of work
   and a permanent risk. Rejected.

## Design

### Schemas
- **`shared`** holds:
  - `companies`: id, slug, name, schema name, logo, sort order, active, and which company serves the
    public site and portal (exactly one: Javaindo).
  - `users`: the staff logins (today's `users` table moved here as it is, with its ids). Every
    company table that refers to a user keeps its foreign key, now pointing at `shared.users`.
  - `company_user`: which companies a login may enter.
  - `sessions`, `password_reset_tokens`, `failed_jobs`, `job_batches`, and the cache and lock tables
    if the database cache is ever used (today Redis).
  - the `migrations` table of the shared schema's own migrations (`app/Client/database/shared/`).
- **One schema per company** (`company_<slug>`) holds every other table, created by the existing base
  and Central migrations with their own `migrations` table. The migrations that create the shared
  tables are recorded as run in a company schema without running, so those tables exist only once.
  Trigger functions (append-only, supersede-only) are created per schema, as the migrations already
  do.
- **Today's data:** the `public` schema is renamed to Javaindo's company schema; `shared` is created;
  `users`, `sessions`, `password_reset_tokens`, `failed_jobs` and `job_batches` move into it with
  `ALTER TABLE … SET SCHEMA` (rows, ids and foreign keys follow); a new empty `public` schema is left
  for PostgreSQL's defaults. Every Javaindo login is assigned to Javaindo. One command
  (`central:adopt-companies`) does this in one transaction, refuses to run twice, and is tried on a
  restored copy of the production backup before it runs in production.

### The open company
- **`CompanyContext`** (Central's) knows the open company and switches to it: it sets the
  connection's `search_path`, the cache prefix, the storage roots (each company's files under
  `storage/app/companies/<slug>/` and the public disk's matching folder) and the company's locale
  and preferences cache. Before a company is chosen the path is `shared` alone, so only the shared
  tables are reachable.
- **Web requests:** a middleware in the admin panel, after the session starts and before the user is
  authenticated against company data, reads the chosen company from the session, checks that the
  signed-in login is still assigned to it and that it is active, and opens it; otherwise it sends the
  person to the choice page. The portal and the public site always open the portal company.
- **Queued jobs** carry the company that dispatched them in their payload; the worker opens that
  company before the job runs and closes it after, so a long-running worker never carries one job's
  company into the next.
- **Console commands** that touch company data take `--company=<slug>`; `central:each-company
  <command>` runs a command for every active company in turn. The scheduler runs each module's
  scheduled tasks once per active company, each with its company open and its own overlap lock.
- **Migrations:** `php artisan migrate` migrates `shared` and then every company schema;
  `deploy/deploy.sh` keeps calling it.

### Choosing and switching
- **Sign-in** is unchanged and checks the login against `shared.users`.
- **"Choose company" page** (Indonesian "Pilih perusahaan"): a card per company the login is
  assigned to and that is active (name, logo, and the person's access groups there). Choosing one
  stores it in the session, regenerates the session id and opens the workspace. A login assigned to
  one company skips the page. A login assigned to none sees "You are not assigned to any company;
  ask the Owner." and can only sign out.
- **"Switch company"** in the profile menu, above "Sign out", returns to the choice page. The
  workspace's open tabs are kept per company, so switching never shows another company's tab.
- **The workspace header** shows the open company's name next to the logo.
- Opening and switching company are written to the open company's activity log.

### Companies and staff (the Owner's)
- **Companies screen** (Owner only, Company group, Central's screen key): the list of companies; a
  form for name, slug (fixed once created), logo and active; "Create company" runs what `erp:install`
  does for a new company into a new schema (company details, base currency, modules on or off,
  defaults, Central's groups and masters) and then copies every shared customer into it.
- **Staff assignment:** on the Companies screen, a company's Staff tab lists the logins that may
  enter it, each with its access groups in that company. Adding a login there assigns it and sets its
  groups; removing it takes away the assignment (the login's history in that company stays). The
  Owner is assigned to every company. Every change goes to the activity log of the company concerned.
- **Users screen** (base, per company) lists the logins assigned to the open company. A login made
  there is assigned to the open company. Name, email, password, phone, active and two-factor belong
  to the login and are the same in every company; groups, branch and warehouse limits are per
  company.
- The Owner is the administrator in every company. The rule that the Owner never verifies a claim
  the Owner filed, and every other two-person rule, applies per company as today.

### Shared customers
- Every company schema keeps its `customers` table and its child tables (contacts, shipping and tax
  addresses, customer users stay per company: the portal's are Javaindo's), so every screen, document
  and report works unchanged.
- **One record in four places.** A customer has the same id and number in every company: ids come
  from one sequence in `shared`. Creating, changing or deleting a customer in one company writes the
  same change to every other company in the same transaction (`CustomerMirror`, Central's). Fields
  that point at a company's own master are matched in each company by its business key: category,
  customer type, price and discount category and payment term by name, branch and warehouse by code,
  currency by code, salesperson by the employee linked to the same login, the sales and marketing
  seats by login (shared), the receivable and other accounts by account number. Where a company has
  no match, the field takes that company's default, as a new customer form would, and the change
  notes it in the activity log.
- **Key data** (the Owner's authorisation): a change held for the Owner is asked in the company where
  it was made; once approved, it is written there and mirrored to the others. The Owner's own change
  is mirrored at once.
- **Delete:** a customer is deleted only when no company uses it; the refusal names the company and
  the documents.
- **Numbering:** a new customer takes the next number of one customer series kept in `shared`, so two
  companies never give the same number to different customers. The master imports check duplicates
  across companies by the same rule.
- **New company:** every existing customer, and the masters behind their terms, is copied into it
  when it is created.
- **Seats per company:** `TeamAssigner` and the seat checks (Sales' own customers, approval by the
  marketing seat, claims, My Sales) read a seat as held only where its holder is assigned to the open
  company with the matching role.

### Combined credit
- `CreditCheck`'s exposure, open orders and oldest unpaid invoice add up the customer's figures in
  every active company (the same id), through a seam (`CreditScope`): the base binds "this company
  only", Central binds "every company". Each company's figures are computed by the code that computes
  them today, with that company open for the moment.
- The notice and freeze days are the open company's Business Rules, as today; the debt counted is all
  four companies'. A freeze lifts the moment the aged invoice settles, in whichever company it is.
- Everything that shows free credit (order approvals, the order form, the portal's credit strip and
  cart, debt notices, collections) goes through `CreditCheck` and so shows the combined figure. Where
  a figure is shown, the companies holding the debt are named.

### Later: the four-company catalogue
Not built here. Because every company is a schema of one database, a later catalogue can read the
items of every company in one query, and orders placed from it can be written into each company's
books in one transaction. The portal stays Javaindo's until then.

### Base edits, named here
- `config/database.php`: the default `search_path` becomes `shared`.
- `App\Domain\Sales\CreditCheck`: exposure, open orders and oldest unpaid go through `CreditScope`.
- `App\Domain\Setup\Installer` reads nothing of another company; customer mail's short name reads the
  portal company's Website settings (`Copy::shortName()`, Central's).
- `App\Domain\Setup\Installer` and `erp:install`: install into a named company schema, and create the
  shared schema on a first install.
- `App\Providers\Filament\AdminPanelProvider`: the company middleware, the "Switch company" menu
  item, the company name in the header (if the layer cannot add them from `ClientServiceProvider`).
- `tests/TestCase.php`: every test runs with a shared schema and one company schema open; a test can
  add a second company.
- `deploy/deploy.sh` and `docs/DEPLOY.md`: the adopt step and the per-company migrate and schedule.

As built in part 1 (each a seam the layer binds, or a line the layer cannot reach):
- `App\Providers\AppServiceProvider`: the schedule loop moved into `App\Modules\ModuleSchedule`
  (Central binds `CompanySchedule`), and `App\Domain\Setup\Contracts\InstallTarget` bound to
  `SingleInstallTarget` (Central binds `CompanyInstallTarget`).
- `App\Domain\Setup\Installer`: `install()` migrates, asks the install target where to write, then
  calls `installCompany()`; preferences and modules are read anew after the target opens a
  company. `InstallOptions` gains `companySlug`, `erp:install` gains `--slug`.
- `App\Filament\Resources\Settings\Users\UserResource`: its query goes through
  `App\Domain\Access\UserListScope` (Central binds `CompanyUserScope`).
- `App\Providers\Filament\AdminPanelProvider`: `OpenCompany` in the middleware (persistent too),
  the choice page's route, the "Switch company" user-menu item. The topbar name is a render hook
  from the layer.
- `bootstrap/app.php`: `OpenCompany` in the priority list before `EndInactiveSessions`, and in the
  `web` group.
- `App\Domain\Printing\PrintJob` and `App\Http\Controllers\PrintController`: a print link's extra
  parameters and its refusal go through `App\Domain\Printing\PrintLinkScope` (Central binds
  `CompanyPrintLinks`: the link names its company and prints only while that company is open).
- `tests/Feature/IndonesianTranslationTest.php`: stored names are read from every schema on the
  search path; "Logo" reads the same in both languages.
- `tests/Feature/Client/Ops/SecurityWatchTest.php`: the watch is scheduled once per company.

As built in part 2 (shared customers, combined credit):
- `App\Domain\Sales\CreditCheck` and its seam `App\Domain\Sales\CreditScope`: the figures add up
  every set of books the scope counts (the base: the open company's; Central binds
  `CompaniesCreditScope`, which reads each other active company with only its tables on the search
  path, `CompanyContext::readIn`). `exposureByCompany()` names the debt held elsewhere (the base:
  none). An order left out of the open orders is the open company's only.
- `App\Filament\Support\CustomerFields::exposureSummary`: names the companies holding debt.
- Built otherwise than written above, each the Owner's to confirm:
  - The one customer series is kept as counters moving together: each create moves every
    company's customer series of the same format up to the source's counter, in the same
    transaction; a number already used in another company is refused on the number field. No
    shared counter table, so `NumberGenerator` stays as it is.
  - A link with no match takes the company's default only where a new customer form has one
    (category, price category, payment term) or the company marks one (branch, base currency);
    the rest are left empty. The receiving company's activity log notes each (`customer_mirrored`).
  - The masters behind the terms (customer categories and types, price and discount categories,
    payment terms) are mirrored on save, found by the key they had before it; each company keeps
    its own defaults, and deletes are not mirrored.
  - A seat counts only where its holder is in the matching role, in every company, the home
    company included.
  - `central:birthdays` runs once, in the home company: every company holds the same contacts.
  - Debt notices stay per company: each company notices its own aged invoice.
  - `central:share-customers` brings companies level with the home company; it refuses a company
    holding customers of its own (an id or a number the source holds otherwise).
  - **A company keeps its own links after the first copy.** A customer new in a company takes every
    link matched there (else that company's default); after that, a save elsewhere matches again only
    the links it changed, and a change with no match there leaves that company's value as it was. So
    one company's branch, warehouse, salesperson, accounts and terms never move because another company
    edited the phone number. The receiving company's activity log notes every customer that came,
    changed (which columns, never their values) or went, by whom.
  - **Categories are known by name under the same parent**, the parent matched the same way, as the
    table's own unique key has it.
  - **A buyer account or a price rule in any company keeps the customer**: the delete is refused, since
    those rows would go with it.
  - **Shared ids pass every id a company gave out**, deleted rows' included (`SharedIds`), so a new
    customer never takes a deleted one's history.
  - **Combined credit is counted per company, not per name**: two companies of one name are both
    counted and shown as one line.

### Tests
- Isolation: an item, vendor, document and setting made in company A are not found, listed, counted,
  exported or reachable by URL in company B; a job dispatched in A runs in A; a scheduled task runs
  once per company.
- Choosing: the choice page lists only assigned, active companies; one company skips it; an
  unassigned company cannot be opened by URL or session tampering; switching keeps the login.
- Assignment: the Owner assigns and removes logins and groups per company, audited; only the Owner.
- Customers: a create, change and delete in A appear in B, C, D in one transaction; key data held
  for the Owner mirrors only when approved; matching by business key and the defaults; numbering
  across companies; delete refused while any company uses the customer.
- Credit: exposure and open orders summed across companies; a freeze in one company blocks sales in
  another and lifts on settlement.
- Adoption: on a copy of a database built by today's migrations with demo data, `central:adopt-
  companies` keeps every row, id, foreign key, trigger and number, and the full suite passes after it.

### Docs
- CLAUDE.md: Project and Architecture (several companies, the schemas, the open company), the
  invariants' "inside each company", Roles (assignment by the Owner), Installing.
- Guide: sign-in and choosing a company, switching, the Companies screen and staff assignment,
  shared customers and combined credit.
- Standard notes: company, sales. `docs/DEPLOY.md`: the adopt step, backups and restore covering
  every company.

## Left to the builder
- How the shared migrations are kept apart from the company migrations, and how a company schema is
  created and migrated.
- How the middleware is ordered among Filament's, and how the scheduler loops companies.
- The layout of the choice page within DESIGN.md's tokens, both themes.
- The order of the work. A suggested order: the schemas and the open company (with the test
  harness and the adopt command), then choosing and switching, then the Companies screen and
  assignment, then shared customers, then combined credit, then docs.
