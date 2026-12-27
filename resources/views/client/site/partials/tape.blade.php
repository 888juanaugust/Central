{{--
    A strip of packing tape across a seam, the trading name printed along it. Decoration:
    hidden from a screen reader, which has the name in the menu already. $class places it
    (site-tape--foot, site-tape--head); $upright draws the strip that runs down a face.
--}}
@php
    $print = [\App\Client\Site\Copy::shortName(), __('Wholesale only')];
@endphp
<div class="{{ empty($upright) ? 'site-tape '.($class ?? '') : 'site-tape-v' }}" aria-hidden="true">
    @for ($i = 0; $i < 10; $i++)
        <span>{{ $print[0] }}</span><span>{{ $print[1] }}</span>
    @endfor
</div>
