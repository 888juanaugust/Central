<?php

declare(strict_types=1);

namespace App\Client\Portal\Filament\Livewire;

use App\Client\Domain\Points\OrderPoints;
use App\Client\Filament\Livewire\PointsField;
use App\Client\Portal\Filament\Resources\Orders\OrderResource;
use App\Client\Portal\Portal;
use App\Models\Sales\SalesOrder;
use Illuminate\Contracts\View\View;

/** The shop's own points on its order in the portal: exchanged while the order waits for approval, read afterwards. */
class ExchangePoints extends PointsField
{
    /** An order of the shop that has points, or that waits while points can be put on it. */
    public static function order(int $id): ?SalesOrder
    {
        $order = OrderResource::getEloquentQuery()->find($id);
        if ($order === null || ! self::hasPoints($order)) {
            return null;
        }

        return $order->approval_status === SalesOrder::AWAITING || app(OrderPoints::class)->of($order)->points > 0 ? $order : null;
    }

    protected function current(): SalesOrder
    {
        return self::order($this->orderId) ?? abort(404);
    }

    protected function refusal(SalesOrder $order, ?int $points = null): ?string
    {
        return app(OrderPoints::class)->refusal($order, Portal::buyer(), $points);
    }

    protected function store(SalesOrder $order, int $points): void
    {
        app(OrderPoints::class)->exchange($order, $points, Portal::buyer());
    }

    public function render(): View
    {
        return view('client.portal.livewire.exchange-points', $this->figures($this->current()));
    }
}
