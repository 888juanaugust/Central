{{--
    The last carton of a page, taped across its head. Its sticker goes back to the shipping
    label (on the home, or to the home's label from another page); with no WhatsApp number
    set it goes to the contact page, without the mark, and so it does where the page asks
    for it ('contact' => true): a supplier has no account to open.
--}}
@php
    $whatsapp = \App\Client\Site\Copy::whatsapp();
@endphp
<section class="site-box site-box--blue" aria-labelledby="closing-h">
    @include('client.site.partials.tape', ['class' => 'site-tape--head'])
    <div class="site-in site-closing">
        <div>
            <h2 id="closing-h" class="site-display">{{ $title }}</h2>
            <p class="site-lede">{{ $lede }}</p>
            <div class="site-closing__act">
                @if ($whatsapp && ! ($contact ?? false))
                    <a class="site-sticker site-sticker--lead" href="{{ request()->routeIs('site.home') ? '#label' : route('site.home').'#label' }}">@include('client.site.partials.whatsapp-mark'){{ __('Send on WhatsApp') }}</a>
                @else
                    <a class="site-sticker site-sticker--lead" href="{{ route('site.contact') }}">{{ __('Contact us') }}</a>
                @endif
                @if ($signIn ?? false)
                    <a href="{{ route('site.sign_in') }}" class="site-link">{{ __('Already a customer? Sign in') }}</a>
                @endif
            </div>
        </div>
        @include('client.site.partials.marks')
    </div>
</section>
