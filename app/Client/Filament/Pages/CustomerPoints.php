<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages;

use App\Client\Domain\Points\PointBalance;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointTerms;
use App\Client\Domain\Points\PointWallet;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\CustomerPointSetting;
use App\Client\Screens\CentralScreen;
use App\Domain\Shared\Format;
use App\Domain\Shared\PlainError;
use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Filament\Support\ErpPage;
use App\Filament\Support\MoneyInput;
use App\Models\Sales\Customer;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Customer Points: what each customer the user may see holds, what it is
 * worth and what ends soon, one balance for every company. The Owner sets the
 * rate and the value here and reads every change made to them; while points
 * are off nobody else finds the screen. Worked out from the ledger, never stored.
 */
class CustomerPoints extends ErpPage implements HasTable
{
    use InteractsWithTable;

    /** The points that end within so many days are shown apart. */
    public const SOON = 30;

    /** The largest amount the settings form takes, far above any sensible rate or value. */
    private const MOST = 1_000_000_000;

    protected string $view = 'client.pages.customer-points';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    /** @var Collection<int, array{id: int, number: string, name: string, city: ?string, points: int, worth: ?int, soon: ?int, soon_worth: int, next: ?string}>|null */
    private ?Collection $rows = null;

    public static function menuKey(): CentralScreen
    {
        return CentralScreen::CustomerPoints;
    }

    public static function canAccess(): bool
    {
        return parent::canAccess() && (app(PointSettings::class)->isOn() || self::isOwner());
    }

    public static function isOwner(): bool
    {
        return auth()->user()?->isAdministrator() === true;
    }

    public function getSubheading(): string
    {
        $settings = app(PointSettings::class);
        $terms = $settings->on(today());
        if ($terms?->enabled) {
            return __('1 point for every :purchase of purchases before tax. 1 point is worth :value.', ['purchase' => Format::money($terms->purchasePerPoint), 'value' => Format::money($terms->valuePerPoint)]);
        }
        foreach ($settings->planned() as $planned) {
            if ($planned->enabled) {
                return __('Customer points are switched off until :date. Only the Owner sees this page.', ['date' => Format::date($planned->startsOn)]);
            }
        }

        return __('Customer points are switched off. Only the Owner sees this page.');
    }

    /** @return Collection<int, array{id: int, number: string, name: string, city: ?string, points: int, worth: ?int, soon: ?int, soon_worth: int, next: ?string}> every customer the user may see that has a history of points */
    public function rows(): Collection
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        $today = CarbonImmutable::today();
        $terms = app(PointSettings::class)->on($today);
        $customers = CustomerResource::getEloquentQuery()->whereIn('id', CustomerPointEntry::query()->select('customer_id'))->get(['id', 'number', 'name', 'bill_city']);
        $balances = app(PointWallet::class)->many($customers->modelKeys(), $today);

