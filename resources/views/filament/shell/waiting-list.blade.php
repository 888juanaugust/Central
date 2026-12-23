{{-- The rows of a section or a watch, and a link to each screen they belong to. --}}
<div class="ae-wait-rows">
    @foreach ($listing['rows'] as $row)
        @include('filament.shell.waiting-row')
    @endforeach
</div>
<div class="ae-wait-screens">
    @foreach ($listing['screens'] as $screen)
        <a href="{{ $screen['url'] }}" class="ae-wait-open">
            {{ __('Open :screen', ['screen' => $screen['label']]) }}
            <x-filament::icon icon="heroicon-m-chevron-right" class="ae-wait-open-icon" />
        </a>
    @endforeach
</div>
