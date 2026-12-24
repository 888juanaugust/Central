<?php

declare(strict_types=1);

namespace App\Client\Shell;

use App\Client\Domain\Warehouse\FulfilmentQueue;
use App\Client\Domain\Warehouse\WarehouseScope;
use App\Client\Filament\Pages\Fulfilment;
use App\Client\Screens\CentralScreen;
use App\Filament\Shell\Menu;
use App\Filament\Shell\Waiting\ListedSection;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Models\Sales\SalesOrder;
use App\Models\User;

/** The orders a warehouse's own account has to pick, the longest approved first; whoever is not bound to one has no tab. */
final class ReadyToPickSection extends ListedSection
{
    public function key(): string
    {
        return 'ready-to-pick';
    }

    public function label(): string
    {
        return __('Ready to pick');
    }

    protected function all(User $user): array
    {
        $warehouse = WarehouseScope::of($user);
        if ($warehouse === null) {
            return [];
        }

        return FulfilmentQueue::for($warehouse)->orderBy('approved_at')->orderBy('id')->get()
            ->map(fn (SalesOrder $order): WaitingRow => new WaitingRow(
                party: $order->customer?->name ?? '',
                number: (string) $order->number,
                amount: null,
                at: $order->approved_at,
                url: Menu::path(Fulfilment::getUrl()),
                screen: CentralScreen::Fulfilment->value,
            ))->values()->all();
    }
}
