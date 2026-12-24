@php($count = $categories?->sum(fn ($results) => $results->count()) ?? 0)
{{--
    The results hang under the field until one is chosen, Escape, a click or the focus elsewhere. A chosen result
    empties the field, so the home is fresh when its tab is in front again. The bridge stops that click on its way
    down to the link, so it is heard on the window, before the bridge.
--}}
<div
    class="ae-home-search"
    x-data="{ open: true }"
    x-on:click.outside="open = false"
    x-on:focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) open = false"
    x-on:keydown.escape="open = false; $refs.field.focus()"
    x-on:click.capture.window="if ($event.button === 0 && ! ($event.metaKey || $event.ctrlKey || $event.shiftKey || $event.altKey) && $el.contains($event.target) && $event.target.closest('.ae-home-result')) $wire.set('query', '')"
>
    <form class="ae-home-search-form" role="search" aria-label="{{ __('Search') }}" wire:submit="$refresh" x-on:submit="open = true">
        <input
            type="search"
            class="ae-home-search-field"
            x-ref="field"
            wire:model.live.debounce.300ms="query"
            x-on:input="open = true"
            x-on:click="open = true"
            placeholder="{{ __('Search a screen, customer, invoice or item') }}"
            aria-label="{{ __('Search a screen, customer, invoice or item') }}"
            autocomplete="off"
            maxlength="1000"
        >
        <button type="submit" class="ae-home-search-btn" aria-label="{{ __('Search') }}">
            <x-filament::icon icon="heroicon-o-magnifying-glass" class="ae-home-search-icon" />
        </button>
    </form>
    <p class="fi-sr-only" role="status">{{ $categories === null ? '' : ($count > 0 ? trans_choice('filament-panels::global-search.results_count', $count, ['count' => $count]) : __('Nothing matches “:query”', ['query' => $asked])) }}</p>
    @if ($categories !== null)
        <div class="ae-home-results" x-show="open" wire:key="results">
            @forelse ($categories as $category => $results)
                <section wire:key="category-{{ $category }}">
                    <h2 class="ae-home-results-title">{{ $category }}</h2>
                    <ul>
                        @foreach ($results as $result)
                            <li wire:key="{{ $category }}-{{ $loop->index }}">
                                <a href="{{ $result->url }}" class="ae-home-result">
                                    <span class="ae-home-result-title">{{ $result->title }}</span>
                                    @if ($result->details !== [])
                                        <span class="ae-home-result-details">
                                            @foreach ($result->details as $label => $value)
                                                <span>{{ is_string($label) ? $label.': ' : '' }}{{ $value }}</span>
                                            @endforeach
                                        </span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <p class="ae-home-results-none">{{ __('Nothing matches “:query”', ['query' => $asked]) }}</p>
            @endforelse
        </div>
    @endif
</div>
