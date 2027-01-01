@php use App\Domain\Shared\Format; @endphp
<x-filament-widgets::widget>
    <x-filament::section>
        <div class="ae-points-line">
            <x-filament::icon icon="heroicon-o-star" class="ae-points-line-icon" />
            <div class="ae-points-line-text">
                <p class="ae-points-line-balance">{{ __('Your points: :points', ['points' => Format::number($points)]) }}</p>
                <p class="ae-points-line-note">{{ $says }}</p>
            </div>
            <x-filament::link :href="$url" icon="heroicon-m-chevron-right" icon-position="after">{{ __('See your points') }}</x-filament::link>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
