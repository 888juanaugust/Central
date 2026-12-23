# Buyer Portal Look Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The buyer portal's pages carry the staff panel's menu, navy band and sheet, on Filament's own layout, with nothing a buyer can do changed.

**Architecture:** The portal stays a plain Filament panel (`app/Client/Portal/PortalPanelProvider.php`). Four small pieces of markup come in through the panel's render hooks and settings (the page's name on the bar, the buyer's name and company, the trading name beside the mark, a fold control at the menu's foot); the portal's theme (`resources/css/filament/portal/theme.css`, which imports the panel's theme and its tokens) draws Filament's sidebar, top bar and page as the menu, the band and the sheet. Every rule is scoped to `.fi-panel-portal`.

**Tech Stack:** Laravel 13, Filament 5 (`->spa()`, Livewire 4 top bar and sidebar components), Tailwind 4, Alpine, PostgreSQL 16, Playwright (Chromium is installed), axe-core through `npm run a11y`.

**Spec:** `docs/superpowers/specs/2026-12-23-portal-look-design.md` (pictures in `docs/superpowers/specs/img/2026-12-23-portal-look/`).

**The mockup's files**, to start from, in the plan's workspace `.superpowers/sdd/2026-12-23-portal-look/` (git-ignored): `portal-look.css` (the stylesheet that made the approved pictures; tokens only, scoped to `.fi-panel-portal`), `report.md` (what it changes, what needs markup, what it chose), `shots.cjs` (the script that took the pictures and added the four stand-ins).

## Global Constraints

- No base file is edited. Everything lives in `app/Client/Portal` (Task 3 also in `app/Client/Filament` and `app/Client/Domain/Notify`), `resources/views/client/portal`, `resources/css/filament/portal/theme.css`, `tests/Feature/Client/Portal`, `tools/ui-smoke`, `tools/guide/capture.mjs`, `docs/`. If a step cannot be done without a base file, stop and report it.
- Every new CSS rule is scoped to the portal: each selector starts with `.fi-panel-portal`. The staff panel and the public site do not change: `npm run smoke:shell` and the staff suite stay green.
- Tokens only: no raw hex and no `rgb()` in `resources/css/filament/portal/theme.css`. Geist only; nothing loaded from a third party.
- Every string a person sees goes through `__()`. After adding strings run `node tools/i18n/wrap-literals.mjs` and `node tools/i18n/extract-strings.mjs id`, then translate the new keys in `lang/id.json`. Buttons are verbs.
- Light and dark are both checked for everything a person sees. Text contrast 4.5:1, an icon 3:1.
- Motion uses the token scale of `theme.css` and stands still under `prefers-reduced-motion`. A printed portal page is white, without the band.
- `--ae-radius-full` only for a radio, a switch and its knob, a spinner, a status dot.
- The customer sees the trading name (`App\Client\Site\Copy::shortName()`), never the staff system's name.
- What a page does is untouched: no change to a resource's table, form, action, query or right. The one exception is Task 3: how the cart shows a quantity, and the word on the links that open a document, in the portal and (asked by the owner) on the staff panel's own screens under `app/Client`.
- The footprint rule holds for code, strings, documents and commit messages: no other product is named.
- Commit messages say what changed for the product, with no tool or model name and no trailer.
- PostgreSQL only. One test run at a time (every run shares the `central_test` database). A task runs its own test files; the full suite runs at the gate.
- Before any edit to something a person sees, load the design skills CLAUDE.md names (`impeccable` and its `reference/craft-floor.md`, `make-interfaces-feel-better`, `filament-development`, `livewire-development`, `tailwindcss-development`). CLAUDE.md wins over a skill.
- Never leave a server running: start it, run the check and stop it in one command.

## Review Focus

