{{--
    A promotion on a hanging sheet. A promo is an Instagram post, shown whole and never
    cropped; its words stand under it as text, because the words inside an image cannot be
    translated or read out.
--}}
@php
    use App\Client\Site\Copy;
    use App\Domain\Shared\Format;

    $title = (string) Copy::pick($item->title);
    $picked = Copy::pick($item->text ?? []);
    $text = is_string($picked) ? $picked : ''; // a promo without text
    $link = $item->safeLink();
@endphp
<article class="site-leaf site-leaf--poster">
    <div class="site-leaf__sheet">
        <img class="site-leaf__poster" src="{{ $item->url() }}" alt="{{ $title }}" width="1080" height="1350" @if (! $first) loading="lazy" @endif>
        <h3>{{ $title }}</h3>
        @if ($text !== '')
            <p>{{ $text }}</p>
        @endif
        @if ($item->show_until)
            <p class="site-k site-leaf__until">{{ __('Valid until :date', ['date' => Format::date($item->show_until)]) }}</p>
        @endif
        @if ($link)
            <a href="{{ $link }}" class="site-link">{{ __('See the offer') }}</a>
        @endif
    </div>
</article>
