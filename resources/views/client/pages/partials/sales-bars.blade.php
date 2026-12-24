{{-- One ranked bar chart of the Sales Report: $rows (drawn), $all (its table), $title, $caption, $total (the measure's whole), $name (the label column), $code (show the item code). --}}
@php($page = $this)
@php($peak = $page->peak($rows) ?: 1)
@php($quantity = $page->measure() === 'quantity')
<section class="ae-chart" aria-labelledby="{{ $id }}-title">
    <header class="ae-chart-head">
        <h3 class="ae-chart-title" id="{{ $id }}-title">{{ $title }}</h3>
        <p class="ae-chart-caption">{{ $caption }}</p>
    </header>
    @if ($rows === [])
        <p class="ae-chart-empty">{{ __('Nothing sold in this period.') }}</p>
    @else
        <ol class="ae-hbars">
            @foreach ($rows as $row)
                @php($share = $total > 0 ? $page->figure($row) / $total * 100 : 0)
                <li class="ae-hbar" tabindex="0" aria-label="{{ $row['label'] }}: {{ $page->shown($row) }}">
                    <span class="ae-hbar-label" @if ($code ?? false) title="{{ $row['number'] }}" @endif>{{ $row['label'] }}</span>
                    <span class="ae-hbar-track"><span class="ae-hbar-fill" style="width: {{ max(1, round($page->figure($row) / $peak * 100, 1)) }}%"></span></span>
                    <span class="ae-hbar-value">{{ $page->shown($row) }}</span>
                    <span class="ae-chart-tip" role="tooltip">
                        <strong>{{ ($code ?? false) ? $row['number'].' · ' : '' }}{{ $row['label'] }}</strong>
                        <span>{{ __('Net value') }}: {{ \App\Domain\Shared\Format::money((int) $row['amount']) }}</span>
                        <span>{{ __('Quantity') }}: {{ \App\Domain\Shared\Format::quantity($row['quantity']) }}</span>
                        <span>{{ __('Share') }}: {{ \App\Domain\Shared\Format::percent(round($share, 1)) }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
        <details class="ae-chart-data">
            <summary>{{ __('Show as table') }}</summary>
            <table class="ae-chart-table">
                <thead>
                    <tr>
                        @if ($code ?? false)<th scope="col">{{ __('Item code') }}</th>@endif
                        <th scope="col">{{ $name }}</th>
                        <th scope="col" class="ae-num">{{ __('Quantity') }}</th>
                        <th scope="col" class="ae-num">{{ __('Net value') }}</th>
                        <th scope="col" class="ae-num">{{ __('Share') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($all as $row)
                        <tr>
                            @if ($code ?? false)<td class="ae-mono">{{ $row['number'] }}</td>@endif
                            <td>{{ $row['label'] }}</td>
                            <td class="ae-num">{{ \App\Domain\Shared\Format::quantity($row['quantity']) }}</td>
                            <td class="ae-num">{{ \App\Domain\Shared\Format::money((int) $row['amount']) }}</td>
                            <td class="ae-num">{{ \App\Domain\Shared\Format::percent(round($total > 0 ? $page->figure($row) / $total * 100 : 0, 1)) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </details>
    @endif
</section>
