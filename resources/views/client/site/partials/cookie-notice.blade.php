{{--
    The cookie notice, a paper slip: honest about what it is. The site sets technical
    cookies only, so there is nothing to refuse and the one control is "Understood".
    Hidden until site.js has checked the browser's local storage (never a cookie, which
    would itself need naming); it never flashes for somebody who has seen it.
--}}
<div class="site-notice" data-site-notice hidden role="region" aria-label="{{ __('Cookie notice') }}">
    <div class="site-notice__text">
        <p class="site-k site-notice__title">{{ __('Only technical cookies') }}</p>
        {{-- Two sentences: a small phone shows the second alone, and the privacy policy says the first in full. --}}
        <p class="site-notice__body"><span class="site-notice__what">{{ __('This site sets only what it needs to work: your session, protection against forged forms, and the language you choose.') }}</span> {{ __('No tracking and no advertising.') }}</p>
    </div>
    <div class="site-notice__actions">
        <a href="{{ route('site.privacy') }}" class="site-link">{{ __('Privacy policy') }}</a>
        <button type="button" class="site-send" data-site-notice-close>{{ __('Understood') }}</button>
    </div>
</div>
