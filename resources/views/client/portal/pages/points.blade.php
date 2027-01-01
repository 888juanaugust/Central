<x-filament-panels::page>
    <div class="ae-customer-points">
        @include('client.points.figures', ['f' => $this->figures()])

        {{ $this->table }}

        <x-filament::section :heading="__('How points work')">
            <ul class="ae-points-rules">
                @foreach ($this->howItWorks() as $rule)
                    <li>{{ $rule }}</li>
                @endforeach
            </ul>
        </x-filament::section>
    </div>
</x-filament-panels::page>
