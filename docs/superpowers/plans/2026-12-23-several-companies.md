# Several companies, part 1: companies, choosing and switching — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One Central holding several companies, each in its own PostgreSQL schema, with shared staff logins assigned by the Owner, a choice page after sign-in and a "Switch company" item beside "Sign out".

**Architecture:** A `shared` schema holds the companies, the logins and their assignments, sessions and the queue's tables; every other table lives once per company in `company_<slug>`, built by the existing migrations. `CompanyContext` opens a company by setting the connection's `search_path` to `"company_<slug>", shared` and switching the cache prefix, storage roots and per-request singletons; web requests, queued jobs and console commands each open the right company before any company table is read.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, PostgreSQL 16.

**Spec:** `docs/superpowers/specs/2026-12-23-several-companies-design.md`. This plan covers every section except "Shared customers" and "Combined credit", which are part 2 (`docs/superpowers/plans/2026-12-23-several-companies-part-2.md`, written when part 1 is merged). Part 1 is working software on its own: until part 2, each company has its own customers.

## Global Constraints
- PostgreSQL 16 only; tests on PostgreSQL. Migrations additive; shipped migrations never edited.
- Base files edited only where named in the spec's "Base edits"; this plan adds `app/Providers/AppServiceProvider.php` (migrator and connection wiring), `bootstrap/app.php` (middleware priority), `App\Filament\Resources\Users\UserResource` (logins of the open company) and `App\Domain\Setup\Installer` (install into a company). The spec's "Base edits" list is updated in Task 9.
- Shared tables, exactly: `users`, `sessions`, `password_reset_tokens`, `failed_jobs`, `job_batches`, `jobs`, `cache`, `cache_locks`, `companies`, `company_user`. Each schema has its own `migrations` table.
- Javaindo's slug `javaindo`, schema `company_javaindo`, home company (serves the public site and the buyer portal, and is the console's default).
- Every string through `__()`, Indonesian in `lang/id.json`; buttons are verbs ("Choose", "Switch company", "Create company"). Indonesian: "Pilih perusahaan", "Ganti perusahaan", "Buat perusahaan".
- Commit messages say what changed for the product; no tool or model names.

