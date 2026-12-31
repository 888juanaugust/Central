# August ERP Design Reference

Master UI reference for every August ERP build (Laravel + Filament v4/v5).
Give this file to whoever (or whichever agent) builds screens. Rules here win over Filament defaults.

Chosen config (from the style configurator, 2026-10-04):

```json
{ "font": "Geist", "nav": "floating", "surface": "layered", "tone": "warm",
  "density": "comfy", "table": "hover", "input": "outline", "radius": "5px", "accent": "#4064d0" }
```

Character: modern and polished. Calm cool-grey canvas, white cards that float above it with soft layered shadows, one confident blue accent, Geist for everything, numbers in tabular figures.

---

## 1. Design tokens

All values are CSS custom properties. `theme.css` defines them; components only use tokens, never raw hex.

### Color (light, the default)

| Token | Value | Use |
|---|---|---|
| `--ae-canvas` | `#f3f4fb` | Page background behind cards (layered look) |
| `--ae-surface` | `#ffffff` | Cards, sidebar, table, modal, dropdown |
| `--ae-surface-sunken` | `#f6f7fc` | Table header row, read-only fields, code blocks |
| `--ae-ink` | `#232a4d` | Primary text, headings, numbers |
| `--ae-ink-2` | `#434b6e` | Menu items, tile labels |
| `--ae-muted` | `#606889` | Labels, helper text, secondary column text (5.0:1 on the canvas, 5.5:1 on white) |
| `--ae-placeholder` | `#666e8f` | Input placeholders (5.0:1 on white) |
| `--ae-line` | `#e4e7f3` | Dividers, table row lines |
| `--ae-card-edge` | `#e8eaf5` | 1px card border (very faint) |
| `--ae-input-edge` | `#d0d5e8` | Input border at rest |
| `--ae-rule` | `#d5daea` | A rule drawn on the canvas (the guide) |
| `--ae-accent` | `#4064d0` | Active nav, links, focus |
| `--ae-accent-fill` | `#4467d3` | Primary button fill (white text 5.1:1) |
| `--ae-accent-strong` | `#3655b8` | Primary button under the pointer |
| `--ae-on-accent` | `#ffffff` | Text and icons on an accent or danger fill |
| `--ae-accent-soft` | `#e8edfc` | Active nav background, active tab, row hover, selected chips |
| `--ae-focus-ring` | `#d3dcf8` | 3px soft ring around a focused input (with its accent border) |
| `--ae-backdrop` | `rgb(20 26 70 / .35)` | Behind modals and slide-overs |
| `--ae-danger-fill` | `#c8454b` | The count on the bell, destructive buttons |

A client's `primary` colour in `config/client.php` replaces Filament's palette and, in the staff panel,
the accent tokens in both themes: `--ae-accent`, `--ae-accent-fill`, `--ae-accent-strong` (darker than
the fill in light, lighter in dark), `--ae-accent-soft`, `--ae-focus-ring`, `--ae-info-bg` and
`--ae-info-fg`, the active tab's border `--ae-tab-edge`, and in light the glow under a primary button (`--ae-shadow-btn`).

Status colors (badge background / text). These are separate from the accent; never use the accent to mean "success".

| Status | Background | Text | Used for |
|---|---|---|---|
| Success | `#e4f6ea` | `#166534` | Paid, Received, Posted, In stock |
| Warning | `#fff2d4` | `#8a5a00` | Unpaid, Partial, Low stock, Pending approval |
| Danger | `#fde7e7` | `#a11d1d` | Overdue, Rejected, Out of stock, Void |
| Neutral | `#eceef6` | `#4a5273` | Draft, Cancelled, Archived |
| Info | `#e8edfc` | `#4064d0` | Sent, Processing, In transit |

Trend text: up `#15803d`, down `#b42318`.

### The band

The navy band and what stands on it. The values differ by theme; both are listed here.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--ae-band` | `#3a4582` | `#262d5e` | The band's ground |
| `--ae-on-band` | `#ffffff` | `#ffffff` | Text and icons on the band; the 2px keyboard ring |
| `--ae-on-band-muted` | `#dbe0f7` | `#c3caeb` | Second text and icons at rest on the band |
| `--ae-band-field` | `rgb(255 255 255 / .13)` | `rgb(255 255 255 / .09)` | A field or a hovered button on the band |
| `--ae-band-edge` | `rgb(255 255 255 / .2)` | `rgb(255 255 255 / .14)` | An edge drawn on the band |
| `--ae-sheet-edge` | `rgb(35 42 77 / .06)` | `rgb(255 255 255 / .07)` | The edge of the content sheet |
| `--ae-sheet-shade` | `rgb(20 26 70 / .4)` | `rgb(0 0 0 / .55)` | The sheet's shadow over the band |
| `--ae-tab-edge` | `#c0cdf3` | `#3d4c82` | The border of the active tab |

