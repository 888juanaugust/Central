@php use App\Domain\Shared\Format; @endphp
<x-filament::section :heading="__('Customer points')">
    <div class="ae-order-points">
        <div>
            @if ($pays)
                <p class="ae-order-points-text">{!! __(':points points of order :orders pay :amount of this invoice.', ['points' => Format::number($points), 'orders' => $orders, 'amount' => Format::money($amount)]) !!}</p>
                <p class="ae-order-points-text ae-order-points-text--muted">{{ __('When goods are returned, their share of the points comes back.') }}</p>
            @else
                <p @class(['ae-standing', $rejected ? 'ae-standing--danger' : 'ae-standing--warning'])>
                    <x-filament::icon :icon="$rejected ? 'heroicon-m-x-circle' : 'heroicon-m-clock'" class="ae-standing-icon" />
                    <span>{{ $rejected ? __('Invoice rejected') : __("Waiting for the Owner's approval") }}</span>
                </p>
                <p class="ae-order-points-text">{!! __(':points points of order :orders are kept for this invoice.', ['points' => Format::number($points), 'orders' => $orders]) !!}</p>
                <p class="ae-order-points-text ae-order-points-text--muted">{{ $rejected ? __('They stay kept for it until it is changed or deleted.') : __('They pay the invoice as soon as the Owner approves it.') }}</p>
            @endif
        </div>

        @include('client.points.totals')
    </div>
</x-filament::section>
