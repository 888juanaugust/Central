{{--
    Every render, the first included, sends ae-counts: it goes on to the workspace, for the tiles of the modules'
    views, and marks when the column was last loaded. When the dashboard tab is shown again a minute or more later,
    the column asks anew.
--}}
<section
    class="ae-wait"
    aria-labelledby="ae-wait-title"
    x-data="{ loaded: Date.now() }"
    x-on:ae-counts.window="loaded = Date.now(); if (window.parent !== window) window.parent.aeShell?.counts($event.detail.counts)"
    x-on:ae-tab-shown.window="if (Date.now() - loaded > 60000) { loaded = Date.now(); $wire.$refresh() }"
>
    <h2 class="ae-wait-title" id="ae-wait-title">
        {{ __('Waiting for you') }}
        @if ($total > 0)
            <span class="ae-wait-total">{{ $total }}</span>
        @endif
    </h2>
    @if ($selected === null)
        <p class="ae-wait-none">{{ __('Nothing waits for you') }}</p>
    @else
        {{-- The arrow keys move the focus between the tabs; Enter or Space shows the section, which takes a round trip. --}}
        <div
            class="ae-wait-tabs"
            role="tablist"
            aria-labelledby="ae-wait-title"
            x-on:keydown="
                const tabs = [...$el.querySelectorAll('[role=tab]')]
                const at = tabs.indexOf($event.target)
                const to = { ArrowRight: at + 1, ArrowLeft: at - 1, Home: 0, End: tabs.length - 1 }[$event.key]
                if (at >= 0 && to !== undefined) { $event.preventDefault(); tabs.at(to % tabs.length).focus() }
            "
        >
            @foreach ($sections as $section)
                @php($isSelected = $section['key'] === $selected['key'])
                <button
                    type="button"
                    role="tab"
                    class="ae-wait-tab"
                    id="ae-wait-tab-{{ $section['key'] }}"
                    aria-selected="{{ $isSelected ? 'true' : 'false' }}"
                    aria-controls="ae-wait-panel"
                    tabindex="{{ $isSelected ? 0 : -1 }}"
                    wire:key="tab-{{ $section['key'] }}"
                    wire:click="select(@js($section['key']))"
                >{{ $section['label'] }} <span class="ae-wait-tab-count">{{ $section['count'] }}</span></button>
            @endforeach
        </div>
        <div class="ae-wait-panel" id="ae-wait-panel" role="tabpanel" aria-labelledby="ae-wait-tab-{{ $selected['key'] }}" wire:key="panel-{{ $selected['key'] }}">
            @include('filament.shell.waiting-list', ['listing' => $selected])
        </div>
    @endif
    @foreach ($watches as $watch)
        <section class="ae-wait-watch" aria-labelledby="ae-wait-watch-{{ $watch['key'] }}" wire:key="watch-{{ $watch['key'] }}">
            <h3 class="ae-wait-watch-title" id="ae-wait-watch-{{ $watch['key'] }}">{{ $watch['label'] }}</h3>
            @include('filament.shell.waiting-list', ['listing' => $watch])
        </section>
    @endforeach
</section>
