<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages;

use App\Client\Access\SalesManager;
use App\Client\Domain\Reports\SeatScope;
use App\Client\Filament\Pages\Reports\SalespersonReportPage;
use App\Client\Screens\CentralScreen;
use App\Models\User;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;

/**
 * My Sales: a sales or marketing seat's own receivables and sales, in the
 * four views of the salesperson reports. A seat reads the invoices of the
 * customers they sit on (a sales seat also those that name them on a line)
 * and only their own commission; no cost and nobody else's pay reaches the
 * page. The Owner reads everyone's; a Manager reads the salespeople of its
 * branches, with their commission, never their profit (SalesManager).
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

    public function getSubheading(): ?string
    {
        return $this->manager() !== null
            ? __('What the customers of your salespeople owe and how old it is, the invoices they made, and the commission each earned them.')
            : static::description();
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

        if ($this->seat() !== null) {
            return [$show];
        }
        $manager = $this->manager();

        return [$show, $manager === null ? parent::extraFilters()[0] : Select::make('salesman_id')->label(__('fields.salesman'))->placeholder(__('All salespeople'))
            ->options(fn () => SalesManager::salespeople($manager)->orderBy('name')->pluck('name', 'id'))
            ->native(false)->live()];
    }

    /** The seat reading the page; null for the Owner and a Manager, who read every salesperson they head. */
    private function seat(): ?SeatScope
    {
        $user = auth()->user();

        return $user === null || $user->isAdministrator() || SalesManager::is($user) ? null : new SeatScope($user);
    }

    /** The Manager reading the page, if it is one. */
    private function manager(): ?User
    {
        $user = auth()->user();

        return SalesManager::is($user) ? $user : null;
    }

    /** @return list<int> the salespeople a Manager heads; empty for anyone else */
    public function teamIds(): array
    {
        $manager = $this->manager();

        return $manager === null ? [] : SalesManager::teamIds($manager);
    }

    protected function salesman(): ?int
    {
        if ($this->seat() !== null) {
            return null;
        }
        $id = parent::salesman();
        $manager = $this->manager();

        return $manager !== null && $id !== null && ! in_array($id, SalesManager::teamIds($manager), true) ? null : $id;
    }

    protected function scope(): ?Closure
    {
        $manager = $this->manager();

        return $manager !== null ? SalesManager::invoices($manager) : $this->seat()?->invoices();
    }

    protected function commissionOf(): ?array
    {
        $manager = $this->manager();

        return $manager !== null ? SalesManager::teamIds($manager) : $this->seat()?->commissionOf();
    }

    protected function showsProfit(): bool
    {
        return $this->seat() === null && parent::showsProfit();
    }
}
