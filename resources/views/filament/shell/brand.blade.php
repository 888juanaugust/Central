{{-- The company's mark: alone in a topbar, where the name stays for screen readers, or beside its name at the head of the workspace's menu. --}}
@php($named = $named ?? false)
<span @class(['ae-brand', 'is-named' => $named]) @if (! $named) role="img" aria-label="{{ $name }}" title="{{ $name }}" @endif>
    <img src="{{ asset($logo) }}" alt="" class="ae-brand-mark ae-brand-mark-light" />
    <img src="{{ asset($logoDark ?: $logo) }}" alt="" class="ae-brand-mark ae-brand-mark-dark" />
    @if ($named)
        <span class="ae-brand-name">{{ $name }}</span>
    @endif
</span>
