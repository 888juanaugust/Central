# Public site, the Kardus look: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The whole public site drawn as a stack of parts cartons in the logo's blue, with the shipping label that opens WhatsApp and the row of hanging notebook sheets that sways, as the owner approved.

**Architecture:** `resources/css/site.css` is written again around the Kardus parts with its own `--site-*` tokens; the views under `resources/views/client/site` are rewritten to use them; `SiteController` gains the eight groups and loses the facts strip. Routes, `Copy`, `SiteSettings`, the Website screens and the content policy stay. `resources/js/site.js` keeps the menu and the cookie notice and gains the hanging row (auto-advance, arrows, counter, pause, the sway spring) and the label's link.

**Tech Stack:** Laravel 13 Blade, Tailwind 4 through Vite (plain CSS in layers), vanilla JavaScript, PHPUnit feature tests on PostgreSQL, Playwright (Chromium) for the browser checks.

**Spec:** `docs/superpowers/specs/2026-12-27-public-site-kardus-design.md`. Reference markup and rules: the approved mockup, kept outside the repository at `/tmp/claude-0/s/255190387209/scratchpad/world/kardus-biru-5.html` with `build_biru5.py` (the drawings, the tape, the marks and the WhatsApp mark are in the build script). The pictures in `docs/superpowers/specs/img/2026-12-27-public-site-kardus/` show it.

## Global Constraints

- The content policy is `SiteContentSecurityPolicy::POLICY`, unchanged: no inline `style` attribute, no inline script, nothing from another origin. The script may set custom properties on elements.
- Typeface: `@import '@fontsource-variable/archivo/wdth.css'` (family `'Archivo Variable'`, weight 100–900, width 62%–125%). `site.css` no longer imports Geist. Nothing else in the repository changes typeface.
- Colours are declared once, before `@layer base`, as `--site-*` tokens with a dark set under `@media (prefers-color-scheme: dark)`. After `@layer base` no hex and no `rgb(`/`rgba(` (use `color-mix(in srgb, var(--token) N%, transparent)`). The only tokens named `--duration-*`, `--ease-*`, `--scale-*` are the panel's, with the panel's values (`--duration-quick: 150ms`, `--duration-fast: 250ms`, `--ease-smooth-out: cubic-bezier(0.22, 1, 0.36, 1)`, `--scale-large: 0.96`). No `--ae-*` token remains in `site.css`.
- Light values: `--site-blue: #073185`, `--site-blue-hi: #0e46b8`, `--site-blue-deep: #041f58`, `--site-tape: #b8864e`, `--site-tape-ink: #041f58`, `--site-tint: #b9ccff`, `--site-board: #f1f4fa`, `--site-paper: #ffffff`, `--site-ink: #0e1731`, `--site-muted: #47527a`, `--site-margin: #d64541`, `--site-wa: #25d366`, `--site-shade: #01081e`.
- Every class starts `site-`. Every string of chrome goes through `__()` with its Indonesian in `lang/id.json`; company copy is an `id`/`en` pair in `app/Client/config/site.php`.
- No price, no "Rp", no amount on any public page.
- Corners 2–6px; only a radio's dot is round. Controls at least 44px to the touch; a pressed button scales to `var(--scale-large)`; no `transition: all`.
- Body text at least 4.5:1, large headings and control edges at least 3:1, in both themes.
- No base file is edited. Commit messages say what changed for the product and carry no tool or model name.
- One test run at a time (the suite shares the `central_test` database).

## Review Focus

Inputs the spec implies and no task below would otherwise exercise; each has its test in the task named.

