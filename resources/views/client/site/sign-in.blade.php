@extends('client.site.layout')

@php use App\Client\Site\Copy; @endphp

@section('title', __('Sign in'))
@section('description', __('Sign in to the :name customer portal or the staff panel.', ['name' => Copy::shortName()]))

@section('content')

    {{-- Two doors, not one form that guesses: staff and buyers sign in on different guards against different tables. --}}
    @include('client.site.partials.page-head', ['title' => __('Sign in'), 'lede' => __('Choose the door that is yours.')])

    <section class="site-box site-box--board">
        <div class="site-in site-entry">
            <div class="site-doors">
                {{-- The customers' door is the carton itself; the staff's a paper slip beside it. --}}
                <a href="{{ $portalLogin }}" class="site-door site-door--carton">
                    <span class="site-k">{{ __('Customers') }}</span>
                    <h2>{{ __('Customer portal') }}</h2>
                    <p>{{ __('Repeat orders, your prices, free credit, invoices and delivery notes.') }}</p>
                    <span class="site-door__go">{{ __('Sign in as a customer') }} @include('client.site.partials.arrow')</span>
                </a>
                <a href="{{ $adminLogin }}" class="site-door site-paper">
                    <span class="site-k">{{ __('Staff') }}</span>
                    <h2>{{ __('Staff panel') }}</h2>
                    <p>{{ __('Orders, stock, invoices, collections and the books.') }}</p>
                    <span class="site-door__go">{{ __('Sign in as staff') }} @include('client.site.partials.arrow')</span>
                </a>
            </div>

            <p class="site-entry__note">{{ __('No account yet?') }} <a href="{{ route('site.contact') }}" class="site-link">{{ __('Contact us') }}</a> {{ __('to open one; there is no self-registration.') }}</p>
        </div>
    </section>

@endsection
