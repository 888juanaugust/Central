{{-- A client's primary colour (config/client.php) drives the theme's accent tokens too, not only Filament's palette. --}}
@php($accent = config('client.theme.colors.primary'))
@if (is_string($accent) && preg_match('/^#[0-9a-fA-F]{6}$/', $accent))
    <style>
        :root:not(.dark) { --ae-accent: {{ $accent }}; --ae-accent-fill: {{ $accent }}; --ae-accent-strong: color-mix(in oklab, {{ $accent }} 84%, black); --ae-accent-soft: color-mix(in oklab, {{ $accent }} 12%, var(--ae-surface)); --ae-focus-ring: color-mix(in oklab, {{ $accent }} 22%, var(--ae-surface)); --ae-info-bg: var(--ae-accent-soft); --ae-info-fg: {{ $accent }}; --ae-tab-edge: color-mix(in oklab, {{ $accent }} 33%, var(--ae-surface)); --ae-shadow-btn: inset 0 1px 0 color-mix(in oklab, white 20%, transparent), 0 2px 6px color-mix(in oklab, {{ $accent }} 35%, transparent); }
        :root.dark { --ae-accent: color-mix(in oklab, {{ $accent }} 55%, white); --ae-accent-fill: {{ $accent }}; --ae-accent-strong: color-mix(in oklab, {{ $accent }} 95%, white); --ae-accent-soft: color-mix(in oklab, {{ $accent }} 25%, var(--ae-canvas)); --ae-focus-ring: color-mix(in oklab, {{ $accent }} 40%, var(--ae-canvas)); --ae-info-bg: var(--ae-accent-soft); --ae-info-fg: var(--ae-accent); --ae-tab-edge: color-mix(in oklab, {{ $accent }} 45%, var(--ae-canvas)); }
    </style>
@endif
@auth
    <script>window.aeShellConfig = @js([
        'home' => \App\Filament\Shell\Menu::path(\App\Filament\Pages\Workspace::getUrl()),
        'dashboard' => \App\Filament\Shell\Menu::path(\App\Filament\Pages\Dashboard::getUrl()),
        'login' => \App\Filament\Shell\Menu::path((string) filament()->getLoginUrl()),
        'paths' => \App\Filament\Shell\Menu::paths(),
    ]);</script>
    {{ \App\Filament\Shell\Assets::script('bridge') }}
@endauth
