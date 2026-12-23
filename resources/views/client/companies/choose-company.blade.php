{{-- Choose company: one card per company the login may enter; the open one is marked. --}}
<x-filament-panels::page.simple>
    @php($companies = $this->companies())
    @php($openId = $this->openCompanyId())
    @php($groups = $this->groupsByCompany())

    @if ($companies->isEmpty())
        <p class="ae-choose-lead">{{ __('You are not assigned to any company yet; ask the Owner to assign you.') }}</p>
    @else
        <p class="ae-choose-lead">{{ __('Choose the company to work in. You can switch at any time from the profile menu.') }}</p>

        <ul class="ae-choose-list" role="list">
            @foreach ($companies as $company)
                <li>
                    <button
                        type="button"
                        class="ae-choose-card"
                        wire:key="company-{{ $company->id }}"
                        wire:click="choose({{ $company->id }})"
                        wire:loading.attr="disabled"
                        @if ($company->id === $openId) aria-current="true" @endif
                    >
                        <span class="ae-choose-mark" aria-hidden="true">
                            @if ($company->logo_path)
                                <img src="{{ asset('storage/'.$company->logo_path) }}" alt="">
                            @else
                                {{ mb_strtoupper(mb_substr($company->name, 0, 1)) }}
                            @endif
                        </span>
                        <span class="ae-choose-text">
                            <span class="ae-choose-name">{{ $company->name }}</span>
                            @if (filled($groups[$company->id] ?? null))
                                <span class="ae-choose-groups">{{ $groups[$company->id] }}</span>
                            @endif
                            @if ($company->id === $openId)
                                <span class="ae-choose-state">{{ __('Open now') }}</span>
                            @endif
                        </span>
                        <x-filament::icon icon="heroicon-m-chevron-right" class="ae-choose-go" />
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    <form method="post" action="{{ filament()->getLogoutUrl() }}" class="ae-choose-signout">
        @csrf
        <x-filament::link tag="button" type="submit" color="gray" icon="heroicon-m-arrow-left-on-rectangle">
            {{ __('Sign out') }}
        </x-filament::link>
    </form>
</x-filament-panels::page.simple>
