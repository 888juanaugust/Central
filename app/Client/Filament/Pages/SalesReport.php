<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages;

use App\Client\Domain\Reports\SalesCharts;
use App\Client\Domain\Reports\SeatScope;
use App\Client\Screens\CentralScreen;
use App\Domain\Reports\Period;
use App\Domain\Shared\Format;
use App\Filament\Support\ErpPage;
use App\Models\Company\Branch;
use App\Models\Inventory\ItemBrand;
use App\Models\Inventory\ItemCategory;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;

/**
 * The Sales Report: the sales invoices of a period in four charts — by month,
 * the top items, by brand and by category — each with its figures as a table.
 * A sales or marketing seat reads its own customers' sales only (SeatScope);
 * the Owner, Finance and Purchasing read every sale.
 */
class SalesReport extends ErpPage
{
    protected string $view = 'client.pages.sales-report';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    /** How many items the top-items chart draws; its table lists them all. */
    public const TOP = 10;

    /** @var array<string, mixed>|null */
    public ?array $filters = [];

    public static function menuKey(): CentralScreen
    {
        return CentralScreen::SalesReport;
    }

    public function mount(): void
    {
        $this->form->fill(['from' => today()->startOfYear()->toDateString(), 'until' => today()->toDateString(), 'measure' => 'value']);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                DatePicker::make('from')->label(__('From'))->native(false)->live()->required(),
                DatePicker::make('until')->label(__('Until'))->native(false)->live()->required(),
                Select::make('measure')->label(__('Measured by'))->options(['value' => __('Net value'), 'quantity' => __('Quantity')])->native(false)->live()->selectablePlaceholder(false),
                Select::make('branch_id')->label(__('Branch'))->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id'))->native(false)->live()->placeholder(__('Every branch')),
                Select::make('brand_id')->label(__('Brand'))->options(fn () => ItemBrand::query()->orderBy('name')->pluck('name', 'id'))->native(false)->live()->placeholder(__('Every brand')),
                Select::make('category_id')->label(__('Category'))->options(fn () => ItemCategory::query()->orderBy('name')->pluck('name', 'id'))->native(false)->live()->placeholder(__('Every category')),
            ])->columns(['md' => 3, 'xl' => 6]),
        ])->statePath('filters');
    }

    public function measure(): string
    {
        $measure = (string) ($this->filters['measure'] ?? 'value');

        return in_array($measure, SalesCharts::MEASURES, true) ? $measure : 'value';
    }

    /** True when the figures are a seat's own customers', not the whole company's. */
    public function ownOnly(): bool
    {
        return $this->scope() !== null;
    }

    /**
     * @return array{totals: array<string, int>, months: list<array<string, mixed>>, items: list<array<string, mixed>>, brands: list<array<string, mixed>>, categories: list<array<string, mixed>>}
     */
    #[Computed]
    public function report(): array
    {
        $f = $this->filters ?? [];
        $from = (string) ($f['from'] ?: today()->startOfYear()->toDateString());
        $until = (string) ($f['until'] ?: today()->toDateString());
        if ($until < $from) {
            [$from, $until] = [$until, $from];
        }
        $period = new Period($from, $until, ($f['branch_id'] ?? null) ? (int) $f['branch_id'] : null);
        $filters = ['brand_id' => $f['brand_id'] ?? null, 'category_id' => $f['category_id'] ?? null];
        $charts = app(SalesCharts::class);
        $scope = $this->scope();
        $measure = $this->measure();

        return [
            'totals' => $charts->totals($period, $filters, $scope),
            'months' => $charts->byMonth($period, $filters, $scope),
            'items' => $charts->items($period, $filters, $scope, $measure),
            'brands' => $charts->byBrand($period, $filters, $scope, $measure),
            'categories' => $charts->byCategory($period, $filters, $scope, $measure),
        ];
    }

    /** A row's figure in the chosen measure, for the length of its bar. */
    public function figure(array $row): float
    {
        return $this->measure() === 'quantity' ? (float) $row['quantity'] : (float) $row['amount'];
    }

    /** A row's figure in the chosen measure, written out. */
    public function shown(array $row): string
    {
        return $this->measure() === 'quantity' ? Format::quantity($row['quantity']) : Format::money((int) $row['amount']);
    }

    /** @param  list<array<string, mixed>>  $rows */
    public function peak(array $rows): float
    {
        return max([0.0, ...array_map($this->figure(...), $rows)]);
    }

    /** A sales or marketing seat reads its own; the Owner and anyone else holding the screen read every sale. */
    private function scope(): ?Closure
    {
        $user = auth()->user();
        if ($user === null || $user->isAdministrator()) {
            return null;
        }
        $seat = new SeatScope($user);

        return $seat->isSeat() ? $seat->invoices() : null;
    }
}
