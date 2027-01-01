<?php

declare(strict_types=1);

namespace App\Client\Filament\Livewire;

use App\Client\Domain\Points\PointCorrections;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointSettings;
use App\Client\Filament\Pages\CustomerPoints;
use App\Client\Filament\Support\ShowsPointHistory;
use App\Client\Models\CustomerPointEntry;
use App\Client\Portal\PortalActor;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\HakAkses;
use App\Domain\Shared\Format;
use App\Domain\Shared\PlainError;
use App\Filament\Resources\Sales\SalesInvoices\SalesInvoiceResource;
use App\Filament\Resources\Sales\SalesOrders\SalesOrderResource;
use App\Filament\Resources\Sales\SalesReturns\SalesReturnResource;
use App\Filament\Support\MoneyInput;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * The customer's points: the balance for every company together, what it is
 * worth, what ends next, and the history line by line. A line of another
 * company names the company and the document; only a document of the open
 * company that the user may open is a link. The Owner corrects points here.
 */
class CustomerPointsTab extends CustomerTab
{
    use ShowsPointHistory;

    /** The documents points come from, by the name the ledger keeps, with the screen each opens in. */
    private const SCREENS = ['sales_invoice' => SalesInvoiceResource::class, 'sales_order' => SalesOrderResource::class, 'sales_return' => SalesReturnResource::class];

    /** @var array<int, string>|null the address of each line's document, by the line's id */
    private ?array $links = null;

    public static function allowed(): bool
    {
        return HakAkses::can(CentralScreen::CustomerPoints) && app(PointSettings::class)->isOn();
    }

    public function table(Table $table): Table
    {
        return $this->pointHistoryTable($table, __('Document or reason'))
            ->headerActions([$this->correctAction()])
            ->emptyStateDescription(__('A customer earns points when an invoice is paid in full by its due date.'));
    }

    protected function pointsOf(): int
    {
        return $this->customerId;
    }

    protected function doneBy(CustomerPointEntry $entry): ?string
    {
        $name = PortalActor::nameOf($entry->creator);

        return $name === null || $entry->kind === PointLedger::CORRECTED ? $name : __('Exchanged by :name', ['name' => $name]);
    }

    protected function withoutDocument(CustomerPointEntry $entry): ?string
    {
        return $entry->reason;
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
                    Notification::make()->title(__('Cannot correct the points'))->body(PlainError::text($e))->danger()->persistent()->send();
                    $action->halt();
                }
                $this->flushCachedTableRecords();
                Notification::make()->title(__('Points corrected'))->success()->send();
            });
    }

    protected function link(CustomerPointEntry $entry): ?string
    {
        return ($this->links ??= $this->links())[$entry->id] ?? null;
    }

    /** @return array<int, string> only documents of the open company that the user may open on their own screen */
    private function links(): array
    {
        $links = [];
        $here = $this->here();
        foreach (self::SCREENS as $type => $resource) {
            $entries = $here->where('source_type', $type)->whereNotNull('source_id');
            if ($entries->isEmpty() || ! $resource::canAccess()) {
                continue;
            }
            $found = $resource::getEloquentQuery()->findMany($entries->pluck('source_id')->unique()->all())->filter(fn (Model $document): bool => $resource::canEdit($document))->keyBy('id');
            foreach ($entries as $entry) {
                if ($found->has($entry->source_id)) {
                    $links[$entry->id] = $resource::getUrl('edit', ['record' => $entry->source_id]);
                }
            }
        }

        return $links;
    }

    public function render(): View
    {
        return view('client.livewire.customer-points-tab', ['f' => $this->figures()]);
    }
}
