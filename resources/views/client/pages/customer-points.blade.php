@php
    use App\Client\Domain\Points\PointSettings;
    use App\Domain\Shared\Format;
    $f = $this->figures();
    $history = $this->settingsHistory();
@endphp
<x-filament-panels::page>
    <dl class="ae-report-figures ae-report-figures--fit ae-report-figures--stack">
        <div class="ae-report-figure">
            <dt>{{ __('Unused points') }}</dt>
            <dd>{{ Format::number($f['points']) }}</dd>
            <dd class="ae-report-figure-note">{{ __(':n customers', ['n' => Format::number($f['customers'])]) }}</dd>
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Worth') }}</dt>
            <dd>{{ Format::money($f['worth']) }}</dd>
            <dd class="ae-report-figure-note">{{ __('Discount customers can still use') }}</dd>
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Ends within :n days', ['n' => $this::SOON]) }}</dt>
            <dd>{{ Format::number($f['soon']) }}</dd>
            <dd class="ae-report-figure-note">{{ __('Worth :worth, :n customers', ['worth' => Format::money($f['soon_worth']), 'n' => Format::number($f['soon_customers'])]) }}</dd>
        </div>
    </dl>

    {{ $this->table }}

    @if ($history->isNotEmpty())
        <section class="ae-chart ae-chart--wide" aria-labelledby="points-settings-title">
            <header class="ae-chart-head">
                <h2 class="ae-chart-title" id="points-settings-title">{{ __('Settings history') }}</h2>
                <p class="ae-chart-caption">{{ __('Only the Owner sees this.') }}</p>
            </header>
            <div class="ae-table-scroll" role="region" aria-labelledby="points-settings-title" tabindex="0">
                <table class="ae-chart-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('In force from') }}</th>
                            <th scope="col">{{ __('Points') }}</th>
                            <th scope="col" class="ae-num">{{ __('Purchases for one point') }}</th>
                            <th scope="col" class="ae-num">{{ __('One point is worth') }}</th>
                            <th scope="col" class="ae-num">{{ __('Taken back on a return') }}</th>
                            <th scope="col" class="ae-num">{{ __('Points last') }}</th>
                            <th scope="col">{{ __('Changed by') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($history as ['setting' => $setting, 'state' => $state])
                            <tr>
                                <td>
                                    {{ Format::date($setting->starts_on) }}
                                    <x-filament::badge :color="match ($state) { PointSettings::PLANNED => 'info', PointSettings::IN_FORCE => 'success', default => 'gray' }">{{ Format::code($state, 'point_settings') }}</x-filament::badge>
                                </td>
                                <td>{{ $setting->enabled ? __('Active') : __('Inactive') }}</td>
                                <td class="ae-num">{{ $setting->purchase_per_point === null ? '—' : Format::money($setting->purchase_per_point) }}</td>
                                <td class="ae-num">{{ $setting->value_per_point === null ? '—' : Format::money($setting->value_per_point) }}</td>
                                <td class="ae-num">{{ $setting->return_percent }}%</td>
                                <td class="ae-num">{{ __(':n months', ['n' => $setting->months]) }}</td>
                                <td>{{ $setting->creator?->name ?? '—' }}, {{ Format::date($setting->created_at) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-filament-panels::page>