1. No WhatsApp number set: the label offers "Contact us", the last carton's sticker and the FAQ's link go to the contact page, the floating button is absent (Task 3, `test_without_a_whatsapp_number_the_label_and_the_last_carton_point_to_the_contact_page`).
2. Fewer or more groups than eight, a group with an unknown drawing, a group with no parts: the heading counts what is there, the unknown drawing is the carton, an empty list draws no list (Task 2, `test_the_heading_counts_the_groups_and_an_unknown_drawing_is_the_carton`).
3. What a visitor types in the label holds `&`, `#`, `+`, a quote or an emoji: the link's message is encoded whole and the page's markup is untouched (Task 4, browser check "label encodes").
4. One branch, six branches, none: the From row reads one name, joins many, or falls back to the head office city (Task 3, `test_the_labels_from_row_reads_the_active_branches_or_the_head_office_city`).
5. English at 360px: the longer menu and label words do not push the page sideways (Task 4, browser check "no sideways scroll" run in both languages).

---

### Task 1: The ground: typeface, tokens, the first carton with the menu, the footer

**Files:**
- Modify: `package.json`, `package-lock.json` (add `@fontsource-variable/archivo` `^6.0.1` to `dependencies`)
- Rewrite: `resources/css/site.css` (tokens, base, the shared parts: `site-box`, `site-in`, `site-tape`, `site-marks`, `site-paper`, `site-k`, `site-sticker`, `site-send`, `site-top`, `site-menu`, `site-foot`, `site-notice`, `site-whatsapp`, `site-skip`)
- Rewrite: `resources/views/client/site/layout.blade.php`
- Create: `resources/views/client/site/partials/tape.blade.php`, `partials/marks.blade.php`, `partials/whatsapp-mark.blade.php`
- Rewrite: `partials/whatsapp.blade.php`, `partials/cookie-notice.blade.php`
- Test: create `tests/Feature/Client/Site/SiteLookTest.php`; modify `tests/Feature/Client/Site/SiteBandTest.php` (drop the three tests about `.site-hero` and `.site-page-hero--band`; the two about the guide stay), `tests/Feature/ThemeShapeTest.php` (`test_only_dots_are_round_on_the_public_site` expects `['.site-pick input[type=radio]::before']`)

**Interfaces:**
- Produces: `@include('client.site.partials.tape', ['class' => 'site-tape--foot'])` (a strip, `aria-hidden`, the trading name repeated as text); `@include('client.site.partials.marks')` (four handling marks, `aria-hidden`); `@include('client.site.partials.whatsapp-mark')` (two-path SVG, class `site-wa`).
- Produces: the layout's sections: `title`, `description`, `content`. The first element of `content` is always a `<section class="site-box site-box--blue site-first">`; the layout's `<header class="site-top">` lies over it (the section pulls itself up under the header by `--site-top-h`).
- Produces: `html.js` set by `site.js` (already there), used by CSS to show what needs the script.

- [ ] **Step 1: Write the failing tests** in `SiteLookTest`:
  - `test_the_site_takes_archivo_from_the_bundled_package_and_no_other_typeface`: the CSS (comments stripped) contains `@import '@fontsource-variable/archivo/wdth.css'`, does not contain `geist`, and matches neither `/@import\s+url\(/` nor `/fonts\.(googleapis|gstatic)/`.
  - `test_the_site_has_its_own_colours_and_shares_only_the_motion_tokens`: no `--ae-` in the CSS; `--site-blue: #073185` and `--site-wa: #25d366` are declared; a `prefers-color-scheme: dark` block redeclares `--site-board`.
  - `test_every_page_lays_the_menu_over_a_first_carton`: for `/`, `/tentang-kami`, `/mitra`, `/rencana-pengembangan`, `/kontak`, `/masuk`, `/kebijakan-privasi`, `/syarat-penjualan`: the HTML has `<header class="site-top"`, exactly one `<h1`, and the first `<section` after `<main` carries `site-first`.
  - `test_the_footer_carries_every_page_and_both_legal_pages`: links to the five menu routes' targets and the two legal routes inside `site-foot`.
