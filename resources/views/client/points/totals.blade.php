<div class="ae-totals">
    @foreach ($rows as [$label, $value])
        <div @class(['ae-totals-row', 'ae-totals-grand' => $loop->last])>
            <span>{{ $label }}</span>
            <span class="ae-money">{{ $value }}</span>
        </div>
    @endforeach
</div>
