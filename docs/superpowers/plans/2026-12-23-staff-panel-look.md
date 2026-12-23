# Staff Panel Look Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give the staff panel the approved look: a named menu on the left, a navy band with the content sheet over it, boxed tabs, a module's screens in the main area, a home that starts work, and a pastel palette with small corners on all three surfaces.

**Architecture:** The shell is restyled in place: Filament's layout and topbar and the workspace's tab and frame engine stay; the rail's Blade and Alpine become the named menu, the pop-up card becomes a view inside the sheet, and CSS draws the band, the sheet and the tabs. The workspace script owns the shell's state and tells the menu and the breadcrumb through one window event. The home reads a small registry of waiting sections that the base and Central's modules fill; nothing on the home writes.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Alpine, Tailwind 4, PostgreSQL 16, Vite, Playwright (the smoke and accessibility scripts).

**Spec:** `docs/superpowers/specs/2026-12-22-staff-panel-look-design.md` (approved by the owner on 2026-12-23). Read it first; this plan gives names, files and tests, the spec gives every value and rule. Its four pictures are in `docs/superpowers/specs/img/2026-12-22-staff-panel-look/`.

## Global Constraints

- Tokens only: a component never holds a raw hex or `rgb()`; values live in the token blocks of `resources/css/filament/admin/theme.css` and are repeated in `resources/css/site.css` (`SiteTokensTest` pins both rules).
- Geist only; nothing loaded from a third party; the public site's content security policy is untouched (no new inline script or style there).
- Every string a person sees goes through `__()`. After adding strings run `node tools/i18n/wrap-literals.mjs` and `node tools/i18n/extract-strings.mjs id`, then translate the new keys: `lang/id.json` for strings of base files, `app/Client/lang/id.json` for strings under `app/Client`. Buttons are verbs.
- Light and dark are both checked for every task that changes what a person sees. Text contrast 4.5:1, an icon 3:1.
- Motion uses the token scale of `theme.css` and stands still under `prefers-reduced-motion`: every new selector that moves joins the "Reduced motion" block at the end of `theme.css`.
- `--ae-radius-full` only for a radio, a switch and its knob, a spinner, a status dot.
- Base files are edited only where the spec's "Base edits" names them. Everything Central adds goes under `app/Client`.
- No existing assertion is dropped: one that names the rail or a tile kind moves to the new markup in the same commit.
- The home writes nothing. In particular `AgingDate::issued()` is never called from the home: Central's implementation stamps `accepted_at` when it is empty.
- The footprint rule holds for code, strings, documents and commit messages: the product in the owner's photo and the product the base was studied from are never named.
- Commit messages say what changed for the product, with no tool or model name and no trailer.
- PostgreSQL only. One test run at a time (every run shares the `central_test` database, and a killed `php artisan test` leaves its child running). A task runs its own test files; the full suite (about 11 minutes) runs at each stage gate, in the background, written to a log.
- Before any edit to something a person sees, load the design skills CLAUDE.md names (`impeccable` and its `reference/craft-floor.md`, `make-interfaces-feel-better`, `transitions-dev`, `filament-development`, `livewire-development`, `tailwindcss-development`). CLAUDE.md wins over a skill.
- **Running a browser check.** Never leave a server running. Start it, run the check and stop it in one command:
  `npm run build && (php artisan serve --port 8000 >/dev/null 2>&1 & echo $! > /tmp/serve.pid; sleep 3; npm run smoke:shell; R=$?; kill $(cat /tmp/serve.pid); exit $R)`

## Review Focus

Inputs the spec implies and no rule of it names. Each has its test in the task that owns the code.

1. **A client `primary` colour in `config/client.php`.** The accent follows it, and nothing of the old palette survives in the tokens derived from it (Task 3).
2. **A half-typed form in a tab while a module's menu opens and closes over it; a tab whose page is not a menu screen.** The form keeps what was typed; the breadcrumb shows the tab's title alone (Tasks 7 and 10).
3. **Browser storage refused** (a private window). The menu still folds for the visit and no script error is thrown (Task 8).
4. **Ten open tabs in a 1024px window.** The tab row scrolls and the tab just opened is in view (Task 9).
5. **A waiting row with no party and no amount; a 60-character customer name; a long Indonesian screen name in a 112px tile.** Nothing errors and nothing spills out of its box (Tasks 7 and 17).

## File structure

| File | Responsibility |
|---|---|
| `resources/css/filament/admin/theme.css` | Token values, corner scale, the shell's rules, the home's rules |
| `resources/css/site.css`, `docs/guide/guide.css` | The same tokens repeated; the inverted button on a band |
| `app/Filament/Shell/Hue.php` (new) | A screen's icon colour |
| `app/Filament/Shell/Menu.php` | Groups, kind groups, tiles with hue and solid icon, the screen index |
| `resources/views/filament/shell/side.blade.php`, `resources/js/shell/side.js` (renamed from `rail.*`) | The named menu: rows, fold, drawer, tooltip |
| `resources/views/filament/shell/workspace.blade.php`, `resources/js/shell/workspace.js` | Tabs, frames, a module's menu, the shell's state and its event |
| `resources/views/filament/shell/crumb.blade.php` (new) | The breadcrumb in the bar |
| `app/Filament/Shell/Waiting/*` (new) | The waiting row, the section contract, the registry, the Approvals section |
| `app/Client/Shell/*` (new) | Central's sections, the overdue block, the shortcuts by role |
| `app/Filament/Shell/Shortcuts.php`, `ShortcutSource.php`, `ScreenSearch.php` (new) | The home's shortcuts, the search over screens |
| `app/Livewire/HomeSearch.php`, `WaitingColumn.php` and their views (new) | The home's search field, the waiting column |
| `app/Filament/Pages/Dashboard.php`, `resources/views/filament/shell/home.blade.php` (new) | The home page |

---

## Stage 1: palette and corners

The old rail keeps working in the new colours. Ships alone.

### Task 1: Token values and the contrast test

**Files:**
- Create: `tests/Feature/ThemeContrastTest.php`
- Modify: `resources/css/filament/admin/theme.css` (`:root` and `.dark` token blocks; every rule that reads a token removed below)
- Modify: `docs/design/DESIGN.md` ("Color (light, the default)", "Color (dark mode)")

**Interfaces:**
- Produces: the tokens of the spec's "Tokens" table and the twenty `--ae-hue-<name>` / `--ae-hue-<name>-soft` tokens, in `:root` (light) and `.dark`. Later tasks read `--ae-band`, `--ae-on-band`, `--ae-on-band-muted`, `--ae-band-field`, `--ae-band-edge`, `--ae-sheet-edge`, `--ae-sheet-shade`, `--ae-tab-edge`, `--ae-rule`, `--ae-ink-2`.

- [ ] **Step 1: Write the failing test.** A plain `PHPUnit\Framework\TestCase` (no database), built like `tests/Feature/Client/Site/SiteTokensTest.php`: it reads the `:root` block as light and the `.dark` block laid over it as dark.

```php
/** @return iterable<string, array{string, string, float, 3?: string}> foreground token, ground token, least ratio, token the ground is laid over */
public static function pairs(): iterable
{
    yield 'ink on canvas' => ['--ae-ink', '--ae-canvas', 4.5];
    yield 'second ink on surface' => ['--ae-ink-2', '--ae-surface', 4.5];
    yield 'muted on canvas' => ['--ae-muted', '--ae-canvas', 4.5];
    yield 'muted on surface' => ['--ae-muted', '--ae-surface', 4.5];
    yield 'muted on sunken' => ['--ae-muted', '--ae-surface-sunken', 4.5];
    yield 'placeholder on surface' => ['--ae-placeholder', '--ae-surface', 4.5];
    yield 'accent on surface' => ['--ae-accent', '--ae-surface', 4.5];
    yield 'accent on canvas' => ['--ae-accent', '--ae-canvas', 4.5];
    yield 'accent on its soft ground' => ['--ae-accent', '--ae-accent-soft', 4.5];
    yield 'text on a primary button' => ['--ae-on-accent', '--ae-accent-fill', 4.5];
    yield 'text on a primary button under the pointer' => ['--ae-on-accent', '--ae-accent-strong', 4.5];
    yield 'text on the band' => ['--ae-on-band', '--ae-band', 4.5];
    yield 'second text on the band' => ['--ae-on-band-muted', '--ae-band', 4.5];
    yield 'placeholder in the band field' => ['--ae-on-band-muted', '--ae-band-field', 4.5, '--ae-band'];
    yield 'the count on the bell' => ['--ae-on-accent', '--ae-danger-fill', 4.5];
    foreach (['success', 'warning', 'danger', 'info', 'neutral'] as $status) {
        yield "{$status} badge" => ["--ae-{$status}-fg", "--ae-{$status}-bg", 4.5];
    }
    foreach (['teal', 'orange', 'violet', 'green', 'pink', 'blue', 'amber', 'indigo', 'red', 'purple'] as $hue) {
        yield "{$hue} icon on its ground" => ["--ae-hue-{$hue}", "--ae-hue-{$hue}-soft", 3.0];
    }
}

#[DataProvider('pairs')]
public function test_a_pair_reads_in_both_themes(string $fg, string $bg, float $least, ?string $under = null): void
{
    foreach (['light', 'dark'] as $theme) {
        $this->assertGreaterThanOrEqual($least, $this->ratio($theme, $fg, $bg, $under), "{$fg} on {$bg}, {$theme}");
    }
}

public function test_the_rail_colours_and_the_tab_line_are_gone(): void
{
    $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/filament/admin/theme.css');
    foreach (['--ae-rail-bg', '--ae-rail-icon', '--ae-rail-hover', '--ae-tabstrip-line'] as $gone) {
        $this->assertStringNotContainsString($gone, $css);
    }
}
```

