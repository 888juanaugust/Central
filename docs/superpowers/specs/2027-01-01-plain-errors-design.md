# Errors read as a plain sentence

## Context
The code says no with a `RuntimeException` that carries a translated sentence, and a screen shows
that sentence. Exceptions of the database and of libraries belong to the same family and are
written for a developer. A screen has a sentence for those too, the same one everywhere.

## Rules
- A refusal of our own keeps its sentence: an exception under `App\`, or a plain
  `RuntimeException`, `DomainException` or `InvalidArgumentException` our code made, or a failed
  validation. It is not logged.
- Anything else reads: "Something went wrong in the system. Try again in a moment. If it happens
  again, tell the administrator." A buyer of the portal is asked to let us know. The exception goes
  to the log in full.
- Two faults of the database are about what was typed, and say so: a value longer than its field
  allows, and a number larger than its field allows. An import lists them with the row.
- A document that may not be printed is refused with its reason (403). One that fails to render is
  an error page (500).
- What is thrown, and every transaction, stays as it was.

## What keeps its own text
Console commands, the Operations screen with its alerts and backups (administrators read there what
failed, in its own words), and the mail server's answer kept with a tax invoice that could not be
sent.

## Where
`App\Domain\Shared\PlainError`: `text()` for a screen, `sentence()` for a caller that logs or
rethrows the exception itself, `isRefusal()` for the two controllers.

Base edits, named here: every base page, resource and support class that showed the text of a
`RuntimeException` it caught; `DocumentGuard::lockReason`, `DepreciationRun`, `MasterImporter`,
`RecurringRunner`, `TaxInvoiceMailer` and `PrintController`.

## Tests
`PlainErrorTest`: the rule, and a walk over `app/` that fails on a catch of any exception showing
its text. `PlainErrorOnScreensTest`: a real fault of the database behind the cart, the order
approvals, a document's save, the Owner's yes to a delete, a price list and a buyer's PDF.
