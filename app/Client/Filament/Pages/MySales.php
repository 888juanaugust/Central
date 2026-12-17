<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages;

use App\Client\Domain\Reports\SeatScope;
use App\Client\Filament\Pages\Reports\SalespersonReportPage;
use App\Client\Screens\CentralScreen;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;

/**
 * My Sales: a sales or marketing seat's own receivables and sales, in the
 * four views of the salesperson reports. A seat reads the invoices of the
 * customers they sit on (a sales seat also those that name them on a line)
 * and only their own commission; no cost and nobody else's pay reaches the
 * page. The Owner reads everyone's.
 */
class MySales extends SalespersonReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    public static function menuKey(): CentralScreen
    {
        return CentralScreen::MySales;
    }

    public static function reportKey(): string
    {
        return 'my-sales';
    }

    public static function title(): string
    {
        return __('My Sales');
    }

    public static function description(): string
    {
        return __('What your customers owe and how old it is, the invoices you made, and the commission each earned you.');
    }

    protected function defaultFilters(): array
    {
        return parent::defaultFilters() + ['view' => 'unpaid'];
    }

    protected function view(): string
    {
        $view = (string) ($this->filters['view'] ?? 'unpaid');

        return in_array($view, self::VIEWS, true) ? $view : 'unpaid';
    }

    protected function extraFilters(): array
    {
        $show = Select::make('view')->label(__('Show'))->options(static::viewLabels())->selectablePlaceholder(false)->native(false)->live();

        return $this->seat() === null ? [$show, ...parent::extraFilters()] : [$show];
    }

    /** The seat reading the page; null for the Owner, who reads every salesperson. */
    private function seat(): ?SeatScope
    {
        $user = auth()->user();

        return $user === null || $user->isAdministrator() ? null : new SeatScope($user);
    }

    protected function salesman(): ?int
    {
        return $this->seat() === null ? parent::salesman() : null;
    }

    protected function scope(): ?Closure
    {
        return $this->seat()?->invoices();
    }

    protected function commissionOf(): ?array
    {
        return $this->seat()?->commissionOf();
    }

    protected function showsProfit(): bool
    {
        return $this->seat() === null && parent::showsProfit();
    }
}
