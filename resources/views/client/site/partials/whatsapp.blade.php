{{-- The floating way to ask a question, on every page: a paper sticker with the green mark; gone when no WhatsApp number is set. --}}
@if ($whatsapp)
    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="site-whatsapp" @if ($aside ?? false) data-aside @endif aria-label="{{ __('Chat with us on WhatsApp') }}">
        @include('client.site.partials.whatsapp-mark')
        <span class="site-whatsapp__label">{{ __('WhatsApp') }}</span>
    </a>
@endif
