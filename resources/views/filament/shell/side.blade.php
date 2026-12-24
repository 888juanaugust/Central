@php([$foot, $modules] = collect(\App\Filament\Shell\Menu::forUser())->partition(fn (array $group): bool => $group['key'] === \App\Filament\Modul::Settings->value))
{{-- The fold is read before the first paint, so a folded menu never flashes open. --}}
<script>
    try {
        document.documentElement.classList.toggle('ae-side-folded', window.localStorage.getItem('ae.side.folded') === '1');
    } catch (error) {
        // Storage refused: the menu starts open.
    }
</script>
{{ \App\Filament\Shell\Assets::script('side') }}
<div
    x-data="aeSide()"
    x-on:keydown.escape.window.capture="escape($event)"
    x-on:ae-shell.window="follow($event.detail)"
    x-on:ae-menu-toggle.window="openDrawer()"
>
    <div class="ae-side-shade" x-bind:class="{ 'is-open': drawer }" x-on:click="dismissDrawer()"></div>
    <nav
        id="ae-side"
        class="ae-side"
        aria-label="{{ __('Modules') }}"
        x-ref="menu"
        x-bind:class="{ 'is-open': drawer }"
        x-bind:inert="narrow && ! drawer"
        x-trap.noreturn="drawer"
        x-on:pointerover="tipFor($event)"
        x-on:focusin="tipFor($event)"
        x-on:pointerleave="hideTip()"
        x-on:focusout="hideTip($event)"
    >
        <div class="ae-side-brand">
            {{ \App\Providers\Filament\AdminPanelProvider::brand(\App\Providers\Filament\AdminPanelProvider::brandName(), named: true) }}
            <button type="button" class="ae-side-close" x-on:click="dismissDrawer()" aria-label="{{ __('Close menu') }}">
                <x-filament::icon icon="heroicon-m-x-mark" class="ae-side-close-icon" />
            </button>
        </div>
        <div class="ae-side-list">
            <button
                type="button"
                class="ae-side-row"
                data-home
                data-tip="{{ __('Dashboard') }}"
                x-bind:class="{ 'is-active': isHome() }"
                x-bind:aria-current="isHome() ? 'true' : null"
                x-on:click="home()"
            >
                <x-filament::icon icon="heroicon-o-home" class="ae-side-icon" />
                <span class="ae-side-name">{{ __('Dashboard') }}</span>
            </button>
            <span class="ae-side-rule" aria-hidden="true"></span>
            @foreach ($modules as $group)
                @include('filament.shell.side-row')
            @endforeach
        </div>
        <div class="ae-side-foot">
            @foreach ($foot as $group)
                @include('filament.shell.side-row')
            @endforeach
            {{-- The name stays the same in both states, as aria-pressed asks; only the tooltip says what a click does next. --}}
            <button type="button" class="ae-side-row ae-side-fold" data-tip="{{ __('Expand menu') }}" aria-pressed="false" x-bind:aria-pressed="folded ? 'true' : 'false'" x-on:click="fold()">
                <x-filament::icon icon="heroicon-o-chevron-double-left" class="ae-side-icon" />
                <span class="ae-side-name">{{ __('Collapse menu') }}</span>
            </button>
        </div>
    </nav>
    {{-- The rows carry their names; this bubble only shows them to the eye while the menu is folded. --}}
    <span class="ae-tt" x-ref="tip" aria-hidden="true" data-show="false"><span class="ae-tt-text"></span></span>
</div>
