# Check-in coordinates, the activity log's time and two phone layouts

## Context
- **A check-in failed on save (REV-040).** The form took any number as a latitude or longitude; one
  with fourteen digits does not fit its column, and the save ended in an error page.
- **The activity log's time (REV-050).** The log's rows are stamped by the database, whose clock ran
  on another time zone than the company's: an entry of 13:18 read 06:18.
- **The search over the dashboard's name (REV-046).** Under 390px the bar had no room for the word
  beside the home icon, and the search field covered its end.
- **An account field too narrow to read (REV-048).** On a phone the lines of a recurring transaction
  have one column. The memo spanned two or three at every width, which made a second column and left
  the account none.
- **A saved delivery stayed on its form (REV-041).** The fulfilment queue's Deliver opens the delivery
  it made. Saving it there showed a notice and nothing else, so the warehouse saved it again. The
  Deliver window also opened without its date, which is required, and without the order's expedition.

## Rules
- A latitude is between -90 and 90, a longitude between -180 and 180. Another number is refused on
  its field, with the message every other limit has. Both stay optional.
- The database session runs on the company's clock (`APP_TIMEZONE`), so a time the database stamps
  itself reads like one the application stamps: the activity log, and every other column whose
  default is the database's clock.
- On a phone the dashboard's part of the breadcrumb is its icon alone. The button keeps its name for a
  screen reader, and the tab below carries it in view.
- On a phone every field of a recurring transaction's line takes the full width. Wide windows keep the
  six columns they had.
- Saving a delivery returns to the list of deliveries, as creating one does. Deliver still opens the
  delivery it made. Other documents stay open after a save.
- The Deliver window opens with today's date and the order's expedition; the warehouse may change both.
- Entries written before this keep the time they were stored with: the log is append-only, and
  nothing rewrites it.

## Where
Base edits, named here: `CheckInResource` (the two limits), `config/database.php` (the connection's
`timezone`), `RecurringTransactionResource` (the memo's span), the admin `theme.css` (the
breadcrumb) and `EditDelivery` (where a save leads).

## Tests
`CheckInLocationTest`: numbers that are no coordinate, a real place, and no place at all.
`ActivityLogClockTest`: an entry stamped by the database reads the current time, and the connection
opens on the company's clock.
`FulfilmentTest`: saving a delivery leads to the list, and the goods leave once; the Deliver window
opens with today's date and the order's expedition.
`RecurringLinesLayoutTest`: no field of the form spans more columns than a phone has, and the memo
keeps its span on a wide window. `npm run smoke:shell` checks the bar at 320, 360 and 390px.