### Icon hues

Ten hues, each a glyph colour (`--ae-hue-<name>`) and a soft ground (`--ae-hue-<name>-soft`). A glyph
on its ground is 3:1 or better in both themes.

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

A calendar label is a hue too, one per kind of event: the soft ground, with ink as its text in light, where the
glyph colour is under 4.5:1 on it, and the hue itself in dark (4.5:1 or better, pinned by `ThemeContrastTest`).
Month end and year end take the neutral badge pair. The calendar's grid is `--ae-surface` cells parted by
`--ae-line`, the weekday row `--ae-surface-sunken`, a day outside the month `--ae-muted`, today `--ae-accent`.

### Muted text on a page

A table description and `text-gray-500` in the page body read in `--ae-muted`, on the panel and, by its import, on the
portal: Filament's gray is 4.1:1 on a hovered or selected row and 3.6:1 on the dark surface. A ground with `bg-white`
and no dark variant keeps the gray.

### Workspace shell and module tiles

| Token | Value | Use |
|---|---|---|
| `--ae-side-width` / `--ae-side-width-folded` | `224px` / `56px` | The menu on the left, open and folded |
| `--ae-side-width-drawer` | `280px` | The menu as a drawer, under 1024px |
| `--ae-topbar-height` | `56px` | The bar, and the brand row at the head of the menu |
| `--ae-band-height` | `124px` | The navy band across the top; the bar is its first 56px |
| `--ae-sheet-inset` | `16px`, `8px` under 1024px | The room on each side of the sheet |
| `--ae-tabstrip-height` | `50px` | The row of open screens at the head of the sheet |
| `--ae-side-tabs-width` | `48px` | Column of icon tabs at the left of a form |

A tile in a module's view stands under the heading of what its screen is for (`MenuKey::kind()`): "Transactions and
processes" (orders, invoices, payments, month-end), "Setup and masters" (customers, items, accounts, tax codes), then
"Inquiries, tools and reports" (stock inquiries, the activity log, reports). Its colour does not say what it is for:
it is one of the ten icon hues, by the screen's place in its module (`App\Filament\Shell\Hue`), the same for every
user, so that a tile differs from its neighbours. The badge is the hue's soft ground, the icon the hue's glyph colour.

What waits on a tile's screen stands as a count in its top corner, 8px in: 11.5px at weight 600, `--ae-danger-fg` on
`--ae-danger-bg`, radius 3. Over 99 it reads "99+", and a screen reader hears the whole number with "waiting". A tile
with nothing waiting shows no count. The home's waiting column counts and hands the counts to the shell
(`aeShell.counts()`), so the tiles of a module and the shortcuts of the home show the same numbers.

### Color (dark mode)

