{{-- One thing that waits, as a link to its record. With a chip (the overdue block) the chip stands for the initials and the time. --}}
<a href="{{ $row->url }}" class="ae-wait-row">
    @if ($row->chip === null)
        <span class="ae-wait-mark ae-hue-{{ $row->hue() }}" aria-hidden="true">{{ $row->initials() }}</span>
    @endif
    <span class="ae-wait-what">
        @if ($row->party !== '')
            <span class="ae-wait-party" title="{{ $row->party }}">{{ $row->party }}</span>
        @endif
        <span class="ae-wait-number" title="{{ $row->number }}">{{ $row->number }}</span>
    </span>
    <span class="ae-wait-figures">
        @if ($row->chip !== null)
            <span class="ae-chip ae-chip-{{ $row->tone }}">{{ $row->chip }}</span>
        @endif
        @if ($row->amount !== null)
            <span class="ae-wait-amount">{{ \App\Domain\Shared\Format::money($row->amount) }}</span>
        @endif
        @if ($row->chip === null && $row->at !== null)
            <time class="ae-wait-since" datetime="{{ $row->at->toIso8601String() }}">{{ $row->at->diffForHumans() }}</time>
        @endif
    </span>
</a>
