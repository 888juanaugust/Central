@extends('client.site.layout')

@php
    use App\Client\Site\Copy;

    $whatsapp = Copy::whatsapp();
@endphp

@section('description', Copy::text('summary'))

@section('content')

    {{-- 1. The first carton: the menu lies over its top, a strip of tape runs down its face, and the shipping label is stuck on it. --}}
    <section class="site-box site-box--blue site-first" aria-labelledby="home-h">
        <div class="site-in">
            @include('client.site.partials.tape', ['upright' => true])
            <div class="site-face">
                <h1 id="home-h" class="site-display site-face__title">{{ Copy::text('headline') }}</h1>
                @include('client.site.partials.marks')
                @include('client.site.partials.label')
                {{-- The narrow flap right of the seam: what a carton has printed on it. --}}
                <div class="site-flap">
                    <span class="site-k">{{ __('For') }}</span>
                    <p>
                        @foreach (Copy::records('serves') as $segment)
                            <span>{{ $segment['title'] }}</span>
                        @endforeach
                    </p>
                </div>
            </div>
        </div>
        @include('client.site.partials.tape', ['class' => 'site-tape--foot'])
    </section>

    {{-- 2. The Owner's live promotions, each a poster on a hanging sheet. The groups below always show. --}}
    @if ($promos->isNotEmpty())
        <section class="site-box site-box--board" aria-labelledby="promo-h">
            <div class="site-in site-contents">
                <div class="site-contents__head">
                    <h2 id="promo-h" class="site-title">{{ __('Promotions') }}</h2>
                </div>
            </div>
            @include('client.site.partials.shelf', ['label' => __('Promotions'), 'sheet' => 'client.site.partials.promo-sheet', 'items' => $promos, 'kind' => 'promo'])
        </section>
    @endif

    {{-- 3. What is in the carton: a row of sheets from a ruled notebook, each hanging from a piece of tape; they sway when the row slides. --}}
    @if ($groups !== [])
        <section class="site-box site-box--board" aria-labelledby="groups-h">
            <div class="site-in site-contents">
                <div class="site-contents__head">
                    <h2 id="groups-h" class="site-title">{{ count($groups) > 1 ? __('What is in the carton: :count groups of spare parts.', ['count' => $groupCount]) : __('What is in the carton.') }}</h2>
                    <p class="site-lede">{{ __('From brakes to body parts, for passenger and commercial vehicles. The full list, at your own prices, is in the customer portal after sign-in.') }}</p>
                </div>
            </div>
            @include('client.site.partials.shelf', ['label' => __('Groups of spare parts'), 'sheet' => 'client.site.partials.group-sheet', 'items' => $groups, 'kind' => 'group'])
        </section>
    @endif

    {{-- 4. Who the carton is addressed to. --}}
    @include('client.site.partials.serves')

    {{-- 5. How an account opens: the three steps between interested and ordering. --}}
    @include('client.site.partials.steps')

    {{-- 6. The same carton next month: what a buyer gets in the portal. --}}
    @include('client.site.partials.portal')

    {{-- 7. Whatever the Owner wants seen, as prints taped to the board. --}}
    @includeWhen($photos->isNotEmpty(), 'client.site.partials.photos')

    {{-- 8. The questions a buyer asks before opening an account. --}}
    @includeWhen($faq !== [], 'client.site.partials.faq')

    {{-- 9. The last carton, taped across its head. --}}
    @include('client.site.partials.closing', [
        'title' => __('Open a wholesale account'),
        'lede' => __('Send your business name, city and the kind of parts you need.'),
        'signIn' => true,
    ])

@endsection