- A buyer whose customer has an invoice past the notice day, and one past the freeze day: the aging banner stands first on the sheet, above the three figures, with its own colours, readable in both themes (Task 2 pictures it; `PortalScreensTest` already pins its text).
- Moving between pages without a full reload (`->spa()`): the bar's page name follows, also with the browser's back button (Task 2's smoke script).
- A long buyer name or customer name ("PT Sumber Makmur Sejahtera Abadi Nusantara"): it is cut with an ellipsis in the bar and never pushes the search or the avatar off; a name holding markup is escaped (Task 1 tests the escape, Task 2's smoke script the width).
- The menu folded: the fold survives a reload and a move to another page, each row keeps an accessible name, and the cart's count is still told (Task 2's smoke script).
- A window between 1024px and 1280px with the catalogue open: the page itself never scrolls sideways; a wide table scrolls inside its card (Task 2's smoke script, also at 390px and 768px).

---

### Task 1: The bar's and the menu's markup

**Files:**
- Modify: `app/Client/Portal/PortalPanelProvider.php`
- Create: `app/Client/Portal/Shell/Crumb.php`
- Create: `resources/views/client/portal/shell/crumb.blade.php`, `resources/views/client/portal/shell/user-id.blade.php`, `resources/views/client/portal/shell/menu-foot.blade.php`
- Modify: `lang/id.json` (new strings only)
- Test: `tests/Feature/Client/Portal/PortalShellTest.php`

**Interfaces:**
- Consumes: `App\Providers\Filament\AdminPanelProvider::brand(string $name, bool $named = false): View`; `App\Client\Site\Copy::shortName(): string`; the staff shell's class names, which the panel's theme already styles: `ae-crumb`, `ae-crumb-list`, `ae-crumb-part`, `ae-crumb-home`, `ae-crumb-home-icon`, `ae-crumb-home-name`, `ae-crumb-chevron` (see `resources/views/filament/shell/crumb.blade.php`), `ae-user-id`, `ae-user-name`, `ae-user-role` (see `resources/views/filament/shell/user-bar.blade.php`), `ae-side-fold`, `ae-side-icon`, `ae-side-name` (see `resources/views/filament/shell/side.blade.php`); the strings `Where you are`, `Home`, `Collapse menu`, `Expand menu`, which already have Indonesian.
- Produces, for Task 2's stylesheet and smoke script:
  - `App\Client\Portal\Shell\Crumb::parts(): array` — `list<array{label: string, url: ?string}>`: the trail of the page being rendered, without the home. Empty on the home; a list page: its navigation label, no url; a record page: the resource's navigation label with the list's url, then the record's title, no url. The last part is the current page. It reads the page from the request being rendered, so it is right on a full load and on a `wire:navigate` load.
  - In the top bar: `<nav class="ae-crumb" aria-label="{{ __('Where you are') }}" wire:ignore>` holding an `ol.ae-crumb-list` of `li.ae-crumb-part`: first an `a.ae-crumb-home` to the portal's home (`aria-label` the home's navigation label; on the home it carries `aria-current="page"` and shows `span.ae-crumb-home-name`); then one `li.ae-crumb-part` per part of `Crumb::parts()`, each opening with one `ae-crumb-chevron` icon: an `a` for a part with a url, a `span` with `aria-current="page"` for the last.
  - Before the user menu: `div.ae-user-id` with `span.ae-user-name` (the buyer's name) and `span.ae-user-role` (the customer's name).
  - At the sidebar's foot: `div.ae-side-foot` holding `button.ae-side-fold[type=button][aria-pressed]` with an `ae-side-icon` icon (`heroicon-o-chevron-double-left`) and `span.ae-side-name` reading `__('Collapse menu')`, `data-tip="{{ __('Expand menu') }}"`. It toggles Filament's own sidebar store (`$store.sidebar.isOpen`, `open()`, `close()`); `aria-pressed` is `true` while the menu is folded.
  - The menu's header shows the mark with `Copy::shortName()` beside it, visible; the browser's title keeps the "· Portal" form.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Client/Portal/PortalShellTest.php` (traits `Buyer`, `OrderFlow`; set up as `PortalScreensTest` does: one approved, delivered and invoiced order of the buyer's customer, one order of another customer). Each test signs in with `actingAsBuyer` and reads the page over HTTP (`$this->get(...)`), so the top bar and the sidebar are in the response:

```php
public function test_the_home_names_itself_on_the_bar(): void
{
    $html = $this->get('/portal')->assertOk()->getContent();
    $this->assertMatchesRegularExpression('/<nav[^>]*class="ae-crumb"[^>]*aria-label="'.preg_quote(__('Where you are'), '/').'"/', $html);
    $this->assertMatchesRegularExpression('/class="ae-crumb-home"[^>]*aria-current="page"/', $html);
    $this->assertSame(0, substr_count($html, 'ae-crumb-chevron'));
}

public function test_a_list_page_is_named_after_the_home(): void   // data: catalogue, cart, orders, invoices, claims
{
    foreach (['/portal/catalogue' => CatalogueResource::getNavigationLabel(), '/portal/cart' => CartPage::getNavigationLabel(), '/portal/orders' => OrderResource::getNavigationLabel(), '/portal/invoices' => InvoiceResource::getNavigationLabel(), '/portal/claims' => ClaimResource::getNavigationLabel()] as $path => $label) {
        $html = $this->get($path)->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'ae-crumb-chevron'), $path);
        $this->assertMatchesRegularExpression('/<span[^>]*aria-current="page"[^>]*>\s*'.preg_quote(e($label), '/').'\s*<\/span>/', $html, $path);
        $this->assertDoesNotMatchRegularExpression('/class="ae-crumb-home"[^>]*aria-current/', $html, $path);
    }
}

