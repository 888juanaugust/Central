<?php

declare(strict_types=1);

namespace App\Filament\Shell\Waiting;

use App\Filament\Shell\Hue;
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

    /** The first letters of the party's first two words; with no party, the number's first two characters. */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->party), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return mb_substr($this->number, 0, 2);
        }

        return mb_strtoupper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 2))));
    }

    /** One of the ten hues, the same for a party wherever it stands. */
    public function hue(): string
    {
        return Hue::NAMES[crc32($this->party) % count(Hue::NAMES)];
    }
}
