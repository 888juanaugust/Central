# Public site: the Kardus look (a stack of parts cartons in the logo's blue)

Status: approved by the owner (2026-12-27), from the fifth mockup of the home page and three
answers recorded under "Decisions". The build follows
`docs/superpowers/plans/2026-12-27-public-site-kardus.md`.

Reference pictures (the mockup the owner approved), in
`docs/superpowers/specs/img/2026-12-27-public-site-kardus/`:

| Picture | Shows |
|---|---|
| `home-desktop.jpg` | The whole home page at 1440px |
| `home-phone.jpg` | The whole home page at 390px |
| `sheets-at-rest.jpg` | The row of hanging notebook sheets, standing still |
| `sheets-swaying.jpg` | The same row caught while it slides: the sheets trail behind |
| `sheets-tablet.jpg` | The row at 820px: two sheets between the arrows |

The mockup was one static page with invented wiring (a button that goes nowhere, eight sheets
typed by hand). Where a picture and this text disagree, the text wins.

## Why

The owner asked for the landing page to be made again "from scratch", as a present-day page
for this company, "without any references from previous design". Of two directions drawn,
the owner chose **Kardus** (the page as the parts cartons the company ships), rejected its
brown ground ("the color didnt fit the blue theme"), and then shaped it over four rounds: the
brand list out of the hero, brown packing tape in, the parts shown as a carousel that moves by
itself with its arrows at the sides, the WhatsApp mark in its own green, and each card "a
paper notebook" that hangs "like a post-it" and "moves with a sway" when the row slides.

My reading of what it is for: a workshop or shop owner who lands here should see at once that
this company ships cartons of spare parts, and should be one message away from an account.

