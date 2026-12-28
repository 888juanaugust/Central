{{--
    The public site's layout: the one surface search engines see. Bilingual
    (Bahasa Indonesia by default, English from the switch in the header,
    remembered in a cookie), never a price. Every word of chrome goes
    through __(); every word about the company comes from the site's copy
    (App\Client\Site\Copy) in the language being spoken. The two legal pages
    render the whole page in Indonesian whatever the visitor chose.

    The Kardus look (docs/design/DESIGN.md, "The public site"): every page is a
    stack of parts cartons in the logo's blue. The menu lies over the page's
    first carton, so the first thing in a page's content is always a
    <section class="site-box site-box--blue site-first">. Light by default,
    dark with the system. No inline script or style: the site runs under its
    own strict content policy (SiteContentSecurityPolicy).
--}}
@php
    use App\Client\Site\Copy;

    $locale = app()->getLocale();
    $other = Copy::otherLanguage();
    // Customers know the trading name (Javaindo); the legal name stays in the schema and on the about and legal pages.
    $name = Copy::shortName();
    $title = trim($__env->yieldContent('title'));
    $description = trim($__env->yieldContent('description')) ?: Copy::text('summary');
    $menu = [
        'site.home' => __('Home'),
        'site.about' => __('About us'),
        'site.partners' => __('Partners'),
        'site.roadmap' => __('Roadmap'),
        'site.contact' => __('Contact'),
    ];
    // The roadmap is for those already looking: the footer carries it, the header stays with what a buyer needs.
    $headerMenu = array_diff_key($menu, ['site.roadmap' => true]);
    $branches = \App\Models\Company\Branch::query()->where('is_active', true)->orderBy('code')->get();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#073185">

    <title>{{ $title !== '' ? $title.' · '.$name : $name.' · '.Copy::text('tagline') }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset(config('client.theme.logo')) }}">

    <meta property="og:site_name" content="{{ $name }}">
    <meta property="og:title" content="{{ $title !== '' ? $title : $name }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:locale" content="{{ $locale === 'en' ? 'en_US' : 'id_ID' }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">

    {{--
        Organization schema from the same copy the footer prints. A data block
        the browser never executes, so the content policy has nothing to deny.
        Raw PHP tags on purpose: Blade would read schema.org's "@context" as a
        directive inside template text.
    --}}
    <script type="application/ld+json"><?php echo json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => $name,
        'legalName' => Copy::name(),
        'url' => url('/'),
        'telephone' => (string) Copy::value('contact.phone'),
        'email' => (string) Copy::value('contact.email'),
        'location' => $branches->map(fn ($b) => array_filter([
            '@type' => 'Place',
            'name' => $b->name,
            'address' => $b->address ? ['@type' => 'PostalAddress', 'streetAddress' => $b->address, 'addressCountry' => 'ID'] : null,
            'telephone' => $b->phone_number ?: null,
        ]))->values()->all(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>

    @stack('schema')

    @vite(['resources/css/site.css', 'resources/js/site.js'])
</head>
<body>

    <a href="#content" class="site-skip">{{ __('Go to the content') }}</a>

    {{-- Before the menu, so the keyboard and a screen reader meet it first; it is drawn fixed at the foot of the window. --}}
    @include('client.site.partials.cookie-notice')

    <header class="site-top">
        <nav class="site-top__nav" aria-label="{{ __('Main menu') }}">
            <a href="{{ route('site.home') }}" class="site-brand">
                @include('client.site.partials.logo-mark')
                <span>{{ $name }}</span>
            </a>

            <div class="site-top__links">
                @foreach (array_slice($headerMenu, 1, null, true) as $route => $label)
                    <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                {{-- One link, to the other language: a toggle showing the language you are reading is a button that does nothing. --}}
                <a href="{{ route('site.language', $other) }}" hreflang="{{ $other }}" aria-label="{{ strtoupper($other) }}, {{ __('Switch language') }}">{{ strtoupper($other) }}</a>
            </div>

            <div class="site-top__end">
                <a href="{{ route('site.sign_in') }}" class="site-sticker">{{ __('Sign in') }}</a>
                {{-- Under 900px the links fold into this sheet. A details element: it opens without the script, which names its state and closes it again (Escape, a click outside). --}}
                <details class="site-menu" data-site-menu>
                    <summary aria-label="{{ __('Open menu') }}" data-label-open="{{ __('Open menu') }}" data-label-close="{{ __('Close menu') }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path data-ico-open d="M4 7h16M4 12h16M4 17h16"/><path data-ico-close d="M6 6l12 12M18 6L6 18"/></svg>
                    </summary>
                    <div class="site-menu__sheet site-paper">
                        @foreach ($headerMenu as $route => $label)
                            <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
                        @endforeach
                        <a href="{{ route('site.language', $other) }}" hreflang="{{ $other }}">{{ __('Read this site in :language', ['language' => \App\Domain\Shared\Locales::names()[$other]]) }}</a>
                    </div>
                </details>
            </div>
        </nav>
    </header>

    <main id="content">
        @yield('content')
    </main>

    <footer class="site-foot">
        <div class="site-in">
            <div class="site-foot__grid">
                <div>
                    <a href="{{ route('site.home') }}" class="site-brand">
                        @include('client.site.partials.logo-mark')
                        <span>{{ $name }}</span>
                    </a>
                    <p class="site-foot__about">{{ Copy::text('summary') }}</p>
                    @if (Copy::value('legal.nib'))
                        <p class="site-foot__fine">{{ __('NIB :number', ['number' => Copy::value('legal.nib')]) }}</p>
                    @endif
                </div>
                <div>
                    <h2 class="site-k site-foot__heading">{{ __('Pages') }}</h2>
                    <ul>
                        @foreach (array_slice($menu, 1, null, true) as $route => $label)
                            <li><a href="{{ route($route) }}">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </div>
                <div>
                    <h2 class="site-k site-foot__heading">{{ __('Legal') }}</h2>
                    <ul>
                        <li><a href="{{ route('site.privacy') }}">{{ __('Privacy policy') }}</a></li>
                        <li><a href="{{ route('site.terms') }}">{{ __('Terms of sale') }}</a></li>
                    </ul>
                </div>
                <div>
                    <h2 class="site-k site-foot__heading">{{ __('Contact') }}</h2>
                    <ul>
                        <li><span>{{ Copy::value('contact.phone') }}</span></li>
                        <li><a href="mailto:{{ Copy::value('contact.email') }}">{{ Copy::value('contact.email') }}</a></li>
                        @foreach ($branches as $branch)
                            <li><span>{{ $branch->name }}</span></li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <div class="site-foot__legal">
                <p>{{ __('© :year :name. All rights reserved.', ['year' => date('Y'), 'name' => $name]) }}</p>
                <p>{{ __('Wholesale only. Prices are set per customer and never shown publicly.') }}</p>
            </div>
        </div>
    </footer>

    {{-- On the home the label has the same action and is in view at first, so the sticker starts aside; site.js brings it back past the label. --}}
    @include('client.site.partials.whatsapp', ['whatsapp' => Copy::whatsapp(), 'aside' => request()->routeIs('site.home')])

</body>
</html>