        return $this->rows = $customers->toBase()->map(function (Customer $customer) use ($balances, $today, $terms): array {
            $balance = $balances[$customer->id];
            $soon = $balance->expiringWithin(self::SOON, $today);

            return [
                'id' => $customer->id,
                'number' => $customer->number,
                'name' => $customer->name,
                'city' => $customer->bill_city,
                'points' => $balance->points,
                'worth' => $balance->points > 0 && $terms?->valuePerPoint ? $balance->worth($terms) : null,
                'soon' => $soon ?: null,
                'soon_worth' => (new PointBalance($soon, []))->worth($terms),
                'next' => ($balance->lots[0]['expires_on'] ?? null)?->toDateString(),
            ];
        })->values();
    }

    /**
     * The figures above the list. Points a customer owes (goods came back after they were used) take nothing off
     * what the others can still use.
     *
     * @return array{points: int, customers: int, worth: int, soon: int, soon_worth: int, soon_customers: int}
     */
    public function figures(): array
    {
        $holders = $this->rows()->where('points', '>', 0);

        return [
            'points' => (int) $holders->sum('points'),
            'customers' => $holders->count(),
            'worth' => (int) $holders->sum('worth'),
            'soon' => (int) $this->rows()->sum('soon'),
            'soon_worth' => (int) $this->rows()->sum('soon_worth'),
            'soon_customers' => $this->rows()->whereNotNull('soon')->count(),
        ];
    }

    /** @return Collection<int, array{setting: CustomerPointSetting, state: string}> the Owner's alone */
    public function settingsHistory(): Collection
    {
        return self::isOwner() ? app(PointSettings::class)->history() : collect();
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, ?string $sortColumn, ?string $sortDirection, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $this->page($search, $sortColumn ?? 'points', $sortDirection ?? ($sortColumn === null ? 'desc' : 'asc'), (int) $page, (int) $recordsPerPage))
            ->columns([
                TextColumn::make('name')->label(__('Customer'))->weight('medium')->searchable()->sortable()
                    ->description(fn (array $record): string => implode(' · ', array_filter([$record['number'], $record['city']]))),
                TextColumn::make('points')->label(__('Points'))->alignEnd()->sortable()
                    ->formatStateUsing(fn (int $state): string => Format::number($state))
                    ->color(fn (int $state): ?string => $state < 0 ? 'danger' : null),
                TextColumn::make('worth')->label(__('Worth'))->alignEnd()->placeholder('—')->formatStateUsing(fn (int $state): string => Format::money($state)),
                TextColumn::make('soon')->label(__('Ends within :n days', ['n' => self::SOON]))->alignEnd()->sortable()->placeholder('—')->color('warning')
                    ->formatStateUsing(fn (int $state): string => Format::number($state)),
                TextColumn::make('next')->label(__('Next expiry'))->alignEnd()->sortable()->placeholder('—')->formatStateUsing(fn (string $state): string => Format::date($state)),
            ])
            ->searchPlaceholder(__('Search customers'))
            ->recordUrl(fn (array $record): ?string => CustomerResource::canEdit(new Customer) ? CustomerResource::getUrl('edit', ['record' => $record['id']]) : null)
            ->defaultSort('points', 'desc')
            ->paginated([25, 50, 100])
            ->emptyStateIcon(Heroicon::OutlinedStar)
            ->emptyStateHeading(fn (): string => filled($this->getTableSearch()) ? __('No customer matches the search') : __('No customer has points yet'))
            ->emptyStateDescription(fn (): ?string => filled($this->getTableSearch()) ? null : __('A customer earns points when an invoice is paid in full by its due date.'));
    }

    /** One page of the list: searched, sorted (a customer without the value comes last either way) and cut here, the rows being no query. */
    private function page(?string $search, string $column, string $direction, int $page, int $size): LengthAwarePaginator
    {
        $search = mb_strtolower(trim((string) $search));
        $sign = $direction === 'desc' ? -1 : 1;
        $rows = $this->rows()
            ->when($search !== '', fn (Collection $rows) => $rows->filter(fn (array $row): bool => str_contains(mb_strtolower("{$row['name']} {$row['number']} {$row['city']}"), $search)))
            ->sort(fn (array $a, array $b): int => ($a[$column] === null) <=> ($b[$column] === null)
                ?: $sign * (is_string($a[$column]) ? strnatcasecmp($a[$column], (string) $b[$column]) : $a[$column] <=> $b[$column])
                ?: strnatcasecmp($a['name'], $b['name']));

        return new LengthAwarePaginator($rows->forPage($page, $size)->keyBy('id'), $rows->count(), $size, $page);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('settings')->label(__('Change settings'))->icon('heroicon-m-cog-6-tooth')->color('gray')
                ->visible(fn (): bool => self::isOwner())
                ->slideOver()->modalWidth(Width::Large)
                ->modalHeading(__('Points settings'))
                ->modalDescription(__('For every company. The number of points already earned stays; what they are worth follows the settings of the day they are used.'))
                ->fillForm(function (): array {
                    $terms = app(PointSettings::class)->on(today());

                    return [
                        'enabled' => $terms->enabled ?? false, 'purchase_per_point' => $terms?->purchasePerPoint, 'value_per_point' => $terms?->valuePerPoint,
                        'return_percent' => $terms->returnPercent ?? 100, 'months' => $terms->months ?? 12, 'starts_on' => today()->toDateString(),
                    ];
                })
                ->schema([
                    Toggle::make('enabled')->label(__('Customer points active'))->live()->helperText(__('While they are off, only the Owner sees points.')),
                    Grid::make(2)->schema([
                        $this->amount('purchase_per_point')->label(__('Purchases for one point'))->helperText(__('Before tax.')),
                        $this->amount('value_per_point')->label(__('One point is worth'))->live(onBlur: true)->helperText(__('Discount for the customer.')),
                        $this->whole('return_percent', 0, 200)->label(__('Points taken back on a return'))->suffix('%')->helperText(__('100% = exactly the points of those goods.')),
                        $this->whole('months', 1, 120)->label(__('Points last'))->suffix(__('months'))->helperText(__('From the day they are earned.')),
                    ]),
                    DatePicker::make('starts_on')->label(__('In force from'))->native(false)->required()->minDate(today())->live(),
                    Callout::make(null)->info()->icon(Heroicon::OutlinedInformationCircle)
                        ->visible(fn (): bool => $this->figures()['points'] > 0)
                        ->description(fn (Get $get): string => $this->touches((bool) $get('enabled'), $get('value_per_point'), $get('starts_on'))),
                    Callout::make(null)->warning()->icon(Heroicon::OutlinedExclamationTriangle)
                        ->visible(fn (Get $get): bool => $this->replaced($get('starts_on')) !== '')
                        ->description(fn (Get $get): string => $this->replaced($get('starts_on'))),
                ])
                ->modalSubmitActionLabel(__('Save settings'))
                ->action(function (array $data, Action $action): void {
                    try {
                        app(PointSettings::class)->save($data, auth()->user());
                    } catch (RuntimeException $e) {
                        Notification::make()->title(__('Cannot save the points settings'))->body(PlainError::text($e))->danger()->persistent()->send();
                        $action->halt();
                    }
                    $this->rows = null; // the invoices the change reaches have their points now
                    $this->flushCachedTableRecords();
                    Notification::make()->title(__('Points settings saved'))->success()->send();
                }),
        ];
    }

    private function amount(string $name): TextInput
    {
        return MoneyInput::make($name)->prefix(Format::symbol())->minValue(1)->maxValue(self::MOST)
            ->required(fn (Get $get): bool => (bool) $get('enabled'))->extraInputAttributes(['class' => 'text-end']);
    }

    private function whole(string $name, int $from, int $to): TextInput
    {
        return TextInput::make($name)->integer()->minValue($from)->maxValue($to)->required()->extraInputAttributes(['class' => 'text-end']);
    }

    /** What the change does to the points customers already hold. */
    private function touches(bool $enabled, mixed $value, mixed $startsOn): string
    {
        $figures = $this->figures();
        $points = Format::number($figures['points']);
        if (! $enabled) {
            return __(':points unused points. They are kept and go on expiring, but while points are off nobody uses them.', ['points' => $points]);
        }
        $value = filter_var(str_replace(Format::thousandsSeparator(), '', (string) $value), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MOST]]);
        $from = self::day($startsOn);
        $then = $value === false ? null : BigInteger::of($figures['points'])->multipliedBy($value)->toInt();
        if ($from === null || $then === null || $then === $figures['worth']) {
            return __(':points unused points. Worth :now now.', ['points' => $points, 'now' => Format::money($figures['worth'])]);
        }

        return __(':points unused points. Worth :now now, :then from :date.', ['points' => $points, 'now' => Format::money($figures['worth']), 'then' => Format::money($then), 'date' => Format::date($from)]);
    }

    /** The planned changes a change from this date replaces, each with what it would have changed; empty when there is none. */
    private function replaced(mixed $startsOn): string
    {
        $from = self::day($startsOn);
        if ($from === null) {
            return '';
        }
        $settings = app(PointSettings::class);
        $lines = [];
        // The form starts from today's settings: saved from a later date, it takes back what is planned before it.
        [$today, $before] = [$settings->on(today()), $settings->on($from->subDay())];
        $what = $before === null || $before->startsOn->lessThanOrEqualTo(today()) ? '' : $this->difference($today, $before);
        if ($what !== '') {
            $lines[] = __('Ends the change planned from :date (:what) as well: enter it here too if it should go on.', ['date' => Format::date($before->startsOn), 'what' => $what]);
        }
        foreach ($settings->planned() as $planned) {
            if ($planned->startsOn->greaterThanOrEqualTo($from)) {
                $date = Format::date($planned->startsOn);
                $what = $this->difference($settings->on($planned->startsOn->subDay()), $planned);
                $lines[] = $what === '' ? __('Replaces the change planned from :date.', ['date' => $date]) : __('Replaces the change planned from :date (:what).', ['date' => $date, 'what' => $what]);
            }
        }

        return implode(' ', $lines);
    }

    private function difference(?PointTerms $before, PointTerms $after): string
    {
        return implode(', ', array_filter([
            ($before->enabled ?? false) === $after->enabled ? null : ($after->enabled ? __('points switched on') : __('points switched off')),
            $before?->purchasePerPoint === $after->purchasePerPoint || $after->purchasePerPoint === null ? null : __('1 point for every :purchase', ['purchase' => Format::money($after->purchasePerPoint)]),
            $before?->valuePerPoint === $after->valuePerPoint || $after->valuePerPoint === null ? null : __('1 point worth :value', ['value' => Format::money($after->valuePerPoint)]),
            $before?->returnPercent === $after->returnPercent ? null : __('taken back on a return :percent', ['percent' => $after->returnPercent.'%']),
            $before?->months === $after->months ? null : __('points last :n months', ['n' => $after->months]),
        ]));
    }

    /** A date as the form holds it while it is being filled in; null when it is none yet. */
    private static function day(mixed $state): ?CarbonImmutable
    {
        return is_string($state) && preg_match('/^\d{4}-\d{2}-\d{2}/', $state) === 1 ? rescue(fn () => CarbonImmutable::parse($state)->startOfDay(), null, false) : null;
    }
}
