<?php

declare(strict_types=1);

namespace App\Filament\Shell\Waiting;

use App\Filament\Shell\Menu;
use App\Filament\Shell\SignedInAs;
use App\Models\User;

/**
 * What waits for a user, as the home reads it. The base and a client's modules
 * fill it: a registered section is a tab of the waiting column and counts toward
 * its total, a watched one is a block under the tabs and does not.
 *
 * The registry, not a section, enforces two rules: a row or a count of a screen
 * that is not in the user's menu index is dropped (the module is off, or the
 * user may not open the screen), and a section left with no row is not listed.
 *
 * It holds the sections only, never an answer: every call reads afresh.
 *
 * @phpstan-type Listing array{key: string, label: string, count: int, rows: list<WaitingRow>, screens: list<array{key: string, label: string, url: string, count: int}>}
 */
final class WaitingRegistry
{
    /** @var list<WaitingSection> */
    private array $sections = [];

    /** @var list<WaitingSection> */
    private array $watches = [];

    /** A tab of the column; it counts toward the total. */
    public function register(WaitingSection $section): void
    {
        $this->sections[] = $section;
    }

    /** A block under the tabs; it is not in the total. */
    public function watch(WaitingSection $section): void
    {
        $this->watches[] = $section;
    }

    /**
     * All the home shows, from one pass: every section and watch is asked once. The total is the sum of the
     * listed sections' counts; the counts by screen take sections and watches together, also a watch that
     * counts something without a row to list.
     *
     * @return array{sections: list<Listing>, watches: list<Listing>, total: int, counts: array<string, int>}
     */
    public function read(User $user, int $limit = 5): array
    {
        return SignedInAs::run($user, function () use ($user, $limit): array {
            $counts = [];
            $sections = $this->listings($this->sections, $user, $limit, $counts);
            $watches = $this->listings($this->watches, $user, $limit, $counts);

            return ['sections' => $sections, 'watches' => $watches, 'total' => array_sum(array_column($sections, 'count')), 'counts' => $counts];
        });
    }

    /** @return list<Listing> */
    public function sectionsFor(User $user, int $limit = 5): array
    {
        return SignedInAs::run($user, fn (): array => $this->listings($this->sections, $user, $limit));
    }

    /** @return list<Listing> */
    public function watchesFor(User $user, int $limit = 5): array
    {
        return SignedInAs::run($user, fn (): array => $this->listings($this->watches, $user, $limit));
    }

    public function total(User $user): int
    {
        return SignedInAs::run($user, fn (): int => array_sum($this->countsOf($this->sections, $user, Menu::index())));
    }

    /** @return array<string, int> ScreenKey value → rows of sections and watches together */
    public function countsByScreen(User $user): array
    {
        return SignedInAs::run($user, fn (): array => $this->countsOf([...$this->sections, ...$this->watches], $user, Menu::index()));
    }

    /**
     * @param  list<WaitingSection>  $sections
     * @param  array<string, array<string, mixed>>  $index
     * @return array<string, int>
     */
    private function countsOf(array $sections, User $user, array $index): array
    {
        $total = [];
        foreach ($sections as $section) {
            self::add($total, array_intersect_key(array_filter($section->counts($user)), $index));
        }

        return $total;
    }

    /**
     * @param  array<string, int>  $total
     * @param  array<string, int>  $counts
     */
    private static function add(array &$total, array $counts): void
    {
        foreach ($counts as $screen => $count) {
            $total[$screen] = ($total[$screen] ?? 0) + $count;
        }
    }

    /**
     * @param  list<WaitingSection>  $sections
     * @param  array<string, int>  $total  takes every section's counts by screen, listed or not
     * @return list<Listing>
     */
    private function listings(array $sections, User $user, int $limit, array &$total = []): array
    {
        $index = Menu::index();
        $listings = [];
        foreach ($sections as $section) {
            // A section that lists everything it holds is asked for that once; its counts are those rows'.
            $listed = $section instanceof ListedSection ? $section->everyRow($user) : null;
            $all = array_filter($listed === null ? $section->counts($user) : ListedSection::countOf($listed));
            $counts = array_intersect_key($all, $index);
            self::add($total, $counts);
            // As many more rows are asked for as may be dropped, so the limit is still filled.
            $rows = array_slice(array_values(array_filter(
                $listed ?? $section->rows($user, $limit + array_sum($all) - array_sum($counts)),
                fn (WaitingRow $row): bool => isset($index[$row->screen]),
            )), 0, $limit);
            if ($rows === []) {
                continue;
            }
            $screens = [];
            foreach (array_unique([...array_column($rows, 'screen'), ...array_keys($counts)]) as $screen) {
                $screens[] = ['key' => $screen, 'label' => $index[$screen]['label'], 'url' => $index[$screen]['url'], 'count' => $counts[$screen] ?? 0];
            }
            $listings[] = ['key' => $section->key(), 'label' => $section->label(), 'count' => array_sum($counts), 'rows' => $rows, 'screens' => $screens];
        }

        return $listings;
    }
}
