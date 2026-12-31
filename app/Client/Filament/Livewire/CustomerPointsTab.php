<?php

declare(strict_types=1);

namespace App\Client\Filament\Livewire;

use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Points\PointCorrections;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointWallet;
use App\Client\Filament\Pages\CustomerPoints;
use App\Client\Models\CustomerPointEntry;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\HakAkses;
use App\Domain\Shared\Format;
use App\Filament\Resources\Sales\SalesInvoices\SalesInvoiceResource;
use App\Filament\Resources\Sales\SalesReturns\SalesReturnResource;
use App\Filament\Support\Columns\Tanggal;
use App\Filament\Support\MoneyInput;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * The customer's points: the balance for every company together, what it is
 * worth, what ends next, and the history line by line. A line of another
 * company names the company and the document; only a document of the open
 * company that the user may read is a link. The Owner corrects points here.
 */
class CustomerPointsTab extends CustomerTab
{
    /** The documents points come from, by the name the ledger keeps, with the screen each opens in. */
    private const SCREENS = ['sales_invoice' => SalesInvoiceResource::class, 'sales_return' => SalesReturnResource::class];

    /** @var array<int, string>|null the address of each line's document, by the line's id */
    private ?array $links = null;

    /** @var array<string, string>|null the number of the invoice that gave each lot */
    private ?array $invoices = null;

