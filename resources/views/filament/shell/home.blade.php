{{-- The home (DESIGN.md, page type D): it fills its frame in two columns, the main one centred, the waiting one at its right. --}}
<x-filament-panels::page>
    {{-- The waiting column says how much waits per screen; the shortcut tiles read it from here. --}}
    <div class="ae-home" x-data="{ counts: {} }" x-on:ae-counts.window="counts = $event.detail.counts">
        <div class="ae-home-main">
            <h1 class="ae-home-title">{{ $greeting }}</h1>
            @livewire(\App\Livewire\HomeSearch::class)
            @if ($shortcuts !== [])
                <nav class="ae-shortcuts" aria-label="{{ __('Shortcuts') }}">
                    @foreach ($shortcuts as $tile)
                        @include('filament.shell.tile', ['inMenu' => false])
                    @endforeach
                </nav>
            @endif
            {{-- The panel's widgets, each under its own canView(): the company figures. --}}
            <div class="ae-home-figures">{{ $this->content }}</div>
        </div>
        {{-- Loaded as soon as the page stands, also while its tab is hidden or the column is under the fold: the tiles wait for its counts. --}}
        @livewire(\App\Livewire\WaitingColumn::class, ['lazy' => 'on-load'])
    </div>
</x-filament-panels::page>
