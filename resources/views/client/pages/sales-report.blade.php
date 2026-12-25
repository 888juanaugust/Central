<x-filament-panels::page>
    {{ $this->form }}

    @php($r = $this->report)
    @php($quantity = $this->measure() === 'quantity')
    @php($whole = $quantity ? array_sum(array_map(fn ($m) => (float) $m['quantity'], $r['months'])) : (float) $r['totals']['amount'])
    @php($measureName = $quantity ? __('Quantity, in base units') : __('Net value, before VAT'))

    <p class="ae-report-note">
        {{ __('Sales invoices in the period, before VAT; returns are not deducted.') }}
        @if ($this->ownOnly())
            <strong>{{ __('Your customers only.') }}</strong>
        @endif
    </p>

    <dl class="ae-report-figures">
        <div class="ae-report-figure">
            <dt>{{ __('Net sales') }}</dt>
            <dd>{{ \App\Domain\Shared\Format::rupiah($r['totals']['amount']) }}</dd>
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Invoices') }}</dt>
            <dd>{{ \App\Domain\Shared\Format::number($r['totals']['invoices']) }}</dd>
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Customers') }}</dt>
            <dd>{{ \App\Domain\Shared\Format::number($r['totals']['customers']) }}</dd>
        </div>
        <div class="ae-report-figure">
            <dt>{{ __('Items sold') }}</dt>
            <dd>{{ \App\Domain\Shared\Format::number($r['totals']['items']) }}</dd>
        </div>
    </dl>

    <div class="ae-report-grid">
        @php($peak = $this->peak($r['months']) ?: 1)
        <section class="ae-chart ae-chart--wide" aria-labelledby="sales-months-title">
            <header class="ae-chart-head">
                <h3 class="ae-chart-title" id="sales-months-title">{{ __('Sales by month') }}</h3>
                <p class="ae-chart-caption">{{ $measureName }}</p>
            </header>
            @if ($whole <= 0)
                <p class="ae-chart-empty">{{ __('Nothing sold in this period.') }}</p>
            @else
                @php($top = collect($r['months'])->sortByDesc(fn ($m) => $this->figure($m))->keys()->first())
                <ol class="ae-vbars">
                    @foreach ($r['months'] as $i => $month)
                        <li class="ae-vbar" tabindex="0" aria-label="{{ $month['label'] }}: {{ $this->shown($month) }}">
                            <span class="ae-vbar-plot">
                                @if ($i === $top)
                                    <span class="ae-vbar-peak">{{ $this->shown($month) }}</span>
                                @endif
                                <span class="ae-vbar-fill" style="height: {{ $this->figure($month) > 0 ? max(1, round($this->figure($month) / $peak * 100, 1)) : 0 }}%"></span>
                            </span>
                            <span class="ae-vbar-label">{{ $month['label'] }}</span>
                            <span class="ae-chart-tip" role="tooltip">
                                <strong>{{ $month['label'] }}</strong>
                                <span>{{ __('Net value') }}: {{ \App\Domain\Shared\Format::money((int) $month['amount']) }}</span>
                                <span>{{ __('Quantity') }}: {{ \App\Domain\Shared\Format::quantity($month['quantity']) }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
                <details class="ae-chart-data">
                    <summary>{{ __('Show as table') }}</summary>
                    <table class="ae-chart-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Month') }}</th>
                                <th scope="col" class="ae-num">{{ __('Quantity') }}</th>
                                <th scope="col" class="ae-num">{{ __('Net value') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($r['months'] as $month)
                                <tr>
                                    <td>{{ $month['label'] }}</td>
                                    <td class="ae-num">{{ \App\Domain\Shared\Format::quantity($month['quantity']) }}</td>
                                    <td class="ae-num">{{ \App\Domain\Shared\Format::money((int) $month['amount']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @endif
        </section>

        @include('client.pages.partials.sales-bars', ['id' => 'sales-items', 'title' => __('Top items'), 'caption' => __('The :n best sellers; the table lists every item sold.', ['n' => $this::TOP]).' '.$measureName, 'rows' => array_slice($r['items'], 0, $this::TOP), 'all' => $r['items'], 'total' => $whole, 'name' => __('Item name'), 'code' => true])
        @include('client.pages.partials.sales-bars', ['id' => 'sales-brands', 'title' => __('By brand'), 'caption' => $measureName, 'rows' => $r['brands'], 'all' => $r['brands'], 'total' => $whole, 'name' => __('Brand')])
        @include('client.pages.partials.sales-bars', ['id' => 'sales-categories', 'title' => __('By category'), 'caption' => $measureName, 'rows' => $r['categories'], 'all' => $r['categories'], 'total' => $whole, 'name' => __('Category')])
        @if ($this->seesPeople())
            @include('client.pages.partials.sales-bars', ['id' => 'sales-people', 'title' => __('By salesperson'), 'caption' => $measureName, 'rows' => $r['people'], 'all' => $r['people'], 'total' => $whole, 'name' => __('fields.salesman')])
        @endif
    </div>
</x-filament-panels::page>
