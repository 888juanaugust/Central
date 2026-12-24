{{-- The column's place while it loads: its heading, and rows of the height the real ones have. --}}
<section class="ae-wait" aria-labelledby="ae-wait-title" aria-busy="true">
    <h2 class="ae-wait-title" id="ae-wait-title">{{ __('Waiting for you') }}</h2>
    <div class="ae-wait-skeleton" aria-hidden="true">
        @for ($i = 0; $i < 4; $i++)
            <div class="ae-wait-skeleton-row"><span></span><span></span></div>
        @endfor
    </div>
</section>