`ratio()` is the WCAG relative-luminance ratio. A value is `#rrggbb` or `rgb(r g b / a)`; a translucent ground is composited over `$under` first; a `var(--x)` value is followed once.

- [ ] **Step 2: Run it.** `php artisan test tests/Feature/ThemeContrastTest.php`. Expected: FAIL (the new tokens do not exist; the removed ones do).

- [ ] **Step 3: Set the tokens in `theme.css`.** Every row of the spec's "Tokens" table and the ten hue pairs, light in `:root`, dark in `.dark`. Also, as the spec's paragraph under the table says: the shadows take the ink `35 42 77` in light, `--ae-shadow-btn` takes `64 100 208`, and the dark `--gray-950/900/800` take the dark canvas, surface and sunken surface. `--ae-accent-strong` becomes a plain value in both themes (it is a `color-mix` today).

- [ ] **Step 4: Move the old rail onto the band tokens.** In the rules of `theme.css`: `--ae-rail-bg` → `--ae-band`, `--ae-rail-icon` → `--ae-on-band-muted`, `--ae-rail-icon-active` → `--ae-on-band`, `--ae-rail-hover` → `--ae-band-field`, `--ae-tabstrip-line` → `--ae-rule`; `.ae-bars-track` (the Product Analytics bars) takes `--ae-neutral-bg` and loses its hex fallback. Delete the five old declarations from both blocks. Leave for stage 2: `--ae-rail-width`, `--ae-tabstrip-height`, the nine `--ae-tile-*` tokens, the `--dropdown-*` tokens.

- [ ] **Step 5: Run the tests.** `php artisan test tests/Feature/ThemeContrastTest.php tests/Feature/ThemeBuildTest.php`. Expected: PASS. (`SiteTokensTest` fails until Task 4; that is expected inside this stage.)

- [ ] **Step 6: Rewrite DESIGN.md's two colour tables** from the spec's table, with the new, renamed and removed tokens, and commit.

```bash
git add tests/Feature/ThemeContrastTest.php resources/css/filament/admin/theme.css docs/design/DESIGN.md
git commit -m "Staff panel look: the pastel palette, with a test that pins its contrast"
```

### Task 2: Corners

**Files:**
- Create: `tests/Feature/ThemeShapeTest.php`
- Modify: `resources/css/filament/admin/theme.css` (radius tokens; `.fi-badge`; the segmented tabs under "Tabs as pills"; `.ae-tab-close`; a new rule for `.fi-avatar`)
- Modify: `docs/design/DESIGN.md` ("Radius", "Badges", "Tabs")

- [ ] **Step 1: Write the failing test** (plain `TestCase`).

```php
public function test_the_corner_scale(): void
{
    $light = $this->tokens('resources/css/filament/admin/theme.css');
    $this->assertSame(['5px', '4px', '3px', '999px'], [$light['--ae-radius'], $light['--ae-radius-md'], $light['--ae-radius-sm'], $light['--ae-radius-full']]);
    $this->assertSame(
        ['2px', '3px', '3px', '4px', '5px', '5px', '5px'],
        array_map(fn (string $step) => $light["--radius-{$step}"], ['xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl']),
    );
}

public function test_only_shapes_round_by_nature_are_round(): void
{
    $this->assertSame(['.fi-badge.fi-color::before'], $this->roundSelectors('resources/css/filament/admin/theme.css'));
}
```

`roundSelectors()` returns the selector of every rule whose `border-radius` is `var(--ae-radius-full)`, `50%`, `999px` or `9999px`. Task 4 adds the site's list to this test.

- [ ] **Step 2: Run it.** `php artisan test tests/Feature/ThemeShapeTest.php`. Expected: FAIL.

