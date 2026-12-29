@extends('client.site.layout')

@php use App\Client\Site\Copy; @endphp

@section('title', __('Contact'))
@section('description', __('How to reach :name: phone, WhatsApp, email, and our branches.', ['name' => Copy::shortName()]))

@section('content')

    @php
        $whatsapp = Copy::whatsapp();
        $dial = fn (?string $number): string => (string) preg_replace('/[^0-9+]/', '', (string) $number);
        // A branch shows by where it is and how to reach it, never by its name, which is the office's own.
        $places = $branches->filter(fn ($branch) => filled($branch->address) || filled($branch->phone_number) || ($branch->latitude !== null && $branch->longitude !== null));
    @endphp

    @include('client.site.partials.page-head', ['title' => __('Contact'), 'lede' => __('To open a wholesale account or to reach your branch.')])

    {{-- The company's details on a label, beside the two things a visitor comes here to do. --}}
    <section class="site-box site-box--board" aria-labelledby="details-h">
        <div class="site-in site-contact">
            <div>
                <h2 id="details-h" class="site-title">{{ __('Contact details') }}</h2>
                <dl class="site-contact__label site-paper">
                    @if (Copy::value('contact.phone'))
                        <div>
                            <dt class="site-k">{{ __('Phone') }}</dt>
                            <dd><a href="tel:{{ $dial(Copy::value('contact.phone')) }}">{{ Copy::value('contact.phone') }}</a></dd>
                        </div>
                    @endif
                    @if ($whatsapp)
                        <div>
                            <dt class="site-k">{{ __('WhatsApp') }}</dt>
                            <dd><a href="{{ $whatsapp }}" target="_blank" rel="noopener">{{ Copy::value('contact.whatsapp') }}</a></dd>
                        </div>
                    @endif
                    @if (Copy::value('contact.email'))
                        <div>
                            <dt class="site-k">{{ __('Email') }}</dt>
                            <dd><a href="mailto:{{ Copy::value('contact.email') }}">{{ Copy::value('contact.email') }}</a></dd>
                        </div>
                    @endif
                    <div>
                        <dt class="site-k">{{ __('Business hours') }}</dt>
                        <dd>{{ Copy::text('contact.hours') }}</dd>
                    </div>
                </dl>
            </div>

            <div class="site-contact__asks">
                <div>
                    <h2>{{ __('Open a wholesale account') }}</h2>
                    <p>{{ __('Send your business name, city and the parts you need. The sales team of your nearest branch gets back to you with prices and terms.') }}</p>
                    @if ($whatsapp)
                        <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="site-send site-send--board">@include('client.site.partials.whatsapp-mark'){{ __('Message us on WhatsApp') }}</a>
                    @elseif (Copy::value('contact.email'))
                        <a href="mailto:{{ Copy::value('contact.email') }}" class="site-send site-send--board">{{ __('Write to us') }}</a>
                    @endif
                </div>
                <div>
                    <h2>{{ __('Already have an account?') }}</h2>
                    <p>{{ __('Your orders, invoices and delivery notes are in the portal.') }}</p>
                    <a href="{{ route('site.sign_in') }}" class="site-link">{{ __('Sign in to your account') }}</a>
                </div>
            </div>
        </div>
    </section>

    {{-- Our branches: every customer is served by the one the admin assigned them to; stock ships from wherever it is. --}}
    @if ($places->isNotEmpty())
        <section id="cabang" class="site-box site-box--blue" aria-labelledby="branches-h">
            <div class="site-in site-serve">
                <div class="site-serve__head">
                    <h2 id="branches-h" class="site-title">{{ __('Our branches') }}</h2>
                    <p class="site-lede">{{ __('Every customer is served by one branch and its sales team; goods ship from whichever warehouse holds them.') }}</p>
                </div>
                <ul class="site-addrs">
                    @foreach ($places as $branch)
                        <li class="site-addr site-paper">
                            <span class="site-k">{{ __('Branch') }}</span>
                            @if ($branch->address)
                                <p class="site-addr__where">{{ $branch->address }}</p>
                            @endif
                            @if ($branch->phone_number || ($branch->latitude !== null && $branch->longitude !== null))
                                <p class="site-addr__reach">
                                    @if ($branch->phone_number)
                                        <a href="tel:{{ $dial($branch->phone_number) }}" class="site-link">{{ $branch->phone_number }}</a>
                                    @endif
                                    @if ($branch->latitude !== null && $branch->longitude !== null)
                                        <a href="https://www.google.com/maps?q={{ $branch->latitude }},{{ $branch->longitude }}" target="_blank" rel="noopener" class="site-link">{{ __('Map') }}@if ($branch->address ?: $branch->phone_number)<span class="site-sr">: {{ $branch->address ?: $branch->phone_number }}</span>@endif</a>
                                    @endif
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

@endsection