## Review Focus
- A browser tab left on company A after switching to B saves into B: the Livewire request must be refused (Task 5 test `stale_page_from_another_company_is_refused`).
- `Artisan::call()` inside a request (the installer's `db:seed`) must not switch to the home company (Task 6 test `nested_command_keeps_the_open_company`).
- A Livewire file upload made before a save must still be found when the company's disk root differs (Task 3 test `temporary_uploads_share_one_disk`).
- A login removed from a company keeps its history there: documents and audit rows still show its name (Task 8 test `removed_login_still_named_on_history`).
- The adoption on a database with real data keeps every row, id, foreign key and trigger (Task 4, the copy run of `central:adopt-companies`).

---

### Task 1: The shared schema, the company registry and the migrator

**Files:**
- Create: `app/Client/Domain/Companies/Company.php`, `SharedSchema.php`, `CompanyMigrator.php`, `CompanySchemaBuilder.php`, `CentralPostgresConnection.php`, `Console/MigrateCompanies.php`, `Console/WipeCompanies.php`
- Create: `app/Client/database/shared/2026_12_23_000100_create_companies_tables.php`, `2026_12_23_000200_add_app_authentication_to_users.php`
- Modify: `config/database.php` (`search_path` default `shared`), `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/Client/Companies/CompanySchemasTest.php`

**Interfaces:**
- Produces: `Company` (Eloquent, table `shared.companies`: `id`, `slug` unique, `name`, `schema` unique, `storage_root` nullable string, `logo_path` nullable, `sort` int, `is_active` bool, `is_home` bool with a partial unique index where true, timestamps); `Company::home(): self`; `Company::schemaFor(string $slug): string` = `company_<slug>`; pivot `shared.company_user` (`company_id`, `user_id` → `shared.users` cascade, primary key both, `created_at`).
- Produces: `SharedSchema::TABLES` (the list above); `SharedSchema::MIGRATIONS` = the base files `0001_01_01_000000_create_users_table`, `0001_01_01_000001_create_cache_table`, `0001_01_01_000002_create_jobs_table`, `2026_10_04_000100_add_access_columns_to_users`, `2026_10_09_000100_add_locale_to_users`, `2026_10_10_000200_add_password_change_required_to_users`, plus every file in `app/Client/database/shared/`.
- Produces: `CompanyMigrator::migrateShared(): void`, `migrateCompany(Company $company): void`; `php artisan migrate` (replaced) runs shared then every company, `--company=<slug>` one company; `php artisan db:wipe` (replaced) drops `shared` and every `company_*` schema and recreates `shared`.
- Produces: in a company migration, `CompanySchemaBuilder::build()` skips a blueprint on a shared table (the `Schema::table('users')` of `2026_10_04_000210_create_access_tables` adds nothing in a company).

- [ ] **Step 1: Write the failing tests** in `CompanySchemasTest`: `shared_tables_live_once` (`users`, `sessions`, `companies` exist in `shared` and not in `company_test`); `company_tables_live_per_company` (`items` exists in `company_test` and `company_other` and not in `shared`); `each_schema_records_its_own_migrations` (`company_other.migrations` holds `2026_10_04_000210_create_access_tables` and not `0001_01_01_000000_create_users_table`; `shared.migrations` the reverse); `trigger_functions_live_per_company` (`ledger_append_only` exists in both company schemas); `migrate_twice_changes_nothing` (`artisan('migrate')` exits 0 and the migration counts stay).
- [ ] **Step 2: Run** `php artisan test --filter=CompanySchemasTest` — Expected: FAIL (no `shared` schema).
- [ ] **Step 3: Implement.** `CentralPostgresConnection` extends `PostgresConnection`, returns `CompanySchemaBuilder` and adds `useSearchPath(string $path): void` (runs `set search_path to …` and updates its own config so `getConfig('search_path')` agrees). Register it with `Connection::resolverFor('pgsql', …)` in `AppServiceProvider::register()`. `CompanyMigrator` filters `getMigrationFiles()` by `SharedSchema::MIGRATIONS` (shared mode keeps them, company mode drops them), sets the search path (`shared`, or `"company_<slug>", shared`) and creates a missing company schema with `create schema if not exists`. Replace the `migrate` and `db:wipe` commands through `$this->app->extend()`, keeping every option the originals take (`--force`, `--seed`, `--step`, `--pretend`, `--graceful`, `--isolated`).
- [ ] **Step 4: Rework `tests/TestCase.php`:** override `refreshTestDatabase()` so the once-per-process step runs `migrate:fresh`, then creates the companies `test` (home) and `other` (both migrated, `other` with system seeders only), and `setUp()` opens `test` (Task 3's `CompanyContext::open`). Add `openCompany(string $slug): Company`.
- [ ] **Step 5: Run** `php artisan test --filter=CompanySchemasTest` — Expected: PASS.
- [ ] **Step 6: Commit** "Companies live in schemas of their own".

### Task 2: Install into a company

**Files:**
- Create: `app/Client/Domain/Companies/CompanyCreator.php`, `Console/CreateCompany.php` (`central:create-company {slug} --name= --tax-id= --fiscal-year-start= --enable=* --disable=*`)
- Modify: `app/Domain/Setup/Installer.php` (split `install()` into the migrate step and `installCompany(InstallOptions $options): array`), `app/Console/Commands/InstallCommand.php` (a first install creates the home company `--slug`, default `main`)
- Test: `tests/Feature/Client/Companies/CreateCompanyTest.php`

**Interfaces:**
- Consumes: `CompanyMigrator`, `CompanyContext::run()` (Task 3).
- Produces: `CompanyCreator::create(string $slug, string $name, InstallOptions $options, ?User $by): Company`: refuses a slug that is not `[a-z][a-z0-9]{1,30}` or exists; inserts the row, migrates the schema, runs `Installer::installCompany()` with the company open, assigns every active administrator, writes `company_created` to the new company's audit log.

- [ ] **Step 1: Write the failing tests:** `creates_a_company_ready_to_use` (after `create('third', 'PT Contoh Tiga', …)`: schema exists, `Preferensi` reads the company name there, the base currency is IDR, Central's groups exist, the administrator is assigned); `refuses_a_bad_or_taken_slug` (`'Third'`, `'test'`); `installer_reads_nothing_of_another_company` (company `test`'s preferences unchanged).
- [ ] **Step 2: Run** — Expected: FAIL.
- [ ] **Step 3: Implement**, with `installCompany()` doing what `install()` does after migrating; `ensureAdmin()` reuses the shared login by email.
- [ ] **Step 4: Run** `php artisan test --filter='CreateCompanyTest|Install'` — Expected: PASS.
- [ ] **Step 5: Commit** "The Owner can create a company from the command line".

### Task 3: Opening a company

**Files:**
- Create: `app/Client/Domain/Companies/CompanyContext.php`
- Modify: `app/Client/ClientServiceProvider.php` (the Livewire temporary-upload disk), `config/filesystems.php` stays as it is
- Test: `tests/Feature/Client/Companies/CompanyContextTest.php`

**Interfaces:**
- Produces: `CompanyContext::open(Company $c): void`, `close(): void` (path `shared`), `current(): ?Company`, `run(Company $c, callable $fn): mixed` (restores what was open). Opening sets the search path, `cache.prefix` = base prefix + `<slug>_` then `Cache::forgetDriver()`, the `local` and `public` disk roots (`storage_root` null = today's roots, else `storage/app/companies/<slug>/private` and `storage/app/public/companies/<slug>`, public URL `/storage/companies/<slug>`) then `Storage::forgetDisk()`, and resets `app()->forgetScopedInstances()` and `Format::forgetSymbol()`. Livewire's temporary uploads use the disk `livewire-tmp` (`storage/app/livewire-tmp`), the same for every company.

- [ ] **Step 1: Write the failing tests:** `an_item_made_in_one_company_is_not_in_another`; `preferences_are_per_company` (company name differs after `run()`); `cache_is_per_company`; `files_are_per_company` (`Storage::put` in `other` is not found in `test`); `temporary_uploads_share_one_disk`; `run_restores_the_company_that_was_open`.
- [ ] **Step 2: Run** — Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the new tests and then the whole suite in the background (`php artisan test > scratchpad/full-suite.log`) — Expected: all pass with every existing test running in company `test`.
- [ ] **Step 5: Commit** "Each company keeps its own data, files and cache".

### Task 4: Bringing today's database in

**Files:**
- Create: `app/Client/Domain/Companies/AdoptLegacySchema.php`, `Console/AdoptCompanies.php` (`central:adopt-companies --slug=javaindo --name=`)
- Test: `tests/Feature/Client/Companies/AdoptCompaniesTest.php`

**Interfaces:**
- Produces: `AdoptLegacySchema::run(string $legacy, string $shared, string $target, string $slug, string $name): void`, in one transaction: refuses when `$shared` exists or `$legacy` has no `users`; renames `$legacy` to `$target`; creates `$shared` and moves the shared tables into it with `alter table … set schema` (rows, ids, sequences and foreign keys follow); recreates an empty `$legacy`; creates the shared tables that are missing (`companies`, `company_user`) and records `SharedSchema::MIGRATIONS` as run in `$shared.migrations`; inserts the company (home, `storage_root` null) and assigns every login to it. The command calls it with `public`, `shared`, `company_<slug>`.

- [ ] **Step 1: Write the failing test** `adopts_a_single_company_schema`: build a fixture schema `legacy_fixture` (tables `users`, `sessions`, `items` with a foreign key to `users`, `audit_logs` with the append-only trigger, a `migrations` table with rows), run with `legacy_fixture`, `shared_fixture`, `company_fixture`; assert the rows and ids are kept, `company_fixture.items.created_by` still references `shared_fixture.users`, the trigger still refuses an update, the company and the assignment exist; a second run is refused.
- [ ] **Step 2: Run** — Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the test — Expected: PASS. Then the copy run: `createdb -T central central_adopt_copy`, run `DB_DATABASE=central_adopt_copy php artisan central:adopt-companies --slug=javaindo --name="Javaindo"`, then compare row counts of every table before and after, and sign in on the copy in the browser.
- [ ] **Step 5: Commit** "Today's company moves into a schema of its own".

### Task 5: Choosing and switching

**Files:**
- Create: `app/Client/Http/OpenCompany.php` (middleware), `app/Client/Filament/Pages/ChooseCompany.php` and its view, `app/Client/Domain/Companies/CompanyMemo.php` (Livewire component hook), `resources/views/client/shell/company-name.blade.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (persistent `OpenCompany`, the choice page route, "Switch company" above "Sign out", the company name in the topbar), `bootstrap/app.php` (`prependToPriorityList(EndInactiveSessions::class, OpenCompany::class)`, `OpenCompany` in the `web` group), `resources/js/shell/workspace.js` (storage key carries the company slug), `app/Client/Portal/PortalPanelProvider.php` (home company)
- Test: `tests/Feature/Client/Companies/ChooseCompanyTest.php`

**Interfaces:**
- Produces: session key `central.company` (company id). `OpenCompany`: on the admin panel's sign-in, password-reset, two-factor, choice and sign-out routes it opens the chosen company if still valid, else the home company; on every other admin route it needs a signed-in login assigned to an active chosen company, picks the only one when there is exactly one, and otherwise redirects to the choice page; every other web route (site, portal, signed photo links) opens the home company unless a staff session has chosen one. `CompanyMemo` writes the open company's id into every Livewire component's memo and refuses a request whose memo names another company with a redirect to the workspace and the notice "This page belonged to another company; it was reloaded."
- Produces: route `filament.admin.pages.choose-company` (`/admin/choose-company`), `ChooseCompany::choose(int $companyId)`: allowed only for an assigned active company; stores it, regenerates the session, records `company_opened` in that company's audit log, redirects to the panel home.

- [ ] **Step 1: Write the failing tests:** `several_companies_go_to_the_choice_page`; `one_company_goes_straight_in`; `no_company_shows_ask_the_owner`; `choice_lists_only_assigned_active_companies`; `an_unassigned_company_cannot_be_chosen` (Livewire call with another id is refused, and a session holding it is sent back to the choice page); `switch_company_is_beside_sign_out` (the user menu renders "Switch company" before "Sign out"); `topbar_names_the_open_company`; `stale_page_from_another_company_is_refused`; `site_and_portal_open_the_home_company`.
- [ ] **Step 2: Run** — Expected: FAIL.
- [ ] **Step 3: Implement.** The choice page is a Filament simple page (sign-in look): one card per company (logo, name), the open one marked; tokens from DESIGN.md, both themes; Indonesian strings.
- [ ] **Step 4: Run** the tests, `npm run build`, then check the page in Chromium in Light and Dark, English and Indonesian.
- [ ] **Step 5: Commit** "Staff choose a company after signing in and switch from the profile menu".

### Task 6: Jobs, commands and the schedule per company

**Files:**
- Create: `app/Client/Domain/Companies/QueueCompany.php`, `ConsoleCompany.php`, `Console/EachCompany.php` (`central:each-company {command*}`)
- Modify: `app/Providers/AppServiceProvider.php` (the schedule loop: each module's schedule registered once per active company, each event with `--company=<slug>` and its own overlap lock)
- Test: `tests/Feature/Client/Companies/CompanyRunnersTest.php`

**Interfaces:**
- Produces: queued payloads carry `central_company` (the open company's id); a worker opens it on `JobProcessing` and closes it after (`JobProcessed`, `JobFailed`, `JobExceptionOccurred`). Every artisan command takes the global option `--company=<slug>`; a top-level command with nothing open opens it or the home company; a command called while a company is open keeps it unless `--company` is given.

- [ ] **Step 1: Write the failing tests:** `a_job_runs_in_the_company_that_queued_it` (dispatched in `other`, run with `test` open, writes into `other`); `command_takes_a_company`; `nested_command_keeps_the_open_company`; `each_company_runs_a_command_everywhere`; `schedule_has_each_task_once_per_company`.
- [ ] **Step 2: Run** — Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** — Expected: PASS.
- [ ] **Step 5: Commit** "Queued work and the schedule run in the right company".

### Task 7: The Companies screen

**Files:**
- Create: `app/Client/Screens/CompanyScreen.php` (case `Companies = 'client__companies'`, group `Modul::Company`), `app/Client/Modules/CompaniesModule.php`, `app/Client/Filament/Resources/Companies/CompanyResource.php` and pages, `docs/standard/_notes/` section
- Modify: `config/client.php` (the module and screen), `lang/id.json`
- Test: `tests/Feature/Client/Companies/CompanyScreenTest.php`

**Interfaces:**
- Consumes: `CompanyCreator::create()`.
- Produces: the screen lists every company (name, slug, home, active, staff count); create (name, slug, NPWP, fiscal year start, modules) runs `CompanyCreator` in a queued job and shows "Being created" until ready; edit name, logo, active (the home company cannot be switched off); tab Staff (icon `heroicon-o-users`): the logins assigned, added and removed from a list of every active login; an administrator stays assigned. Administrator only: everyone else gets 403 and no tile.

- [ ] **Step 1: Write the failing tests:** `only_an_administrator_sees_companies`; `creates_a_company_from_the_screen`; `assigns_and_removes_staff_audited` (a `company_user_assigned` / `company_user_removed` row in that company's audit log, with the login's name); `the_home_company_stays_active`; `an_administrator_cannot_be_removed`.
- [ ] **Step 2: Run** — Expected: FAIL.
- [ ] **Step 3: Implement**, then `php artisan erp:standard`.
- [ ] **Step 4: Run** `php artisan test --filter='CompanyScreenTest|ScreenRouteTest|ModuleToggleTest|ShellMenuTest|StandardDocsTest|IndonesianTranslationTest|TranslationGuardTest'` — Expected: PASS.
- [ ] **Step 5: Commit** "The Owner creates companies and assigns staff to them".

### Task 8: The Users screen per company

**Files:**
- Modify: `app/Filament/Resources/Users/UserResource.php` (query: logins assigned to the open company), its create page (a new login is assigned to the open company)
- Test: `tests/Feature/Client/Companies/UsersPerCompanyTest.php`

**Interfaces:**
- Produces: `Company::current()->users()` (belongs-to-many through `company_user`); `User::scopeInOpenCompany(Builder $q)`.

- [ ] **Step 1: Write the failing tests:** `users_screen_lists_the_open_companys_logins`; `a_new_login_joins_the_open_company`; `groups_are_per_company` (Sales in `test`, Finance in `other`); `removed_login_still_named_on_history`.
- [ ] **Step 2: Run** — Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** — Expected: PASS.
- [ ] **Step 5: Commit** "Each company's Users screen lists its own staff".

### Task 9: Docs, deploy and the whole suite

**Files:**
- Modify: `CLAUDE.md` (Project, Architecture, Invariants "inside each company", Roles, Installing), the spec's "Base edits", `docs/DEPLOY.md` and `deploy/deploy.sh` (the one-time adopt step, guarded by "shared schema exists"), the guide (`docs/guide/src/10-masuk-ruang-kerja.md`: choosing and switching; a new section in the Owner's chapter: companies and staff), `docs/guide/central-panduan.pdf` (`npm run guide`)
- Test: the whole suite, Pint, `erp:standard`, `npm run smoke:shell`

- [ ] **Step 1:** Write the docs.
- [ ] **Step 2: Run** `php artisan test` (background), `vendor/bin/pint --test`, `php artisan erp:standard`, `npm run smoke:shell` — Expected: all pass, no change from `erp:standard`.
- [ ] **Step 3: Commit** "Docs and deploy for several companies".