- [ ] **Step 3: Set the scale.** The three `--ae-radius*` values, and the seven `--radius-*` variables in the same `:root` block (an unlayered `:root` rule wins over Tailwind's theme layer; the mockup proved it on a real page). `.fi-badge` and the segmented tabs take `--ae-radius-sm`; `.ae-tab-close` takes `--ae-radius-sm`; `.fi-avatar` takes `--ae-radius-md`.

- [ ] **Step 4: Run the test.** Expected: PASS.

- [ ] **Step 5: Sweep the running pages for pills and circles.** `npm run build`, then with the server up (the Global Constraints command, with a scratch Playwright script outside the repository in place of the smoke script), on `/admin/dashboard`, `/admin/customer/sales-invoice` and `/admin/customer/sales-invoice/create`, light and dark, evaluate:

```js
[...document.querySelectorAll('*')].filter((el) => {
    const box = el.getBoundingClientRect();
    const radius = parseFloat(getComputedStyle(el).borderTopLeftRadius);
    return box.width >= 8 && box.height >= 8 && radius >= Math.min(box.width, box.height) / 2 - 0.5;
}).map((el) => String(el.className)).filter((name, i, all) => all.indexOf(name) === i);
```

Expected: only radios, switches and their knobs, spinners and status dots. Give anything else its corner in `theme.css` by its Filament class and run the sweep once more.

- [ ] **Step 6: Update DESIGN.md's radius table and the lines that call badges, avatars or tabs pills, and commit.**

```bash
git add tests/Feature/ThemeShapeTest.php resources/css/filament/admin/theme.css docs/design/DESIGN.md
git commit -m "Staff panel look: corners of three to five pixels, round only where a shape is round by nature"
```

### Task 3: Filament's palette in both panels, and a client's own accent

**Files:**
- Create: `tests/Feature/PanelColoursTest.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (`->colors()`), `app/Client/Portal/PortalPanelProvider.php` (`->colors()`)
- Modify: `resources/css/filament/admin/theme.css` (`.dark` `--primary-*` and `--info-*` ramps)
- Modify: `resources/views/filament/shell/head.blade.php`

- [ ] **Step 1: Write the failing tests.**

```php
public function test_both_panels_lead_with_the_new_accent(): void
{
    foreach (['admin', PortalPanelProvider::ID] as $panel) {
        $colors = Filament::getPanel($panel)->getColors();
        $this->assertSame('#4467d3', $colors['primary'], $panel);
        $this->assertSame('#4467d3', $colors['info'], $panel);
    }
}

// Review Focus 1
public function test_a_clients_own_primary_drives_the_accent_and_carries_nothing_of_the_old_palette(): void
{
    config(['client.theme.colors.primary' => '#0a7f62']);
    $html = view('filament.shell.head')->render();

    $this->assertStringContainsString('--ae-accent: #0a7f62', $html);
    $this->assertStringContainsString('--ae-accent-fill: #0a7f62', $html);
    $this->assertStringNotContainsString('#0f1219', $html);
}
```

- [ ] **Step 2: Run them.** `php artisan test tests/Feature/PanelColoursTest.php`. Expected: FAIL.

- [ ] **Step 3: Change the colours.** `primary` and `info` to `#4467d3` in both providers. In `head.blade.php` the dark rule mixes against the dark canvas by token (`var(--ae-canvas)`) instead of the old literal. Retune the dark `--primary-300…700` and `--info-300…700` so `--primary-400` matches `#a3b8f5` and `--primary-600` matches `#4a66c4` (same steps, hue moved to theirs).

- [ ] **Step 4: Run the tests.** `php artisan test tests/Feature/PanelColoursTest.php tests/Feature/PanelBootTest.php`. Expected: PASS.

- [ ] **Step 5: Commit.**

```bash
git add tests/Feature/PanelColoursTest.php app/Providers/Filament/AdminPanelProvider.php app/Client/Portal/PortalPanelProvider.php resources/css/filament/admin/theme.css resources/views/filament/shell/head.blade.php
git commit -m "Staff panel look: buttons and links of both panels take the new accent"
```

### Task 4: The public site, the portal and the guide follow

**Files:**
- Create: `tests/Feature/Client/Site/SiteBandTest.php`
- Modify: `tests/Feature/ThemeShapeTest.php` (the site's round shapes)
- Modify: `resources/css/site.css`, `docs/guide/guide.css`, `resources/css/filament/portal/theme.css` (only if it holds a colour or corner of its own)
- Modify: `docs/design/DESIGN.md` ("The public site")

- [ ] **Step 1: Write the failing tests** (plain `TestCase`).

```php
public function test_the_site_names_no_token_that_went_away(): void
{
    $css = $this->css('resources/css/site.css');
    foreach (['--ae-rail-', '--ae-tabstrip-line', '--ae-tile-'] as $gone) {
        $this->assertStringNotContainsString($gone, $css);
    }
}

public function test_a_primary_button_on_the_band_is_inverted(): void
{
    $rule = $this->rule('resources/css/site.css', '.site-hero .site-btn--primary');
    $this->assertStringContainsString('background: var(--ae-on-band)', $rule);
    $this->assertStringContainsString('color: var(--ae-band)', $rule);
}

public function test_the_guide_repeats_the_panels_light_values(): void
{
    $panel = $this->lightTokens('resources/css/filament/admin/theme.css');
    foreach ($this->lightTokens('docs/guide/guide.css') as $token => $value) {
        $this->assertSame($panel[$token] ?? null, $value, $token);
    }
}
```

In `ThemeShapeTest`: the site's round selectors are exactly `.site-badge::before`, `.site-promos__dot::before`, `.site-portal-mock__bar span`, `.site-portal-mock__meter` (a status dot, a carousel dot, the dots of a drawn window bar, a drawn progress bar).

- [ ] **Step 2: Run them.** `php artisan test tests/Feature/Client/Site tests/Feature/ThemeShapeTest.php`. Expected: FAIL.

- [ ] **Step 3: Change `site.css`.** Token block: the new values for every repeated token; the renames of the spec's "The public site and the portal" paragraph; `--ae-accent-strong` as a plain value in light **and a dark value added** (`#516dc9`: it no longer follows the fill by itself); `--site-band-accent` → `#a3b8f5`; `--site-glow` from the new accent (`64 100 208`, dark `163 184 245`); `--site-band-edge` mixed from `--ae-on-band-muted` and `--ae-band`. Rules: every rule whose ground is the band (`.site-hero`, `.site-page-hero--band`) gets the inverted primary button (ground `--ae-on-band`, text `--ae-band`, no accent shadow, under the pointer the ground mixed 88% with the band); `.site-chip`, `.site-badge`, `.site-path__number`, `.site-partner__field`, `.site-promos__arrow` and `.site-whatsapp` leave `--ae-radius-full` for `--ae-radius-sm` or `--ae-radius-md`. No layout changes.

- [ ] **Step 4: Change `guide.css`.** Its `:root` tokens take the panel's light values; `--ae-rail-bg` → `--ae-band`, `--ae-rail-icon` → `--ae-on-band-muted`.

- [ ] **Step 5: Run the tests.** `php artisan test tests/Feature/Client/Site tests/Feature/ThemeShapeTest.php tests/Feature/ThemeContrastTest.php`. Expected: PASS, `SiteTokensTest` included.

- [ ] **Step 6: Look.** `npm run build`; with the server up take `/`, `/kontak` and `/portal` (signed in as a demo buyer) at 1440×900 and 390×844, light and dark. Check: the hero is navy and its white button leads; no text sits under 4.5:1; nothing moved. Fix a rule where the token swap hurt contrast or the order of emphasis, and say which in the commit message.

- [ ] **Step 7: Update DESIGN.md's public-site part and commit.**

```bash
git add tests/Feature/Client/Site/SiteBandTest.php tests/Feature/ThemeShapeTest.php resources/css/site.css docs/guide/guide.css docs/design/DESIGN.md
git commit -m "Staff panel look: the public site, the buyer portal and the guide take the new palette and corners"
```

### Stage 1 gate

- [ ] `vendor/bin/pint --test` passes.
- [ ] `npm run build` passes.
- [ ] Full suite, alone, in the background: `php artisan test > /tmp/stage1.log 2>&1`. Expected: no failure.
- [ ] With the server up: `npm run a11y -- /admin /admin/dashboard /admin/customer/sales-invoice /admin/customer/sales-invoice/create`, the same with `--dark`, then `--portal /portal` and `--public /`, each light and dark. Expected: exit 0.
- [ ] Push.

---

## Stage 2: the shell

### Task 5: A screen's icon colour

**Files:**
- Create: `app/Filament/Shell/Hue.php`, `tests/Feature/ShellHueTest.php`

**Interfaces:**
- Produces:

```php
namespace App\Filament\Shell;

final class Hue
{
    /** @var list<string> */
    public const NAMES = ['teal', 'orange', 'violet', 'green', 'pink', 'blue', 'amber', 'indigo', 'red', 'purple'];

    /** The screen's position among all the screens of its module group (Screens::of, before any right or switch), through NAMES. */
    public static function of(ScreenKey $key): string;
}
```

- [ ] **Step 1: Write the failing test.**

```php
public function test_a_groups_screens_walk_the_ten_hues_in_order(): void
{
    foreach (Modul::cases() as $modul) {
        foreach (Screens::of($modul) as $position => $key) {
            $this->assertSame(Hue::NAMES[$position % 10], Hue::of($key), $key->value);
        }
    }
}

public function test_a_screens_hue_does_not_depend_on_who_looks_or_on_a_module_switch(): void
{
    $this->seed();
    $this->enableAllModules();
    $before = Hue::of(MenuKey::SalesInvoices);

    $sales = User::factory()->create(['is_active' => true]);
    AccessGroup::query()->where('name', 'Sales')->firstOrFail()->users()->attach($sales);
    $this->actingAs($sales);
    app(Preferensi::class)->set(PreferensiKey::SalesExtras, false);

    $this->assertSame($before, Hue::of(MenuKey::SalesInvoices));
}
```

- [ ] **Step 2: Run it.** `php artisan test tests/Feature/ShellHueTest.php`. Expected: FAIL, class not found.
- [ ] **Step 3: Implement `Hue::of()`.**
- [ ] **Step 4: Run it.** Expected: PASS.
- [ ] **Step 5: Commit.** `git commit -m "Staff panel look: one icon colour per screen, the same for everyone"`

### Task 6: The menu's data

**Files:**
- Modify: `app/Filament/Shell/Menu.php`, `tests/Feature/ShellMenuTest.php`

**Interfaces:**
- Consumes: `Hue::of(ScreenKey): string`.
- Produces:
  - A tile gains `hue` (a `Hue::NAMES` value) and `solid` (the icon's solid twin: a string icon starting `heroicon-o-` with `-o-` turned to `-s-`; anything else unchanged).
  - A group keeps `key`, `label`, `icon`, `tiles` and gains `kinds`: `list<array{kind: string, label: string, tiles: list<tile>}>` in the order of `Menu::KIND_ORDER`, a kind with no tile left out.
  - `public const KIND_ORDER = [ScreenKind::Work, ScreenKind::Setup, ScreenKind::Tool];`
  - `public static function index(): array` — menu key value → the tile plus `group` (the group's key) and `groupLabel`, for every screen the user may open.

- [ ] **Step 1: Add the failing assertions to `ShellMenuTest`.** In `test_every_tile_has_a_kind_an_icon_and_a_url`: `assertContains($tile['hue'], Hue::NAMES)` and `assertNotEmpty($tile['solid'])`. New test:

```php
public function test_a_groups_tiles_stand_by_kind_work_first(): void
{
    $this->seed();
    $this->enableAllModules();
    $this->actingAsAdmin();

    foreach (Menu::forUser() as $group) {
        $kinds = array_column($group['kinds'], 'kind');
        $this->assertSame(array_values(array_intersect(['work', 'setup', 'tool'], $kinds)), $kinds, $group['label']);
        $this->assertSame(count($group['tiles']), array_sum(array_map(fn (array $kind) => count($kind['tiles']), $group['kinds'])));
        foreach ($group['kinds'] as $kind) {
            $this->assertNotEmpty($kind['tiles']);
        }
    }
    $this->assertSame('sales', Menu::index()[MenuKey::SalesInvoices->value]['group']);
    $this->assertEqualsCanonicalizing(
        collect(Menu::forUser())->flatMap(fn (array $group) => array_column($group['tiles'], 'key'))->all(),
        array_keys(Menu::index()),
    );
}
```

- [ ] **Step 2: Run.** `php artisan test tests/Feature/ShellMenuTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.** `tiles` stays flat and in the registry's order, so the rail of today keeps rendering.
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit.** `git commit -m "Staff panel look: the menu knows each screen's colour and groups a module's screens by kind"`

### Task 7: A module's screens in the sheet

The workspace takes over the open module from the rail. After this task the dark rail still stands, and its buttons open the new view.

**Files:**
- Modify: `resources/js/shell/workspace.js`, `resources/views/filament/shell/workspace.blade.php`, `app/Filament/Pages/Workspace.php` (`shellConfig()`)
- Modify: `resources/views/filament/shell/rail.blade.php`, `resources/js/shell/rail.js` (the pop-up cards and their code go; a group button calls `window.aeShell.group(key)`)
- Modify: `resources/js/shell/bridge.js` (the link rule that skips `.ae-rail` also skips `.ae-modmenu`)
- Modify: `resources/css/filament/admin/theme.css` (the module view, the tile, ten `.ae-hue-<name>` classes; the `.ae-flyout*` and `.ae-pop-*` rules, the nine `--ae-tile-*` tokens and the `--dropdown-*` tokens go, after a grep shows no other reader)
- Modify: `tests/Feature/ShellMenuTest.php`, `tools/ui-smoke/shell.mjs`, `tools/guide/capture.mjs` (the two entries that click a tile)

**Interfaces:**
- Consumes: `Menu::forUser()` with `kinds`, `hue`, `solid`; `Menu::index()`; `Menu::paths()`.
- Produces:
  - `shellConfig()` gains `paths` (`Menu::paths()`), `screens` (menu key → `{label, group}`), `groups` (group key → label) and the labels the new view needs.
  - `window.aeShell.group(key: string): void` opens that module's view, or closes it when it is the open one. `window.aeShell.closeGroup(): void`.
  - A window event `ae-shell` after the tabs are restored and after every `activate`, `close`, `frameChanged`, `group` and `closeGroup`: `detail = { openGroup: string|null, activeGroup: string|null, home: boolean, crumb: { group: string|null, groupLabel: string|null, screen: string } }`. `activeGroup` and `crumb` come from the active tab's address by the longest matching path of `cfg.paths`; with no match `group` is null and `screen` is the tab's title; `home` is true when the dashboard tab is active.
  - Markup, inside `.ae-frames` after the frames: one `section.ae-modmenu#ae-modmenu-<group>[data-group=<group>][role=region][aria-labelledby]` per group, shown while `openGroup` is its key. Head: `h2.ae-modmenu-title`, `.ae-modmenu-count` ("25 screens"), `input.ae-modmenu-filter[type=search]` ("Search in Sales"), `button.ae-modmenu-close`. Then one `.ae-modmenu-kind[data-kind]` per kind with an `h3` and its count, and a grid `.ae-tiles` of `a.ae-tile.ae-hue-<hue>[data-key][data-name]` holding `.ae-tile-badge` (the solid icon) and `.ae-tile-label`. `data-name` is the label in lower case. `.ae-modmenu-none` ("No screen matches") shows when the filter hides every tile.
  - `.ae-hue-<name>` sets `--hue` and `--hue-soft` from the hue tokens; the badge reads those two.

- [ ] **Step 1: Write the failing test** in `ShellMenuTest`.

```php
public function test_a_modules_screens_stand_in_the_sheet_by_kind(): void
{
    $this->seed();
    $this->enableAllModules();
    $this->actingAsAdmin();

    $this->get('/admin')->assertOk()
        ->assertSee('id="ae-modmenu-sales"', false)
        ->assertSee('data-key="customer__sales-invoice"', false)
        ->assertSeeInOrder([__('Transactions and processes'), __('Setup and masters'), __('Inquiries, tools and reports')])
        ->assertDontSee('ae-flyout', false)
        ->assertDontSee('ae-tile-work', false);

    $this->assertArrayHasKey('/admin/customer/sales-invoice', (new Workspace)->shellConfig()['paths']);
}
```

- [ ] **Step 2: Run.** `php artisan test tests/Feature/ShellMenuTest.php`. Expected: FAIL.

- [ ] **Step 3: Build it.** Behaviour the spec's "A module's menu" fixes: the frames stay mounted; while a module is open no tab carries `is-active` (`aria-selected` does not change); it closes by its button, Escape, a second call of `group()` with its key, or a tile (which calls `open(url, label)`); focus lands in the filter on opening and returns to `[data-group-btn=<key>]` on closing; the filter hides tiles whose `data-name` lacks the trimmed, lower-cased text and hides a kind left empty; Enter in the filter opens the first tile in view; the arrow keys move between tiles as `moveFocus` does today (it moves here from `rail.js`). Sizes, colours and motion: the spec's "Tile" bullet and "Motion".

- [ ] **Step 4: Run.** `php artisan test tests/Feature/ShellMenuTest.php tests/Feature/PanelBootTest.php tests/Feature/ThemeBuildTest.php`. Expected: PASS.

- [ ] **Step 5: Move the smoke script and add its checks.** `openTile(group, key)` clicks `[data-group-btn=…]` then `.ae-modmenu[data-group=…] .ae-tile[data-key=…]`. New checks:
  - typing `invoice` in the Sales filter leaves only tiles whose name holds it, and Enter opens the first as a tab;
  - Escape closes the view and focus is on the module's button;
  - **Review Focus 2:** with a note typed in a new sales invoice, open and close the Sales view: the note is still there, and the tab is active again;
  - **Review Focus 5:** signed in with the panel in Indonesian, no `.ae-tile-label` of the Sales and Settings views has `scrollWidth > clientWidth` or more than two lines.

- [ ] **Step 6: Run the smoke script** (Global Constraints command). Expected: every line `ok`. Look at `storage/app/smoke/shell-flyout.png` beside `module-menu-light.jpg`, light and dark.

- [ ] **Step 7: Commit.** `git commit -m "Staff panel look: a module's screens open in the main area, by kind, with a filter"`

### Task 8: The named menu

**Files:**
- Rename: `resources/views/filament/shell/rail.blade.php` → `side.blade.php`; `resources/js/shell/rail.js` → `side.js` (`window.aeRail` → `window.aeSide`)
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (the `LAYOUT_START` hook's view), `resources/views/filament/shell/brand.blade.php` (an optional visible name), `resources/views/filament/shell/menu-button.blade.php`
- Modify: `resources/css/filament/admin/theme.css` (`.ae-side*`; `--ae-side-width: 224px`, `--ae-side-width-folded: 56px`; `.ae-rail*` and `--ae-rail-width` go), `resources/js/shell/bridge.js` (`.ae-rail` → `.ae-side`)
- Modify: `tests/Feature/ShellMenuTest.php`, `tests/Feature/PanelBootTest.php` (`ae-rail` → `ae-side`), `tools/ui-smoke/shell.mjs`, `tools/guide/capture.mjs` (`button.ae-rail-btn[aria-label=…]` → `[data-group-btn=…]`)

**Interfaces:**
- Consumes: the `ae-shell` event; `window.aeShell.group(key)`, `.home()`; the `ae-menu-toggle` window event the bar's menu button sends today.
- Produces: `nav.ae-side[aria-label]` holding `.ae-side-brand` (the mark at 26px and the staff name), `button.ae-side-row[data-home]`, then `button.ae-side-row[data-group-btn=<key>][aria-expanded][aria-controls="ae-modmenu-<key>"]` per group with its icon and `span.ae-side-name`, and `.ae-side-foot` with the Settings group's row (when the user has it) and `button.ae-side-fold[aria-pressed]`. `html.ae-side-folded` while folded. The fold is kept in `localStorage` under `ae.side.folded`.

- [ ] **Step 1: Write the failing test** in `ShellMenuTest`, and change `ae-rail` to `ae-side` in the two existing `assertSee` calls of `ShellMenuTest` and `PanelBootTest`.

```php
public function test_the_menu_names_every_module_and_keeps_settings_at_the_foot(): void
{
    $this->seed();
    $this->enableAllModules();
    $this->actingAsAdmin();

    $html = $this->get('/admin')->assertOk()
        ->assertSeeInOrder(['Dashboard', 'Company', 'General Ledger', 'Cash &amp; Bank', 'Sales', 'Purchasing', 'Inventory', 'Fixed Assets', 'Tax', 'Reports', 'ae-side-foot', 'Settings', __('Collapse menu')], false)
        ->assertSee('aria-controls="ae-modmenu-sales"', false)
        ->getContent();

    $this->assertStringNotContainsString('ae-rail', $html);
}
```

- [ ] **Step 2: Run.** Expected: FAIL.

- [ ] **Step 3: Build it.** The spec's "The menu (left)", "Folded" and "Narrow windows" give every size, colour and state. Decisions the spec leaves open: a row is active when `openGroup` is its key, or when no module is open and `activeGroup` is its key; Dashboard is active when `home` is true and no module is open; the fold is read before the first paint (an inline script in the view sets the class on `html`), and every read or write of `localStorage` is inside `try`; the tooltip shows only while folded and not in the drawer; under 1024px the menu is a drawer 280px wide, opened by `ae-menu-toggle`, closed by a choice, Escape or a click outside. The topbar's own brand is hidden on the workspace: the brand lives in the menu.

- [ ] **Step 4: Run.** `php artisan test tests/Feature/ShellMenuTest.php tests/Feature/PanelBootTest.php tests/Feature/TopbarTest.php`. Expected: PASS.

- [ ] **Step 5: Add to the smoke script:** fold (`html` has `ae-side-folded`, the menu is 56px wide, a row's name shows in the tooltip under the pointer), reload (still folded), unfold; at 390×844 the menu button opens the drawer with names, and choosing Sales closes it and opens the Sales view. **Review Focus 3:** in a fresh page with `Storage.prototype.setItem` and `getItem` made to throw (`page.addInitScript`), the fold button still folds and `errors` stays empty.

- [ ] **Step 6: Run the smoke script.** Expected: every line `ok`.

- [ ] **Step 7: Commit.** `git commit -m "Staff panel look: a light menu that names every module, with a fold and a drawer on narrow windows"`

### Task 9: The band, the bar, the sheet and boxed tabs

**Files:**
- Modify: `resources/css/filament/admin/theme.css` (the topbar part, the tab strip, the frames; `--ae-band-height: 124px`, `--ae-sheet-inset: 16px`, `--ae-tabstrip-height: 50px`)
- Modify: `resources/js/shell/workspace.js` (`activate()` brings the tab into view), `resources/views/filament/shell/user-bar.blade.php` only if the bar's order needs it
- Modify: `tools/ui-smoke/shell.mjs`
- Modify: `docs/design/DESIGN.md` ("Workspace shell and module tiles", "App shell" and its diagram, "Tabs", "Motion", "Filament mapping"), `CLAUDE.md` (Design: the paragraph that begins "The shell is the workspace")

- [ ] **Step 1: Add the failing checks to the smoke script,** measured with `getBoundingClientRect()` at 1440×900:
  - the bar (`.fi-topbar`) is 56px tall and the sheet (`.ae-workspace`) starts at its bottom edge;
  - the sheet's left edge is the menu's right edge plus 16, its right edge the window's minus 16;
  - the tab row is 50px tall, a tab 32px, and `.ae-tab-close` at least 24px each way;
  - the band's colour: the computed background behind the bar equals `--ae-band`;
  - at 800px wide the sheet's inset is 8;
  - **Review Focus 4:** at 1024×768 with ten tabs open, `.ae-tabstrip` has `scrollWidth > clientWidth` and the active tab's box lies inside the strip's.

- [ ] **Step 2: Run the smoke script.** Expected: the new lines `FAIL`.

- [ ] **Step 3: Write the CSS** from the spec's "The band and the bar", "The sheet" and "Tabs": the bar's text and focus ring in `--ae-on-band`, the search a 280px field on `--ae-band-field` with a `--ae-band-edge` border and an `--ae-on-band-muted` placeholder, the bell's count on `--ae-danger-fill`, the sheet's ring and shadow, the boxed tab's three states. `activate()` ends with `scrollIntoView({ block: 'nearest', inline: 'nearest' })` on the tab.

- [ ] **Step 4: Run the smoke script and `php artisan test tests/Feature/TopbarTest.php tests/Feature/ThemeContrastTest.php`.** Expected: all pass.

- [ ] **Step 5: Look, once.** Take the workspace home, the Sales view and the Sales Invoices list at 1440×900 in both themes and set them beside the four reference pictures. Fix what differs from the spec's text in one batch, look once more, stop.

- [ ] **Step 6: Update DESIGN.md and CLAUDE.md, and commit.** `git commit -m "Staff panel look: the navy band, the sheet over it and open screens as boxed tabs"`

### Task 10: The breadcrumb

**Files:**
- Create: `resources/views/filament/shell/crumb.blade.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (`TOPBAR_START` renders the menu button, then the breadcrumb), `resources/css/filament/admin/theme.css` (`.ae-crumb*`)
- Modify: `tests/Feature/TopbarTest.php`, `tools/ui-smoke/shell.mjs`

**Interfaces:**
- Consumes: the `ae-shell` event's `crumb` and `home`; `window.aeShell.home()`, `.group(key)`.
- Produces: `nav.ae-crumb[aria-label]` with `button.ae-crumb-home`, `button.ae-crumb-group` (shown when `crumb.group` is set) and `span.ae-crumb-screen[aria-current=page]`, a drawn chevron between.

- [ ] **Step 1: Write the failing test** in `TopbarTest`.

```php
public function test_the_bar_carries_a_breadcrumb(): void
{
    $html = view('filament.shell.crumb')->render();

    $this->assertStringContainsString('ae-crumb', $html);
    $this->assertStringContainsString('aria-label="'.__('Where you are').'"', $html);
    $this->assertStringContainsString(__('Dashboard'), $html);
}
```

- [ ] **Step 2: Run.** Expected: FAIL, view not found.
- [ ] **Step 3: Build the view and its rules.** Under 1024px only `.ae-crumb-screen` shows.
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Add to the smoke script:** with the Sales Invoices tab active the breadcrumb reads `Sales`, then `Sales Invoices`, and still does after the tab moves to its create page; the module part opens the Sales view; the home part activates the dashboard tab. **Review Focus 2:** after `aeShell.open('/admin/profile')` the breadcrumb shows the tab's title alone and no module part.
- [ ] **Step 6: Run the smoke script.** Expected: every line `ok`.
- [ ] **Step 7: Commit.** `git commit -m "Staff panel look: the bar says which module and screen is in front"`

### Stage 2 gate

- [ ] `vendor/bin/pint --test`, `npm run build`, the i18n tools, then the full suite alone in the background. Expected: no failure (`IndonesianTranslationTest` and `TranslationGuardTest` included).
- [ ] `php artisan erp:standard`; commit the pages if they changed.
- [ ] With the server up: `npm run smoke:shell`, `npm run smoke`, and `npm run a11y -- /admin /admin/customer/sales-invoice` light and dark. Expected: exit 0.
- [ ] Push.

---

## Stage 3: the home

Central's tests of this stage live in `tests/Feature/Client/Shell/` and use the trait `Tests\Feature\Client\Support\OrderFlow`: `prepareOrderFlow()` gives `$owner`, `$marketing`, `$sales`, `$finance`, `$inventory` (Purchasing), `$customer`, `$item`, the branches `$jakarta` and `$surabaya` and the warehouses `$gudangJakarta` and `$gudangSurabaya`, with today frozen at 2026-10-17; `member()`, `stock()`, `order()`, `deliver()` and `invoice()` build the rest. `$this->gudang` in the tests below is a Warehouse member bound to `$gudangJakarta` the way `FulfilmentTest::setUp()` binds one.

### Task 11: The waiting registry and the Approvals section

**Files:**
- Create: `app/Filament/Shell/Waiting/WaitingRow.php`, `WaitingSection.php`, `ListedSection.php`, `WaitingRegistry.php`, `ApprovalsSection.php`
- Modify: `app/Livewire/ApprovalsWaiting.php`, `app/Providers/AppServiceProvider.php` (the registry as a singleton; the Approvals section registered)
- Test: `tests/Feature/WaitingRegistryTest.php`, `tests/Feature/TopbarTest.php`

**Interfaces:**
- Consumes: `Menu::index()`.
- Produces:

```php
namespace App\Filament\Shell\Waiting;

final readonly class WaitingRow
{
    public function __construct(
        public string $party,            // whose it is; may be empty
        public string $number,           // the document's number or reference
        public ?int $amount,             // rupiah; null where the row's screen shows none to this user
        public ?CarbonInterface $at,     // since when it waits
        public string $url,              // a panel path; opens as a tab
        public string $screen,           // the ScreenKey value the row belongs to
        public ?string $chip = null,     // shown in place of "how long ago"
        public string $tone = 'neutral', // neutral | warning | danger
    ) {}
}

interface WaitingSection
{
    public function key(): string;
    public function label(): string;
    /** @return list<WaitingRow> */
    public function rows(User $user, int $limit): array;
    /** @return array<string, int> ScreenKey value → rows that belong to it */
    public function counts(User $user): array;
}

/** A section that can list everything it holds: rows() and counts() come from all(). */
abstract class ListedSection implements WaitingSection
{
    /** @return list<WaitingRow> */
    abstract protected function all(User $user): array;
}

final class WaitingRegistry
{
    public function register(WaitingSection $section): void; // a tab of the column; counts toward the total
    public function watch(WaitingSection $section): void;    // a block under the tabs; not in the total
    /** @return list<array{key: string, label: string, count: int, rows: list<WaitingRow>, screens: list<array{key: string, label: string, url: string, count: int}>}> */
    public function sectionsFor(User $user, int $limit = 5): array;
    /** @return the same shape */
    public function watchesFor(User $user, int $limit = 5): array;
    public function total(User $user): int;
    /** @return array<string, int> sections and watches together */
    public function countsByScreen(User $user): array;
}
```

  - The registry, not a section, enforces two rules: a row or a count whose `screen` is not in `Menu::index()` for this user is dropped (so a module that is off, or a screen the user may not open, empties its section); a section or watch left with no row is not returned.
  - `ApprovalsWaiting::itemsFor()` keeps `title`, `detail`, `url` and gains `party` (the document's `customer` or `vendor` name when it has that relation, else an empty string), `number`, `amount` (`ApprovalEngine::amountOf`), `at` (the request's `created_at`) and `screen` (the document's resource's `menuKey()` value). Which documents it returns does not change.
  - `ApprovalsWaiting::routeUsing(string $modelClass, Closure $route): void` — `$route` is `fn (Model $document, User $user): ?array{screen: string, url: string}`; a non-null answer replaces the item's `screen` and `url`.
  - `ApprovalsSection extends ListedSection`, key `approvals`, label `__('Approvals')`, rows from `ApprovalsWaiting::itemsFor()`.

- [ ] **Step 1: Write the failing tests.** `WaitingRegistryTest`:

```php
public function test_a_section_with_nothing_is_not_listed_and_the_total_is_the_sum(): void
{
    $registry = new WaitingRegistry;
    $registry->register($this->section('a', [$this->row(MenuKey::SalesOrders), $this->row(MenuKey::SalesOrders), $this->row(MenuKey::PurchaseOrders)]));
    $registry->register($this->section('b', []));
    $registry->watch($this->section('w', [$this->row(MenuKey::SalesInvoices)]));

    $this->assertSame(['a'], array_column($registry->sectionsFor($this->admin), 'key'));
    $this->assertSame(3, $registry->total($this->admin));
    $this->assertSame(['w'], array_column($registry->watchesFor($this->admin), 'key'));
    $this->assertSame([MenuKey::SalesOrders->value => 2, MenuKey::PurchaseOrders->value => 1, MenuKey::SalesInvoices->value => 1], $registry->countsByScreen($this->admin));
    $this->assertSame(['Sales Orders', 'Purchase Orders'], array_column($registry->sectionsFor($this->admin)[0]['screens'], 'label'));
}

public function test_rows_of_a_screen_the_user_may_not_open_are_dropped(): void
{
    $registry = new WaitingRegistry;
    $registry->register($this->section('a', [$this->row(MenuKey::JournalVouchers)]));
    $this->actingAs($sales = $this->salesUser());

    $this->assertSame([], $registry->sectionsFor($sales));
    $this->assertSame(0, $registry->total($sales));
}

public function test_rows_of_a_module_that_is_off_are_dropped(): void
{
    $registry = new WaitingRegistry;
    $registry->register($this->section('a', [$this->row(MenuKey::CheckIns)]));
    $this->assertSame(1, $registry->total($this->admin));

    app(Preferensi::class)->set(PreferensiKey::SalesExtras, false);

    $this->assertSame(0, $registry->total($this->admin));
}

public function test_at_most_the_limit_of_rows_is_returned_and_the_count_is_whole(): void; // 7 rows, limit 5 → 5 rows, count 7
```

  `setUp()` seeds, switches every module on and signs in `$this->admin`; `salesUser()` makes a Sales member the way `ShellMenuTest` does; `section(key, rows)` is an anonymous `ListedSection`; `row(ScreenKey)` a `WaitingRow` for that screen.

  In `TopbarTest`, in the existing bell test after `$items` is read:

```php
$order = PurchaseOrder::query()->where('number', 'PO-2611-0001')->firstOrFail();
$this->assertSame('PO-2611-0001', $items[0]['number']);
$this->assertSame($order->vendor->name, $items[0]['party']);
$this->assertSame(3_000_000, $items[0]['amount']);
$this->assertSame(MenuKey::PurchaseOrders->value, $items[0]['screen']);

$section = app(WaitingRegistry::class)->sectionsFor($approver)[0];
$this->assertSame('approvals', $section['key']);
$this->assertSame('PO-2611-0001', $section['rows'][0]->number);
$this->assertSame([], app(WaitingRegistry::class)->sectionsFor($this->admin), 'whoever entered it sees no section');
```

- [ ] **Step 2: Run.** `php artisan test tests/Feature/WaitingRegistryTest.php tests/Feature/TopbarTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS, the three existing `TopbarTest` tests untouched.
- [ ] **Step 5: Commit.** `git commit -m "Home: a registry of what waits for a user, with the approvals as its first section"`

### Task 12: Central's sections: authorizations and claims

**Files:**
- Create: `app/Client/Shell/AuthorizationsSection.php`, `app/Client/Shell/ClaimsSection.php`
- Modify: `app/Client/Models/AuthorizationRequest.php` (`decidableBy`), `app/Client/Filament/Pages/Authorizations.php` (its private `decides()` calls the model), `app/Client/Modules/AuthorizationModule.php`, `app/Client/Modules/ClaimsModule.php` (each registers its section in `boot()` through `$context->app->make(WaitingRegistry::class)`)
- Test: `tests/Feature/Client/Shell/WaitingSectionsTest.php` (uses `Tests\Feature\Client\Support\OrderFlow`)

**Interfaces:**
- Consumes: `ListedSection`, `WaitingRow`, `WaitingRegistry::register()`; `App\Client\Domain\Claims\TwoKeys::mayDecide(Claim $claim, ?User $actor, ScreenKey $screen): bool`; each model's `scopeVisibleTo`.
- Produces:
  - `AuthorizationRequest::decidableBy(?User $user): bool` — waiting, the user is the administrator, and the user did not file it (the body of the page's `decides()` today).
  - `AuthorizationsSection`, key `authorizations`, label `__('Authorizations')`: waiting requests `visibleTo` the user that are `decidableBy` them, newest first. Row: party the requester's name, number `subject_label`, no amount, `at` the request's `created_at`, url the Authorizations page, screen `CentralScreen::Authorizations`.
  - `ClaimsSection`, key `claims`, label `__('Claims to verify')`: for `SettlementClaim` / `ExpenseClaim` / `ReturnClaim` with `CentralScreen::SettlementClaims` / `ExpenseClaims` / `ReturnClaims`, the claims `visibleTo` the user with status `ClaimStatus::FILED` that `TwoKeys::mayDecide` allows, newest first across the three. Row: party the customer's name (the filer's when the claim has no customer), number `auditReference()`, amount the claim's `amount` (none for a return claim), url the claim's page in its resource (`edit` when the resource has it, else `view`, else the list), screen that claim's screen.

- [ ] **Step 1: Write the failing tests.**

```php
public function test_a_claim_waits_for_whoever_may_verify_it_and_never_for_its_filer(): void
{
    $claim = $this->settlementClaimFiledBy($this->sales);   // filed through SettlementClaims, as SettlementClaimTest files one

    $this->assertSame(['claims'], $this->sectionKeys($this->finance));
    $this->assertSame($claim->auditReference(), $this->rows($this->finance, 'claims')[0]->number);
    $this->assertSame(CentralScreen::SettlementClaims->value, $this->rows($this->finance, 'claims')[0]->screen);
    $this->assertNotContains('claims', $this->sectionKeys($this->sales), 'the filer, who also has no right to verify');

    $own = $this->settlementClaimFiledBy($this->owner);
    $this->assertNotContains($own->auditReference(), array_map(fn (WaitingRow $row) => $row->number, $this->rows($this->owner, 'claims')), 'two keys, the Owner included');
}

public function test_a_return_claim_carries_no_amount(): void;

public function test_an_authorization_request_waits_for_the_owner_and_never_for_whoever_asked(): void
{
    $request = app(Authorizations::class)->askChange($this->customer, ['name' => ['from' => $this->customer->name, 'to' => 'Toko Baru']], $this->finance, 'renamed');

    $this->assertContains('authorizations', $this->sectionKeys($this->owner));
    $this->assertNotContains('authorizations', $this->sectionKeys($this->finance), 'it can open the screen to see what it asked, and gets no empty tab');

    $byOwner = app(Authorizations::class)->askChange($this->item, ['name' => ['from' => $this->item->name, 'to' => 'Bearing 6204']], $this->owner);
    $this->assertNotContains($byOwner->subject_label, array_map(fn (WaitingRow $row) => $row->number, $this->rows($this->owner, 'authorizations')));
}
```

  `sectionKeys(User)` signs the user in and returns `array_column(app(WaitingRegistry::class)->sectionsFor($user), 'key')`; `rows(User, key)` the rows of that section.

- [ ] **Step 2: Run.** `php artisan test tests/Feature/Client/Shell/WaitingSectionsTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, with the screens' own tests:** `php artisan test tests/Feature/Client/Shell tests/Feature/Client --filter="Authoriz|Claim|WaitingSections"`. Expected: PASS.
- [ ] **Step 5: Commit.** `git commit -m "Home: authorization requests and filed claims wait for whoever may decide them"`

### Task 13: Ready to pick, and orders that belong to Order Approvals

**Files:**
- Create: `app/Client/Domain/Warehouse/FulfilmentQueue.php`, `app/Client/Shell/ReadyToPickSection.php`
- Modify: `app/Client/Filament/Pages/Fulfilment.php` (its private `queue()` calls the new class), `app/Client/Modules/WarehouseModule.php`, `app/Client/Modules/OrdersModule.php`
- Test: `tests/Feature/Client/Shell/WaitingSectionsTest.php`, `tests/Feature/Client/FulfilmentTest.php` (unchanged, must stay green)

**Interfaces:**
- Consumes: `App\Client\Domain\Warehouse\WarehouseScope::of(?User): ?Warehouse`, `::isBound(?User): bool`; `ApprovalsWaiting::routeUsing()`.
- Produces:
  - `FulfilmentQueue::for(Warehouse $warehouse): Builder` — the query `Fulfilment::queue()` builds today (approved orders holding reserved stock in that warehouse), moved, not rewritten.
  - `ReadyToPickSection`, key `ready-to-pick`, label `__('Ready to pick')`: nothing unless `WarehouseScope::isBound($user)`; then the queue of `WarehouseScope::of($user)`, oldest approval first. Row: party the customer's name, number the order's, no amount (the Fulfilment screen shows none), `at` the order's `approved_at`, url the Fulfilment page, screen `CentralScreen::Fulfilment`.
  - In `OrdersModule::boot()`: `ApprovalsWaiting::routeUsing(SalesOrder::class, …)` answering `['screen' => CentralScreen::OrderApprovals->value, 'url' => Menu::path(OrderApprovals::getUrl())]` when `OrderApprovals::canAccess()`, else null.

- [ ] **Step 1: Write the failing tests** (the set-up of `FulfilmentTest`: stock in both warehouses, a Warehouse user bound to Jakarta).

```php
public function test_a_warehouse_user_sees_the_orders_of_their_own_warehouse_ready_to_pick(): void
{
    $jakarta = $this->order(5, $this->gudangJakarta);
    $surabaya = $this->order(5, $this->gudangSurabaya);
    app(ApprovalEngine::class)->approve($jakarta, $this->marketing);
    app(ApprovalEngine::class)->approve($surabaya, $this->marketing);

    $numbers = array_map(fn (WaitingRow $row) => $row->number, $this->rows($this->gudang, 'ready-to-pick'));
    $this->assertSame([$jakarta->number], $numbers);
    $this->assertNull($this->rows($this->gudang, 'ready-to-pick')[0]->amount);
    $this->assertNotContains('ready-to-pick', $this->sectionKeys($this->owner), 'no warehouse limit, no section');
}

public function test_an_order_waiting_for_approval_belongs_to_order_approvals_and_to_one_section_only(): void
{
    $order = $this->order(5, $this->gudangJakarta);

    $row = collect($this->rows($this->owner, 'approvals'))->firstWhere('number', $order->number);
    $this->assertSame(CentralScreen::OrderApprovals->value, $row->screen);
    $this->assertSame(1, collect(app(WaitingRegistry::class)->sectionsFor($this->owner, 50))->flatMap(fn (array $section) => $section['rows'])->where('number', $order->number)->count());
    $this->assertSame(app(WaitingRegistry::class)->total($this->owner), array_sum(array_column(app(WaitingRegistry::class)->sectionsFor($this->owner), 'count')));
}
```

- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** `php artisan test tests/Feature/Client/Shell tests/Feature/Client/FulfilmentTest.php tests/Feature/TopbarTest.php`. Expected: PASS.
- [ ] **Step 5: Commit.** `git commit -m "Home: a warehouse sees its orders ready to pick, and a waiting order points at Order Approvals"`

### Task 14: Overdue invoices and the Collections count

**Files:**
- Create: `app/Client/Shell/OverdueWatch.php`
- Modify: `app/Client/Modules/CollectionsModule.php` (`$registry->watch(...)` in `boot()`)
- Test: `tests/Feature/Client/Shell/OverdueWatchTest.php` (uses `OrderFlow`)

**Interfaces:**
- Consumes: `CollectionDesk::chaseable(User): Builder`; `App\Domain\Sales\Contracts\AgingDate::issuedColumn(): string`; `App\Domain\Sales\CreditCheck::noticeDays(): int`, `::freezeDays(): int` (0 means off); `ApprovalEngine::isApproved()`; `SalesInvoice::balance(): int`.
- Produces: `OverdueWatch implements WaitingSection`, key `overdue`, label `__('Overdue invoices')`.
  - `rows()`: `chaseable($user)` with `due_date` before today, in age order (oldest acceptance first), walked with a cursor and stopped at `$limit` approved invoices (the Collections worklist leaves an unapproved invoice out the same way). The age in days is computed in the query: `selectRaw("sales_invoices.*, (?::date - ({$column})::date) AS age_days", [today()->toDateString()])` with `$column` from `issuedColumn()`. `AgingDate::issued()` is not called.
  - Row: party the customer's name, number the invoice's, amount `balance()`, chip `__(':count days', ['count' => $age])`, tone `danger` when the freeze days are on and the age is over them, else `warning` when the notice days are on and the age has reached them, else `neutral`; url the Collections page, screen `CentralScreen::Collections`.
  - `counts()`: `[CentralScreen::Collections->value => n]`, n the chaseable, approved invoices whose age has reached the notice days; none when the notice days are off.

- [ ] **Step 1: Write the failing tests.** Invoices are made with `$this->invoice(…, date: …)` at chosen dates; `prepareOrderFlow()` freezes today at 2026-10-17.

```php
public function test_the_oldest_overdue_invoices_show_with_their_age_and_never_add_to_the_total(): void; // 6 overdue → 5 rows, oldest first, total() unchanged, watchesFor()[0]['key'] === 'overdue'

#[TestWith([119, 'neutral'])]
#[TestWith([120, 'warning'])]
#[TestWith([150, 'warning'])]
#[TestWith([151, 'danger'])]
public function test_the_chip_follows_the_notice_and_freeze_days(int $age, string $tone): void;

public function test_the_collections_count_is_the_invoices_that_reached_the_notice_days(): void; // ages 40, 119, 120, 151 → 2

public function test_sales_sees_only_their_own_customers_invoices(): void;

public function test_a_user_who_may_not_open_collections_sees_no_block(): void; // $this->gudang → watchesFor() === []

public function test_reading_the_block_stamps_nothing(): void
{
    $invoice = $this->invoice(5, date: '2026-05-01');
    $invoice->forceFill(['accepted_at' => null])->saveQuietly();

    app(WaitingRegistry::class)->watchesFor($this->finance);

    $this->assertNull($invoice->fresh()->accepted_at);
}
```

- [ ] **Step 2: Run.** `php artisan test tests/Feature/Client/Shell/OverdueWatchTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, with the Collections tests:** `php artisan test tests/Feature/Client --filter="Overdue|Collection"`. Expected: PASS.
- [ ] **Step 5: Commit.** `git commit -m "Home: the oldest overdue invoices a user may chase, coloured by the notice and freeze days"`

### Task 15: Shortcuts by role

**Files:**
- Create: `app/Filament/Shell/ShortcutSource.php`, `app/Filament/Shell/Shortcuts.php`, `app/Client/Shell/RoleShortcuts.php`
- Modify: `config/client.php` (`shell.shortcuts`), `app/Client/ClientServiceProvider.php` (binds `ShortcutSource` to `RoleShortcuts`)
- Test: `tests/Feature/Client/Shell/ShortcutsTest.php`

**Interfaces:**
- Consumes: `Menu::index()`, `Menu::forUser()`; `CentralGroups::isMember(?User, string): bool`.
- Produces:
  - `interface ShortcutSource { /** @return list<string> ScreenKey values, in order */ public function keysFor(User $user): array; }`
  - `Shortcuts::forUser(User $user): array` — up to ten entries of `Menu::index()`: the source's keys cut to the screens the user may open; when no source is bound or nothing is left, the first ten Work tiles of the user's menu in menu order.
  - `RoleShortcuts::ROLE_ORDER = [ADMINISTRATOR, FINANCE, PURCHASING, WAREHOUSE, MARKETING, SALES]` (the `CentralGroups` constants); `keysFor()` returns `config('client.shell.shortcuts')[role]` for the first role in that order the user is a member of (the administrator by `isAdministrator()`), else `[]`.
  - `config/client.php`, written with the enum cases (`MenuKey::X->value`, `CentralScreen::X->value`):

| Role | Keys, in order |
|---|---|
| administrator | `CentralScreen::OrderApprovals`, `CentralScreen::Authorizations`, `MenuKey::SalesOrders`, `MenuKey::SalesInvoices`, `MenuKey::SalesReceipts`, `CentralScreen::Collections`, `MenuKey::Customers`, `MenuKey::ItemsAndServices`, `MenuKey::StockByWarehouse`, `MenuKey::ReportCatalogue` |
| finance | `MenuKey::SalesReceipts`, `MenuKey::SalesInvoices`, `CentralScreen::Collections`, `CentralScreen::SettlementClaims`, `CentralScreen::ExpenseClaims`, `MenuKey::PurchaseInvoices`, `MenuKey::PurchasePayments`, `MenuKey::BankReconciliation`, `MenuKey::JournalVouchers`, `MenuKey::ReportCatalogue` |
| purchasing | `MenuKey::PurchaseOrders`, `MenuKey::GoodsReceipts`, `MenuKey::PurchaseReturns`, `MenuKey::Vendors`, `MenuKey::ItemsAndServices`, `MenuKey::StockByWarehouse`, `CentralScreen::PriceList`, `CentralScreen::ReturnClaims`, `MenuKey::StockOpnameOrders`, `MenuKey::ItemTransfers` |
| warehouse | `CentralScreen::Fulfilment`, `MenuKey::DeliveryOrders`, `MenuKey::StockByWarehouse` |
| marketing | `CentralScreen::OrderApprovals`, `CentralScreen::DeliveryWatch`, `MenuKey::SalesOrders`, `MenuKey::SalesInvoices`, `MenuKey::InvoiceExchanges`, `CentralScreen::SettlementClaims`, `CentralScreen::Collections`, `MenuKey::Customers`, `CentralScreen::MySales` |
| sales | `MenuKey::CheckIns`, `MenuKey::SalesOrders`, `MenuKey::Customers`, `CentralScreen::SettlementClaims`, `CentralScreen::ReturnClaims`, `CentralScreen::ExpenseClaims`, `CentralScreen::MySales` |

  The spec's lists also name "Customer Insight" for Marketing and Sales. No screen carries that name (the insight is a part of the Customers screen), so it is left out.

- [ ] **Step 1: Write the failing tests.**

```php
public function test_every_configured_shortcut_is_a_real_screen(): void
{
    foreach (config('client.shell.shortcuts') as $role => $keys) {
        $this->assertLessThanOrEqual(10, count($keys), $role);
        foreach ($keys as $key) {
            $this->assertNotNull(Screens::find($key), "{$role}: {$key}");
        }
    }
    $this->assertSame(RoleShortcuts::ROLE_ORDER, array_keys(config('client.shell.shortcuts')));
}

public function test_a_role_gets_its_list_cut_to_what_it_may_open(): void
{
    $this->actingAs($this->gudang);
    $keys = array_column(Shortcuts::forUser($this->gudang), 'key');

    $this->assertSame(CentralScreen::Fulfilment->value, $keys[0]);
    $this->assertSame([], array_diff($keys, array_keys(Menu::index())));
}

public function test_the_first_role_in_the_order_wins(): void;           // a user in Finance and Sales gets Finance's first key
public function test_a_user_with_no_central_role_gets_the_first_ten_work_screens_of_their_menu(): void; // a user in the base's Accounting group
public function test_a_role_left_with_nothing_falls_back_the_same_way(): void; // config()->set the role's list to one key the user may not open
```

- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** `php artisan test tests/Feature/Client/Shell/ShortcutsTest.php`. Expected: PASS.
- [ ] **Step 5: Commit.** `git commit -m "Home: ten shortcuts per role, cut to what the user may open"`

### Task 16: One search over screens and records

**Files:**
- Create: `app/Filament/Shell/ScreenSearch.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (`->globalSearch(ScreenSearch::class)`), `tests/Feature/GlobalSearchTest.php`

**Interfaces:**
- Consumes: `Menu::index()`; `Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider`.
- Produces: `ScreenSearch implements Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider` — `getResults(string $query): ?GlobalSearchResults`: a first category `__('Screens')` holding up to eight screens whose label contains the trimmed query (case-insensitive, the characters taken literally), each `new GlobalSearchResult(title: $label, url: $url, details: [__('Module') => $groupLabel])`; then every category the default provider returns. No Screens category when nothing matches or the query is empty.

- [ ] **Step 1: Add the failing tests to `GlobalSearchTest`.**

```php
public function test_a_screen_the_user_may_open_is_found_by_name_before_any_record(): void
{
    $this->actingAsAdmin();
    $categories = Filament::getGlobalSearchProvider()->getResults('sales inv')->getCategories();

    $this->assertSame(__('Screens'), $categories->keys()->first());
    $this->assertContains('Sales Invoices', collect($categories->first())->map(fn ($result) => (string) $result->title)->all());
}

public function test_a_screen_the_user_may_not_open_is_not_found(): void; // a Sales user searching 'Journal': no result titled 'Journal Vouchers'

public function test_the_query_is_taken_literally(): void
{
    $this->actingAsAdmin();
    foreach (['%', '_', '.*', '\\'] as $query) {
        $this->assertFalse(Filament::getGlobalSearchProvider()->getResults($query)->getCategories()->has(__('Screens')), $query);
    }
}

public function test_a_screen_is_found_by_its_indonesian_name(): void; // app()->setLocale('id'); 'faktur' finds the Indonesian label of MenuKey::SalesInvoices
```

- [ ] **Step 2: Run.** `php artisan test tests/Feature/GlobalSearchTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS, the three existing tests included.
- [ ] **Step 5: Commit.** `git commit -m "Search finds a screen by its name, before the records"`

### Task 17: The home page

**Files:**
- Create: `resources/views/filament/shell/home.blade.php`, `app/Livewire/HomeSearch.php`, `resources/views/livewire/home-search.blade.php`, `app/Livewire/WaitingColumn.php`, `resources/views/livewire/waiting-column.blade.php`
- Modify: `app/Filament/Pages/Dashboard.php` (its view), `app/Providers/Filament/AdminPanelProvider.php` (`->widgets([CompanyPulse::class])`: the account card goes)
- Modify: `resources/js/shell/workspace.js` (`counts`, `aeShell.counts(map)`, the `ae-tab-shown` event), `resources/views/filament/shell/workspace.blade.php` (a tile's count), `resources/css/filament/admin/theme.css` (`.ae-home*`, `.ae-wait*`, `.ae-chip*`, `.ae-tile-count`)
- Test: `tests/Feature/HomeTest.php`, `tests/Feature/Client/Shell/HomeRolesTest.php`, `tools/ui-smoke/shell.mjs`

**Interfaces:**
- Consumes: `Shortcuts::forUser()`, `WaitingRegistry`, `Filament::getGlobalSearchProvider()`, `CompanyPulse::canView()`.
- Produces:
  - `HomeSearch` (Livewire): `public string $query = ''`; results from the panel's search provider, rendered under the field by category; the field is debounced and the "Search" button submits the same query. A result is a plain link (the bridge opens it as a tab).
  - `WaitingColumn` (Livewire, `#[Lazy]`): `public string $section = ''` (empty means the first section); `select(string $key): void`. It renders the heading with `total()`, one tab per section with its count, the selected section's rows and its screen links ("Open :screen"), then each watch as a block. With no section: "Nothing waits for you". On every render it dispatches the browser event `ae-counts` with `countsByScreen()`.
  - `window.aeShell.counts(map: Record<string, number>): void` stores the counts; a tile in a module's view shows `.ae-tile-count` when its key has one. The column's view relays `ae-counts` to `window.parent.aeShell.counts`.
  - When a tab is activated the workspace dispatches `ae-tab-shown` on that frame's window. The column refreshes on it when its last load is over 60 seconds old. No polling.
  - A row's square shows the first letters of the party's first two words in `--ae-ink-2` on the soft ground of `Hue::NAMES[crc32($party) % 10]`; an empty party shows the number's first two characters.

- [ ] **Step 1: Write the failing tests.**

```php
// HomeTest
public function test_the_home_greets_searches_and_shows_the_figures_to_whoever_may_see_them(): void
{
    $this->seed();
    $admin = $this->actingAsAdmin();
    $admin->forceFill(['name' => 'Ayu Lestari'])->save();

    $this->get('/admin/dashboard')->assertOk()
        ->assertSee(__('Welcome, :name', ['name' => 'Ayu']))
        ->assertSee(__('Search a screen, customer, invoice or item'))
        ->assertSee('Sales this month')
        ->assertSee('ae-shortcuts', false)
        ->assertDontSee('fi-account-widget', false);
}

public function test_the_search_field_finds_screens_and_records(): void
{
    $this->seed(); $this->seedDemo(); $this->enableAllModules(); $this->actingAsAdmin();
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(HomeSearch::class)->set('query', 'Acme')->assertSee('Acme Trading');
    Livewire::test(HomeSearch::class)->set('query', 'sales inv')->assertSee(__('Screens'))->assertSee('Sales Invoices');
    Livewire::test(HomeSearch::class)->set('query', '   ')->assertDontSee(__('Screens'));
}

public function test_an_empty_column_says_so(): void
{
    $this->seed(); $this->actingAsAdmin();
    Livewire::withoutLazyLoading()->test(WaitingColumn::class)->assertSee(__('Nothing waits for you'))->assertDispatched('ae-counts');
}

// Review Focus 5
public function test_a_row_with_no_party_and_no_amount_and_a_very_long_name_renders(): void
{
    $this->seed(); $admin = $this->actingAsAdmin();
    app(WaitingRegistry::class)->register($this->section('odd', [ // section(): as in WaitingRegistryTest
        new WaitingRow('', 'JV-2610-0001', null, null, '/admin/general-ledger/journal-voucher', MenuKey::JournalVouchers->value),
        new WaitingRow(str_repeat('Toko Sumber Rejeki ', 4), 'SO-2610-0002', 1_250_000, now()->subDay(), '/admin/customer/sales-order', MenuKey::SalesOrders->value),
    ]));

    Livewire::withoutLazyLoading()->test(WaitingColumn::class)
        ->assertOk()->assertSee('JV-2610-0001')->assertSee('SO-2610-0002')->assertSee('Rp 1.250.000')
        ->assertSee(__('Open :screen', ['screen' => 'Journal Vouchers']));
}
```

```php
// HomeRolesTest (OrderFlow)
public function test_sales_sees_shortcuts_and_no_figures(): void;        // $this->sales: assertDontSee('Sales this month'), assertSee('ae-shortcuts')
public function test_the_column_lists_each_section_once_with_its_count_and_the_overdue_block_outside_the_total(): void;
// Finance with one filed settlement claim and one invoice 130 days old: heading total 1, a tab 'Claims to verify' with 1,
// the block 'Overdue invoices' with the invoice's number and '130 days', 'Open Collections';
// and ae-counts carries [settlement-claims => 1, collections => 1].
public function test_choosing_a_tab_shows_that_sections_rows(): void;    // ->call('select', 'ready-to-pick') for the warehouse user
```

- [ ] **Step 2: Run.** `php artisan test tests/Feature/HomeTest.php tests/Feature/Client/Shell/HomeRolesTest.php`. Expected: FAIL.

- [ ] **Step 3: Build the page.** Layout, sizes and words: the spec's "The home". The figures are the `CompanyPulse` widget, shown under its own `canView()`. Shortcut tiles are the tile of Task 7 (same classes, same hue, same count). The column's rows and the overdue rows share one row view; a chip takes `.ae-chip-<tone>` (the neutral, warning and danger badge tokens).

- [ ] **Step 4: Run.** `php artisan test tests/Feature/HomeTest.php tests/Feature/Client/Shell tests/Feature/PanelBootTest.php tests/Feature/ShellMenuTest.php`. Expected: PASS.

- [ ] **Step 5: Add to the smoke script:** the dashboard tab shows the greeting and the search field; typing a screen's name and choosing the result opens that screen as a tab; a shortcut opens its screen as a tab; after `aeShell.counts({'customer__sales-order': 3})` the Sales Orders tile in the Sales view shows 3.

- [ ] **Step 6: Run the smoke script, then look once:** the home at 1440×900 and 390×844, light and dark, beside `home-light.jpg` and `home-dark.jpg`. Under 1024px the column stands under the main column. Fix in one batch, look once more, stop.

- [ ] **Step 7: Commit.** `git commit -m "Home: a greeting, one search, shortcuts for the role, the figures and what waits for the user"`

### Stage 3 gate

- [ ] The i18n tools; every new key has its Indonesian. `vendor/bin/pint --test`, `npm run build`, `php artisan erp:standard` (commit the pages if they changed), then the full suite alone in the background. Expected: no failure.
- [ ] With the server up: `npm run smoke:shell`, `npm run smoke`, `npm run a11y -- /admin /admin/dashboard` light and dark. Expected: exit 0.
- [ ] Update DESIGN.md's page type for the dashboard. Push.

---

## Stage 4: the guide

### Task 18: The user guide's text, pictures and PDF

**Files:**
- Modify: `docs/guide/src/10-masuk-ruang-kerja.md`, `30-arsitektur.md`, `42-lampiran-layar.md`, `01-tentang.md`, `33-deploy-pengembangan.md`
- Modify: `tools/guide/capture.mjs` (the workspace entries, if a selector still misses)
- Regenerate: `docs/guide/img/*.jpg` (79 pictures), the guide's PDF

- [ ] **Step 1: Rewrite the passages** that describe the dark rail, the pop-up tile menu, the tile colours by kind and the account card on the dashboard, so they describe the named menu, a module's screens in the main area grouped by kind, the fold, the breadcrumb, the boxed tabs and the new home (search, shortcuts, figures, the waiting column). Same voice and numbering as the chapters have.
- [ ] **Step 2: Check the words.** `grep -n "rel gelap\|rel ikon\|rel di kiri\|menu ubin\|Warna ubin" docs/guide/src/*.md`. Expected: no line.
- [ ] **Step 3: Retake the pictures** on a development database holding the demo company only: `php artisan db:seed --class="App\Client\Seeders\Demo\GuideScenarioSeeder"`, then with the server up `npm run guide:shots`. Expected: 79 files written, no error. Open six of them (the workspace, a module's view, a list, a form, the home, the portal) and check that they show the new look and made-up names only.
- [ ] **Step 4: Build the PDF.** `npm run guide`. Expected: it builds; the cover and the part openers are navy.
- [ ] **Step 5: Run the guide's tests and commit.** `php artisan test --filter=Guide`, then `git commit -m "User guide: the new menu, tabs and home, with every picture retaken"`

### Stage 4 gate

- [ ] `vendor/bin/pint --test`, the full suite alone in the background. Expected: no failure. Push.

---

## Not in this plan

- The two worklists with no data source (receipts not yet allocated, accounts awaiting approval): the spec's non-goals. A later section registers with `WaitingRegistry::register()`.
- Shortcuts a user arranges for themselves.
