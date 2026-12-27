{{--
    The hanging row: sheets of paper, each hanging from a piece of tape, in a row that
    scrolls sideways. site.js moves it by itself, turns the arrows, counts, pauses, and
    lets the sheets sway as the row slides; without the script it is a list that scrolls
    under the finger. $label names the region, $sheet is the view of one sheet, $items
    what hangs, $kind marks the slots (group, promo). The arrows and the foot are drawn
    for two sheets or more; the script hides them while every sheet fits in the row.
--}}
@php
    $total = count($items);
@endphp
<div class="site-shelf-wrap" data-shelf-wrap>
    @if ($total > 1)
        <button class="site-shelf__btn site-shelf__btn--prev" type="button" data-prev aria-label="{{ __('Previous') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
    @endif
    <div class="site-shelf" data-shelf role="region" aria-roledescription="carousel" aria-label="{{ $label }}" tabindex="0">
        <ul class="site-shelf__track">
            @foreach ($items as $i => $item)
                <li class="site-slot" data-sheet="{{ $kind }}" aria-roledescription="slide" aria-label="{{ __(':n of :total', ['n' => $i + 1, 'total' => $total]) }}">
                    @include($sheet, ['item' => $item, 'uid' => $kind.$i, 'first' => $i === 0])
                </li>
            @endforeach
        </ul>
    </div>
    @if ($total > 1)
        <button class="site-shelf__btn site-shelf__btn--next" type="button" data-next aria-label="{{ __('Next') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
    @endif
</div>
@if ($total > 1)
    <div class="site-in site-shelf__foot" data-shelf-foot>
        <span class="site-shelf__count" data-shelf-live aria-live="off"><span data-shelf-count>1</span> / {{ $total }}</span>
        <button class="site-shelf__toggle site-k" type="button" data-shelf-toggle aria-label="{{ __('Pause the automatic sliding') }}" data-text-pause="{{ __('Pause') }}" data-text-play="{{ __('Play') }}" data-label-pause="{{ __('Pause the automatic sliding') }}" data-label-play="{{ __('Play the automatic sliding') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path data-ico-pause d="M6 4h4v16H6zM14 4h4v16h-4z"/><path data-ico-play d="M7 4l13 8-13 8z"/></svg>
            <span data-shelf-toggle-text>{{ __('Pause') }}</span>
        </button>
    </div>
@endif
