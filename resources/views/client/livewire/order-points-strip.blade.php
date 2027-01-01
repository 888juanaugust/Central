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
                @include('client.points.field')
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
