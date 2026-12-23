<?php

declare(strict_types=1);

namespace App\Filament\Shell;

use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;
use Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider;

/**
 * The panel's one search: first the screens the user may open whose name holds the query,
 * then whatever records Filament's own provider finds.
 */
final class ScreenSearch implements GlobalSearchProvider
{
    private const MAX_SCREENS = 8;

    public function __construct(private readonly DefaultGlobalSearchProvider $records) {}

    public function getResults(string $query): ?GlobalSearchResults
    {
        $screens = $this->screens(trim($query));
        $records = $this->records->getResults($query);

        if ($screens === []) {
            return $records;
        }

        $results = GlobalSearchResults::make()->category(__('Screens'), $screens);
        foreach ($records?->getCategories() ?? [] as $name => $found) {
            $results->category($name, $found);
        }

        return $results;
    }

    /**
     * The query is plain text, matched against the label without regard to case. Names that start
     * with it come before names that only hold it, each in the menu's order.
     *
     * @return list<GlobalSearchResult>
     */
    private function screens(string $query): array
    {
        if ($query === '') {
            return [];
        }

        $starting = $holding = [];
        foreach (Menu::index() as $screen) {
            $at = mb_stripos($screen['label'], $query);
            if ($at === false) {
                continue;
            }
            $result = new GlobalSearchResult(title: $screen['label'], url: $screen['url'], details: [__('Module') => $screen['groupLabel']]);
            if ($at === 0) {
                $starting[] = $result;
            } else {
                $holding[] = $result;
            }
        }

        return array_slice([...$starting, ...$holding], 0, self::MAX_SCREENS);
    }
}