- [ ] **Step 2: Run** `php artisan test --filter=SiteLookTest` and see the four fail for the reason named.
- [ ] **Step 3: Install the font** (`npm install @fontsource-variable/archivo@^6.0.1`) and write the token block, the base layer and the shared parts in `site.css`, porting the mockup's rules to the class names above and to tokens.
- [ ] **Step 4: Rewrite the layout and the five partials.** The menu keeps today's wiring (`data-site-menu-button`, `#site-menu`, the open and close labels), the language link, "Sign in" as `site-sticker`. Head tags, the Organization data block and `@stack('schema')` stay as they are; `theme-color` becomes `#073185` in both schemes.
- [ ] **Step 5: Give every inner view a temporary first carton** (the `page-head` partial of Task 5 may be created now) so `test_every_page_lays_the_menu_over_a_first_carton` can pass.
- [ ] **Step 6: Run** `php artisan test --filter='SiteLookTest|SiteBandTest|ThemeShapeTest|SiteTokensTest|SiteLanguageTest'`: all pass. `npm run build` succeeds and `public/build/assets` holds an `archivo-latin-wdth-normal` font file.
- [ ] **Step 7: Commit** "Public site: Archivo, the Kardus colours and the first carton with the menu".

### Task 2: The eight groups and their drawings

**Files:**
- Modify: `app/Client/config/site.php` (add `headline`, `groups`)
- Modify: `app/Client/Site/Http/SiteController.php`
- Create: `resources/views/client/site/partials/drawings/radiator.blade.php`, `gear.blade.php`, `cable.blade.php`, `wiper.blade.php`; `partials/group-drawing.blade.php`
- Delete: `partials/category-drawing.blade.php`, `category-carousel.blade.php`, `category-grid.blade.php`, `category-head.blade.php`, `carousel-arrow.blade.php`, `glance.blade.php`, `drawings/hero-bearing.blade.php`
- Test: `tests/Feature/Client/Site/SiteHomeTest.php`

