{{--
    The shipping label stuck on the first carton: who it is from (the trading name and the
    active branches, read from the system), and three things a buyer fills in. Its button is
    a link to the company's WhatsApp chat; site.js writes what was typed and chosen into the
    link as a message, in the language being read. Nothing typed is sent to or kept by the
    site: it leaves only inside the visitor's own WhatsApp message. Without the script the
    link opens the chat with no message. Nothing is chosen for the visitor. With no WhatsApp
    number set, the label keeps its From row and offers the contact page.
--}}
@php
    use App\Client\Site\Copy;

    $whatsapp = Copy::whatsapp();
    $names = $branches->pluck('name')->filter()->values()->all();
    $from = match (true) {
        $names === [] => (string) Copy::value('contact.city'),
        count($names) === 1 => __('Branch warehouse: :branch', ['branch' => $names[0]]),
        default => __('Nearest branch warehouse: :branches', ['branches' => __(':first or :last', ['first' => implode(', ', array_slice($names, 0, -1)), 'last' => end($names)])]),
    };
@endphp
<div class="site-label site-paper" id="label" role="group" aria-label="{{ $whatsapp ? __('Send a request on WhatsApp') : __('Open a wholesale account') }}" @if ($whatsapp) data-label data-wa="{{ $whatsapp }}" data-greeting="{{ __('Hello :name, I would like to open a wholesale account.', ['name' => Copy::shortName()]) }}" @endif>
    <span class="site-label__tape" aria-hidden="true"></span>
    <div class="site-label__row">
        <span class="site-k">{{ __('From') }}</span>
        <p class="site-label__from"><b>{{ Copy::shortName() }}</b>{{ $from }}</p>
    </div>
    @if ($whatsapp)
        <div class="site-label__row">
            <label class="site-k" for="label-business">{{ Copy::text('label.to') }}</label>
            <input type="text" id="label-business" name="business" maxlength="80" placeholder="{{ __('Your business name') }}" autocomplete="organization" data-line="{{ Copy::text('label.to') }}">
        </div>
        <div class="site-label__row site-label__row--two">
            <label class="site-k" for="label-city">{{ __('City') }}</label>
            <input type="text" id="label-city" name="city" maxlength="60" placeholder="{{ __('Your city') }}" autocomplete="address-level2" data-line="{{ __('City') }}">
            <div class="site-picks" role="radiogroup" aria-label="{{ __('Kind of business') }}" data-line="{{ __('Kind of business') }}">
                @foreach (Copy::records('serves') as $segment)
                    @php($kind = $segment['short'] ?? $segment['title'])
                    <label class="site-pick"><input type="radio" name="kind" value="{{ $kind }}">{{ $kind }}</label>
                @endforeach
            </div>
        </div>
        @if ($groups !== [])
            <div class="site-label__row" role="group" aria-labelledby="label-contents" data-line="{{ __('Contents') }}">
                <span class="site-k" id="label-contents">{{ __('Contents') }}</span>
                <div class="site-picks">
                    @foreach ($groups as $group)
                        <label class="site-pick"><input type="checkbox" name="needs" value="{{ $group['short'] }}">{{ $group['short'] }}</label>
                    @endforeach
                </div>
            </div>
        @endif
        <div class="site-label__row site-label__send">
            <a class="site-send" href="{{ $whatsapp }}" target="_blank" rel="noopener" data-label-send>@include('client.site.partials.whatsapp-mark'){{ __('Send on WhatsApp') }}</a>
            <p>{{ __('Prices are agreed per customer and are not shown on this site.') }}</p>
        </div>
    @else
        <div class="site-label__row site-label__send">
            <a class="site-send" href="{{ route('site.contact') }}">{{ __('Contact us') }}</a>
            <p>{{ __('Prices are agreed per customer and are not shown on this site.') }}</p>
        </div>
    @endif
</div>
