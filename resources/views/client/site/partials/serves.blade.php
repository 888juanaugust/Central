{{-- Who the carton is addressed to: one address slip for each kind of buyer (parts shops and distributors). --}}
@php use App\Client\Site\Copy; @endphp
<section class="site-box site-box--blue" aria-labelledby="serves-h">
    <div class="site-in site-serve">
        <div class="site-serve__head">
            <h2 id="serves-h" class="site-title">{{ __('Who we serve') }}</h2>
            <p class="site-lede">{{ __('Parts shops and distributors across Indonesia.') }}</p>
        </div>
        <ul class="site-addrs">
            @foreach (Copy::records('serves') as $segment)
                <li class="site-addr site-paper">
                    <span class="site-k">{{ Copy::text('label.to') }}</span>
                    <h3>{{ $segment['title'] }}</h3>
                    <p>{{ $segment['text'] }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