Light is the default. Each user picks Light, Dark or System in the user menu (Filament's theme switcher);
the choice is kept in the browser and every open workspace tab follows at once. Printed documents stay
white. Every text and badge pair below meets WCAG AA (4.5:1 or better).

Dark is quiet on purpose: neutrals do the work, and colour keeps its roles (action, selection, status, a screen's icon)
in softer tones, so nothing glows on the dark canvas. Same hues, never neon. The band and the icon hues
have their dark values in the tables above.

| Token | Value | Note |
|---|---|---|
| `--ae-canvas` | `#0f1222` | |
| `--ae-surface` | `#171b31` | |
| `--ae-surface-sunken` | `#1c2139` | |
| `--ae-ink` / `--ae-ink-2` | `#e9ecf8` / `#c9cfe6` | |
| `--ae-muted` | `#9aa3c4` | 6.3:1 or better on every surface |
| `--ae-placeholder` | `#8c95b5` | |
| `--ae-line` / `--ae-card-edge` / `--ae-input-edge` | `#272d49` / `#242a45` / `#363d5e` | |
| `--ae-rule` | `#2c3352` | |
| `--ae-accent` | `#a3b8f5` | Text, links, active tab and focus |
| `--ae-accent-fill` | `#4a66c4` | Primary button fill (white text 5.3:1) |
| `--ae-accent-strong` | `#516dc9` | Under the pointer: lighter in dark, where light is darker |
| `--ae-accent-soft` / `--ae-focus-ring` | `#222b4c` / `#303e6d` | |
| `--ae-backdrop` | `rgb(0 0 0 / .55)` | |
| `--ae-danger-fill` | `#b04a48` | The count on the bell, destructive buttons |

Status badges (background / text): success `#18291c` / `#94cea3`, warning `#302414` / `#e5c287`, danger
`#331d1c` / `#e9a29f`, neutral `#252b47` / `#c2c9de`, info `#222b4c` / `#a3b8f5`. Shadows are black-based.

Filament's own colours follow: its darkest grays (`--gray-950`, `--gray-900`, `--gray-800`) point at the
canvas, surface and sunken tokens, and its primary, info, success, warning and danger shades 300 to 700 are
redefined at the same lightness with lower chroma (OKLCH, in `theme.css`). A table row's actions name
themselves in ink and keep their meaning in the icon's colour.

### Typography

- Family: **Geist** (UI and headings), **Geist Mono** (codes like SKU, document numbers in print, API keys).
- Self-host both (npm `@fontsource-variable/geist` and `@fontsource-variable/geist-mono`). Do not load from Google Fonts: clients on intranet or in China will get a fallback font.
- Fallback stack: `"Geist Variable", Geist, ui-sans-serif, system-ui, "Segoe UI", sans-serif`.
- The public site alone is set in **Archivo** (variable, with its width axis: npm `@fontsource-variable/archivo`,
  self-hosted like Geist; stack `"Archivo Variable", system-ui, sans-serif`). The panel, the portal, prints and mail
  stay in Geist. See "The public site".
- All numeric table cells, KPI values and totals: `font-variant-numeric: tabular-nums`.

| Role | Size / line-height | Weight | Notes |
|---|---|---|---|
| Page title | 22px / 28px | 600 | letter-spacing -0.01em |
| Section / card title | 15px / 22px | 600 | |
| Body / table cell | 13.5px / 20px | 400 | Base size of the panel |
| Label / helper | 12px / 16px | 500 | `--ae-muted` |
| Table header | 11px / 16px | 600 | UPPERCASE, letter-spacing 0.04em, `--ae-muted` |
| KPI value | 22px / 28px | 700 | tabular-nums, letter-spacing -0.01em |
| Badge | 11px / 16px | 600 | with 6px status dot before text |

### Radius

Corners are three to five pixels on all three surfaces. Base radius `--ae-radius: 5px`; derived sizes keep shapes nested correctly:

| Token | Value | Use |
|---|---|---|
| `--ae-radius` | 5px | Cards, sidebar, modal, table container |
| `--ae-radius-md` | 4px | Buttons, inputs, selects, nav items, avatars, icon grounds |
| `--ae-radius-sm` | 3px | Badges, chips, counters, segmented tabs, small icon buttons, thin bars |
| `--ae-radius-full` | 999px | Only shapes that are round by nature: a radio, a switch and its knob, a spinner, a status dot |

No pill and no circle elsewhere, and nothing fully square. The panel theme also sets Tailwind's radius scale, so Filament's own components follow without touching their markup: `--radius-xs` 2px, `--radius-sm` and `--radius-md` 3px, `--radius-lg` 4px, `--radius-xl`, `--radius-2xl` and `--radius-3xl` 5px. `ThemeShapeTest` pins the scale and the list of round rules.

### Spacing (comfortable density)

4px grid. Page padding 22px. Gap between cards 12px. Card inner padding 16px. Table cell padding 11px vertical, 14px horizontal. Form field gap 12px. Sidebar item padding 8px 9px.

### Elevation (layered surfaces)

| Token | Value | Use |
|---|---|---|
| `--ae-shadow-card` | `0 1px 1px rgb(35 42 77 / .04), 0 12px 28px -8px rgb(35 42 77 / .14)` | Cards, table container, floating sidebar |
| `--ae-shadow-pop` | `0 4px 8px rgb(35 42 77 / .06), 0 24px 48px -12px rgb(35 42 77 / .22)` | Dropdowns, modals, slide-overs |
| `--ae-shadow-btn` | `inset 0 1px 0 rgb(255 255 255 / .2), 0 2px 6px rgb(64 100 208 / .35)` | Primary button only |

Every card = white surface + 1px `--ae-card-edge` border + `--ae-shadow-card`. Beyond these, only the content sheet casts one, onto the band.

### Motion

The transitions.dev token scale (`.claude/skills/transitions-polish`), in `theme.css`. Pick the token by what the
motion does, never by the nearest number. Closing is quicker than opening; nothing bounces.

| Token | Value | Used for |
|---|---|---|
| `--duration-micro` | 80ms | Tooltip intent delay |
| `--duration-quick` | 150ms | Dropdown and modal close, tooltip in, hovers and presses |
| `--duration-fast` | 250ms | Dropdown and modal open, tabs sliding into place |
| `--duration-medium` / `--duration-slow` | 350ms / 400ms | Slide-over close / open |
| `--ease-smooth-out` | `cubic-bezier(0.22, 1, 0.36, 1)` | Every surface that opens, closes or moves |
| `--scale-large` / `-medium` / `-small` / `-tiny` | .96 / .97 / .98 / .99 | Modal and press / dropdown open / tooltip / dropdown close |

- **Module view**: fades in and rises 4px over the frames (250ms), and fades out (150ms).
- **Menu**: folds and unfolds over 250ms, the bar and the sheet with it. As a drawer it slides in over 400ms and out
  over 350ms.
- **Folded names**: one tooltip shared by the folded menu's rows: 80ms intent delay, out at once, and it travels
  between rows instead of popping again. Keyboard focus shows it too; touch does not.
- **Workspace tabs**: when a tab opens or closes, the others slide to their places (GSAP Flip, 250ms). The panel's
  one JavaScript animation, because CSS cannot move siblings when one leaves; GSAP is bundled by Vite, never a CDN.
- **Press**: buttons scale to .96 while pressed, tiles to .97. A tile rises 2px under the pointer. Menu rows and tabs
  only change colour (150ms).
- **Reduced motion**: the state still changes (colour, visibility), travel and scale do not.
- **Public home**: the hanging row. It moves one sheet every 3 seconds and holds while somebody is busy with it.
  When it moves, the wind takes the sheets, as it takes paper taped at its top: a sheet swings about the tape,
  trailing behind the row (about 7 degrees on an arrow's press, never past 9); its foot lifts off the board
  towards the reader and flutters (15 to 20 degrees, never past 24), one side more than the other; it throws a
  soft shadow on the board; then it drops back, slaps the board and is still within about 3 seconds. The wind is
  the row's own speed and, for every step the row is sent, one gust that runs along the row a sheet at a time, so
  a browser that jumps where others slide blows the sheets all the same. The other JavaScript animation of the
  product, written without a library: damped springs, stepped on the clock so a slow browser shows fewer pictures
  and not slower paper. What the wind does is written by `resources/js/site.js` as custom properties (the content
  policy allows no inline style): `--sway`, `--flap`, `--twist` and `--lean` on the sheet, `--air` on its slot,
  each registered with `@property` so it stays on its element. The sheet moves inside a slot that keeps its place
  and holds what spills out of it (`contain: layout`), so the row's width, height and snap points never change;
  a browser without layout containment shows the sheets at rest. Under reduced motion the row never moves by
  itself and nothing sways. No parallax, no scroll-driven animation.

### The public site

The public site is not the workspace and does not share its look: it has a world of its own, **Kardus**, a stack
of parts cartons (spec: `docs/superpowers/specs/2026-12-27-public-site-kardus-design.md`). Its tokens are its own
(`--site-*`, in `resources/css/site.css`); from the panel it takes only the motion tokens (durations, easings,
the press scale), which `SiteTokensTest` keeps equal, and no colour may appear after the tokens except through
one. `SiteLookTest` holds the typeface, the tokens and the frame of every page.

- **The parts.** A *carton* is a full-width block in the logo's blue (`--site-blue`) with a faint board grain and
  white print. Between cartons lies the *board* (`--site-board`), a pale blue-grey ground. *Brown packing tape*
  (`--site-tape`) with the trading name printed along it closes the seams: across the foot of a page's first
  carton, across the head of its last, and down the home's first carton on a wide window. *Paper*
  (`--site-paper`) is white and carries everything addressed to somebody: the shipping label, the address slips,
  the notebook sheets, the portal slip, the company's details. *Handling marks* are printed on the blue.
- **Type.** Archivo, with its width axis: headings heavy and tight (800, tracking -0.035em, at most 6rem);
  captions narrow capitals with wide tracking (`.site-k`: 78% wide, 0.14em); the names on the sheets, the "For"
  print and the steps' numbers narrow heavy capitals (66 to 68% wide), as stencilled on a carton. Set the
  longhand properties: the `font` shorthand resets the width.
- **Shape.** Corners are almost square (2 to 6px). Nothing is round except a radio's dot (`ThemeShapeTest`).
  Paper lies a little crooked (at most 1.2 degrees), each piece at its own angle.
- **Actions.** On a carton the action is a white *sticker*; on paper and on the board it is a filled blue button
  (`--site-board-action` on the board, which is lighter in dark). The WhatsApp mark keeps its own green
  (`--site-wa`) and never carries text. Buttons are verbs.
- **The first carton** of every page lies under the menu (the mark and the trading name, the pages, the other
  language, "Sign in" as a sticker; a paper sheet under a menu button below 900px, whose three bars become a cross
  while it is open and whose current page carries a drawn mark as well as the blue). It holds the page's one `h1`.
  On the home it also holds the shipping label, which writes what a buyer typed and chose into a WhatsApp link
  and sends nothing to the site.
- **The hanging row** (the eight groups of parts, and the Owner's promotions as posters): sheets of ruled
  notebook paper on a 32px row, each hanging from one piece of tape. Three show from 1100px, two from 600px, one
  below; the arrows stand at the window's two edges, however wide it is, and never cover a sheet's words or
  drawing: on a window from 1700px, where the row runs on past the page's column, the sheets fade out before
  they reach an arrow, and the count names the sheets that show whole. The row measures itself
  in container units (`--row` is `100cqw`), not the window: a scrollbar that takes room is not part of the row;
  a browser without container units falls back to `100vw`. With the script the row has no scrollbar of its own
  (the arrows move it); without it (`scripting: none`) a thin one shows, so a mouse reaches every sheet. See Motion.
- **Buyers.** The site names two kinds of buyer, parts shops and distributors, and no other: on the "For" print of
  the home's first carton, as the label's kinds of business, and each on an address slip of "Who we serve", headed
  by its name. The two slips lie side by side from 600px, the second a little lower, and one under the other on a
  phone; from 1100px the heading stands left of them. The "For" print shrinks with a narrow desktop window, so its
  longest word stays inside the carton's margin.
- **Branches.** No page names a branch: the name is the office's own (a warehouse's working name, say). The
  Contact page shows each active branch as an address slip (the address as the slip's line, then phone and map
  link); a branch with none of the three has no slip, and with no slip the carton is left out. The label, the
  footer and the data for search engines carry no branch name either.
- **Dark.** The board is a deep blue-black with light words; the cartons stay the logo's blue; paper stays paper,
  a step dimmer, with dark ink; the tape is a step darker. The site follows the system's scheme.
- **Focus.** The ring is the colour that leads on the ground it stands on: the board's accent on the board, white
  on a carton, the carton's blue on paper. Every control gets it, the label's text fields included (with a wash
  behind the words). In forced colours the browser draws the label's boxes itself, so a chosen one shows.
- **The floating parts.** The WhatsApp sticker stands at the foot of every page; on the home it starts aside
  (the server says so, so it never blinks) and comes back once the label has left the view. The cookie slip comes
  before the menu in the page, so the keyboard meets it first; on a small phone it keeps its title, one sentence
  and its two actions on one row, and it comes down to the foot while the sticker is aside.
- **Checks.** `npm run smoke:site` drives the home in Chromium: the row (thrown hard too), the label, the "For"
  print and the buyers' slips at every width, the folded
  menu's focus ring, icon and current page, the cookie slip on a small phone, forced colours, a page without
  the script, every width from 320px, dark, and a window whose scrollbars take room. `npm run a11y -- --public` runs the
  accessibility rules in either theme; they do not see whether a focus ring shows, the browser check does.

---

## 2. Layout and placement

### App shell

```
+-----------+--------------------------------------------------------------+
| mark Name |  home > Module > Screen      [search]  bell  Name/Role  [av] |  <- the band, 124px;
|           |  +--------------------------------------------------------+  |     the bar is its first 56px
| Dashboard |  | [Dashboard] [Sales Invoices x] [Customers x]           |  |  <- tab row, 50px
| --------- |  +--------------------------------------------------------+  |
| Company   |  | the active tab: a live screen in its own frame,        |  |
| Ledger    |  | or the open module's screens over it                   |  |
| Sales     |  |   Page header: title ......... [secondary][+ primary]  |  |  <- the sheet, 16px in
| ...       |  |   Content cards (12px gap)                             |  |     from each side
| --------- |  |                                                        |  |
| Settings  |  |                                                        |  |
| << Fold   |  |                                                        |  |
+-----------+--------------------------------------------------------------+
   224px
```

- **Menu.** 224px, on the surface with a line at its right edge, in both themes. The company's mark and the staff name
  head it; under them Dashboard, then one 40px row per module group (`App\Filament\Modul`) with its outline icon and
  its name; Settings and "Collapse menu" stand at the foot. A module with no screen the user may open is not shown.
  The active row (the open module's, else the one the tab in front belongs to) is accent text on the soft accent.
  Folded, it is 56px of icons whose names show in a tooltip; the browser remembers the choice.
- **Band and bar.** `--ae-band` fills the top 124px of the window. The bar is its first 56px. At its left is the
  breadcrumb: a home icon (opens the dashboard tab), the module's name (opens or closes that module's view) and the
  screen's name, with a drawn chevron between, at 13.5px. It follows the tab in front, also while a module's view is
  open; on the dashboard it is the home icon with the word "Dashboard" beside it, and a tab off the menu (the profile)
  shows its title with no module. The screen's name, weight 600, is the current page in `--ae-on-band`; the parts before it are
  `--ae-on-band-muted` at weight 500. Under 1024px only the last part shows, ending in an ellipsis when too long. Where
  there are several companies, the open company's name follows the breadcrumb from 1024px up, parted from it by a
  `--ae-band-edge` line, in `--ae-on-band-muted` at weight 500. At
  its right: the global search (a field up to 280px wide, giving way to the breadcrumb down to 112px, on
  `--ae-band-field` with a `--ae-band-edge` edge), one bell, the approvals (the documents waiting for this user's
  approval, each opening as a tab, with their count), the user's name over their role (access groups, or
  Administrator; from 768px wide) and the avatar that opens the user menu. The reminders open from the user menu's
  Notifications, which shows how many are unread; meanwhile the avatar carries a dot. First text on the band is
  `--ae-on-band`, second text and icons at rest `--ae-on-band-muted`, a count `--ae-danger-fill`. Every focus ring on
  the band is 2px of `--ae-on-band`, 2px off the control.
- **Sheet.** The content lies on the band as one sheet: from the bar's bottom edge to the foot of the window, 16px in
  from the menu and from the right edge, canvas ground, top corners `--ae-radius`, a 1px ring of `--ae-sheet-edge` and
  a shadow of `--ae-sheet-shade` upward onto the band. The band shows beside its first 68px.
- **Tabs.** The sheet's first row, on the surface over a line. Every screen opens as a tab in it; the dashboard is the
  first, pinned tab, with no close button. A tab is a box (see Tabs under Components). Each is a live frame: switching
  tabs keeps what was typed. Up to 10 tabs; when they do not fit, the row scrolls and the tab in front is brought into
  view. The list of tabs (not their typing) comes back after a reload. Closing a tab with unsaved changes asks first. A
  link to another screen opens a new tab; list → record → back stays inside its tab. A page opened on its own
  (bookmark, email link) opens as a tab of the workspace.
- **Module view.** Choosing a module in the menu opens its screens in the sheet, under the tab row and over the frames,
  which stay mounted: the module's name, the count of its screens, a filter and a close button, then a grid of 114px
  tiles (112px wide or more, 12px apart, two-line names) under the headings of their kinds. No tab is drawn active
  meanwhile. A tile whose screen has something waiting for the user carries the count in its corner. The filter takes
  the focus, and Enter opens the first match. Escape, the close button or a second click on
  the module closes the view and returns the focus; arrow keys move between tiles.
- **Inside a tab** the page has no bar or menu of its own: page header, then content.
- **Narrow windows** (< 1024px): the menu is a drawer, opened from the bar's menu button, that keeps the focus until a
  choice, Escape or a click outside closes it. The sheet stands 8px in. On a phone the search field gives way first,
  and the dashboard's part of the breadcrumb is its icon alone: the tab below it carries the name.
- Page header: title (and one-line context such as period or warehouse) on the left, actions on the right. Max one primary button per page, placed rightmost.
- Content max width: full width for list and report pages; 1100px for create/edit forms.

### The buyer portal

The portal is Filament's own layout drawn with the shell's parts (`resources/css/filament/portal/theme.css`, every rule
under `.fi-panel-portal`). It is not the workspace: no tabs, no frames, no module view, no bell and no waiting column,
and the page scrolls as one while the band and the bar stay.

- **Shared with the workspace**, on the same tokens: the menu (224px, 56px folded, 40px rows, the trading name beside
  the mark, Home set apart, "Collapse menu" at the foot), the 124px band with the 56px bar on it, the breadcrumb, the
  search as a field in the band, the buyer's name over their company (from 768px wide), and the sheet with its inset,
  corners, edge and shade. The breadcrumb reads home, section, page or document; Filament's breadcrumbs over the heading
  are off, because the bar says the same.
- **The menu's count.** The cart's count is drawn like a tile's count. Folded, it stands at the icon's shoulder.
- **The sheet's order**: the aging banner when it applies, in its warning or danger colours; the credit strip as three
  cards in a row (a 12px muted label over a 20px figure); the page's heading, on the left with its actions; then the
  page's cards, 16px apart (24px on the home page, whose widgets stand in Filament's grid). The content is at most 1280px wide.
- **The catalogue** sets its columns 8px in and pins "Add to cart" to the right edge from 640px wide, so the button is
  in view while the other columns scroll under it.
- **Narrow windows** (< 1024px): the menu is Filament's drawer at 280px, opened from a 44px button before the page's
  name, and the bar keeps only the last part of the breadcrumb. **On a phone** free credit has a line of its own, the
  other two figures share the next, and a wide table scrolls sideways inside its card.
- **Folding** moves the menu, the bar and the sheet together over 250ms; a page that loads folded does not travel.
  Under reduced motion nothing does. On paper the page is white, without the band, the bar and the menu.
- The sign-in, password and profile pages have no menu and no bar, and keep Filament's simple layout.

`npm run smoke:portal` drives all of it in Chromium.

### Navigation groups (standard module map)

1. **Dashboard**
2. **Sales**: Customers, Quotations, Sales Orders, Deliveries, Invoices, Returns
3. **Purchasing**: Suppliers, Purchase Requests, Purchase Orders, Goods Receipts, Bills
4. **Inventory**: Products / SKU, Stock Card, Stock Movements, Transfers, Stock Opname, Warehouses
5. **Finance**: Receivables, Payables, Payments, Cash and Bank, Journal, Chart of Accounts
6. **Reports**: Sales, Purchasing, Inventory, Finance
7. **Settings**: Company, Users and Roles, Numbering, Taxes, Printers

### Page types

**A. List page** (Sales Orders, Products, Invoices…)

```
[Page header: title + context ............ Export | + New]
[KPI row: 4 cards, equal width]                      <- optional, only for key lists
[Table card]
  [Tabs: All 48 | Draft 5 | Unpaid 14 | Overdue 3]   <- status filters as tabs with counts
  [Toolbar: search | filters | column toggle]
  [Table rows ........................................]
  [Pagination]
```

Optional right panel (230px card) for a quick-create form or a selected-row preview.

**B. Document page** (one Sales Order, PO, Invoice)

```
[Header: SO-2610-0412  [Status badge]  ...... Print | More | Primary action]
[2 columns: 2/3 | 1/3]
  Left:  Line items table card  ->  Notes card
  Right: Customer card -> Summary card (subtotal, discount, tax, total, paid, balance)
         -> Activity / history card
```

The primary action follows the document status: Draft → "Confirm", Confirmed → "Create delivery", Delivered → "Create invoice", Invoiced → "Record payment".

**C. Form page** (create/edit)

Sections as cards, max width 1100px, 2-column field grid on desktop and 1 column on phone. Sticky footer bar with Cancel (secondary) and Save (primary).

**D. Dashboard**

The home is the pinned first tab. It fills its frame edge to edge in two columns.

- **Main column**, on the canvas, centred: the greeting with the user's first name (22px, weight 600); one search field,
  48px tall and up to 600px wide, with an accent button at its end; the shortcuts of the user's role as module tiles,
  five across at 116px and 12px apart; then the company's figures as four cards in a row, for those who may see them.
  The search finds screens as well as records. Its results hang under the field, over the shortcuts, under a heading per
  kind, and each opens as a tab.
- **"Waiting for you"**, 316px on the surface with a line at its left, as tall as the page. The total stands beside the
  heading. Each kind of work is a tab with its count: text, with a 2px accent line under the one in view. Under it
  stand at most five waiting rows and a link to the screen that holds the rest. Overdue invoices follow in a block of
  their own, outside the total, because they are watched and not decided. With nothing to do, the column says so.
- The column loads after the page, with plain shapes in the place of its rows. It asks again when its tab comes back in
  view and its last answer is over a minute old; it never polls.
- In a frame under 1024px wide the column stands under the main one. The tiles wrap to as many as fit, and the figures
  stand two by two.

**E. Report page**

Filter card on top (period, warehouse, customer…; "Apply" button), then summary KPIs, then table with totals row pinned at the bottom. Export to Excel/PDF in the page header.

**F. Print view** (invoice, delivery note, PO)

White A4, no canvas, no shadows. Company header left, document title and number right. Geist Mono for document numbers. Status badge hidden in print.

---

## 3. Components

### Buttons
- Primary: accent fill, white text, `--ae-shadow-btn`, radius 4, padding 8px 14px, weight 600.
- Secondary: white fill, 1px `--ae-line` border, ink text.
- Danger: solid `--ae-danger-fill` (only in confirm modals).
- Ghost/icon: no fill, muted icon, `--ae-accent-soft` on hover.

### Inputs (outlined)
- White fill, 1px `--ae-input-edge` border, radius 4, padding 8px 10px.
- Focus: accent border + 3px `--ae-focus-ring`.
- Label above field (12px, 500, muted). Helper/error text below; error text `#a11d1d`.
- Money inputs: right-aligned, "Rp" prefix, tabular-nums.

### Tables (clean + hover)
- Container is a card (white, radius 5, card shadow). Header row on `--ae-surface-sunken`.
- No zebra stripes and no row lines by default. Row hover and selected row = `--ae-accent-soft`.
- First column: document number or name, weight 500. Optional second line in muted 12px (city, SKU).
- Numbers right-aligned, Indonesian format: `18.450.000` (thousands `.`, decimals `,`). Currency in header: "Total (Rp)".
- Status column uses badges. Row actions appear on hover at the right end.
- Dates: `17 Okt 2026` in tables, `17/10/2026` in inputs.
- In a list of records a cell with nothing to show shows a dash (`—`), never a blank: a row that opens its record
  makes every cell a link, and a link needs text. It is the panel's default for every column that shows a value; a
  column may say more ("never", "System"). The dash and such a word read in `--ae-muted`. A report's rows (a heading, a
  total, a line with no debit) keep their blanks: there a dash would read as nil.