public function test_an_opened_order_shows_its_section_and_its_number(): void
{
    $html = $this->get(OrderResource::getUrl('view', ['record' => $this->order]))->assertOk()->getContent();
    $this->assertSame(2, substr_count($html, 'ae-crumb-chevron'));
    $this->assertStringContainsString('href="'.e(OrderResource::getUrl('index')).'"', $html);
    $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*'.preg_quote($this->order->number, '/').'/', $html);
}

public function test_another_customers_order_is_still_refused(): void
{
    $response = $this->get(OrderResource::getUrl('view', ['record' => $this->foreignOrder]));
    $this->assertContains($response->status(), [403, 404]);
    $this->assertStringNotContainsString($this->foreignOrder->number, (string) $response->getContent());
}

public function test_the_bar_says_who_is_signed_in_and_for_whom(): void
{
    $this->buyer->forceFill(['name' => 'Rina <b>Pembeli</b>'])->saveQuietly();
    $html = $this->get('/portal')->getContent();
    $this->assertMatchesRegularExpression('/class="ae-user-name">\s*Rina &lt;b&gt;Pembeli&lt;\/b&gt;/', $html);
    $this->assertMatchesRegularExpression('/class="ae-user-role">\s*'.preg_quote(e($this->customer->name), '/').'/', $html);
}

public function test_the_menu_carries_the_trading_name_and_a_fold_control(): void
{
    $html = $this->get('/portal')->getContent();
    $this->assertMatchesRegularExpression('/<button[^>]*type="button"[^>]*class="[^"]*ae-side-fold[^"]*"[^>]*aria-pressed=/', $html);
    $this->assertStringContainsString(e(__('Collapse menu')), $html);
    $this->assertStringContainsString(e(Copy::shortName()), $html);
    $this->assertStringContainsString('<title>', $html);
    $this->assertMatchesRegularExpression('/<title>[^<]*'.preg_quote(e(__('Portal')), '/').'/', $html);
}

public function test_the_sign_in_page_has_no_bar_or_menu_parts(): void
{
    auth('customer')->logout();
    $html = $this->get('/portal/login')->assertOk()->getContent();
    foreach (['ae-crumb', 'ae-user-id', 'ae-side-fold'] as $class) {
        $this->assertStringNotContainsString($class, $html);
    }
}

