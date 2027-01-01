{{-- The number of points to exchange on a waiting order, with its error and its limit (App\Client\Filament\Livewire\PointsField). --}}
@php use App\Domain\Shared\Format; @endphp
<form wire:submit="exchange" novalidate>
    <label class="ae-order-points-label" for="order-points-{{ $orderId }}">{{ __('Points to exchange') }}</label>
    <div class="ae-order-points-field" x-data="{}">
        <x-filament::input.wrapper :suffix="__('points')" :valid="! $errors->has('points')">
            <x-filament::input
                type="text"
                inputmode="numeric"
                autocomplete="off"
                placeholder="0"
                id="order-points-{{ $orderId }}"
                wire:model.live.debounce.400ms="points"
                x-mask:dynamic="$money($input, '{{ Format::decimalSeparator() }}', '{{ Format::thousandsSeparator() }}', 0)"
                aria-describedby="order-points-help-{{ $orderId }}"
                :aria-invalid="$errors->has('points') ? 'true' : 'false'"
            />
        </x-filament::input.wrapper>
        <x-filament::button type="submit" color="gray" wire:target="exchange">{{ __('Exchange points') }}</x-filament::button>
    </div>
    @error('points')
        <p class="ae-order-points-error" role="alert">{{ $message }}</p>
    @enderror
    <p class="ae-order-points-help" id="order-points-help-{{ $orderId }}">
        {{ __('At most :points for this order. Points leave the balance at once, and come back when the order is rejected or deleted.', ['points' => Format::number($most)]) }}
        @if ($earlier !== null)
            {{ __('The points on this order count at :value each. Exchange them again to count them at :now.', ['value' => Format::money($earlier), 'now' => Format::money($worth)]) }}
        @endif
    </p>
</form>
