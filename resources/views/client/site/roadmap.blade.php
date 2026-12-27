@extends('client.site.layout')

@php use App\Client\Site\Copy; @endphp

@section('title', __('Roadmap'))
@section('description', __('What :name has built and what comes next.', ['name' => Copy::shortName()]))

@section('content')

    @include('client.site.partials.page-head', ['title' => __('Roadmap'), 'lede' => __('What we have built for our customers, and what comes next.')])

    {{-- One sheet, one row for each item, its status stamped in words: colour is never the only sign. --}}
    <section class="site-box site-box--board">
        <div class="site-in site-plan">
            <ol class="site-sheet site-paper">
                @foreach ($items as $item)
                    @php
                        [$label, $tone] = match ($item['status'] ?? 'planned') {
                            'done' => [__('Done'), 'done'],
                            'ongoing' => [__('In progress'), 'ongoing'],
                            default => [__('Planned'), 'planned'],
                        };
                    @endphp
                    <li class="site-sheet__row">
                        <span class="site-k site-tag site-tag--{{ $tone }}">{{ $label }}</span>
                        <div>
                            <h2>{{ $item['title'] }}</h2>
                            <p>{{ $item['description'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
            <p class="site-plan__note">{{ __('Dates are not promised: an item moves to Done when it works for our customers.') }}</p>
        </div>
    </section>

@endsection
