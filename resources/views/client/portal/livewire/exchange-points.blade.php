@php use App\Domain\Shared\Format; @endphp
<div>
    <x-filament::section :heading="__('Your points')">
        <x-slot name="description">
            {{ $on > 0
                ? __('You have :points points, besides the :on on this order.', ['points' => Format::number($balance), 'on' => Format::number($on)])
                : __('You have :points points.', ['points' => Format::number($balance)]) }}
            @if ($worth !== null)
                {{ __('1 point is worth :value.', ['value' => Format::money($worth)]) }}
            @endif
        </x-slot>

        <div class="ae-order-points">
            @if ($open)
                @include('client.points.field')
            @elseif ($on > 0)
                <div>
                    <p class="ae-order-points-text">{{ __(':points points exchanged.', ['points' => Format::number($on)]) }}</p>
                    <p class="ae-order-points-text ae-order-points-text--muted">{{ $because }}</p>
                </div>
            @else
                <div>
                    <p class="ae-order-points-text">{{ $because ?? __('You have nothing to exchange yet.') }}</p>
                    <p class="ae-order-points-text ae-order-points-text--muted">{{ __('You earn points when an invoice is paid in full by its due date.') }}</p>
                </div>
            @endif

            @if ($open || $on > 0)
                @include('client.points.totals')
            @endif
        </div>
    </x-filament::section>
</div>