    public static function allowed(): bool
    {
        return HakAkses::can(CentralScreen::CustomerPoints) && app(PointSettings::class)->isOn();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('Points entry'))
            ->query(fn () => app(PointLedger::class)->live()->with(['company', 'creator'])->where('customer_id', $this->customerId)->orderByDesc('entry_date')->orderByDesc('id'))
            ->columns([
                Tanggal::make('entry_date')->label(__('Date')),
                TextColumn::make('kind')->label(__('What'))->badge()
                    ->formatStateUsing(fn (string $state): string => Format::code($state, 'point_entry'))
                    ->color(fn (string $state): string => match ($state) {
                        PointLedger::EARNED => 'success', PointLedger::TAKEN_BACK => 'warning', PointLedger::USED => 'info', default => 'gray'
                    }),
                TextColumn::make('company.name')->label(__('Company')),
                TextColumn::make('document')->label(__('Document or reason'))->wrap()
                    ->state(fn (CustomerPointEntry $record): ?string => $record->source_number ?? $record->reason)
                    ->fontFamily(fn (CustomerPointEntry $record): ?string => $record->source_number === null ? null : 'mono')
                    ->url(fn (CustomerPointEntry $record): ?string => $this->link($record))
                    ->extraAttributes(fn (CustomerPointEntry $record): array => $this->link($record) === null ? [] : ['class' => 'ae-document-link'])
                    ->description(fn (CustomerPointEntry $record): ?string => $this->note($record)),
                TextColumn::make('points')->label(__('Points'))->alignEnd()->weight('medium')
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').Format::number($state)),
                TextColumn::make('expires_on')->label(__('Expires'))->alignEnd()->placeholder('—')
                    ->state(fn (CustomerPointEntry $record): ?string => $record->points > 0 ? $record->expires_on?->toDateString() : null)
                    ->formatStateUsing(fn (string $state): string => Format::date($state)),
            ])
            ->headerActions([$this->correctAction()])
            ->paginated([10, 25, 50])
            ->emptyStateIcon(Heroicon::OutlinedStar)
            ->emptyStateHeading(__('No points yet'))
            ->emptyStateDescription(__('A customer earns points when an invoice is paid in full by its due date.'));
    }

    /** @return array{points: int, value: ?int, worth: ?int, next: ?string, next_points: int} */
    public function figures(): array
    {
        $balance = app(PointWallet::class)->of($this->customerId);
        $terms = app(PointSettings::class)->on(today());
        $next = $balance->lots[0]['expires_on'] ?? null;

        return [
            'points' => $balance->points,
            'value' => $terms?->valuePerPoint,
            'worth' => $terms?->valuePerPoint ? $balance->worth($terms) : null,
            'next' => $next?->toDateString(),
            'next_points' => array_sum(array_map(fn (array $lot): int => $next !== null && $lot['expires_on']->equalTo($next) ? $lot['points'] : 0, $balance->lots)),
        ];
    }

    private function correctAction(): Action
    {
        return Action::make('correct')->label(__('Correct points'))->icon('heroicon-m-pencil-square')->color('gray')
            ->visible(fn (): bool => CustomerPoints::isOwner())
            ->modalWidth(Width::Medium)
            ->modalHeading(__('Correct points'))
            ->modalDescription(fn (): string => __('Balance :points. The correction and its reason stay in the history and the activity log.', ['points' => Format::number($this->figures()['points'])]))
            ->schema([
                Radio::make('direction')->label(__('Add or take off'))->options(['add' => __('Add points'), 'remove' => __('Take points off')])->default('add')->inline()->required(),
                MoneyInput::make('points')->label(__('Points'))->required()->minValue(1)->maxValue(1_000_000_000)
                    ->helperText(fn (): string => __('Points added last :n months from today.', ['n' => app(PointSettings::class)->on(today())->months ?? 12])),
                Textarea::make('reason')->label(__('Reason'))->required()->maxLength(255)->rows(2),
            ])
            ->modalSubmitActionLabel(__('Save correction'))
            ->action(function (array $data, Action $action): void {
                try {
                    app(PointCorrections::class)->make($this->customer(), ($data['direction'] === 'remove' ? -1 : 1) * (int) $data['points'], (string) $data['reason'], auth()->user());
                } catch (RuntimeException $e) {
                    Notification::make()->title(__('Cannot correct the points'))->body($e->getMessage())->danger()->persistent()->send();
                    $action->halt();
                }
                $this->flushCachedTableRecords();
                Notification::make()->title(__('Points corrected'))->success()->send();
            });
    }

    /** What stands under the document: why the line is there, or who made it. */
    private function note(CustomerPointEntry $entry): ?string
    {
        return match ($entry->kind) {
            PointLedger::EARNED => __('Paid on time'),
            PointLedger::TAKEN_BACK => ($invoice = $this->invoices()[$entry->lot] ?? null) === null ? __('Return of goods') : __('Return of goods on :number', ['number' => $invoice]),
            PointLedger::CORRECTED => $entry->creator?->name,
            default => $entry->reason,
        };
    }

    /** @return array<string, string> by lot, for the lines on this page */
    private function invoices(): array
    {
        return $this->invoices ??= app(PointLedger::class)->live()->where('customer_id', $this->customerId)->where('kind', PointLedger::EARNED)
            ->whereIn('lot', $this->entries()->pluck('lot')->unique()->all())->whereNotNull('source_number')->pluck('source_number', 'lot')->all();
    }

    private function link(CustomerPointEntry $entry): ?string
    {
        return ($this->links ??= $this->links())[$entry->id] ?? null;
    }

    /** @return array<int, string> only documents of the open company that the user's own query on their screen finds */
    private function links(): array
    {
        $links = [];
        $here = $this->entries()->where('company_id', app(CompanyContext::class)->current()?->id);
        foreach (self::SCREENS as $type => $resource) {
            $entries = $here->where('source_type', $type)->whereNotNull('source_id');
            if ($entries->isEmpty() || ! $resource::canAccess()) {
                continue;
            }
            $found = $resource::getEloquentQuery()->whereKey($entries->pluck('source_id')->unique()->all())->pluck('id')->flip();
            foreach ($entries as $entry) {
                if ($found->has($entry->source_id)) {
                    $links[$entry->id] = $resource::getUrl('edit', ['record' => $entry->source_id]);
                }
            }
        }

        return $links;
    }

    /** @return Collection<int, CustomerPointEntry> the lines on this page */
    private function entries(): Collection
    {
        return collect($this->getTableRecords()->items());
    }

    public function render(): View
    {
        return view('client.livewire.customer-points-tab', ['f' => $this->figures()]);
    }
}
