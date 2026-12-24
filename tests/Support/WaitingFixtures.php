<?php

namespace Tests\Support;

use App\Domain\Access\ScreenKey;
use App\Filament\Shell\Waiting\ListedSection;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Filament\Shell\Waiting\WaitingSection;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Made-up sections and rows for the tests of the home's waiting column. */
trait WaitingFixtures
{
    /** @param  list<WaitingRow>  $rows */
    protected function section(string $key, array $rows): WaitingSection
    {
        return new class($key, $rows) extends ListedSection
        {
            /** @param  list<WaitingRow>  $rows */
            public function __construct(private readonly string $key, private readonly array $rows) {}

            public function key(): string
            {
                return $this->key;
            }

            public function label(): string
            {
                return 'Section '.$this->key;
            }

            protected function all(User $user): array
            {
                return $this->rows;
            }
        };
    }

    /**
     * A section that counts how often it is asked for its rows, and whose rows a test may change.
     *
     * @param  list<WaitingRow>  $rows
     */
    protected function countingSection(string $key, array $rows): ListedSection
    {
        return new class($key, $rows) extends ListedSection
        {
            public int $asked = 0;

            /** @param  list<WaitingRow>  $rows */
            public function __construct(private readonly string $key, public array $rows) {}

            public function key(): string
            {
                return $this->key;
            }

            public function label(): string
            {
                return 'Section '.$this->key;
            }

            protected function all(User $user): array
            {
                $this->asked++;

                return $this->rows;
            }
        };
    }

    protected function row(ScreenKey $screen, string $number = 'DOC-1', string $party = 'Bengkel Contoh', ?int $amount = 150_000): WaitingRow
    {
        return new WaitingRow(
            party: $party,
            number: $number,
            amount: $amount,
            at: Carbon::parse('2026-11-10 09:00:00'),
            url: '/admin/'.$screen->slug(),
            screen: $screen->value,
        );
    }
}
