{{-- Narrow screens only. While the drawer is open this button is out of reach behind it, so it only ever reads as closed. --}}
<button type="button" class="ae-menu-btn" x-data x-on:click="$dispatch('ae-menu-toggle')" aria-controls="ae-side" aria-expanded="false" aria-label="{{ __('Open menu') }}">
    <x-filament::icon icon="heroicon-o-bars-3" class="ae-menu-btn-icon" />
</button>
