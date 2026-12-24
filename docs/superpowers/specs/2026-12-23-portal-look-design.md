# Buyer portal look: the staff panel's menu, band and sheet on the portal's own pages

Status: approved by the owner (2026-12-23), from a mockup of the real portal pages. The build
follows `docs/superpowers/plans/2026-12-23-portal-look.md`.

Reference pictures (the mockup the owner approved), in
`docs/superpowers/specs/img/2026-12-23-portal-look/`:

| Picture | Shows |
|---|---|
| `catalogue-before.jpg` | The catalogue as it is today |
| `catalogue-light.jpg` | The catalogue in the new look |
| `home-light.jpg` | The home: the three figures, the reorder card, open invoices |
| `order-light.jpg` | An order opened: the bar says home, section, document |
| `home-dark.jpg` | The home in the dark theme |
| `catalogue-phone.jpg` | The catalogue at 390px |

The pictures were made by laying a stylesheet over the running portal, with four pieces of
markup added by a script (see "Markup"). Where a picture and this text disagree, the text wins.

## Why

The owner looked at the portal's catalogue after the staff panel was restyled and asked to
"fix all the pages ui like this one to like the main dashboard page". The staff panel has a
light named menu, a navy band with the bar on it and the content as a sheet over the band;
the portal still had Filament's plain sidebar and top bar on the canvas. My reading of what it
is for: a customer's portal and the staff panel should read as one product.

