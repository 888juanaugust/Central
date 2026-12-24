{{-- A module's row in the left menu (filament.shell.side): opens the module's screens, or closes them again. --}}
<button
    type="button"
    class="ae-side-row"
    data-group-btn="{{ $group['key'] }}"
    data-tip="{{ $group['label'] }}"
    aria-controls="ae-modmenu-{{ $group['key'] }}"
    aria-expanded="false"
    x-bind:aria-expanded="openGroup === @js($group['key']) ? 'true' : 'false'"
    x-bind:aria-current="isActive(@js($group['key'])) ? 'true' : null"
    x-bind:class="{ 'is-active': isActive(@js($group['key'])) }"
    x-on:click="toggle(@js($group['key']))"
>
    <x-filament::icon :icon="$group['icon']" class="ae-side-icon" />
    <span class="ae-side-name">{{ $group['label'] }}</span>
</button>
