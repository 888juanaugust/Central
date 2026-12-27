{{-- The gallery: whatever the Owner wants seen, the goods, the warehouse, the team, as prints taped to the board. Captions in the language being spoken. --}}
@php use App\Client\Site\Copy; @endphp
<section class="site-box site-box--board" aria-labelledby="photos-h">
    <div class="site-in site-prints">
        <h2 id="photos-h" class="site-title">{{ __('In pictures') }}</h2>
        <ul class="site-prints__row">
            @foreach ($photos as $photo)
                <li>
                    <figure class="site-print site-paper">
                        <img src="{{ $photo->url() }}" alt="{{ Copy::pick($photo->title) }}" loading="lazy" width="800" height="600">
                        <figcaption>{{ Copy::pick($photo->title) }}</figcaption>
                    </figure>
                </li>
            @endforeach
        </ul>
    </div>
</section>