public function test_the_staff_panel_does_not_get_the_portals_parts(): void
{
    $this->actingAsStaff($this->owner);   // the administrator of the fixtures
    $html = $this->get('/admin')->assertOk()->getContent();
    $this->assertStringNotContainsString('ae-side-foot', $html);
}
```

Adjust the two regular expressions on attribute order to the markup you write (the assertions' meaning stays: which element, which attribute, which text). Use the fixture names the traits give (`$this->order`, `$this->foreignOrder`, `$this->customer`, the administrator) as `PortalScreensTest` builds them.

- [ ] **Step 2: Run them and see them fail**

Run: `php artisan test --filter=PortalShellTest`
Expected: FAIL (no `ae-crumb` in the response).

- [ ] **Step 3: Write `App\Client\Portal\Shell\Crumb::parts(): array`** and the three views, and register them in `PortalPanelProvider::panel()`: the crumb at `PanelsRenderHook::TOPBAR_START`, the buyer's name and company at `PanelsRenderHook::USER_MENU_BEFORE`, the fold control at `PanelsRenderHook::SIDEBAR_FOOTER`; `->brandLogo(fn (): View => AdminPanelProvider::brand(Copy::shortName(), named: true))` while `->brandName()` keeps the "· Portal" form. The top bar is its own Livewire component and does not hold the page: resolve the page from the request's route (the page class and its record parameter), and keep the crumb `wire:ignore` so a later update of the top bar does not blank it. A record's title comes from the resource (`getRecordTitle()`), after the resource's own scoping (a record the buyer may not see gives no part). All three render nothing when no buyer is signed in.

- [ ] **Step 4: Run the tests and the neighbours**

Run: `php artisan test --filter='PortalShellTest|PortalScreensTest|PortalAccessTest|IndonesianTranslationTest|TranslationGuardTest'`
Expected: PASS.

- [ ] **Step 5: See it once in a browser.** With the app running on a database that has the demo buyer (one command that starts and stops the server), sign in at `/portal/login`, click the menu's catalogue row and read the bar: the crumb says the catalogue's label without a full reload, and the home's name again after the browser's back button. If the top bar is kept across such a move and the crumb does not follow, make it follow (the page's trail is then handed to the bar on each move) before you commit.

- [ ] **Step 6: i18n tools, style, standard pages**

Run: `node tools/i18n/wrap-literals.mjs && node tools/i18n/extract-strings.mjs id` (expected: 0 literals wrapped, 0 untranslated after you translate any new key), `vendor/bin/pint --test` (passed), `php artisan erp:standard --check` (current; regenerate if it says otherwise).

- [ ] **Step 7: Commit**

```bash
git add app/Client/Portal tests/Feature/Client/Portal/PortalShellTest.php resources/views/client/portal/shell lang/id.json
git commit -m "Portal: the page's name, the buyer and a fold control on the bar and the menu"
```

### Task 2: The band, the menu and the sheet

**Files:**
- Modify: `resources/css/filament/portal/theme.css`
- Modify: `app/Client/Portal/PortalPanelProvider.php` (only if the menu's widths move to `sidebarWidth()` / `collapsedSidebarWidth()`)
- Create: `tools/ui-smoke/portal.mjs`; Modify: `package.json` (script `"smoke:portal": "node tools/ui-smoke/portal.mjs"`)
- Modify: `docs/design/DESIGN.md`, `CLAUDE.md` (one sentence in the Design section)
- Test: `tests/Feature/Client/Portal/PortalThemeTest.php`

**Interfaces:**
- Consumes: Task 1's markup and class names; the tokens of `resources/css/filament/admin/theme.css` (`--ae-band`, `--ae-band-height`, `--ae-band-field`, `--ae-band-edge`, `--ae-sheet-inset`, `--ae-sheet-edge`, `--ae-sheet-shade`, `--ae-side-width`, `--ae-side-width-folded`, the radius and motion tokens); the mockup's `portal-look.css`.
- Produces: the look of the spec's pictures on every portal page; `npm run smoke:portal`.

- [ ] **Step 1: Write the failing test** `tests/Feature/Client/Portal/PortalThemeTest.php`:

```php
private function css(): string { return (string) file_get_contents(resource_path('css/filament/portal/theme.css')); }

public function test_the_portal_theme_holds_no_raw_colour(): void
{
    $css = preg_replace('#/\*.*?\*/#s', '', $this->css());
    $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $css);
    $this->assertDoesNotMatchRegularExpression('/\brgba?\(/', $css);
}

public function test_the_shell_rules_reach_the_portal_alone(): void
{
    // Every selector of the shell block (after the marker comment "The portal's shell") starts with .fi-panel-portal.
    $block = substr($this->css(), strpos($this->css(), "The portal's shell"));
    preg_match_all('/(?:^|})\s*([^{}@\/]+)\{/m', preg_replace('#/\*.*?\*/#s', '', $block), $found);
    $this->assertNotEmpty($found[1]);
    foreach ($found[1] as $selectors) {
        foreach (explode(',', $selectors) as $selector) {
            $this->assertStringStartsWith('.fi-panel-portal', trim($selector), trim($selector));
        }
    }
}

