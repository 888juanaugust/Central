{{-- The questions a buyer asks before opening an account: the heading and the way to ask on the left, the list on the right. <details> opens without a script, and the first stands open so the section shows an answer; the numbers come from the system. --}}
@php $whatsapp = \App\Client\Site\Copy::whatsapp(); @endphp
<section class="site-box site-box--board" aria-labelledby="faq-h">
    <div class="site-in site-faq">
        <div class="site-faq__head">
            <h2 id="faq-h" class="site-title">{{ __('Frequently asked questions') }}</h2>
            <p class="site-lede">{{ __('What shops and distributors ask us before they open an account.') }}</p>
            @if ($whatsapp)
                <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="site-link">{{ __('Another question? Ask us on WhatsApp') }}</a>
            @else
                <a href="{{ route('site.contact') }}" class="site-link">{{ __('Another question? Contact us') }}</a>
            @endif
        </div>
        <div class="site-faq__list">
            @foreach ($faq as $item)
                <details @if ($loop->first) open @endif>
                    <summary>
                        <span>{{ $item['question'] }}</span>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M4 12h16"/></svg>
                    </summary>
                    <p>{{ $item['answer'] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

@push('schema')
    {{-- Raw PHP tags on purpose: Blade would read schema.org's "@context" as a directive. --}}
    <script type="application/ld+json"><?php echo json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn (array $item) => [
            '@type' => 'Question',
            'name' => $item['question'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['answer']],
        ], $faq),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
@endpush
