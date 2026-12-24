@php($money = fn (int $amount) => \App\Domain\Shared\Format::money($amount))
<div class="ae-customer-credit">
    @php($standing = [
        'frozen' => [__('Frozen: no new transactions'), 'ae-standing--danger', 'heroicon-o-no-symbol'],
        'over' => [__('Over its credit limit'), 'ae-standing--danger', 'heroicon-o-exclamation-triangle'],
        'notice' => [__('Notice: an invoice is past the notice days'), 'ae-standing--warning', 'heroicon-o-bell-alert'],
        'good' => [__('In good standing'), 'ae-standing--good', 'heroicon-o-check-circle'],
    ][$f['standing']])
    <p class="ae-standing {{ $standing[1] }}">
        <x-filament::icon :icon="$standing[2]" class="ae-standing-icon" />
        <span>{{ $standing[0] }}</span>
    </p>

    <dl class="ae-report-figures ae-report-figures--fit">
        <div class="ae-report-figure">
            <dt>{{ __('Credit limit') }}</dt>
            <dd>{{ $f['limit'] === null ? __('No limit') : $money($f['limit']) }}</dd>
            @if ($f['shared'])
                <dd class="ae-report-figure-note">{{ __('Shared with :name', ['name' => $f['shared']]) }}</dd>
            @endif
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Open receivables') }}</dt>
            <dd>{{ $money($f['owed']) }}</dd>
            @if ($f['elsewhere'] !== [])
                <dd class="ae-report-figure-note">{{ collect($f['elsewhere'])->map(fn (int $amount, $company) => __(':amount at :company', ['amount' => $money($amount), 'company' => (string) $company]))->implode(', ') }}</dd>
            @endif
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Orders not yet invoiced') }}</dt>
            <dd>{{ $money($f['orders']) }}</dd>
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Credit left') }}</dt>
            <dd @class(['ae-figure-negative' => $f['left'] !== null && $f['left'] < 0])>{{ $f['left'] === null ? __('No limit') : $money($f['left']) }}</dd>
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Oldest unpaid invoice') }}</dt>
            <dd>{{ $f['oldest'] > 0 ? __(':n days', ['n' => $f['oldest']]) : '—' }}</dd>
            @if ($f['notice'] > 0 && $f['freeze'] > 0)
                <dd class="ae-report-figure-note">{{ __('Notice after :notice days, frozen after :freeze days.', ['notice' => $f['notice'], 'freeze' => $f['freeze']]) }}</dd>
            @endif
        </div>
    </dl>
</div>
