{{--
    Where the buyer is, on the bar: home, the section and the page or document. Drawn when the page is loaded, which a
    move without a full reload does too; wire:ignore keeps a later update of the top bar, which is not the page's own
    request, from blanking it.
--}}
@php($parts = \App\Client\Portal\Shell\Crumb::parts())
@php($home = \App\Client\Portal\Filament\Pages\Home::getNavigationLabel())
@php($atHome = request()->route()?->getControllerClass() === \App\Client\Portal\Filament\Pages\Home::class)
<nav class="ae-crumb" aria-label="{{ __('Where you are') }}" wire:ignore>
    <ol class="ae-crumb-list">
        <li class="ae-crumb-part">
            <a {{ \Filament\Support\generate_href_html(filament()->getHomeUrl()) }} class="ae-crumb-home" aria-label="{{ $home }}" @if ($atHome) aria-current="page" @endif>
                <x-filament::icon icon="heroicon-m-home" class="ae-crumb-home-icon" />
                @if ($atHome)
                    <span class="ae-crumb-home-name">{{ $home }}</span>
                @endif
            </a>
        </li>
        @foreach ($parts as $part)
            <li @class(['ae-crumb-part', 'is-last' => $loop->last])>
                <x-filament::icon icon="heroicon-m-chevron-right" class="ae-crumb-chevron" />
                @if ($part['url'] !== null)
                    <a {{ \Filament\Support\generate_href_html($part['url']) }}>{{ $part['label'] }}</a>
                @else
                    <span class="ae-crumb-screen" aria-current="page" title="{{ $part['label'] }}">{{ $part['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