### KPI card
Label (12px muted) → value (22px bold, tabular) → trend line (12px, green or red, with period: "+12,3% vs Sep").

### Tabs
Workspace tabs (the screens open in the sheet) are boxes: 32px tall, 12px side padding, 6px apart, radius 3, a 1px
`--ae-line` border on the sunken ground, muted text at weight 500. Under the pointer: ink text, `--ae-input-edge`
border. Active: `--ae-accent-soft` ground, `--ae-tab-edge` border, accent text at weight 600. The close button is a
14px glyph in a 24px target; it stands beside the tab's own button in the box, never inside it. Arrow keys, Home and
End move between tabs; a middle click closes one.

Segmented tabs (the statuses above a list, radius 3): active = `--ae-accent-soft` fill + accent text; inactive = muted text. Show counts in a lighter weight.
On a phone the form's icon tabs run across the top of the form instead of down its side, on a second row when one is
too short, so every tab is in view.
Form tabs (lines, other info, other charges, addresses…) stand down the left side of the form as a 48px
column of icons, the tab name as a tooltip (`App\Filament\Support\SideTabIcons` holds one icon per tab
name). Status tabs above a list stay segmented on top. Preferences keeps its tab names visible.

Section tabs in a narrow column (the kinds of work on the home) are plain text over a line: muted at weight 500, ink at
weight 600 with a 2px accent line when in view, the count muted. They wrap to a second row when the names are long.

