<?php

declare(strict_types=1);

namespace App\Client\Filament\Support;

use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointWallet;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\PointSettlement;
use App\Client\Models\PointSettlementLine;
use App\Domain\Shared\Format;
use App\Filament\Support\Columns\Tanggal;
use App\Models\Sales\SalesOrder;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A customer's points as a page shows them: the balance with what it is worth
 * and what ends next, and the history line by line, each line naming its
 * company and its document. The staff's tab and the shop's own page share it;
 * each says itself what a document links to and what a line tells of a person.
 */
trait ShowsPointHistory
{
    /** @var array<string, string>|null the number of the invoice that gave each lot */
    private ?array $invoices = null;

    /** @var array<int, string>|null the numbers of the invoices whose goods each return that gave points back brought in, by the line's id */
    private ?array $returned = null;

    /** @var array<int, string>|null the number the order of a line has today, by the line's id */
    private ?array $numbers = null;

    abstract protected function pointsOf(): int;

    /** Who put the points on the order, or corrected them, as the reader of this page may know it. */
    abstract protected function doneBy(CustomerPointEntry $entry): ?string;

    /** What stands in place of a document on a line that has none. */
    abstract protected function withoutDocument(CustomerPointEntry $entry): ?string;

    /** Where a line's document opens, for a reader who may open it. */
    protected function link(CustomerPointEntry $entry): ?string
    {
        return null;
    }

    /** @param  bool  $pointsFirst  the points beside the kind of line, where a phone still shows them without scrolling sideways */
    private function pointHistoryTable(Table $table, string $documentLabel, bool $pointsFirst = false): Table
    {
        $points = TextColumn::make('points')->label(__('Points'))->alignEnd()->weight('medium')
            ->state(fn (CustomerPointEntry $record): int => (int) $record->getAttribute('together'))
            ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').Format::number($state));

        return $table
            ->modelLabel(__('Points entry'))
            ->query(fn () => $this->history())
            ->columns([
                Tanggal::make('entry_date')->label(__('Date')),
                TextColumn::make('kind')->label(__('What'))->badge()
                    ->formatStateUsing(fn (string $state): string => Format::code($state, 'point_entry'))
                    ->color(fn (string $state): string => match ($state) {
                        PointLedger::EARNED => 'success', PointLedger::TAKEN_BACK => 'warning', PointLedger::USED => 'info', default => 'gray'
                    }),
                ...($pointsFirst ? [$points] : []),
                TextColumn::make('company.name')->label(__('Company')),
                TextColumn::make('document')->label($documentLabel)->wrap()->placeholder('—')
                    ->state(fn (CustomerPointEntry $record): ?string => $this->number($record) ?? $this->withoutDocument($record))
                    ->fontFamily(fn (CustomerPointEntry $record): ?string => $record->source_number === null ? null : 'mono')
                    ->url(fn (CustomerPointEntry $record): ?string => $this->link($record))
                    ->extraAttributes(fn (CustomerPointEntry $record): array => $this->link($record) === null ? [] : ['class' => 'ae-document-link'])
                    ->description(fn (CustomerPointEntry $record): ?string => $this->note($record)),
                ...($pointsFirst ? [] : [$points]),
                TextColumn::make('expires_on')->label(__('Expires'))->alignEnd()->placeholder('—')
                    ->state(fn (CustomerPointEntry $record): ?string => $record->points > 0 ? $record->getAttribute('first_end') : null)
                    ->formatStateUsing(fn (string $state): string => Format::date($state))
                    ->description(fn (CustomerPointEntry $record): ?string => $record->points > 0 && $record->getAttribute('last_end') !== $record->getAttribute('first_end') ? __('until :date', ['date' => Format::date($record->getAttribute('last_end'))]) : null),
            ])
            ->paginated([10, 25, 50])
            ->emptyStateIcon(Heroicon::OutlinedStar)
            ->emptyStateHeading(__('No points yet'));
    }

    /** @return array{points: int, value: ?int, worth: ?int, next: ?string, next_points: int} */
    public function figures(): array
    {
        $balance = app(PointWallet::class)->of($this->pointsOf());
        $terms = app(PointSettings::class)->on(today());
        $next = $balance->lots[0]['expires_on'] ?? null;

        return [
            'points' => $balance->points,
            'value' => $terms?->valuePerPoint,
            'worth' => $terms?->valuePerPoint ? $balance->worth($terms) : null,
            'next' => $next?->toDateString(),
            'next_points' => $next === null ? 0 : $balance->endingOn($next),
        ];
    }