This reverses one non-goal of `2026-12-22-staff-panel-look-design.md` ("The layout of the
buyer portal and the public site. They take the new colours and corners through the shared
tokens and nothing else") for the portal. The public site stays as that document left it.

## Goals

- **The band and the bar.** A navy band (`--ae-band`) across the top with the bar on it. On
  the bar: where the buyer is (a home icon with the page's name; inside a section, home, the
  section, the page or document), the search as the staff bar's field, and the buyer's name
  with their company beside the avatar.
- **The menu.** Filament's sidebar drawn as the staff menu: the surface ground at the staff
  menu's width, full height beside the page, a line on its right, the mark with the trading
  name at the top, 40px rows, the page in view on the soft accent, Home set apart from the
  rest as the staff Dashboard is, the cart's count drawn like a tile's count, and a fold
  control "Collapse menu" at its foot that folds it to icons. Under 1024px it stays
  Filament's drawer, at the staff drawer's width.
- **The sheet.** The page lies on the band as a sheet with the staff sheet's inset, corners,
  edge and shade. First on it the aging banner when it applies, then the credit strip drawn
  like the dashboard's figures (a small muted label over the figure, on a card), then the
  page's heading in the scale of the dashboard's greeting, then the page's cards and tables.
- **Dark** has the same structure through the dark tokens.
- **Phones.** Free credit takes a line of its own and the other two figures share the next;
  the menu is the drawer; the band's bar keeps the page's name, the search and the avatar.
- **Two things the pages say** (the owner asked for them after approving the look): the cart
  shows a quantity without trailing zeros (`20`, not `20.0000`), and the link that opens an
  order or an invoice says what it opens ("Buka pesanan", "Buka faktur") where it read
  "Terbuka", the adjective. The staff panel's own links of that kind follow, at the owner's
  word: Order Approvals, Count Sheets, the three claims lists and a notification's button.
  What is saved, and every use of the word as a status, a filter or a report's name, is
  unchanged.

## Non-goals

- What any portal page does: its content, rights, routes, prices, the cart, checkout, claims,
  documents. Nothing a buyer can do changes; the two wordings under Goals are the only change
  to what a page says.
- Tabs, frames, a module view, shortcuts, a waiting column or a bell. The portal is not the
  workspace.
- The sign-in, password and profile pages. They use Filament's simple layout, without a menu
  or a bar, and keep their present look.
- The public site and the staff panel's look. No style rule of this work may reach either.
- Things seen on the pages that are not about the look, left as they are unless the owner
  asks: a filter button shows a count of 0; on a phone the wide tables scroll sideways.

## Anti-goals

- A second set of tokens or a copy of the staff shell's markup. The portal's theme imports
  the panel's theme; the look comes from the same tokens and, where the markup is the same
  idea, the same classes.
- A page that is harder for a buyer to use than today because it copies the dashboard too
  closely.

## Constraints

- CLAUDE.md's Design section: tokens only, never a raw colour in a component; Geist only and
  nothing from a third party; both themes checked; motion from the token scale and still under
  `prefers-reduced-motion`; every string through `__()` with Indonesian.
- Every new rule is scoped to the portal (`.fi-panel-portal`), so the staff panel cannot
  change. The staff suite, `npm run smoke:shell` and the staff pages' accessibility results
  stay as they are.
- `npm run a11y -- --portal` on the home, the catalogue, the cart, the orders, an order, the
  invoices and the claims passes in both themes with no finding that this work brings; text on
  the band meets 4.5:1 and icons 3:1.
- A printed portal page stays white, without the band.
- Everything is Central's own: `app/Client/Portal`, `resources/views/client/portal`,
  `resources/css/filament/portal/theme.css`. No base file is edited. If the build finds it
  cannot do without one, it stops and names the file.
- The customer sees the trading name (`Copy::shortName()`), never the staff system's name.

## Approaches

1. **A stylesheet over Filament's own layout, with a few render hooks (chosen).** The portal
   keeps Filament's sidebar, top bar and pages; the portal's theme draws them as the menu,
   the band and the sheet, and four small pieces of markup come in through the panel's render
   hooks and settings. The pages stay untouched, Filament's drawer, focus handling and
   navigation keep working, and the mockup shows it reaches the look.
2. **The workspace shell for the portal.** Reuse the staff shell's own menu, bar and sheet
   views. It would bring tabs, frames and the shell's scripts to a panel with six entries and
   no tabs, and a second place where the shell has to be kept working.
3. **Tokens only.** What the portal had: the new colours and corners on the old layout. It is
   what the owner asked to change.

## Markup

The mockup's script stood in for four things the stylesheet cannot place. The build adds them
for real:

1. **The page's name on the bar**: home, section, page, with the staff breadcrumb's classes,
   in the top bar. It must be right on the first load and after moving between pages without
   a full reload (the panel runs with `->spa()`). Home is a link to the portal's home.
2. **The buyer's name and company** beside the avatar, with the staff bar's classes: the
   buyer's name over the customer's name.
3. **The trading name beside the mark** at the top of the menu: the short name alone
   ("Javaindo"); the longer "· Portal" form stays as the page title, and as the mark's label
   where the mark stands without its name (the sign-in and password pages); in the menu the
   name shown beside the mark is its name.
4. **"Collapse menu"** at the foot of the menu, folding and unfolding Filament's own sidebar;
   Filament's fold buttons in the bar are hidden on wide windows. The button's name stays the
   same in both states and its pressed state says which one it is in, as the staff menu's does.

## Choices the owner saw in the mockup

- The catalogue's columns stand closer together and "Add to cart" is pinned to the right edge
  (not on phones), so the whole table fits at 1440px, where today the button is cut off.
- The page scrolls as one, as today; the band and the bar stay while it scrolls under the bar.
- Headings stay on the left, because the cart and the orders have their buttons on that line.
- The cart's count is red, like a tile's count.
- The content keeps its maximum width of 1280px.

## Left to the builder

- The selectors, and whether the menu's widths live in the stylesheet or in the panel's
  `sidebarWidth()` and `collapsedSidebarWidth()`.
- How the bar learns the page's name after in-page navigation.
- The empty strip above the catalogue's search on a phone, which the mockup still shows: it
  goes.
- The aging banner on the sheet (a buyer with an invoice past the notice day, and one past the
  freeze day): it keeps its colours and stands first, above the figures, readable in both
  themes.

## Documents

- `docs/design/DESIGN.md` says how the portal is drawn (the page type and the shell's parts
  it shares with the workspace).
- CLAUDE.md's Design section says the portal and the public site "are not the workspace":
  that stays true; one sentence there says the portal now carries the menu, the band and the
  sheet on Filament's own layout.
- The user guide: the portal chapter's pictures (`portal-beranda`, `portal-katalog`,
  `portal-keranjang`, `portal-pesanan`, `portal-faktur`, `portal-klaim-form`, `portal-klaim`)
  are retaken, the chapter's text is checked against the new look, and the PDF is rebuilt.
