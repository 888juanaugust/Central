# Staff panel look: a named menu, a navy band, boxed tabs, a softer palette and small corners

Status: approved by the owner (2026-12-23). The build follows `docs/superpowers/plans/2026-12-23-staff-panel-look.md`.

Reference pictures (the mockup the owner approved, third round), in
`docs/superpowers/specs/img/2026-12-22-staff-panel-look/`:

| Picture | Shows |
|---|---|
| `home-light.jpg` | The home: greeting, search, shortcuts, four figures, the waiting column |
| `module-menu-light.jpg` | A module's screens in the main area (Sales, 25 screens) |
| `screen-light.jpg` | A screen open in a tab (the real Sales Invoices list under the new tokens) |
| `home-dark.jpg` | The home in the dark theme |

The names, document numbers and amounts in the waiting column of those pictures are invented
samples. Where a picture and this text disagree, the text wins (see "Corrections to the
mockup").

## Why

The owner sent a photo of another back-office product's screen and asked for Central's staff
panel to look "like this ish", with its colour palette too. Three mockup rounds settled it:

1. A light menu down the left with every module by name, a navy bar, a centred search, a
   grid of coloured shortcut tiles and a list column on the right.
2. "Make it overlap and the tabs are boxes": the content panel rises over the navy band, and
   the open screens are boxes instead of underlined words.
3. "Way less round, pointy but not absolutely pointy, and more pastel": corners of 3 to 5
   pixels, colours softened.

My reading of what it is for (the owner has not said it in these words): staff should find a
screen by its name instead of by an icon and a tooltip, and the panel should feel lighter and
friendlier than the dark rail does. Only the arrangement and the palette are borrowed from
the photo. No name, icon, wording or asset of that product is used.

## Goals

- **Navigation by name.** The 56px dark icon rail becomes a light menu that carries each
  module's name.
- **The navy band and the sheet.** A navy band across the top of the main column, with the
  content panel (the sheet) overlapping it; open screens as boxed tabs at the top of the sheet.
- **A module's screens in the main area**, grouped by what they are for, with a filter,
  instead of a pop-up card beside the rail.
- **A home that starts work**: a search over screens and records, shortcuts for the user's
  role, the company figures, and a column of what waits for this user.
- **A pastel palette and small corners** on all three surfaces (staff panel, buyer portal,
  public site), light and dark, with text contrast kept at WCAG AA.

## Non-goals

- What any screen does, its rights, routes, posting, numbering or printing. Printed documents
  and PDFs are not touched.
- How tabs behave: live frames, up to 10, the dashboard pinned first, the unsaved-changes
  question, the tab list coming back after a reload, a deep link reopening inside the
  workspace, a link to another screen opening a new tab. All of it stays.
- The layout of the buyer portal and the public site. They take the new colours and corners
  through the shared tokens and nothing else. The portal's layout was taken up later, in
  `2026-12-23-portal-look-design.md`.
- Shortcuts a user arranges for themselves. Version one uses a list per role.
- New notification types, real-time push, or anything on CLAUDE.md's "Not in v1" list.
- Two worklists CLAUDE.md names for the admin home that have no data source today: receipts
  not yet allocated (a receipt's lines are its allocations) and accounts awaiting approval.
  The waiting column takes a new section later without a redesign.

## Anti-goals

- A copy of the product in the photo: its icons, its name, its exact screen.
- Pastel so pale that text fails AA. Where the two pull apart, legibility wins.
- A home of decorative numbers. The home stays worklist-first (CLAUDE.md, Priorities).
- Anything on the home that the user has no right to see: cost, credit data, another branch's
  or warehouse's records, a claim they filed themselves offered for their own verification.
- A second set of tokens. The portal and the public site must not drift from the panel.

## Constraints

- CLAUDE.md, Design: tokens from `docs/design/DESIGN.md`, never raw hex in components; Geist
  only; nothing loaded from a third party; light by default, both themes checked; every string
  through `__()` with its Indonesian; motion from the token scale and off under
  `prefers-reduced-motion`; the public site's content security policy.
- `SiteTokensTest`: every `--ae-*`, `--duration-*`, `--ease-*` and `--scale-*` token repeated
  in `resources/css/site.css` equals the panel's value, per theme, and no colour literal
  appears after `@layer base`. The portal's theme imports the panel's theme. So a token that
  changes value changes on all three surfaces, by design.
- The invariants are not in play: this is presentation plus read-only queries. The home reads
  through existing queries and writes nothing.
- The footprint rule holds for this document, the code, the strings and the commit messages.

## Approaches

**The shell.**

- **A. Restyle the shell in place (chosen).** Keep Filament's layout and topbar and the
  workspace's tab and frame engine. The rail's Blade and Alpine become the named menu, the
  pop-up card becomes a view inside the sheet, CSS draws the band, the sheet and the boxed
  tabs. Smallest risk: tab behaviour, the bell, the search, the user menu and the theme switch
  are untouched code, and the existing tests carry over. Cost: the bar is still Filament's
  topbar markup, so its inner order is restyled, not rebuilt.
- **B. A layout of our own for the workspace page**, with the search, the notifications and
  the user menu mounted by hand. Full control of the markup, but it rebuilds what Filament
  gives for free and breaks on Filament upgrades.
- **C. Filament's own sidebar navigation switched back on.** Native, but it is a list of 123
  links in collapsible groups: no tile grid, no module view, and it works against the shell's
  tab model.

**The tokens.**

- **Re-value the shared tokens (chosen).** One palette; the portal and the public site
  follow. CLAUDE.md already says they are built from the same tokens, and a test pins it.
- **A separate palette for staff.** Keeps the customer surfaces as they are, at the price of
  two palettes and a broken rule.

The owner talks about how it should look, not how it is built, so both choices are mine.

## Decisions

### 1. Tokens

Names stay where the role stays. New, renamed and removed tokens are marked.

| Token | Light | Dark | Note |
|---|---|---|---|
| `--ae-canvas` | `#f3f4fb` | `#0f1222` | |
| `--ae-surface` | `#ffffff` | `#171b31` | |
| `--ae-surface-sunken` | `#f6f7fc` | `#1c2139` | |
| `--ae-ink` | `#232a4d` | `#e9ecf8` | |
| `--ae-ink-2` | `#434b6e` | `#c9cfe6` | new: menu items, tile labels |
| `--ae-muted` | `#606889` | `#9aa3c4` | |
| `--ae-placeholder` | `#666e8f` | `#8c95b5` | |
| `--ae-line` | `#e4e7f3` | `#272d49` | |
| `--ae-card-edge` | `#e8eaf5` | `#242a45` | |
| `--ae-input-edge` | `#d0d5e8` | `#363d5e` | |
| `--ae-rule` | `#d5daea` | `#2c3352` | renamed from `--ae-tabstrip-line`: a rule drawn on the canvas |
| `--ae-accent` | `#4064d0` | `#a3b8f5` | |
| `--ae-accent-fill` | `#4467d3` | `#4a66c4` | |
| `--ae-accent-strong` | `#3655b8` | `#516dc9` | a primary button under the pointer: darker in light, lighter in dark |
| `--ae-accent-soft` | `#e8edfc` | `#222b4c` | |
| `--ae-focus-ring` | `#d3dcf8` | `#303e6d` | |
| `--ae-backdrop` | `rgb(20 26 70 / 0.35)` | `rgb(0 0 0 / 0.55)` | |
| `--ae-band` | `#3a4582` | `#262d5e` | new: the navy band; replaces `--ae-rail-bg` |
| `--ae-on-band` | `#ffffff` | `#ffffff` | new; replaces `--ae-rail-icon-active` |
| `--ae-on-band-muted` | `#dbe0f7` | `#c3caeb` | new; replaces `--ae-rail-icon` |
| `--ae-band-field` | `rgb(255 255 255 / 0.13)` | `rgb(255 255 255 / 0.09)` | new; replaces `--ae-rail-hover` |
| `--ae-band-edge` | `rgb(255 255 255 / 0.2)` | `rgb(255 255 255 / 0.14)` | new |
| `--ae-sheet-edge` | `rgb(35 42 77 / 0.06)` | `rgb(255 255 255 / 0.07)` | new |
| `--ae-sheet-shade` | `rgb(20 26 70 / 0.4)` | `rgb(0 0 0 / 0.55)` | new |
| `--ae-tab-edge` | `#c0cdf3` | `#3d4c82` | new: the border of the active tab |
| `--ae-neutral-bg` / `-fg` | `#eceef6` / `#4a5273` | `#252b47` / `#c2c9de` | tinted into the family |
| `--ae-info-bg` / `-fg` | `#e8edfc` / `#4064d0` | `#222b4c` / `#a3b8f5` | follows the accent |
| `--ae-danger-fill` | `#c8454b` | `#b04a48` | the count on the bell, a destructive button |

Success, warning and danger badges (`-bg` / `-fg`) and the trend colours keep today's values:
they already are a soft ground under dark text. Shadows keep their shape and take the new ink
(`35 42 77`) in light; `--ae-shadow-btn` takes the new accent. The dark theme's
`--gray-950/900/800` point at the new dark canvas, surface and sunken surface.

Ten icon hues, each a glyph colour and a soft ground:

| Hue | Light glyph / ground | Dark glyph / ground |
|---|---|---|
| teal | `#0a7f9c` / `#d3eef4` | `#7fd0e0` / `#143842` |
| orange | `#b85d12` / `#fbe3cf` | `#f0b88c` / `#3d2816` |
| violet | `#5f4dd6` / `#e3dffb` | `#b3a8f2` / `#2a2558` |
| green | `#0a7f62` / `#d0efe5` | `#86d6bf` / `#143a30` |
| pink | `#c73a66` / `#fbdbe5` | `#f0a3bb` / `#401f2c` |
| blue | `#1863bd` / `#d6e7fb` | `#92bdf2` / `#16304f` |
| amber | `#946300` / `#f8e9c4` | `#e6c574` / `#3a2e10` |
| indigo | `#5466c9` / `#dfe3f8` | `#aab4ee` / `#252b52` |
| red | `#c93d3a` / `#fbdcdb` | `#f0a09e` / `#40201f` |
| purple | `#8a3fd3` / `#eddcfb` | `#cfa6f3` / `#34214f` |

As tokens: `--ae-hue-<name>` and `--ae-hue-<name>-soft`.

Removed: `--ae-rail-bg`, `--ae-rail-icon`, `--ae-rail-icon-active`, `--ae-rail-hover`,
`--ae-rail-width`, `--ae-tabstrip-line`, the nine `--ae-tile-{setup,work,tool}-{bg,edge,fg}`
and, if nothing else uses them, the `--dropdown-*` tokens of the old pop-up. Layout tokens:
`--ae-side-width: 224px`, `--ae-side-width-folded: 56px`, `--ae-band-height: 124px`,
`--ae-sheet-inset: 16px`, `--ae-topbar-height: 56px` (unchanged), `--ae-tabstrip-height: 50px`.

**Corners.** `--ae-radius: 5px`, `--ae-radius-md: 4px`, `--ae-radius-sm: 3px`. The panel
theme also sets Tailwind's radius scale, so Filament's own components follow without touching
their markup: `--radius-xs: 2px`, `--radius-sm` and `--radius-md: 3px`, `--radius-lg: 4px`,
`--radius-xl`, `--radius-2xl` and `--radius-3xl: 5px`. The mockup proved this on a real
capture of the Sales Invoices list: with these variables overridden, the cards, buttons,
fields and badges took the new corners and colours with no change to the page.

`--ae-radius-full` stays `999px` but only for shapes that are round by nature: a radio, a
switch and its knob, a spinner, a status dot. Everything that was a pill becomes
`--ae-radius-sm` or `--ae-radius-md`: badges, chips, counters, search fields, segmented tabs,
avatars. No pill and no circle elsewhere; nothing fully square either.

**Filament's palette.** The `primary` and `info` colours of `AdminPanelProvider` and
`PortalPanelProvider` become `#4467d3`; the dark theme's `--primary-*` and `--info-*` ramps
are retuned so links and buttons match the dark accent. A client `primary` in
`config/client.php` still overrides the accent as today (`filament/shell/head.blade.php`).

**The public site and the portal** take the values above. Mapping for the tokens that go
away: `--ae-rail-bg` → `--ae-band` (the dark bands of the home's hero and the closing banner
turn from near-black to navy), `--ae-rail-icon-active` → `--ae-on-band`, `--ae-rail-icon` →
`--ae-on-band-muted`, `--ae-rail-hover` → `--ae-band-field`, `--ae-tabstrip-line` →
`--ae-rule`, `--ae-tile-setup-bg` / `-fg` → `--ae-accent-soft` / `--ae-accent`. The site's
chips and round badges follow the corner rule. `docs/guide/guide.css` repeats two rail tokens
and follows too.

A token swap alone is not enough in one place. The accent fill on the navy band stands at
1.75:1 against it, so a primary button there (the hero's, the closing banner's) would stop
leading. On the band a primary button is inverted: `--ae-on-band` ground, `--ae-band` text
(8.9:1 in light, 13.0:1 in dark); the outline button beside it keeps its `--ae-on-band-muted`
border. That is the one rule of the public site that changes; where the same swap hurts
contrast or the order of emphasis elsewhere on the site or the portal, the builder fixes the
rule and says so, and changes no layout.

**Contrast, computed on these values** (text needs 4.5:1, an icon or a control's edge 3:1):

| Pair | Light | Dark |
|---|---|---|
| ink on canvas | 12.7 | 15.8 |
| ink-2 on surface | 8.5 | |
| muted on canvas / surface / sunken | 5.0 / 5.5 / 5.1 | 7.4 / 6.8 / 6.3 |
| placeholder on surface | 5.0 | 5.7 |
| accent on surface / canvas / accent-soft | 5.3 / 4.8 / 4.5 | 8.7 / 9.5 / 7.1 |
| white on accent-fill, on accent-strong | 5.1 / 6.7 | 5.3 / 4.8 |
| white on band, on-band-muted on band | 8.9 / 6.8 | 13.0 / 8.0 |
| on-band-muted on the band's field (the bar's search placeholder) | 4.8 | 6.1 |
| white on danger-fill | 4.8 | 5.4 |
| info, neutral badge text on ground | 4.5 / 6.6 | 7.1 / 8.4 |
| icon glyph on its soft ground, the ten hues | 3.7 to 4.7 | 6.5 to 8.0 |

### 2. The shell

```
+-----------+--------------------------------------------------------------+
| mark Name |  home > Module > Screen      [search]  bell  Name  av        |  navy band, 124px tall;
|           |  +--------------------------------------------------------+  |  the bar is its first 56px
| Dashboard |  | [Dashboard] [Sales Invoices x] [Customers x]           |  |  tab row, 50px, on the surface
| --------- |  +--------------------------------------------------------+  |
| Company   |  |                                                        |  |
| Ledger    |  |  the active tab's frame, or the open module's screens  |  |  the sheet: canvas,
| ...       |  |                                                        |  |  16px in from each side,
| --------- |  |                                                        |  |  top corners rounded
| Settings  |  |                                                        |  |
| << Fold   |  |                                                        |  |
+-----------+--------------------------------------------------------------+
   224px
```

**The menu (left).** White surface with a line on its right edge, in both themes (the dark
theme's surface). Top: the brand row, 56px, the mark at 26px and the staff name (it leaves
the topbar). Then Dashboard, a rule, and one row per module group the user has a screen in,
in `Modul` order; the Settings group and the fold control stand at the foot, above a line. A
row is 40px tall: the group's outline icon at 20px in muted, the name in `--ae-ink-2` at
weight 500. Under the pointer: sunken ground, ink text. Active: `--ae-accent-soft` ground,
accent text and icon, weight 600. A module's row is active while its menu is open, otherwise
when the active tab's screen belongs to it; Dashboard is active when the dashboard tab is and
no menu is open.

**Folded.** "Collapse menu" narrows the menu to 56px: icons only, each name in the travelling
tooltip the rail uses today. The choice is remembered per browser. The folded menu is light,
like the open one.

**The band and the bar.** `--ae-band` fills the top 124px of the main column. The bar is its
first 56px and is Filament's topbar restyled: text in `--ae-on-band`, secondary text in
`--ae-on-band-muted`. Left: a breadcrumb, new: a home icon (opens the dashboard tab), then the
module's name (opens that module's menu), then the screen's name, with a drawn chevron
between. It follows the active tab; a tab whose page is not a menu screen (the profile, say)
shows its title alone. Right, as today: the global search (a 280px field on
`--ae-band-field` with a `--ae-band-edge` border), the approvals bell with its count on
`--ae-danger-fill` (the bar's one bell), the user's name over their role, the avatar that
opens the user menu, where the reminders are. The focus ring on the band is `--ae-on-band`.

**The sheet.** Starts under the bar, 16px in from the menu and from the right edge, runs to
the bottom of the window. Canvas ground, top corners `--ae-radius`, a 1px ring of
`--ae-sheet-edge` and a shadow `0 -8px 28px -10px var(--ae-sheet-shade)` so it reads as lying
on the band. The band shows for 68px beside the sheet's top, on both sides.

**Tabs.** The sheet's first row, 50px, on the surface, with a line under it. A tab is a box:
32px tall, 12px side padding, 6px between boxes, `--ae-radius-sm`, a 1px `--ae-line` border,
sunken ground, muted text at weight 500. Under the pointer: ink text, `--ae-input-edge`
border. Active: `--ae-accent-soft` ground, `--ae-tab-edge` border, accent text at weight 600.
The close button draws a 14px glyph in a hit area of at least 24px; the dashboard tab has
none. Roles, arrow keys, middle-click close, the reorder animation and the overflow behaviour
stay as they are. This reverses "tabs are text, not boxes" in DESIGN.md, at the owner's ask.

**A module's menu.** Choosing a module in the left menu opens its screens inside the sheet,
under the tab row, over the frames. The frames stay mounted, so nothing typed in a tab is
lost. While it is open no tab is drawn as active. It closes with its close button, Escape or
a second click on the module (back to the tab that was active), or by choosing a screen
(which opens or activates that screen's tab).

- Head: the module's name (22px, weight 600), "25 screens" in muted, a filter field ("Search
  in Sales") and the close button. Typing filters the tiles by name and hides a group left
  empty; Enter opens the first match. Focus lands in the filter when the menu opens and
  returns to the module's row when it closes.
- Groups: the screens by `ScreenKind`, in the order Work, Setup, Tool, each under its kind's
  label and a count; a kind with no screen is left out. The three kind colours of today's
  tiles go: the heading carries that meaning now.
- Tile: 114px tall in a grid that fills the row with columns at least 112px wide, 12px
  apart; surface ground, a 1px `--ae-card-edge` border, `--ae-radius`. Inside: a 44px badge
  (the hue's soft ground, `--ae-radius`) holding the screen's icon at 24px in the hue's glyph
  colour, drawn as the solid twin of the screen's outline icon where one exists; under it the
  name at 12.5px on 16px, weight 500, `--ae-ink-2`, up to two balanced lines. Under the
  pointer the tile rises 2px and takes a deeper shadow; pressed, it scales to 0.97. Arrow
  keys move between tiles as today.
- Count: a tile carries a small count (danger badge colours) when rows of the home's waiting
  column (below) belong to its screen: the number of those rows.

**A screen's icon colour.** One hue per screen, the same for every user and on every page
(the module menu, the home's shortcuts). The hue is the screen's position among all the
screens of its module group, in the registry's order and before any rights filter, taken
through the ten hues in the order teal, orange, violet, green, pink, blue, amber, indigo,
red, purple. Neighbours therefore never share a colour. Known cost: a screen added in the
middle of a group moves the colours of the ones after it, once.

**Narrow windows.** Under 1024px the menu leaves the page and opens as a drawer from the
bar's menu button, with names; it closes on a choice, Escape or a click outside. The sheet's
inset drops to 8px. In the bar the breadcrumb keeps its last part only; the name and role
appear from 768px, as today. The tab row scrolls sideways. The home's waiting column moves
under the main column.

**Motion.** The module's menu fades in and rises 4px over `--duration-fast` with
`--ease-smooth-out`, and leaves over `--duration-quick`. The menu's fold animates its width
over `--duration-fast`. Tiles, tabs and rows change colour over `--duration-quick`. The tab
strip keeps its GSAP Flip. Everything stands still under `prefers-reduced-motion`.

### 3. The home

The home is still the dashboard page in the pinned first tab. It fills its frame edge to
edge, in two columns.

**Main column**, centred:

- "Welcome, {first name}" (22px, weight 600). The account card with the sign-out button goes;
  signing out is in the user menu.
- **Search**: one field, up to 600px wide and 48px tall, with an accent button; placeholder
  "Search a screen, customer, invoice or item". It finds the screens the user may open, by
  name, listed first under "Screens", then the records Filament's global search finds today.
  The bar's search gives the same results: one search provider for both, wrapping Filament's
  default one. A result opens as a tab.
- **Shortcuts**: up to ten tiles, five across (116px each), the same tile as in a module's
  menu, with the same colour and count.
- **Figures**: the four company figures of today's home (sales this month, receivables,
  payables, cash and bank) as four cards in a row, shown under the rule that shows them today
  (no branch limit, and the right to view the report catalogue).

**Shortcuts by role.** A list of screens per role in `config/client.php`
(`shell.shortcuts`, by `role_key`), taken for the first of the user's roles in the order
administrator, finance, purchasing, warehouse, marketing, sales, then cut to the screens the
user may open. A user with no Central role, or with nothing left after the cut, gets the
first ten Work screens of their menu. Proposed lists, by screen name:

| Role | Shortcuts |
|---|---|
| Owner | Order Approvals, Authorizations, Sales Orders, Sales Invoices, Sales Receipts, Collections, Customers, Items & Services, Items per Warehouse, Reports |
| Finance | Sales Receipts, Sales Invoices, Collections, Settlement Claims, Expense Claims, Purchase Invoices, Purchase Payments, Bank Reconciliation, Journal Vouchers, Reports |
| Purchasing | Purchase Orders, Receive Items, Purchase Returns, Vendors, Items & Services, Items per Warehouse, Price List Import, Return Claims, Stock Opname, Item Transfers |
| Warehouse | Fulfilment, Delivery Orders, Items per Warehouse |
| Marketing | Order Approvals, Delivery Watch, Sales Orders, Sales Invoices, Invoice Exchange, Settlement Claims, Collections, Customers, My Sales, Customer Insight |
| Sales | Check In, Sales Orders, Customers, Settlement Claims, Return Claims, Expense Claims, My Sales, Customer Insight |

**Waiting for you** (the right column, 316px, surface ground, a line on its left, full
height). A heading with the total count; under it one tab per section that holds something
for this user, each with its count; under the tabs the selected section's first five rows and
a link to each screen those rows belong to ("Open Order Approvals"). A row: a 36px square
with the party's initials on a hue's soft ground, the party's name over the document's number
(in Geist Mono), and the amount over how long ago. A row opens its record as a tab.

| Section | Holds | Rows come from |
|---|---|---|
| Approvals | every document waiting for this user's approval, whatever its type, the sales invoices waiting for the Owner included | the bell's own list (`ApprovalsWaiting::itemsFor`): one rule, in one place |
| Authorizations | the `AuthorizationRequest` rows waiting that this user may decide, never one they filed | the Authorizations screen's query, cut to what the user decides |
| Claims to verify | settlement, expense and return claims with status filed that this user has the right to verify and did not file | the three claim screens' queries |
| Ready to pick | the approved orders holding stock in the warehouses the user is limited to | the Fulfilment page's queue |

Rules for the sections:

- **They do not overlap.** Whatever is an approval request is in Approvals and nowhere else;
  Authorizations holds only authorization requests (a key-data change, an invoice's
  deletion). The heading's total is the sum of the sections.
- **A section with nothing for this user is not listed.** So someone who can open
  Authorizations only to see what they asked never gets an empty tab. With no section at all
  the column shows its heading and one line, "Nothing waits for you".
- **Each row names the screen it belongs to**: the screen its record opens in. A sales order
  waiting for approval belongs to Order Approvals when the user may open that screen (Central
  registers that), otherwise to the document's own screen; a claim belongs to its own claim
  screen. From this come the links under a section (one to three in practice) and the counts
  on tiles: a tile's count is the number of waiting rows that belong to its screen.
- **A section returns nothing a screen would not let this user act on**, and nothing at all
  when the user may not open the screen its rows belong to (so a module that is off empties
  its section). Each section reuses the query its screen uses; where that query is private to
  a page today (the Fulfilment queue), it moves to a class both call. No rule is restated on
  the home.
- **Ready to pick is for users limited to warehouses** (the Warehouse role, one warehouse).
  A user with no warehouse limit (the Owner, Purchasing) gets no such section and opens
  Fulfilment to look.
- An amount appears only where the row's screen shows it to this user.
- The column loads after the page paints, and refreshes when the dashboard tab comes back
  into view, at most once a minute. No push.
- Sections are registered, not hard-wired: a small contract in the shell (a label, the rows
  for a user up to a limit, the counts for a user by screen) and a registry the home reads.
  The base registers Approvals; Central's modules register the others from `app/Client` when
  they boot (`ModuleContext` already hands them the container).

Below the sections, **Overdue invoices**, a block of its own: it is not a section and does
not add to the heading's total. It lists the five oldest invoices past their due date that
this user may chase (`CollectionDesk::chaseable`), by age counted from acceptance
(`AgingDate`). A row: the customer, the invoice number, the age in days as a chip and the
amount left. The chip is neutral before the credit notice days, warning-coloured from them
and danger-coloured past the freeze days, all read from the `CreditCheck` preferences. A link
"Open Collections". Shown only to a user who may open Collections. The Collections tile's
count is the number of chaseable invoices past the notice days: the ones that threaten a
freeze, not everything past due.

### 4. Corrections to the mockup

- The count on the bell in the dark theme used a red that white text fails on (3.6:1). The
  dark `--ae-danger-fill` is `#b04a48` (5.4:1).
- The initials in a waiting row were drawn in the hue's glyph colour (3.7 to 4.7:1 on the
  soft ground, enough for an icon, not for 12px text). They are set in `--ae-ink-2`.
- The third tab of the waiting column read "Penerimaan" in the pictures, and tabs showed
  with a count of 0. The sections are the four in the table above, and one with nothing
  waiting is not listed.
- The heading's total in the pictures (5) added the overdue invoices to the approvals. The
  total counts the sections only.
- The primary button under the pointer in the dark theme and the bar's secondary text were a
  shade short of 4.5:1 (4.4 and 4.3). `--ae-accent-strong` in dark and `--ae-on-band-muted`
  carry the corrected values in the table.
- The mockup scaled the framed screen to fit; the real frame is simply as wide as the sheet.

### 5. Accessibility

- The contrast table above holds, and a test pins it.
- The left menu is a `nav` with a label; a module's row says whether its menu is open and
  what it controls. The module's menu is a labelled region, not a dialog: it does not trap
  focus.
- Every control keeps a visible focus ring (2px, offset 2px); pointer targets are at least
  24px, menu rows 40px.
- `npm run a11y` passes, light and dark, on the workspace, the home, a list, a form, the
  portal's home and the public home.

### 6. Documents

- `docs/design/DESIGN.md`: colour, the workspace shell and tiles, dark, radius, the public
  site, the app shell diagram and its bullets, tabs, the Filament mapping.
- `CLAUDE.md`, Design: the sentence describing the shell.
- The user guide: `docs/guide/src/10-masuk-ruang-kerja.md`, `30-arsitektur.md`,
  `42-lampiran-layar.md`, `01-tentang.md`, `33-deploy-pengembangan.md` where they describe the
  rail and the tile colours; `npm run guide:shots` retakes the 79 screenshots and
  `npm run guide` rebuilds the PDF.
- `php artisan erp:standard`, regenerated if `StandardDocsTest` asks for it.

## Base edits

The shell and the theme are base files, and the layer cannot restyle them without keeping a
second copy of the design system. Edited in place:

- `resources/css/filament/admin/theme.css` (tokens, corners, the rules of the shell and the home).
- `resources/views/filament/shell`: `workspace.blade.php`, `menu-button.blade.php`,
  `brand.blade.php` and `head.blade.php` (a client's accent also sets the fill and the strong
  accent, and the dark rule mixes against the canvas token). `rail.blade.php` is deleted; `side.blade.php` and `side-row.blade.php` (the
  menu and one row of it) take its place. New: `crumb.blade.php` (the breadcrumb),
  `tile.blade.php` (the one tile of the modules' views and the shortcuts), `home.blade.php`,
  `waiting-list.blade.php` and `waiting-row.blade.php` (the rows of the waiting column).
- `resources/js/shell`: `rail.js` is deleted and `side.js` (the menu's states) takes its place.
  `workspace.js` holds the module views, the counts on the tiles, the breadcrumb's data and
  `leaveSearch()`, which takes the focus out of the bar's search when a tab comes to the front, so
  that its results close. `bridge.js` leaves the links of the menu and of a module's view to the
  shell, and follows the theme under the key Filament stores it in (`filament:theme:mode`), so an
  open tab changes with the workspace.
- `app/Filament/Shell/Menu.php` (a tile's hue, the kind groups, the index of the screens a user
  may open). New in `app/Filament/Shell`: `Hue`, `ScreenSearch` (the search provider), `Shortcuts`
  and `ShortcutSource` (the home's shortcuts and the contract of their source), `SignedInAs` (an
  answer about a user is worked out with that user signed in, since the rights, the menu and the
  branch limit read the sign-in), and `Waiting/` (the section contract, the row, the registry and
  the Approvals section).
- `app/Domain/Access/ScreenKind.php`: its comment only. A kind decides the heading a tile stands
  under, not its colour.
- `app/Livewire/ApprovalsWaiting.php`, the bell, whose list the home's Approvals section reads:
  - An item gives the party, the number, the amount, since when it waits and the screen as fields
    of their own.
  - It shows an amount only where the document's own screen shows that figure to whoever may open
    it. A goods receipt, a delivery and a type the bell does not know show none.
  - It lists a document only where the query of the document's own screen holds it for the user, so
    a user limited to some branches is shown nothing of another branch.
  - `routeUsing()` lets a client send a type of document to another screen than its own, and
    `decidableUsing()` lets a client narrow whom a type of document waits for. Both shape the list
    alone; who may approve is still decided by the approval engine and the type's own assertions.
- `resources/views/livewire/approvals-waiting.blade.php` (the bell's label names the count its
  badge shows, for `npm run a11y`). New in `app/Livewire`: `HomeSearch` and `WaitingColumn`, with
  their views in `resources/views/livewire`.
- `app/Filament/Pages/Dashboard.php` (the home: its greeting and shortcuts) and
  `app/Filament/Pages/Workspace.php` (the data the workspace script is given).
- `app/Providers/Filament/AdminPanelProvider.php` (colours, the brand, the search provider, the
  hooks of the menu and the breadcrumb, the home's widgets) and
  `app/Providers/AppServiceProvider.php` (the waiting registry as a singleton, with its Approvals
  section).
- `resources/views/filament/pages/company/calendar.blade.php` (its two round utility classes).
- `docs/design/DESIGN.md`, `docs/guide/guide.css`, `tools/guide/capture.mjs` (its selectors),
  `tools/ui-smoke/shell.mjs`, `tools/ui-smoke/a11y.mjs` (the key the theme is stored under) and
  `lang/id.json` (every new string, Central's included).

Central's side: `resources/css/site.css`, `resources/views/client/site/layout.blade.php` (the
browser's theme colour), `resources/css/filament/portal/theme.css` (the corner token without a
fallback), `app/Client/Portal/PortalPanelProvider.php` (colours) and `config/client.php`
(`shell.shortcuts`). Under `app/Client`: the waiting sections, the block of overdue invoices and
the shortcuts by role; the class that takes over the Fulfilment queue; the rule that sends a
waiting sales order to Order Approvals; and the rules on who may decide an order, an invoice or an
authorization request, each one a question that both the list and the refusal ask.

## Tests

No existing assertion is dropped: each one that names the rail or a tile kind is carried to
the new markup in the same commit.

- `ShellMenuTest`, `PanelBootTest`, `TopbarTest`, `ThemeBuildTest`: the workspace still
  renders the menu with the ten groups in order, tiles follow rights, every tile has a kind,
  an icon, a hue and an `/admin/` address, the bell and the name and role still render.
- New, the hue rule: a screen's hue is the same for two users with different rights, and no
  two neighbours in a group share one.
- New, theme contrast: reads the light and dark token blocks of `theme.css` and asserts the
  pairs of the contrast table.
- `SiteTokensTest` stays as it is and passes on the new values.
- New, the home: a section with nothing for the user is not listed; a document is never in
  two sections, and the total is their sum; a claim never appears for the user who filed it;
  an authorization request never appears for its requester, and never for a user who cannot
  decide it; a warehouse user sees only their warehouse's orders, a user with no warehouse
  limit no Ready-to-pick section; a section is empty for a user who may not open its rows'
  screen, and when its module is off; a tile's count equals the waiting rows of its screen; a
  Sales user sees no figure cards; the overdue block needs the Collections right and never
  adds to the total; the shortcuts are cut to what the user may open; the fallback for a user
  with no Central role.
- `GlobalSearchTest`: a screen the user may open is found by name, one they may not is not.
- `npm run smoke:shell` with its selectors moved to the new markup: open a module, filter,
  open a screen from a tile, close a tab, fold and unfold the menu, the drawer on a narrow
  window.
- `IndonesianTranslationTest` and `TranslationGuardTest` on the new strings.

## Stages

Each stage ends with `php artisan test`, `vendor/bin/pint --test`, the build and the checks
named for it, and can be shipped alone.

1. **Palette and corners.** The token values, the corner scale, the two providers' colours,
   the site's and the guide's token names, the contrast test, DESIGN.md's colour, dark and
   radius parts. The old rail keeps working in the new colours (it reads the band tokens
   until stage 2). `npm run a11y` on all three surfaces.
2. **The shell.** The menu, the band, the sheet, the boxed tabs, the module's menu, the
   breadcrumb, the hues, the fold, narrow windows. DESIGN.md's shell parts, CLAUDE.md,
   `smoke:shell`.
3. **The home.** The search provider, the shortcuts, the waiting sections, the figures.
4. **The guide.** Its text, its screenshots, its PDF.

## Left to the builder

- Class and file names, and how the Blade and Alpine are split.
- Whether the home's search mounts Filament's own search component in a large style or a thin
  component over the same provider.
- The drawer's width, the exact tuning of the dark `--primary-*` ramp, the dark shadows.
- Mapping the proposed shortcut names to screen keys; a name a role cannot open simply drops.
- How the waiting column notices that its tab is in view again.
- Whether the registry lists the screens of a module that is off. If it does not, switching a
  module may move the icon colours in the groups it shares; that is accepted.