This replaces the public-site part of `docs/design/DESIGN.md` ("Same tokens, typeface, radii
and shadows as the workspace") and the non-goal of `2026-12-22-staff-panel-look-design.md`
that left the public site's layout alone. The staff panel and the buyer portal do not change.

## Decisions (the owner's, 2026-12-27)

1. **Typeface: Archivo on the public site.** The narrow poster lettering of the mockup stays.
   The font ships with the site (the npm package `@fontsource-variable/archivo`, bundled by
   Vite; SIL Open Font License); nothing loads from another origin. Geist stays the typeface
   of the staff panel, the buyer portal, prints and mail. CLAUDE.md's rule is reworded to say
   so.
2. **Scope: the whole public site.** The home first, then About, Partners, Roadmap, Contact,
   Sign-in and the two legal pages take the same header, footer, colours and lettering. The
   legal text itself is not changed.
3. **Build directly**, on the work branch, with one independent review of the whole result.

Also the owner's, from the mockup rounds: eight groups of spare parts on the home (read from
the price list at the owner's ask) instead of the four category plates; no brand list on the
home; no price anywhere (unchanged).

## Goals

### The world

The page is a stack of cartons. A **carton** is a full-width block in the logo's blue with a
faint board grain and white print. Between cartons lies the **board**, a pale blue-grey
ground. **Brown packing tape** with the trading name printed along it closes the seams: a
strip across the foot of the first carton, a strip across the head of the last, and on wide
windows a strip running down the first carton. **Paper** is white and carries everything
addressed to somebody: the shipping label, the address slips, the notebook sheets, the portal
slip. **Handling marks** (this way up, fragile, keep dry, the mark of the carton) are printed
on the blue. Small captions are narrow capitals with wide tracking; headings are heavy and
tight; the names on the sheets and the "For" print are narrow heavy capitals, as on a carton.

Corners stay almost square (2 to 6px). Nothing is round except a radio's dot.

### The home, in this order

1. **The first carton.** The menu (the mark and the trading name, About, Partners, Contact,
   the other language, and "Sign in" as a white sticker; on a phone the links fold into a
   paper sheet under a menu button). The page's one `h1`, a sentence, not the tagline:
   "Grosir suku cadang otomotif, dikirim dari cabang terdekat." The handling marks. The
   **shipping label** (below). From 900px a "For" print lists the three kinds of customer.
2. **Live promotions**, only while the Owner has any: each promo hangs on the board as a
   poster on a sheet, with its title, text, "valid until" and link as text under the picture.
   It uses the same hanging row as the parts (below) and is absent when there is none.
3. **What is in the carton.** A heading that counts the groups ("Isi kardusnya: delapan
   kelompok suku cadang."), one sentence, and the **hanging row** of the eight groups.
4. **Who we serve** (a carton): the kinds of customer, each on an address slip headed
   "To". (Three at first, workshops among them. Changed by the owner on 2026-12-30: the site
   no longer names workshops, so two slips, parts shops and distributors, lie side by side,
   each headed by its name, with the section's heading left of them on a wide window. The
   "For" print, the label's kinds of business, the summary, the profile and the FAQ's line
   name the same two. The same day the owner had the two legal pages follow: the privacy
   policy (version 1.3) and the terms of sale (version 1.2) name parts shops and distributors,
   both effective 2026-12-30. A summary or a profile saved on the Website screen is saved
   as a pair, so one changed in a single language had kept the other language's old wording; a
   migration of 2026-12-30 takes the old phrases out of the saved summary and profile, leaves
   the Owner's own sentences, and writes each change to the activity log.)
5. **Become a customer in three steps** (the board): three numbered steps.
6. **The portal** (a carton): a sentence about ordering the same carton again, the five
   things a buyer gets after sign-in as a ticked list, "Sign in to the portal" as a sticker,
   and beside it a paper slip that pictures the reorder card: four parts with quantities and
   units, a free-credit meter in percent, never an amount.
7. **Photos**, only while the Owner has any: prints with a white border, each held by a
   piece of tape, its caption under it.
8. **Questions** (the board): the heading, a sentence and the way to ask on the left, the
   questions on the right as today (`<details>`, the first open, the numbers filled from the
   system, the FAQPage data block).
9. **The last carton**, taped across its head: "Buka akun grosir.", a sentence, a white
   sticker with the green WhatsApp mark that goes back up to the label (from another page,
   to the label on the home; with no WhatsApp number, to the contact page, without the
   mark), "Already a customer? Sign in", and the handling marks.
10. **The footer**, in the deeper blue: the mark and name with the summary, the pages
    (Roadmap among them, as today), the legal pages, the contact lines, and the two closing
    lines. (At first the contact lines ended with the names of the active branches; the owner
    had them removed on 2026-12-29.)

Gone from the home: the facts strip (how many categories, brands and branches), the About and
Partners blocks (their pages stay, one click away in the menu), the bearing drawing and the
scroll parallax.

### The shipping label

A white paper label in the first carton, with a corner of tape. Rows, each with a caption:

- **From**: the trading name alone. (At first the row also read "nearest branch warehouse:" with
  the names of the active branches; the owner had that line removed on 2026-12-28, because the
  branches' names are the office's own.)
- **To**: the business name (a text field).
- **City** (a text field) and the kind of business (Shop, Distributor; one choice. Workshop
  was a third until 2026-12-30).
- **Contents**: the eight groups by their short names, any number of them.
- The action: "Kirim lewat WhatsApp" with the green mark, and the sentence that prices are
  agreed per customer and do not appear on this site.

Nothing is chosen when the page opens (the mockup showed some boxes ticked only to show the
ticked look): the message never says something the visitor did not choose.

What it does: the button is a link to the company's WhatsApp chat. With the script, the link
carries a message made from what was typed and chosen, in the language being read: a
greeting ("Halo Javaindo, saya ingin membuka akun grosir."), then one line for each part
that was filled in, written as on the label ("Kepada: …", "Kota: …", "Jenis usaha: …",
"Isi: …"); a part left empty has no line. Nothing typed is sent to or kept by the site: it
leaves only inside the visitor's own WhatsApp message. Without the script the link opens
the chat with no message. With no WhatsApp number set, the label keeps its From row and
offers "Contact us" (the contact page) instead of the fields.

### The hanging row

Each card is a whole sheet of notebook paper: a torn spiral edge along the top, a red margin
line, pale blue rules 32px apart, and everything on it sitting on the rules in blue ink: the
part's drawing, the group's name, and its parts one to a line (two columns when the sheet is
at least 370px wide). The sheet hangs from one piece of brown tape at the middle of its top
edge and rests a little crooked, each at its own small angle (at most 0.6 degrees).

- Three sheets show from 1100px, two from 600px, one below that. Arrow buttons stand at the
  two sides, solid blue, and never cover a visible sheet's words or drawing.
- The row moves one sheet every 5 seconds and returns to the first after the last. It holds
  while the pointer is over it, while the keyboard is inside it, for 2.5 seconds after a
  touch, while it is off screen and while the tab is hidden. A button under the row pauses
  and resumes it ("Jeda" / "Putar"), and a counter beside it says which sheets are showing
  ("1–3 / 8"), announced politely only while paused.
- **The sway.** While the row moves, each sheet turns about its tape: it trails behind the
  movement, swings past its rest, and settles. A sheet turns at most about 4.5 degrees and
  is still again within about 3 seconds. Each sheet swings a little differently. The turning
  must not change the row's width or where a sheet snaps.
- Changed by the owner on 2026-12-28, after seeing the built row: the arrows stand at the
  window's two edges at every width (on a window much wider than the column the sheets fade
  out before an arrow); the row moves every 3 seconds; and the sway is stronger, about 7
  degrees on an arrow's press and never past 9.
- Changed by the owner on 2026-12-29: a turn about the tape alone did not read as "a piece of
  paper taped on top and blown by the wind". Now the wind takes the sheet: besides the swing
  (still about 7 degrees, never past 9) its foot lifts off the board towards the reader and
  flutters (15 to 20 degrees, never past 24), one side more than the other, a soft shadow
  falls on the board under it, and it drops back and slaps the board before it rests, within
  about 3 seconds. The wind is the row's speed and, for every step the row is sent, one gust
  that runs along the row a sheet at a time; so the sheets are blown in a browser that jumps
  where others slide, which showed no movement at all before. The row's width, height and
  snap points still never change (the slot holds what spills out of it), and a browser
  without layout containment shows the sheets at rest.
- Under `prefers-reduced-motion` the row never moves by itself and nothing sways; the arrows
  still move it, at once. Without the script the row is a list that scrolls sideways.

The same row carries the promos (one poster to a sheet, no ruled lines under the picture).
With fewer cards than fit, there are no arrows, no counter and no pause button.

### The eight groups

New copy in the site's config, a bilingual record each (name, short name for the label, its
drawing, its parts). The names and the parts under them:

| Group | Drawing | Parts |
|---|---|---|
| Rem & hidraulik | hydraulic | Brake master, Blok rem, Master kopling, Booster rem, Kaliper, Piringan cakram, Tromol, Kampas rem, Repair kit |
| Kaki-kaki & kemudi | suspension | Shock absorber, Ball joint, Link stabilizer, Rack end, Tie rod end, Lower & upper arm, Bushing, Pompa power steering |
| Penggerak roda & bearing | bearing | CV joint, As roda, Nap roda, Center bearing, Oil seal |
| Kelistrikan & bahan bakar | electric | Ignition coil, Busi pemanas, Kabel busi, Fuel pump, Pelampung tangki, Motor wiper |
| Mesin & pendingin | radiator (new) | Radiator, Water pump, Thermostat, Turbo, As kruk, Dekrup, Roda gila |
| Transmisi & gardan | gear (new) | Final gear, Gigi transmisi, Synchronizer, Gigi bolu, Salib gardan |
| Kabel | cable (new) | Kabel transmisi, Kabel rem tangan, Kabel rem, Kabel gas, Kabel speedometer, Kabel kap mesin |
| Bodi & eksterior | wiper (new) | Liner fender, Mud guard, Wiper blade, Shock bagasi |

The four existing drawings are kept as they are and drawn in blue ink; four new ones are
drawn in the same drafting style. A group whose drawing is unknown gets the carton drawing.

The four categories of the price list (HYDRAULIC PART, SUSPENSION PART, ELECTRIC PART,
BEARING PART) stay what they are everywhere else: the price list, the items, the About
page's profile text. The eight groups are how the site describes the range to a visitor.

### The other pages

Every page opens on a short first carton: the same menu, the page's `h1` and its sentence,
the handling marks on wide windows, and a strip of tape at its foot. The legal pages show
"Effective since · Version" under the sentence. Below it each page keeps what it says today,
drawn with the same parts:

- **About**: the profile as text on the board beside the company's details on a paper label
  (legal name, entity, NIB, established, head office, brands); "What we sell" as the eight
  groups on one ruled sheet, a group and its parts to a row; who we serve as the address
  slips; how an account opens as the numbered steps; the last carton.
- **Partners**: each partner on a paper slip with its initials as a stamp; the sentence that
  none is listed when there is none; the last carton ("Work with us").
- **Roadmap**: the items as rows on one sheet, each with its status as a printed tag.
- **Contact**: the contact details on a paper label; the two actions (WhatsApp, sign in);
  the branches as address slips with phone and map link. A slip does not name its branch
  (the owner had the names removed on 2026-12-29: a branch's name is the office's own); a
  branch with no address, phone or map has no slip, and with no slip there is no carton. The
  data for search engines lists the same places, unnamed.
- **Sign-in**: the two doors. Customers' is a blue carton face, staff's is paper.
- **Privacy and terms**: the text set for reading in one column on the board. Indonesian
  whatever the visitor chose, as today.
- The cookie notice is a paper slip; the floating WhatsApp button is a paper sticker with the
  green mark. Both behave as today.

### Dark

The site keeps following the system's colour scheme. In dark the board is a deep blue-black
and the words on it are light; the cartons stay the logo's blue; paper stays paper, a step
dimmer so it does not glare, with dark ink on it; the tape is a step darker.

## Non-goals

- The staff panel, the buyer portal, prints, mail: no rule of this work reaches them.
- What the pages say beyond what "Goals" names. The legal text, the FAQ's questions, the
  partners, the roadmap's items and the contact details stay as written or as the Owner set
  them on the Website screen.
- The Website and Website Images screens. They keep their fields and rights; the eight groups
  are config copy like the categories and brands, not a new screen. (No screen changes, so
  the standard's pages do not change.)
- Routes, the sitemap, robots, the language switch, the content policy's header.
- A contact form that posts to the site, a mailing list, analytics, any third-party script.
- A light/dark switch on the site.

## Anti-goals

- A price, an amount of money, or a credit figure in rupiah anywhere on the public site.
- Anything loaded from another origin, an inline `style` or `script`, or a weaker content
  policy to make an effect work.
- A page that reads as a toy. The cartons carry the company's real copy; the sway is small
  and stops; no sound, no confetti, nothing that moves while a visitor reads.
- The label behaving like a form that stores what was typed. It stores nothing.
- Words that sit inside pictures. Every word stays text, in both languages.
- Movement as the only sign of anything: the counter and the pause button say in words what
  the row is doing.

## Constraints

- CLAUDE.md, Language: every string of chrome through `__()` with Indonesian in
  `lang/id.json`; everything the company says about itself as an `id`/`en` pair in the site's
  config (`SiteCopyTest` walks it). The two legal pages stay Indonesian.
- The site's content policy stays exactly as it is (`SiteContentSecurityPolicy::POLICY`).
  Styles live in `resources/css/site.css`, the one script is `resources/js/site.js`. Setting a
  custom property from the script is allowed by that policy; a `style` attribute in the markup
  is not.
- Colours live in tokens declared before `@layer base` in `site.css`; no raw colour after it
  (`SiteTokensTest`). The motion tokens the site shares with the panel (`--duration-*`,
  `--ease-*`, `--scale-*`) keep the panel's values. The site's own tokens are named `--site-*`.
- Contrast: body text at least 4.5:1 in both themes, large headings and the edges of controls
  at least 3:1. Focus is visible on blue, on the board and on paper.
- Every control is at least 44px to the touch; a pressed button scales to `--scale-large`.
- `npm run a11y -- --public` on every public page passes in light and dark with no finding.
- Works without the script: the menu's links are reachable, the row scrolls, the label's link
  opens WhatsApp, every section is visible.
- No sideways scroll of the page from 360px to 1920px.
- Everything is Central's own (`app/Client`, `resources/views/client/site`, `site.css`,
  `site.js`). No base file is edited. If the build finds it cannot do without one, it stops
  and names the file.
- The customer sees the trading name (`Copy::shortName()`), never the staff system's name.

## Approaches

1. **A new stylesheet and new views for the same controller and copy (chosen).** `site.css`
   is written again around the Kardus parts, the views are rewritten to use them, and
   `SiteController`, `Copy`, `SiteSettings`, the routes and the Website screens stay. The
   Owner's edits keep working, the tests that are about behaviour keep their meaning, and the
   old look leaves no dead rules behind.
2. **A second layout and stylesheet for the home only.** Smaller, and the owner chose the
   whole site: a visitor would meet two designs one click apart.
3. **Restyle the present markup through tokens.** The present markup is cards on a canvas
   with a band; the Kardus page is stacked full-width blocks, a label, a hanging row. Tokens
   cannot move one into the other.

For the sway: **a small damped spring in `site.js`** (chosen) against CSS keyframes started
on each slide. A spring follows how fast the row is really moving, whether an arrow, the
timer, a finger or the keyboard moved it, and settles from wherever it is when the row is
interrupted; keyframes would play one fixed swing and jump when interrupted. It needs no
library: it writes a few custom properties per sheet while the row moves and stops when the
sheets are still. DESIGN.md's Motion section records it as the site's one scripted animation.

## Choices the owner saw in the mockup

- The blue is the logo's (`#073185`); brown appears only as tape.
- The hero has no brand list and no drawing; the label is the picture.
- The arrows are at the sides of the row; the counter and the pause button are under it.
- The WhatsApp mark is green (`#25D366`) with a white handset, on the label and the last
  carton.
- On a phone one sheet shows, centred, with a little of its neighbours at the edges.

## Left to the builder

- Class names and how `site.css` is laid out; which of today's partials are kept, rewritten
  or deleted.
- The exact dark values, inside the contrast floors above.
- The drawings of radiator, gear, cable and wiper (the mockup's are the starting point).
- The spring's numbers, inside "at most about 4.5 degrees, still within about 3 seconds".
- The English side of the eight groups and their parts. Trade words with no settled English
  in daily use stay Indonesian on the English side, as CLAUDE.md allows; the builder lists
  the ones left that way in the hand-over so the owner can correct them.
- How the heading spells the count ("delapan"): the number in words when PHP's `intl` can
  spell it, else in figures.
- How a promo and a photo are drawn (the mockup had none): inside "The home" above.
- The layout of each inner page inside "The other pages" above.

## Checks

- The site's feature tests are rewritten where they describe the old look (which block shows
  where, the band, the plates) and kept where they describe behaviour (copy, language, routes,
  policy, legal text, FAQ numbers, the WhatsApp number, the cookie notice, the Owner's edits).
- New tests: the eight groups each show once with their parts; a live promo hangs and the
  groups still show; the label's From row names the trading name and no branch; the label's link dials the
  number and falls back to the contact page without one; no "Rp" on any public page; the
  stylesheet takes Archivo from the bundled package and names no other origin.
- A browser script (`npm run smoke:site`) drives the row: it advances by itself, holds under
  the pointer, pauses and resumes, wraps at both ends, sways while moving and is still
  afterwards, does neither under reduced motion, and the page has no sideways scroll at 360,
  390, 820, 1100, 1440 and 1920px. It also types into the label and reads the link.
- `npm run smoke -- --public` pictures of every page, light and dark, desktop and phone.
- The whole suite, Pint, `npm run build`.

## Documents

- `docs/design/DESIGN.md`: "The public site" is rewritten (the Kardus parts, the site's
  tokens, Archivo), the Typography section names Archivo for the public site, and the Motion
  section's "Public home" line becomes the hanging row and its spring.
- CLAUDE.md, Design: Geist is the panel's and the portal's typeface and Archivo the public
  site's, both self-hosted; the public site is no longer "built from the same tokens and
  typeface" as the panel but has its own, described in DESIGN.md.
- The user guide, chapter 19 (`docs/guide/src/19-situs.md`): the table of pages, the two
  pictures (`situs-beranda`, `situs-kontak`) and the promo paragraph are brought up to date,
  and the PDF is rebuilt.
