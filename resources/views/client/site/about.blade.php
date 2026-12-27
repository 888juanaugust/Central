@extends('client.site.layout')

@php use App\Client\Site\Copy; @endphp

@section('title', __('About us'))
@section('description', __(':name: who we are, who we serve and how an account opens.', ['name' => Copy::shortName()]))

@section('content')

    @include('client.site.partials.page-head', ['title' => __('About us'), 'lede' => Copy::text('tagline')])

    {{-- The profile beside the company's details, which stand on a paper slip as on a carton's side. --}}
    <section class="site-box site-box--board" aria-labelledby="profile-h">
        <div class="site-in site-about">
            <div class="site-about__text">
                <h2 id="profile-h" class="site-title">{{ __('Company profile') }}</h2>
                @foreach (Copy::list('profile') as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
            </div>
            <dl class="site-facts site-paper" aria-label="{{ __('Company details') }}">
                <div><dt class="site-k">{{ __('Legal name') }}</dt><dd>{{ Copy::name() }}</dd></div>
                <div><dt class="site-k">{{ __('Entity') }}</dt><dd>{{ Copy::value('legal.entity') }}</dd></div>
                @if (Copy::value('legal.nib'))
                    <div><dt class="site-k">{{ __('NIB') }}</dt><dd>{{ Copy::value('legal.nib') }}</dd></div>
                @endif
                @if (Copy::value('legal.established'))
                    <div><dt class="site-k">{{ __('Established') }}</dt><dd>{{ Copy::value('legal.established') }}</dd></div>
                @endif
                <div><dt class="site-k">{{ __('Head office') }}</dt><dd>{{ Copy::value('contact.city') }}</dd></div>
                <div><dt class="site-k">{{ __('Brands') }}</dt><dd>{{ implode(', ', Copy::list('brands')) }}</dd></div>
            </dl>
        </div>
    </section>

    {{-- What we sell, on one ruled sheet: a group and its parts to a row. --}}
    @if ($groups !== [])
        <section class="site-box site-box--board" aria-labelledby="packing-h">
            <div class="site-in site-packing">
                <h2 id="packing-h" class="site-title">{{ __('What we sell') }}</h2>
                <ol class="site-packing__list site-paper">
                    @foreach ($groups as $i => $group)
                        <li>
                            <span class="site-packing__number" aria-hidden="true">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
                            <h3>{{ $group['name'] }}</h3>
                            <p>{{ implode(', ', $group['parts'] ?? []) }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>
    @endif

    @include('client.site.partials.serves')

    @include('client.site.partials.steps', ['heading' => __('How an account opens')])

    @include('client.site.partials.closing', [
        'title' => __('Open a wholesale account'),
        'lede' => __('Send your business name, city and the kind of parts you need.'),
        'signIn' => true,
    ])

@endsection
