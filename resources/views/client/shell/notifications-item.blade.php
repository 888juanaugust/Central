{{--
    The reminders (the 30-day delivery watch, counts due, birthdays) open from the user menu,
    under Profile: the topbar keeps one bell, the approvals. Filament's notifications component
    still lives in the topbar, its own button hidden (theme.css), so it keeps polling and owns
    the slide-over; this item opens that slide-over and mirrors the button's unread count.
--}}
<x-filament::dropdown.list.item
    tag="button"
    icon="heroicon-o-inbox"
    class="ae-notifications-item"
    x-data="{
        count: '',
        read() {
            this.count = document.querySelector('.fi-topbar-database-notifications-btn .fi-badge')?.textContent.trim() ?? ''
        },
    }"
    x-init="read(); new MutationObserver(() => read()).observe(document.querySelector('.fi-topbar') ?? document.body, { subtree: true, childList: true, characterData: true })"
    x-on:click="close(); $dispatch('open-modal', { id: 'database-notifications' })"
>
    {{ __('Notifications') }}

    <x-slot name="badge">
        <span
            x-show="count"
            x-cloak
            x-text="count"
            {{ (new \Filament\Support\View\ComponentAttributeBag)->color(\Filament\Support\View\Components\BadgeComponent::class, 'danger')->class(['fi-badge', 'ae-notifications-count']) }}
        ></span>
    </x-slot>
</x-filament::dropdown.list.item>
