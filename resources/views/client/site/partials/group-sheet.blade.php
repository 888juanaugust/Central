{{-- One group of parts on a sheet from a ruled notebook: its drawing, its name, what is in it. --}}
<article class="site-leaf">
    <div class="site-leaf__sheet">
        <div class="site-leaf__art">
            @include('client.site.partials.group-drawing', ['drawing' => $item['drawing'] ?? '', 'class' => 'site-art', 'uid' => $uid])
        </div>
        <h3>{{ $item['name'] ?? '' }}</h3>
        @if (! empty($item['parts']))
            <ul>
                @foreach ($item['parts'] as $part)
                    <li>{{ $part }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</article>