### Waiting row
One link, about 54px tall: a 36px square with the party's initials in `--ae-ink-2` on the soft ground of a hue taken from
its name, the party over the document number (12px Geist Mono, muted), and at the right the amount over how long it has
waited (12px, muted). A party too long for the row ends in an ellipsis. A row with no amount or no time leaves it out,
never a zero. An overdue row has no square, and its days late stand as a chip over the amount. Under the pointer:
`--ae-surface-sunken`.

### Badges
Radius 3, 3px 9px padding, 6px colored dot before label, status colors from section 1. A count (on a tab or a
filter button) is not a status: no dot. A table's filter button carries its count only while a filter is on: with
none, the funnel stands bare. A chip (`.ae-chip`) is a short fact in a row, such as the days an invoice is
late: 11.5px at weight 600 on a badge's neutral, warning or danger ground, radius 3, no dot.

### Modals and slide-overs
Surface white, radius 5, `--ae-shadow-pop`, backdrop `--ae-backdrop` (`rgb(20 26 70 / .35)` in light) with 2px blur. Destructive confirm: title states the action ("Void invoice INV-0412?"), body states the effect, buttons "Cancel" and "Void invoice".

---

## 4. Copy and formatting rules

- Interface language default: Indonesian or English per client; keep one language per panel.
- Buttons are verbs that say what happens: "Save order", "Record payment", "Post journal". Never "Submit" or "OK".
- Empty states name the record: "No purchase orders yet." A list narrowed by a search, filter or tab says
  "No purchase orders match" and how to see more (the panel's default for every resource list).
- Document numbers: `SO-YYMM-####`, `PO-YYMM-####`, `INV-YYMM-####`, `DO-YYMM-####`, `GR-YYMM-####`.

---

## 5. Filament mapping

| Design rule | Filament setting |
|---|---|
| Accent `#4467d3` | `->colors(['primary' => '#4467d3', 'info' => '#4467d3'])` |
| Gray scale | `'gray' => Color::Slate` |
| Geist font | self-hosted, set in `theme.css` (see file) |
| Menu, band and bar, sheet, tabs, module view | `->navigation(false)`, render hooks in `AdminPanelProvider`, `App\Filament\Pages\Workspace`, `resources/views/filament/shell/`, `resources/js/shell/*.js`, CSS in `theme.css`. The bar is Filament's topbar, restyled only where the workspace is on the page |
| Status colors | `->colors(['success' => …, 'warning' => …, 'danger' => …, 'info' => …])` and `Badge::color()` per status enum |
| Full-width lists | `->maxContentWidth(Width::Full)` |
| Layered canvas, cards, tables, inputs | `theme.css` |

Files in this pack:

- `DESIGN.md`: this reference.
- `theme.css`: Filament custom theme implementing the tokens.
- `AdminPanelProvider.snippet.php`: panel settings.
- `reference.html`: open in a browser to see the chosen style live.

Note: Filament CSS class names (`.fi-sidebar`, `.fi-ta-ctn`…) can change between versions. After install, check each selector in browser devtools and adjust `theme.css` if one does not match.
