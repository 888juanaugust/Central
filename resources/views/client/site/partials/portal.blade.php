{{--
    What a buyer gets after sign-in, in the order the portal puts it (CLAUDE.md, Priorities),
    beside a paper slip that pictures the reorder card: parts and quantities only, never an
    amount.
--}}
@php
    $features = [
        __('Repeat your last order'),
        __('Your free credit, always in view'),
        __('The catalogue at your own prices'),
        __('Order history with its documents'),
        __('Open invoices with their due dates'),
    ];
    $lines = [
        ['ASTRO', __('Brake master cylinder'), '12', 'PCS'],
        ['OSBORN', __('Front shock absorber'), '2', 'CTN'],
        ['SERVO', __('Front wheel bearing'), '24', 'PCS'],
        ['STAVO', __('Ignition coil'), '6', 'PCS'],
    ];
@endphp
<section class="site-box site-box--blue" aria-labelledby="portal-h">
    <div class="site-in site-again">
        <div>
            <h2 id="portal-h" class="site-title">{{ __('Next month, order the same carton without a phone call.') }}</h2>
            <p class="site-lede">{{ __('The customer portal is built for restocking: the same parts, again and again.') }}</p>
            <ul class="site-ticks">
                @foreach ($features as $feature)
                    <li>{{ $feature }}</li>
                @endforeach
            </ul>
            <a href="{{ route('site.sign_in') }}" class="site-sticker">{{ __('Sign in to the portal') }}</a>
        </div>

        <figure class="site-slip site-paper" role="img" aria-label="{{ __('A picture of the portal: the last order, ready to repeat') }}">
            <div aria-hidden="true">
                <div class="site-slip__head"><b>{{ __('Repeat your last order') }}</b><span class="site-k">{{ __('Example') }}</span></div>
                <div class="site-slip__credit"><span>{{ __('Free credit') }}</span><div class="site-slip__meter"><i></i></div><span>64%</span></div>
                @foreach ($lines as [$brand, $name, $quantity, $unit])
                    <div class="site-slip__row">
                        <div><b>{{ $name }}</b><small>{{ $brand }}</small></div>
                        <div class="site-qty"><i>&minus;</i>{{ $quantity }}<i>+</i></div>
                        <span class="site-slip__unit">{{ $unit }}</span>
                    </div>
                @endforeach
                <div class="site-slip__foot"><span class="site-send">{{ __('Order again') }}</span></div>
            </div>
        </figure>
    </div>
</section>
