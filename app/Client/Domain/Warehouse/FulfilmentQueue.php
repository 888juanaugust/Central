<?php

declare(strict_types=1);

namespace App\Client\Domain\Warehouse;

use App\Client\Models\StockReservation;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\SalesOrder;
use Illuminate\Database\Eloquent\Builder;

/** What a warehouse has to pick: the Fulfilment screen's queue, and the home's "Ready to pick". */
final class FulfilmentQueue
{
    /**
     * Approved orders holding stock in the warehouse, in no particular order.
     *
     * @return Builder<SalesOrder>
     */
    public static function for(Warehouse $warehouse): Builder
    {
        $holding = StockReservation::query()->select('sales_order_id')
            ->where('warehouse_id', $warehouse->id)
            ->groupBy('sales_order_id')
            ->havingRaw('SUM(quantity) > 0');

        return SalesOrder::query()->with(['customer', 'branch'])->where('approval_status', SalesOrder::APPROVED)->whereIn('id', $holding);
    }
}
