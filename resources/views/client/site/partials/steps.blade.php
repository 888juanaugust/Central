{{-- How an account opens. The steps stand on one line: their order is the point. --}}
@php use App\Client\Site\Copy; @endphp
<section class="site-box site-box--board" aria-labelledby="steps-h">
    <div class="site-in site-how">
        <h2 id="steps-h" class="site-title">{{ $heading ?? __('Become a customer in three steps') }}</h2>
        <ol class="site-steps">
            @foreach (Copy::records('steps') as $i => $step)
                <li>
                    <span class="site-steps__number" aria-hidden="true">{{ $i + 1 }}</span>
                    <h3>{{ $step['title'] }}</h3>
                    <p>{{ $step['text'] }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>
