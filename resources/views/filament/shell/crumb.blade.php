{{--
    The breadcrumb in the bar: home, the module and the screen of the tab in front. It only follows the workspace's
    ae-shell event, and theme.css shows it on the workspace alone. One part at a time is the current page: home while
    the dashboard is in front, and then the icon has its name beside it, else the screen's name (or, off the menu, the
    tab's title).
--}}
<nav
    class="ae-crumb"
    aria-label="{{ __('Where you are') }}"
    wire:ignore
    x-data="{ home: true, openGroup: null, group: null, groupLabel: null, screen: '' }"
    x-on:ae-shell.window="
        home = $event.detail.home
        openGroup = $event.detail.openGroup
        group = $event.detail.crumb.group
        groupLabel = $event.detail.crumb.groupLabel
        screen = $event.detail.crumb.screen
    "
>
    <ol class="ae-crumb-list">
        <li class="ae-crumb-part">
            <button type="button" class="ae-crumb-home" aria-label="{{ __('Dashboard') }}" aria-current="page" x-bind:aria-current="home ? 'page' : null" x-on:click="window.aeShell?.home()">
                <x-filament::icon icon="heroicon-m-home" class="ae-crumb-home-icon" />
                <span class="ae-crumb-home-name" x-show="home">{{ __('Dashboard') }}</span>
            </button>
        </li>
        <li class="ae-crumb-part" x-show="! home && group !== null" x-cloak>
            <x-filament::icon icon="heroicon-m-chevron-right" class="ae-crumb-chevron" />
            <button
                type="button"
                class="ae-crumb-group"
                x-bind:aria-controls="group === null ? null : 'ae-modmenu-' + group"
                x-bind:aria-expanded="openGroup === group ? 'true' : 'false'"
                x-on:click="window.aeShell?.group(group)"
                x-text="groupLabel"
            ></button>
        </li>
        <li class="ae-crumb-part is-last" x-show="! home" x-cloak>
            <x-filament::icon icon="heroicon-m-chevron-right" class="ae-crumb-chevron" />
            <span class="ae-crumb-screen" x-bind:aria-current="home ? null : 'page'" x-bind:title="screen" x-text="screen"></span>
        </li>
    </ol>
</nav>
