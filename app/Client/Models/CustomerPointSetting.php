<?php

declare(strict_types=1);

namespace App\Client\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change of the customer points settings, from its date, for every company. Never edited: a later change is another row.
 *
 * @property int $id
 * @property CarbonImmutable $starts_on
 * @property bool $enabled
 * @property ?int $purchase_per_point
 * @property ?int $value_per_point
 * @property int $return_percent
 * @property int $months
 * @property ?int $created_by
 */
class CustomerPointSetting extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'shared.customer_point_settings';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date', 'enabled' => 'boolean', 'purchase_per_point' => 'integer', 'value_per_point' => 'integer',
            'return_percent' => 'integer', 'months' => 'integer', 'created_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