    /**
     * The lines that count, newest first. What one person used on an order in a day, or an order or return gave back in a
     * day for one reason, is one line, however many lots it touched: `together` is its number, `first_end` and `last_end`
     * the days its lots end between.
     *
     * @return Builder<CustomerPointEntry>
     */
    private function history(): Builder
    {
        $lines = fn (): Builder => app(PointLedger::class)->live()->where('customer_id', $this->pointsOf());
        $table = (new CustomerPointEntry)->getTable();
        $alone = 'case when kind in (?, ?) then null else id end';
        $kinds = [PointLedger::USED, PointLedger::GIVEN_BACK];
        $merged = $lines()->toBase()
            ->selectRaw('max(id) as last_id, sum(points) as together, min(expires_on) as first_end, max(expires_on) as last_end')
            ->groupBy('company_id', 'entry_date', 'kind', 'source_type', 'source_id', 'source_number', 'reason', 'created_by')->groupByRaw($alone, $kinds);

        return CustomerPointEntry::query()->with(['company', 'creator'])
            ->joinSub($merged, 'merged', 'merged.last_id', '=', $table.'.id')
            ->select($table.'.*', 'merged.together', 'merged.first_end', 'merged.last_end')
            ->orderByDesc($table.'.entry_date')->orderByDesc($table.'.id');
    }

    /** What stands under the document: why the line is there, or who made it. */
    private function note(CustomerPointEntry $entry): ?string
    {
        return match ($entry->kind) {
            PointLedger::EARNED => __('Paid on time'),
            PointLedger::TAKEN_BACK => ($invoice = $this->invoices()[$entry->lot] ?? null) === null ? __('Return of goods') : __('Return of goods on :number', ['number' => $invoice]),
            PointLedger::USED, PointLedger::CORRECTED => $this->doneBy($entry),
            PointLedger::GIVEN_BACK => ($invoice = $entry->source_type === 'sales_return' ? $this->returned()[$entry->id] ?? null : null) === null
                ? Format::code($entry->reason, 'point_back') : __('Return of goods on :number', ['number' => $invoice]),
            default => $entry->reason,
        };
    }

    /** The document's number. An order that another branch ships gets a new one when it is approved, and the line then says that one. */
    private function number(CustomerPointEntry $entry): ?string
    {
        if ($this->numbers === null) {
            $entries = $this->here()->where('source_type', 'sales_order');
            $today = SalesOrder::query()->whereKey($entries->pluck('source_id')->unique()->all())->pluck('number', 'id');
            $this->numbers = $entries->mapWithKeys(fn (CustomerPointEntry $entry): array => [$entry->id => $today->get($entry->source_id)])->filter()->all();
        }

        return $this->numbers[$entry->id] ?? $entry->source_number;
    }

    /** @return array<string, string> by lot, for the lines on this page */
    private function invoices(): array
    {
        return $this->invoices ??= app(PointLedger::class)->live()->where('customer_id', $this->pointsOf())->where('kind', PointLedger::EARNED)
            ->whereIn('lot', $this->entries()->pluck('lot')->unique()->all())->whereNotNull('source_number')->pluck('source_number', 'lot')->all();
    }

    /** @return array<int, string> by line, for the returns of the open company on this page */
    private function returned(): array
    {
        if ($this->returned === null) {
            $entries = $this->here()->where('source_type', 'sales_return')->where('kind', PointLedger::GIVEN_BACK);
            $numbers = $entries->isEmpty() ? collect() : PointSettlement::query()->with('lines.invoice')->where('source_type', 'sales_return')->whereIn('source_id', $entries->pluck('source_id')->unique()->all())->get()
                ->mapWithKeys(fn (PointSettlement $settlement): array => [$settlement->source_id => $settlement->lines->map(fn (PointSettlementLine $line): ?string => $line->invoice?->number)->filter()->unique()->implode(', ')]);
            $this->returned = $entries->mapWithKeys(fn (CustomerPointEntry $entry): array => [$entry->id => $numbers->get($entry->source_id)])->filter()->all();
        }

        return $this->returned;
    }

    /** @return Collection<int, CustomerPointEntry> the lines on this page that the open company's documents wrote */
    private function here(): Collection
    {
        return $this->entries()->where('company_id', app(CompanyContext::class)->current()?->id);
    }

    /** @return Collection<int, CustomerPointEntry> the lines on this page */
    private function entries(): Collection
    {
        return collect($this->getTableRecords()->items());
    }
}
