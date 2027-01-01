<?php

declare(strict_types=1);

namespace App\Client\Filament\Livewire;

use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\SpentPoints;
use App\Client\Portal\PortalActor;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\HakAkses;
use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Filament\Resources\Sales\SalesOrders\SalesOrderResource;
use App\Models\Sales\SalesOrder;
use Illuminate\Contracts\View\View;

/** The customer's points under the staff's sales order, saved apart from the order's own form, by whoever may change the order. */
class OrderPointsStrip extends PointsField
{
    public static function order(int $id): ?SalesOrder
    {
        $order = HakAkses::can(CentralScreen::CustomerPoints) && SalesOrderResource::canAccess() ? SalesOrderResource::getEloquentQuery()->find($id) : null;
        if ($order === null || ! CustomerResource::getEloquentQuery()->whereKey($order->customer_id)->exists()) {
            return null;
        }

        return self::hasPoints($order) ? $order : null;
    }

    protected function current(): SalesOrder
    {
        return self::order($this->orderId) ?? abort(403);
    }

    protected function refusal(SalesOrder $order, ?int $points = null): ?string
    {
        return app(OrderPoints::class)->refusal($order, auth()->user(), $points);
    }

    protected function store(SalesOrder $order, int $points): void
    {
        app(OrderPoints::class)->set($order, $points, auth()->user());
    }

    public function render(): View
    {
        $order = $this->current();
        $figures = $this->figures($order);

        return view('client.livewire.order-points-strip', $figures + ['by' => $figures['on'] > 0 ? PortalActor::nameOf(app(SpentPoints::class)->by($order)) : null]);
    }
}
