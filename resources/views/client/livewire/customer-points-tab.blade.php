@php use App\Domain\Shared\Format; @endphp
<div class="ae-customer-points">
    <dl class="ae-report-figures ae-report-figures--fit ae-report-figures--stack">
        <div class="ae-report-figure">
            <dt>{{ __('Points balance') }}</dt>
            <dd @class(['ae-figure-negative' => $f['points'] < 0])>{{ Format::number($f['points']) }}</dd>
            <dd class="ae-report-figure-note">{{ $f['points'] < 0 ? __('Goods came back after their points were used. The next points fill it.') : __('Can be used in every company') }}</dd>
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Worth') }}</dt>
            <dd>{{ $f['worth'] === null ? '—' : Format::money($f['worth']) }}</dd>
            @if ($f['value'] !== null)
                <dd class="ae-report-figure-note">{{ __('1 point is worth :value', ['value' => Format::money($f['value'])]) }}</dd>
            @endif
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Next expiry') }}</dt>
            <dd>{{ $f['next'] === null ? '—' : Format::date($f['next']) }}</dd>
            @if ($f['next'] !== null)
                <dd class="ae-report-figure-note">{{ __(':points points', ['points' => Format::number($f['next_points'])]) }}</dd>
            @endif
        </div>
    </dl>

    {{ $this->table }}
</div>