**Interfaces:**
- Produces: `config('site.headline')`: pair. `config('site.groups')`: list of `['drawing' => string, 'name' => pair, 'short' => pair, 'parts' => ['id' => list<string>, 'en' => list<string>]]`. `Copy::records('groups')` gives each with `name`, `short` as strings and `parts` as `list<string>`.
- Produces: `SiteController::home()` passes `groups`, `groupCount` (string: the count in words through `NumberFormatter::SPELLOUT` in the page's language when `intl` is loaded, else in figures), `promos`, `photos`, `branches`, `faq`. It no longer passes `categories`, `partners`, `facts`. `about()` passes `groups`.
- Produces: `@include('client.site.partials.group-drawing', ['drawing' => $group['drawing'], 'class' => 'site-art', 'uid' => 'g'.$i])`: the named drawing, or `drawings.carton` for a name outside `hydraulic|suspension|bearing|electric|radiator|gear|cable|wiper`. Every drawing takes `uid` so two on one page keep their hatch patterns apart.

- [ ] **Step 1: Write the failing tests** in `SiteHomeTest` (replacing the three about the category carousel and the one about a category without a drawing):
  - `test_the_eight_groups_each_hang_once_with_their_parts`: `/` holds one `data-sheet="group"` per record of `Copy::records('groups')` (eight), each group's name once inside an `<h3`, and "Kampas rem" and "Shock bagasi" in the page.
  - `test_the_heading_counts_the_groups_and_an_unknown_drawing_is_the_carton`: with `config(['site.groups' => [...three records, one with 'drawing' => 'nothing', one with empty parts...]])`: three sheets, the heading says "tiga" (or "3" without `intl`), the carton drawing's marker class `site-drawing--carton` appears once, and the sheet with no parts has no `<ul`.
  - Keep `test_the_brands_are_on_the_about_page_not_the_home` and `test_the_roadmap_is_in_the_footer_not_the_header`.
- [ ] **Step 2: Run** `php artisan test --filter=SiteHomeTest`: the two new tests fail (no sheets yet).
- [ ] **Step 3: Add the copy.** `headline`: id "Grosir suku cadang otomotif, dikirim dari cabang terdekat.", en "Wholesale automotive spare parts, shipped from the nearest branch." The eight groups as in the spec's table, short names Rem, Kaki-kaki, Penggerak roda, Kelistrikan, Mesin, Transmisi, Kabel, Bodi; English names Brakes & hydraulics, Suspension & steering, Wheel drive & bearings, Electrics & fuel, Engine & cooling, Transmission & differential, Cables, Body & exterior. English parts: the trade's English word where it is settled (Wheel cylinder, Clutch master, Brake booster, Caliper, Brake disc, Brake drum, Brake pads, Wheel hub, Axle shaft, Glow plug, Spark plug cable, Fuel level sender, Crankshaft, Clutch cover, Flywheel, Transmission gear, Hand brake cable, Brake cable, Throttle cable, Speedometer cable, Bonnet cable, Fender liner, Tailgate strut, Power steering pump); `Gigi bolu` and `Salib gardan` stay as they are on the English side and are listed in the hand-over.
- [ ] **Step 4: Port the four new drawings** from `build_biru5.py` into partials in the form of the existing four, add `uid` to all eight and to `carton`, write `group-drawing`, change the controller, delete the seven partials.
- [ ] **Step 5: Run** `php artisan test --filter='SiteHomeTest|SiteCopyTest'`: `SiteCopyTest` passes (both sides of every pair); the two new home tests still fail only for the missing markup of Task 3.
- [ ] **Step 6: Commit** together with Task 3.

### Task 3: The home's markup and styles

**Files:**
- Rewrite: `resources/views/client/site/home.blade.php`
- Create: `partials/label.blade.php`, `partials/shelf.blade.php`, `partials/group-sheet.blade.php`, `partials/promo-sheet.blade.php`, `partials/serves.blade.php`, `partials/steps.blade.php`, `partials/portal.blade.php`, `partials/closing.blade.php`
- Rewrite: `partials/photos.blade.php`, `partials/faq.blade.php`
- Delete: `partials/promos.blade.php`, `partials/portal-features.blade.php`, `partials/closing-band.blade.php`
- Modify: `resources/css/site.css` (the home's parts), `lang/id.json`
- Test: `tests/Feature/Client/Site/SiteHomeTest.php`, `tests/Feature/Client/Site/SiteRoutesTest.php`, `tests/Feature/Client/Site/WebsiteScreensTest.php`

**Interfaces:**
- Produces: `@include('client.site.partials.shelf', ['label' => string, 'sheet' => view name, 'items' => iterable, 'kind' => 'group'|'promo'])`: `<div class="site-shelf-wrap" data-shelf-wrap>` with `[data-prev]`, `<div class="site-shelf" data-shelf role="region" aria-roledescription="carousel" aria-label tabindex="0">`, `<ul class="site-shelf__track">` of `<li class="site-slot" data-sheet="{kind}" aria-roledescription="slide" aria-label=":n of :total">` each holding `<article class="site-leaf">`, `[data-next]`, and the foot with `[data-shelf-count]` inside `[data-shelf-live]` and `[data-shelf-toggle]` carrying `data-text-pause`, `data-text-play`, `data-label-pause`, `data-label-play`. The arrows and the foot are rendered when there are at least two items; the script hides them while every sheet fits in the row.
- Produces: `partials/label`: `<div class="site-label site-paper" id="label" role="group" aria-label data-label data-wa="{wa.me link}" data-greeting="{sentence}">`; each field `data-line="{caption}"` (`input[name=business]` maxlength 80, `input[name=city]` maxlength 60, radios `name=kind`, checkboxes `name=needs` with the group's short name as value); nothing checked at first; the action `<a class="site-send" data-label-send href="{wa.me link}" target="_blank" rel="noopener">`. With no number: no fields, `<a class="site-send" href="{contact route}">` saying "Contact us".
- Produces: `partials/closing` with `['title', 'lede', 'action' => ['label', 'href', 'whatsapp' => bool], 'signIn' => bool]`.
- Consumes: Task 1's parts, Task 2's `groups`, `groupCount`, `group-drawing`.

- [ ] **Step 1: Write the failing tests.**
  - `SiteHomeTest::test_a_live_promo_hangs_as_a_poster_and_the_groups_still_show`: one live promo: a `data-sheet="promo"` with the image's `src`, `alt="Promo akhir tahun"`, "Berlaku sampai", and still eight `data-sheet="group"`. An expired promo: no `data-sheet="promo"`.
  - `SiteHomeTest::test_the_labels_from_row_reads_the_active_branches_or_the_head_office_city`: two active branches and one inactive: both active names in the label, the inactive one absent; with none active: `Copy::value('contact.city')`.
  - `SiteHomeTest::test_the_label_dials_the_whatsapp_number_and_names_every_group`: `data-wa="https://wa.me/62…"` from `site.contact.whatsapp`, one `name="needs"` checkbox per group, no `checked` attribute inside the label.
  - `SiteHomeTest::test_without_a_whatsapp_number_the_label_and_the_last_carton_point_to_the_contact_page`: with `config(['site.contact.whatsapp' => ''])`: no `name="business"`, the label's and the last carton's actions have `href` of `route('site.contact')`, no `site-whatsapp`.
  - `SiteHomeTest::test_no_public_page_shows_an_amount`: none of the eight pages contains `Rp` followed by a space or digit, nor `IDR`.
  - `SiteRoutesTest`: replace `test_the_home_shows_the_company_at_a_glance_read_from_the_system` with the From-row test above (delete it there); keep the portal test but assert the five feature titles and `64%` and no `Rp`; keep the FAQ, WhatsApp button and cookie notice tests, adjusting only class names they name.
  - `WebsiteScreensTest::test_website_images_upload_a_promo_and_a_photo_that_the_home_shows_while_live`: adjust the class names it looks for (`data-sheet="promo"`, `site-print`).
- [ ] **Step 2: Run** `php artisan test --filter='SiteHomeTest|SiteRoutesTest|WebsiteScreensTest'` and see the new ones fail.
- [ ] **Step 3: Write the home's views** in the spec's order, each section a `site-box` (`--blue` or `--board`) with its heading `id` and `aria-labelledby`.
- [ ] **Step 4: Write the home's styles**, porting the mockup: the face grid, the label, the flap, the hanging row (`site-slot` with `contain: layout`, `site-leaf` turning by `rotate: calc(var(--rest) + var(--sway, 0deg))`, the sheet's rules on a 32px row), the address slips, the steps, the portal slip, the prints, the questions, the last carton. Without `html.js` the arrows and the foot are not shown and the row scrolls by itself.
- [ ] **Step 5: Add the Indonesian** for every new string (`node tools/i18n/wrap-literals.mjs`, `node tools/i18n/extract-strings.mjs id`, then translate the empty keys).
- [ ] **Step 6: Run** `php artisan test --filter='Site|WebsiteScreens|ThemeShape|TranslationGuard|IndonesianTranslation'`: all pass.
- [ ] **Step 7: Commit** "Public site: the home as cartons, the shipping label and the hanging sheets".

### Task 4: The script, and the browser check

**Files:**
- Rewrite: `resources/js/site.js`
- Create: `tools/ui-smoke/site.mjs`; modify `package.json` (`"smoke:site": "node tools/ui-smoke/site.mjs"`)

**Interfaces:**
- Consumes: Task 3's `data-` hooks.
- Produces: on `[data-shelf-wrap]`: `dataset.auto` is `on` or `off`; `dataset.swaying` is present while any sheet moves; each `.site-leaf` gets `--sway` in degrees while moving and loses it when still. `[data-shelf-toggle]` has `aria-pressed`. On `[data-label-send]`: `href` is `data-wa` plus `?text=` and the encoded message: the greeting, then one line per filled field as `{data-line}: {value}`; needs joined by ", ". The line captions are the label's own (To, City, Kind of business, Contents).

- [ ] **Step 1: Write `tools/ui-smoke/site.mjs`** (Chromium, `APP_URL_SMOKE` or `http://127.0.0.1:8000`), exiting non-zero on the first failed check, printing one line per check:
  - "no sideways scroll": at 360, 390, 820, 1100, 1440 and 1920px, on `/` in Indonesian and in English (`/bahasa/en` first), `scrollWidth === clientWidth` and no arrow's box crosses the text or drawing of a fully visible sheet.
  - "advances": at 1440px the row's `scrollLeft` grows by one step within 6s and the counter reads `2–4`.
  - "holds": with the pointer on the row it does not move in 6s; `dataset.auto === 'off'`.
  - "pauses and resumes": the toggle sets `aria-pressed="true"`, the counter's `aria-live` is `polite`, the row stays; pressed again, it moves.
  - "wraps": next from the last goes to 0; previous from the first goes to the end.
  - "sways and settles": during one slide some sheet's `--sway` passes 1.5 degrees in size, none passes 5; within 4s none has `--sway` and `dataset.swaying` is gone; the row's `scrollWidth` never changes.
  - "reduced motion": with `reducedMotion: 'reduce'` nothing moves in 6s, the next arrow still moves the row, and no sheet ever has `--sway`.
  - "label writes the message": type `Bengkel Maju & Putra #2` and `Bandung`, pick Workshop and two groups: the link's decoded `text` holds the greeting and the four lines; the raw `href` holds `%26` and `%23`; empty fields give only the greeting.
  - "label encodes": type `"><b>x</b> 😀`: the page has no `<b>` inside the label and the decoded text holds the typed string whole.
  - "no console error, nothing refused by the content policy" on `/`.
- [ ] **Step 2: Run it** against `php artisan serve` (after `npm run build`): the row and label checks fail (no script yet).
- [ ] **Step 3: Write `site.js`**: the menu and the cookie notice as today; the row for every `[data-shelf-wrap]` (step, wrap, timer every 5000ms, the five holds, counter, toggle, the spring: stiffness 44–60, damping 3.7–4.5, gain 0.86–1.13 per sheet, pull `clamp(-velocity × 0.0026, ±4.6)` degrees, one `requestAnimationFrame` loop that stops when every sheet is under 0.03 degrees and 0.25 degrees per second); the label. Remove the reveal and the old carousel.
- [ ] **Step 4: Run** `npm run build` and `npm run smoke:site`: every check passes.
- [ ] **Step 5: Commit** "Public site: the row moves and sways, the label writes the WhatsApp message".

### Task 5: The other pages

**Files:**
- Create: `partials/page-head.blade.php` (replaces `page-hero.blade.php`, deleted)
- Rewrite: `about.blade.php`, `partners.blade.php`, `roadmap.blade.php`, `contact.blade.php`, `sign-in.blade.php`, `legal.blade.php`
- Modify: `resources/css/site.css`, `lang/id.json`
- Test: `tests/Feature/Client/Site/SiteInnerPagesTest.php`, `tests/Feature/Client/Site/SiteRoutesTest.php`

**Interfaces:**
- Produces: `@include('client.site.partials.page-head', ['title' => string, 'lede' => ?string, 'fine' => ?string])`: `<section class="site-box site-box--blue site-first site-head">` with the `h1`, the sentence, the fine line, the marks, a foot tape.
- Consumes: `serves`, `steps`, `closing`, `group-drawing`, `groups`.

- [ ] **Step 1: Rewrite the tests that describe the old look** in `SiteInnerPagesTest`:
  - `test_every_inner_page_opens_on_a_short_carton_with_the_handling_marks` (About, Partners, Roadmap, Contact, Sign-in, and both legal pages): `site-head`, one `h1`, `site-marks`.
  - `test_the_legal_pages_say_when_they_took_effect_under_the_heading`: "Berlaku sejak" inside `site-head`.
  - `test_about_holds_the_profile_beside_the_company_details_and_each_group_once`: the legal name and each brand in `site-facts`; each group's name once in `site-packing`; "Kampas rem" present.
  - Keep `test_a_drawing_shown_twice_on_a_page_keeps_its_hatching_apart` (now on `/`: the hydraulic drawing's pattern ids are unique in the page), the partner initials, the empty partners sentence, the first question open.
  - `SiteRoutesTest::test_the_contact_page_lists_the_active_branches_with_a_map_link` and `test_the_sign_in_page_offers_the_portal_and_the_panel`: keep, adjusting class names only.
- [ ] **Step 2: Run** `php artisan test --filter='SiteInnerPagesTest|SiteRoutesTest'`: the rewritten ones fail.
- [ ] **Step 3: Write the views and their styles** as the spec's "The other pages" says.
- [ ] **Step 4: Indonesian for new strings; run** `php artisan test --filter='Site|WebsiteScreens|ThemeShape|TranslationGuard|IndonesianTranslation'`: all pass.
- [ ] **Step 5: Commit** "Public site: the other pages in the Kardus look".

### Task 6: Dark, contrast and the accessibility run

**Files:**
- Modify: `resources/css/site.css`; `tools/ui-smoke/site.mjs` (add the dark pass of "no sideways scroll" at 1440 and 390)

- [ ] **Step 1: Run** `php artisan serve`, then `npm run a11y -- --public / /tentang-kami /mitra /rencana-pengembangan /kontak /masuk /kebijakan-privasi /syarat-penjualan` in both themes, and `npm run smoke -- --public` on the same pages. Read every picture once: desktop, phone, dark.
- [ ] **Step 2: Fix in one batch** every finding and everything the pictures show (contrast, focus rings on the three grounds, dark values, spacing, overflow).
- [ ] **Step 3: Run both again once**: no accessibility finding in either theme; `npm run smoke:site` passes.
- [ ] **Step 4: Commit** "Public site: dark theme and accessibility of the Kardus look".

### Task 7: The documents

**Files:**
- Modify: `docs/design/DESIGN.md` (Typography, Motion's "Public home" line, "The public site"), `CLAUDE.md` (Design: the two typefaces; the public site has its own tokens; `npm run smoke:site`), `docs/guide/src/19-situs.md`, `docs/guide/img/situs-beranda.jpg`, `docs/guide/img/situs-kontak.jpg`, `docs/guide/central-panduan.pdf`
- Modify: `docs/superpowers/specs/2026-12-27-public-site-kardus-design.md` only if the build settled something it left open in a way worth recording

- [ ] **Step 1: Rewrite the three DESIGN.md passages and the CLAUDE.md sentences.**
- [ ] **Step 2: Update chapter 19** (the pages table, the promo paragraph: a promo now hangs above the groups and the groups always show), retake the two pictures the way `docs/guide/README.md` says, rebuild the PDF with `npm run guide`.
- [ ] **Step 3: Run** `php artisan test --filter='Footprint|StandardDocs|Guide'`: pass.
- [ ] **Step 4: Commit** "Design reference and user guide follow the public site's Kardus look".

### Task 8: The whole suite, the review, the hand-over

- [ ] **Step 1: Run** `vendor/bin/pint --test`, `npm run build`, `php artisan test` (the whole suite, once), `npm run smoke:site`.
- [ ] **Step 2: One independent review of the whole branch** against the spec and this plan's Global Constraints, by a fresh reviewer on the most capable model, given the diff as a file.
- [ ] **Step 3: One fix wave** for what the review finds; the checks of Step 1 again for what the fixes touch.
- [ ] **Step 4: Push the branch** and hand over: pictures of the real pages (desktop, phone, dark), what was checked and what was not, the trade words left Indonesian on the English side, and the owner's open items.
