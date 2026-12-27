@extends('client.site.layout')

@php
    use App\Client\Site\Copy;

    // A partner's tile: the first letters of its first two words, until partners carry logos.
    $initials = fn (string $name): string => collect(preg_split('/\s+/u', trim($name)))
        ->filter(fn (string $word): bool => preg_match('/^\p{L}/u', $word) === 1)
        ->take(2)
        ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
        ->implode('');
@endphp

@section('title', __('Partners'))
@section('description', __('The suppliers, distributors and logistics partners :name works with.', ['name' => Copy::shortName()]))

@section('content')

    @include('client.site.partials.page-head', ['title' => __('Partners'), 'lede' => __('The companies we build our supply and our reach with.')])

    {{-- Each partner on a paper slip, stamped with its initials until partners carry logos. --}}
    <section class="site-box site-box--board">
        <div class="site-in site-partners">
            <ul class="site-partners__list">
                @forelse ($partners as $partner)
                    <li class="site-partner site-paper">
                        <span class="site-partner__stamp" aria-hidden="true">{{ $initials($partner['name']) }}</span>
                        <h2>{{ $partner['name'] }}</h2>
                        <p>{{ $partner['description'] }}</p>
                        <p class="site-k site-partner__meta">
                            <span>{{ $partner['field'] }}</span>
                            @if (! empty($partner['country']))
                                <span>{{ $partner['country'] }}</span>
                            @endif
                            @if (! empty($partner['since']))
                                <span>{{ __('Since :year', ['year' => $partner['since']]) }}</span>
                            @endif
                        </p>
                    </li>
                @empty
                    <li class="site-partners__empty">{{ __('No partners listed yet.') }}</li>
                @endforelse
            </ul>
        </div>
    </section>

    @include('client.site.partials.closing', [
        'title' => __('Work with us'),
        'lede' => __('Suppliers and regional distributors who want to carry or supply our brands are welcome to get in touch.'),
        'contact' => true,
    ])

@endsection
