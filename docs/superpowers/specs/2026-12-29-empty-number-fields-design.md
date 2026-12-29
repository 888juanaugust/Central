# An emptied number field

## Context
Staff met two errors after emptying a number field:

- **A new order.** With a line's quantity or price empty, the total under the lines failed and the
  page went down with it ("The number must not be empty").
- **An item (REV-035).** Emptying the default discount, a minimum or a price failed the save: the
  column takes no null. Some sixty fields on other forms had the same fault.

## Rules
- The total under a form counts an empty quantity or price as nothing. The save still asks for the
  quantity.
- A number field that starts at zero (`->default(0)`) is saved as zero when it is emptied. A locked
  field is left as it is: a cost hidden from the user is never saved as zero.
- A number with no natural zero is required: the fiscal depreciation rate, and an opening
  balance's exchange rate in a foreign currency.
- An optional number whose column takes null (a weight, a coordinate) stays empty.

## Where
The zero rule is one `TextInput::configureUsing` in `App\Client\ClientServiceProvider`.

Base edits, named here: `App\Domain\Documents\LineCalculator` (an empty quantity or price),
`FiscalAssetCategoryResource` and `App\Filament\Support\OpeningBalanceFields` (the two required
rates).

## Tests
`EmptyNumberFieldTest`: both errors as staff met them, the hidden cost, the optional measure, and
a walk over every form of the panel that fails on a number field whose column refuses null and
which neither is required nor empties to zero. `LineCalculatorTest` covers the sum.
