{{--
    At the menu's foot: fold it to icons and back, through Filament's own sidebar store, which keeps the choice. The
    name stays the same in both states, as aria-pressed asks; only the tooltip says what a click does next.
--}}
<div class="ae-side-foot">
    <button
        type="button"
        class="ae-side-fold"
        aria-pressed="false"
        x-data="filamentSidebarTooltip"
        x-tooltip="getTooltip({ content: @js(__('Expand menu')), allowHTML: false })"
        x-bind:aria-pressed="$store.sidebar.isOpen ? 'false' : 'true'"
        x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()"
    >
        <x-filament::icon icon="heroicon-o-chevron-double-left" class="ae-side-icon" />
        <span class="ae-side-name">{{ __('Collapse menu') }}</span>
    </button>
</div>
