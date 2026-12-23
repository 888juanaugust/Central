@php($config = $this->shellConfig())
<div class="ae-workspace" wire:ignore x-data="aeWorkspace(@js($config))" x-on:keydown.escape.window="closeGroup()">
    {{ \App\Filament\Shell\Assets::script('workspace') }}
    @vite('resources/js/workspace-motion.js')
    {{-- The tab list owns its tabs by id: each stands in a box beside its close button, which is no tab and so no part of the list. --}}
    <div class="ae-tabstrip" x-ref="strip" x-on:keydown="stripKey($event)">
        <div role="tablist" aria-label="{{ __('Open screens') }}" x-bind:aria-owns="tabs.map((tab) => 'ae-tab-' + tab.id).join(' ')"></div>
        <template x-for="tab in tabs" :key="tab.id">
            <div
                class="ae-tab"
                x-bind:data-tab="tab.id"
                x-bind:class="{ 'is-active': tab.id === active && ! openGroup, 'is-pinned': tab.pinned }"
                x-bind:title="tab.title"
                x-on:auxclick="if ($event.button === 1) close(tab.id)"
            >
                <button
                    type="button"
                    class="ae-tab-btn"
                    role="tab"
                    x-bind:id="'ae-tab-' + tab.id"
                    x-bind:tabindex="tab.id === active ? 0 : -1"
                    x-bind:aria-selected="tab.id === active ? 'true' : 'false'"
                    x-on:click="activate(tab.id)"
                    x-text="tab.title"
                ></button>
                <button
                    type="button"
                    class="ae-tab-close"
                    x-show="! tab.pinned"
                    x-on:click="close(tab.id)"
                    x-bind:id="'ae-tab-close-' + tab.id"
                    x-bind:aria-label="labels.close"
                    x-bind:aria-labelledby="'ae-tab-close-' + tab.id + ' ae-tab-' + tab.id"
                >
                    <x-filament::icon icon="heroicon-m-x-mark" class="ae-tab-close-icon" />
                </button>
            </div>
        </template>
    </div>
    <div class="ae-frames">
        <template x-for="tab in tabs" :key="tab.id">
            <iframe class="ae-frame" x-bind:src="tab.src" x-bind:title="tab.title" x-bind:data-tab="tab.id" x-show="tab.id === active" x-bind:inert="openGroup !== null"></iframe>
        </template>

        {{-- A module's screens, over the frames: those stay mounted under it, so nothing typed in a tab is lost. --}}
        @foreach (\App\Filament\Shell\Menu::forUser() as $group)
            @php($id = 'ae-modmenu-'.$group['key'])
            @php($count = count($group['tiles']))
            @php($search = __('Search in :module', ['module' => $group['label']]))
            <section
                class="ae-modmenu"
                id="{{ $id }}"
                data-group="{{ $group['key'] }}"
                role="region"
                aria-labelledby="{{ $id }}-title"
                x-show="openGroup === @js($group['key'])"
                x-cloak
                x-transition:enter="ae-modmenu-enter"
                x-transition:enter-start="ae-modmenu-from"
                x-transition:enter-end="ae-modmenu-to"
                x-transition:leave="ae-modmenu-leave"
                x-transition:leave-start="ae-modmenu-to"
                x-transition:leave-end="ae-modmenu-out"
                x-on:keydown="moveFocus($event)"
            >
                <header class="ae-modmenu-head">
                    <h2 class="ae-modmenu-title" id="{{ $id }}-title">{{ $group['label'] }}</h2>
                    <span class="ae-modmenu-count">{{ $count === 1 ? __('1 screen') : __(':count screens', ['count' => $count]) }}</span>
                    <div class="ae-modmenu-search">
                        <x-filament::icon icon="heroicon-o-magnifying-glass" class="ae-modmenu-search-icon" />
                        <input
                            type="search"
                            class="ae-modmenu-filter"
                            placeholder="{{ $search }}"
                            aria-label="{{ $search }}"
                            autocomplete="off"
                            spellcheck="false"
                            x-on:input="filterTiles($el.closest('.ae-modmenu'))"
                            x-on:keydown.enter.prevent="openFirstTile($el.closest('.ae-modmenu'))"
                        >
                    </div>
                    <button type="button" class="ae-modmenu-close" x-on:click="closeGroup()" aria-label="{{ __('Close menu') }}">
                        <x-filament::icon icon="heroicon-m-x-mark" class="ae-modmenu-close-icon" />
                    </button>
                </header>
                @foreach ($group['kinds'] as $kind)
                    <div class="ae-modmenu-kind" data-kind="{{ $kind['kind'] }}">
                        <div class="ae-modmenu-kind-head">
                            <h3 class="ae-modmenu-kind-title">{{ $kind['label'] }}</h3>
                            <span class="ae-modmenu-kind-count">{{ count($kind['tiles']) }}</span>
                        </div>
                        <div class="ae-tiles">
                            @foreach ($kind['tiles'] as $tile)
                                <a href="{{ $tile['url'] }}" class="ae-tile ae-hue-{{ $tile['hue'] }}" data-key="{{ $tile['key'] }}" data-name="{{ mb_strtolower($tile['label']) }}" x-on:click.prevent="openTile($el)">
                                    <span class="ae-tile-badge"><x-filament::icon :icon="$tile['solid']" :size="\Filament\Support\Enums\IconSize::Large" class="ae-tile-icon" /></span>
                                    <span class="ae-tile-label">{{ $tile['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <p class="ae-modmenu-none" role="status" hidden>{{ __('No screen matches') }}</p>
            </section>
        @endforeach
    </div>
</div>
