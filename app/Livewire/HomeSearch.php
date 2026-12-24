<?php

declare(strict_types=1);

namespace App\Livewire;

use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * The home's search field, over the panel's own search provider: the same screens and
 * records as the search in the bar, cut to what the user may open. A result is a plain
 * link, which the workspace opens as a tab (bridge.js).
 */
final class HomeSearch extends Component
{
    public string $query = '';

    public function render(): View
    {
        $query = trim($this->query);

        return view('livewire.home-search', [
            'asked' => $query,
            'categories' => $query === '' ? null : self::find($query),
        ]);
    }

    /** @return Collection<string, Collection<int, mixed>> the results by category, leaving out a category with none */
    private static function find(string $query): Collection
    {
        return collect(Filament::getGlobalSearchProvider()?->getResults($query)?->getCategories())
            ->map(fn (iterable $results): Collection => collect($results)->values())
            ->filter(fn (Collection $results): bool => $results->isNotEmpty());
    }
}
