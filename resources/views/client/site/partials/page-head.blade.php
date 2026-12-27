{{--
    The short first carton of an inner page: the menu lies over its top, then the page's
    name, a sentence, a fine line (the legal pages' date), the handling marks, and tape
    across its foot.
--}}
<section class="site-box site-box--blue site-first site-head">
    <div class="site-in site-head__in">
        <div class="site-head__words">
            <h1 class="site-display">{{ $title }}</h1>
            @if (! empty($lede))
                <p class="site-lede">{{ $lede }}</p>
            @endif
            @if (! empty($fine))
                <p class="site-k site-head__fine">{{ $fine }}</p>
            @endif
        </div>
        @include('client.site.partials.marks')
    </div>
    @include('client.site.partials.tape', ['class' => 'site-tape--foot'])
</section>
