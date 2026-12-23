{{--
    A screen as a tile: in a module's view ($inMenu), where the filter reads its name and the click closes the view,
    and among the home's shortcuts, where it is a plain link the bridge opens as a tab. The count of what waits on
    the screen comes from "counts" of the Alpine scope the tile stands in.
--}}
@php($key = \Illuminate\Support\Js::from($tile['key']))
<a href="{{ $tile['url'] }}" class="ae-tile ae-hue-{{ $tile['hue'] }}" data-key="{{ $tile['key'] }}" @if ($inMenu) data-name="{{ mb_strtolower($tile['label']) }}" x-on:click.prevent="openTile($el)" @endif>
    <span class="ae-tile-badge"><x-filament::icon :icon="$tile['solid']" :size="\Filament\Support\Enums\IconSize::Large" class="ae-tile-icon" /></span>
    <span class="ae-tile-label">{{ $tile['label'] }}</span>
    <template x-if="counts[{{ $key }}] > 0">
        <span class="ae-tile-count">
            <span aria-hidden="true" x-text="counts[{{ $key }}] > 99 ? '99+' : counts[{{ $key }}]"></span>
            <span class="fi-sr-only" x-text="@js(__(':count waiting')).replace(':count', counts[{{ $key }}])"></span>
        </span>
    </template>
</a>