public function test_the_band_stands_still_and_does_not_print(): void
{
    $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\)/', $this->css());
    $this->assertMatchesRegularExpression('/@media print\s*\{[^}]*\.fi-panel-portal/s', $this->css());
    $this->assertStringContainsString('var(--ae-band)', $this->css());
}
```

- [ ] **Step 2: Run it and see it fail**

Run: `php artisan test --filter=PortalThemeTest`
Expected: FAIL (no marker "The portal's shell", no `var(--ae-band)`).

- [ ] **Step 3: Know the starting point.** With the app running, take `npm run a11y -- --portal /portal /portal/catalogue /portal/cart /portal/orders /portal/invoices /portal/claims` in light and with `--dark` before any CSS change, and keep the output: a finding that is there before is not this task's.

- [ ] **Step 4: Write the stylesheet.** Append the shell block to `resources/css/filament/portal/theme.css`, starting from the mockup's `portal-look.css`, under the marker comment `/* ---------- The portal's shell: ... ---------- */`. It now styles Task 1's real markup, so drop what only served the script's stand-ins. It must give: the band and the bar; the menu with its fold to icons and Filament's drawer under 1024px; the sheet; the credit strip as figures; the heading; the catalogue's closer columns and pinned "Add to cart" (not on phones); dark; reduced motion; print. Also: remove the empty strip above the catalogue's search on a phone; keep the aging banner's colours and put it first on the sheet; cut a long name in the bar with an ellipsis and hide `ae-user-id` under 640px; show the cart's count when the menu is folded.

- [ ] **Step 5: Write `tools/ui-smoke/portal.mjs`** after the pattern of `tools/ui-smoke/shell.mjs` (same sign-in helper and exit code; `PORTAL_EMAIL` / `PORTAL_PASSWORD`, default `buyer@example.test` / `password`; `APP_URL` default `http://127.0.0.1:8000`). It writes nothing: it never adds to the cart or submits a form. Checks, each printed `ok` or `fail`:
  1. At 1440×900 on `/portal`: the bar's ground is the band's colour; the sheet's top lies inside the band (its top is less than the band's bottom); the three figures are in one row.
  2. The crumb reads the home's name; after a click on the menu's catalogue row (no full reload: `window.__mark` set before the click is still there) it reads the catalogue's label; after `page.goBack()` it reads the home's name again.
  3. On an opened order (the first row's link in `/portal/orders`): the crumb has the section as a link and the order's number as the current page.
  4. The fold control folds the menu (the sidebar's width becomes `--ae-side-width-folded`), `aria-pressed` turns `true`, every row still has an accessible name, the fold survives a reload and a move to another page; a second click opens it again.
  5. At 1440, 1100, 768 and 390 wide on `/portal`, `/portal/catalogue`, `/portal/cart`, `/portal/orders`: `document.documentElement.scrollWidth <= clientWidth` (the page never scrolls sideways).
  6. At 1440 on `/portal/catalogue`: the first row's "Add to cart" button lies inside the viewport.
  7. At 390 wide: the drawer opens from the bar's button and closes with Escape; the catalogue's table card has no empty strip above its search (the search field's top is within 24px of the card's top).
  8. A long name: set `.ae-user-name` and `.ae-user-role` to 60 characters in the page (DOM only) at 1100 wide: the search field and the avatar stay inside the viewport.
  9. In the dark theme on `/portal`: the bar's ground is the dark band's colour and the sheet's ground the dark canvas.

- [ ] **Step 6: Run everything a browser can tell**, each as one command that starts and stops the server, on a database with the demo buyer:

`npm run build` then `npm run smoke:portal` (every check `ok`), `npm run smoke:shell` (as before this task: the staff shell is untouched), `npm run a11y -- --portal /portal /portal/catalogue /portal/cart /portal/orders /portal/invoices /portal/claims` in light and with `--dark` (no finding that Step 3 did not have), and the same for one opened order.

- [ ] **Step 7: Look.** Take pictures at 1440×900 (light and dark) of the home, the catalogue, the cart, the orders, an order, the invoices and the claims, and at 390×844 of the home, the catalogue and the open drawer; put each beside the spec's picture of it. Fix what is off in one batch and look once more. For the aging banner, show both states by adding the banner's own markup to the page in the browser (no database change) and take one picture of each in both themes.

- [ ] **Step 8: Documents.** `docs/design/DESIGN.md`: how the portal is drawn (which parts it shares with the workspace, what it leaves out, the phone layout). `CLAUDE.md`, Design section: one sentence after "The buyer portal and the public site are built from the same tokens and typeface; they are not the workspace" saying the portal carries the menu, the band and the sheet on Filament's own layout.

- [ ] **Step 9: Tests, style, commit**

Run: `php artisan test --filter='PortalThemeTest|PortalShellTest|ThemeContrastTest|SiteTokensTest|ShellMenuTest'` (PASS), `vendor/bin/pint --test` (passed).

```bash
git add resources/css/filament/portal/theme.css tools/ui-smoke/portal.mjs package.json tests/Feature/Client/Portal/PortalThemeTest.php docs/design/DESIGN.md CLAUDE.md app/Client/Portal
git commit -m "Portal: the menu, the navy band and the sheet of the staff panel on the buyer's pages"
```

### Task 3: The cart's quantity and the word on the open link

The owner asked for these on 2026-12-23, after approving the look ("fix the cart quantity and Terbuka link too", then "fix the staff panel links too"). They are the only changes of this plan to what a page says; nothing a buyer or a staff member can do changes.

**Files:**
- Modify: `app/Client/Portal/Filament/Pages/CartPage.php`
- Modify: `app/Client/Portal/Filament/Widgets/OpenInvoices.php`, `app/Client/Portal/Filament/Widgets/LastOrders.php`, `app/Client/Portal/Filament/Resources/Orders/OrderResource.php`, `app/Client/Portal/Filament/Resources/Invoices/InvoiceResource.php`
- Modify, on the staff panel (all of them Central's own files): `app/Client/Filament/Pages/OrderApprovals.php`, `app/Client/Filament/Pages/CountSheets.php`, `app/Client/Filament/Resources/ExpenseClaims/ExpenseClaimResource.php`, `app/Client/Filament/Resources/SettlementClaims/SettlementClaimResource.php`, `app/Client/Filament/Resources/ReturnClaims/ReturnClaimResource.php`, `app/Client/Domain/Notify/Notify.php`, and any other place the sweep of Step 3 finds
- Modify: `lang/id.json` (new keys only), `tools/ui-smoke/*.mjs` and `tools/guide/capture.mjs` (only where a script finds a link by its old word)
- Test: `tests/Feature/Client/Portal/CartTest.php`, `tests/Feature/Client/Portal/PortalScreensTest.php`, `tests/Feature/Client/OpenLinkWordingTest.php`

**Interfaces:**
- Consumes: `App\Domain\Shared\Format::quantity()` (how a quantity is shown elsewhere); the strings `Open order` ("Buka pesanan"), `Open invoice` ("Buka faktur"), `Open record` ("Buka data") and `View` ("Lihat"), which already have Indonesian; `App\Client\Portal\Cart::setQuantity()` (unchanged).
- Produces: nothing a later task builds on. Task 4 retakes the pictures that show both.

**The two defects:**
1. The cart's quantity field shows the stored decimal as it is (`20.0000`). It shows the quantity without trailing zeros: `20` for twenty, `2.5` for two and a half. The field stays a number input a buyer can type into, so its value is a plain number with a dot and no thousands separator, in either language. What is saved is unchanged: `Cart::setQuantity()` gets what the buyer typed, and the base quantity is still derived from the item on the server.
2. The link that opens an order or an invoice (the two home widgets, the Orders list, the Invoices list) uses `__('Open')`, whose Indonesian is the adjective "Terbuka" (right for a status, a filter and an aging column, wrong on a link). Each link names what it opens: `__('Open order')` and `__('Open invoice')`. The key `Open` and its Indonesian stay as they are for the adjective (the Invoices filter `Open`, the reports).
3. The staff panel has the same word on the same kind of link: the row link of Order Approvals (an order), of Count Sheets (a count sheet), of the three claims lists (expense, settlement and return claims), and the button of a notification. Each names what it opens: `__('Open order')`, a new `__('Open count sheet')` ("Buka lembar hitung"; check the word the Count Sheets screen uses for itself in `lang/id.json`), a new `__('Open claim')` ("Buka klaim"). The notification's button may open any record or screen: read the callers of `Notify::send()`; if every caller passes a record's address use `__('Open record')`, otherwise `__('View')`. Every other use of `Open` on the staff panel is the adjective (a status, a filter option, an aging column) and stays.

- [ ] **Step 1: Write the failing tests**

```php
// CartTest
public function test_the_cart_shows_a_quantity_without_trailing_zeros(): void
{
    // a cart line of 20 and one of 2.5, built the way this class builds lines
    $html = Livewire::test(CartPage::class)->html();
    $this->assertStringContainsString('value="20"', $html);
    $this->assertStringContainsString('value="2.5"', $html);
    $this->assertStringNotContainsString('20.0000', $html);
    $this->assertStringNotContainsString('2.5000', $html);
}

public function test_a_quantity_typed_into_the_cart_is_saved_as_before(): void
{
    // update the quantity column to '7' through the table, as the existing quantity test does,
    // then: the line holds 7, and the page shows value="7"
}

// PortalScreensTest
public function test_the_links_that_open_a_document_say_what_they_open_in_indonesian(): void
{
    app()->setLocale('id');
    Livewire::test(ListOrders::class)->assertSee('Buka pesanan')->assertDontSee('Terbuka');
    Livewire::test(LastOrders::class)->assertSee('Buka pesanan')->assertDontSee('Terbuka');
    Livewire::test(OpenInvoices::class)->assertSee('Buka faktur')->assertDontSee('Terbuka');
    Livewire::test(ListInvoices::class)->assertSee('Buka faktur');   // "Terbuka" stays here: it is the filter's name
}

// tests/Feature/Client/OpenLinkWordingTest.php
public function test_no_link_or_button_of_the_layer_is_labelled_with_the_adjective(): void
{
    // Reads the PHP and Blade files under app/Client and resources/views/client: no `Action::make(...)->label(__('Open'))`,
    // no `ViewAction::make()->label(__('Open'))`, no `EditAction`/link labelled `__('Open')`. A status, a filter, a column
    // heading or a select option may keep the word. Fails with the file and line of each offender.
}

public function test_the_staff_links_say_what_they_open_in_indonesian(): void
{
    app()->setLocale('id');
    // signed in as the administrator, with one waiting order, one count sheet and one claim of each kind built from the fixtures:
    // Order Approvals shows 'Buka pesanan'; Count Sheets 'Buka lembar hitung'; each claims list 'Buka klaim';
    // a notification sent through Notify::send() with an address carries the chosen verb, not 'Terbuka'.
}
```

If a quantity of 2.5 cannot be put into a cart line for this item (a unit that takes whole numbers only), use the fractional case the fixtures allow and say so; the whole-number case is the one the owner saw. If "Terbuka" legitimately shows on a list as a status of a row, narrow that assertion to the row's action and say so.

- [ ] **Step 2: Run them and see them fail**

Run: `php artisan test --filter='CartTest|PortalScreensTest'`
Expected: FAIL (`20.0000` in the cart; "Terbuka" on the links).

- [ ] **Step 3: Sweep, then change.** List every use of the key `Open` in `app`, `resources/views` and `tools` (`grep -rn "__('Open')"`, and the double-quoted form) and mark each as a link or button (changes) or an adjective (stays); put the table in the report. A use in a base file (outside `app/Client` and `resources/views/client`) that is a link or a button is not changed: report it. Then change the cart's quantity column, the four portal labels and the staff labels. The column shows the trimmed number as the input's value and still hands the typed value to `Cart::setQuantity()`; a quantity that fails the column's rules still shows the rule's message. No change to the column's rules, to the cart's totals or to `Cart`.

- [ ] **Step 4: Run the tests and the neighbours**

Run: `php artisan test --filter='CartTest|CheckoutTest|ReorderTest|PortalScreensTest|PortalShellTest|OpenLinkWordingTest|IndonesianTranslationTest|TranslationGuardTest'` plus the test classes of the staff screens you touched (look their names up: Order Approvals, Count Sheets, the three claims, Notify)
Expected: PASS.

- [ ] **Step 5: See both in a browser** on the guide's database (one command that starts and stops the server; pages only opened, nothing typed into the cart): the cart shows `20` where it showed `20.0000`; the Orders list, the Invoices list and the home's two cards show "Buka pesanan" / "Buka faktur", at 1440px and at 390px without a row breaking its layout; on the staff panel, Order Approvals, Count Sheets and one claims list show their new words inside a tab without a row breaking. `npm run smoke:portal` and `npm run smoke:shell` still pass.

- [ ] **Step 6: i18n tools, style, standard pages, commit**

Run: `node tools/i18n/wrap-literals.mjs && node tools/i18n/extract-strings.mjs id` (0 wrapped, 0 untranslated), `vendor/bin/pint --test`, `php artisan erp:standard --check`.

```bash
git add app/Client tests/Feature/Client lang/id.json tools
git commit -m "The cart shows 20, not 20.0000; a link that opens a document says what it opens, in the portal and the staff panel"
```

### Task 4: The guide's portal chapter

**Files:**
- Modify: `docs/guide/src/18-portal.md` (and any other chapter that describes the portal's layout)
- Modify: `tools/guide/capture.mjs` (only if an entry's selector or crop misses)
- Modify: the chapters of `docs/guide/src/` that name a renamed link (13, 14, 16, 20)
- Regenerate: the staff pictures that show a renamed link, and `docs/guide/img/portal-beranda.jpg`, `portal-katalog.jpg`, `portal-keranjang.jpg`, `portal-pesanan.jpg`, `portal-faktur.jpg`, `portal-klaim-form.jpg`, `portal-klaim.jpg`; `docs/guide/central-panduan.pdf`

**Interfaces:**
- Consumes: the portal as built by Tasks 1, 2 and 3; `docs/guide/README.md` (how the guide is written, pictured and built).

- [ ] **Step 1: Read `docs/guide/src/18-portal.md` against the running portal** and rewrite every sentence that says where something is on the page (the menu, the bar, the search, the figures, the fold control, the drawer on a phone) so it matches; names of things on screen are the app's Indonesian labels. The guide follows Task 3 in every chapter: each sentence that tells the reader to click **Terbuka** on a row or a notification (`grep -n "Terbuka" docs/guide/src/*.md`: chapters 13, 14, 16, 18 and 20 have them) names the link as the app now shows it; a sentence where **Terbuka** is a status, a filter or a report's name stays. Search the other chapters: `grep -n -i "portal" docs/guide/src/*.md`.
- [ ] **Step 2: Retake the pictures**: the seven of the portal, `npm run guide:shots -- portal-beranda portal-katalog portal-keranjang portal-pesanan portal-faktur portal-klaim-form portal-klaim`, and every staff picture that shows a link Task 3 renamed (Order Approvals, Count Sheets, the claims lists, a notification: find them by opening the pictures the changed chapters use), with the app running on the guide's demo database. Open each: the new look, made-up names only, nothing cut off.
- [ ] **Step 3: Rebuild the PDF**: `npm run guide` (no `--draft`, no missing image); look at the portal chapter's pages.
- [ ] **Step 4: Tests and commit**

Run: `php artisan test --filter='Guide|FootprintTest'` (PASS).

```bash
git add docs/guide tools/guide/capture.mjs
git commit -m "User guide: the buyer portal's pages in their new look"
```

### Gate

- [ ] `vendor/bin/pint --test`; `npm run build`; `node tools/i18n/wrap-literals.mjs && node tools/i18n/extract-strings.mjs id` (0 wrapped, 0 untranslated); `php artisan erp:standard --check`; the full suite alone in the background (no failure); `npm run smoke:portal`, `npm run smoke:shell`, `npm run smoke -- --portal /portal /portal/catalogue`; `npm run a11y -- --portal` on the seven pages in both themes (no new finding). Push.

---

## Not in this plan

- The sign-in, password and profile pages (Filament's simple layout).
- The filter count of 0 and wide tables on a phone: seen, not about the look; the owner decides. (The cart's `20.0000` and the "Terbuka" link were asked for and are Task 3.)
- The public site.
