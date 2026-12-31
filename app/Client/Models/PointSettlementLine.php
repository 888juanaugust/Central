<?php

declare(strict_types=1);

namespace App\Client\Models;

use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The points of one order in a settlement, and what they are worth.
 *
 * @property int $id
 * @property int $point_settlement_id
 * @property int $sales_order_id
 * @property ?int $sales_invoice_id on a return's settlement: the invoice the goods came back from
 * @property int $points
 * @property int $value
 * @property int $amount
 */
class PointSettlementLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['point_settlement_id' => 'integer', 'sales_order_id' => 'integer', 'sales_invoice_id' => 'integer', 'points' => 'integer', 'value' => 'integer', 'amount' => 'integer'];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(PointSettlement::class, 'point_settlement_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }
}
