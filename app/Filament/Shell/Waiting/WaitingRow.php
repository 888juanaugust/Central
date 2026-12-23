<?php

declare(strict_types=1);

namespace App\Filament\Shell\Waiting;

use Carbon\CarbonInterface;

/** One thing that waits for a user, as a row of the home's waiting column. */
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
