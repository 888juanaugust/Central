@php use App\Domain\Shared\Format; @endphp
<div>
    <x-filament::section :heading="__('Customer points')">
        <x-slot name="description">
            {{ $on > 0
                ? __('The customer has :points points, besides the :on on this order.', ['points' => Format::number($balance), 'on' => Format::number($on)])
                : __('The customer has :points points.', ['points' => Format::number($balance)]) }}
            @if ($worth !== null)
                {{ __('1 point is worth :value.', ['value' => Format::money($worth)]) }}
            @endif
        </x-slot>

        <div class="ae-order-points">
            @if ($open)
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
            @else
                <div>
                    <p class="ae-order-points-text">
                        {{ match (true) {
                            $on > 0 && $by !== null => __(':points points exchanged by :name.', ['points' => Format::number($on), 'name' => $by]),
                            $on > 0 => __(':points points exchanged.', ['points' => Format::number($on)]),
                            default => __('No points on this order.'),
                        } }}
                    </p>
                    <p class="ae-order-points-text ae-order-points-text--muted">{{ $because ?? __('The customer has nothing to exchange yet.') }}</p>
                </div>
            @endif

            @if ($open || $on > 0)
                @include('client.points.totals')
            @endif
        </div>
    </x-filament::section>
</div>
