<?php

declare(strict_types=1);

namespace App\Client\Models;

use App\Client\Domain\Companies\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the customer points ledger; signed, never edited: a wrong row is reversed by another. Only PointLedger writes it.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $company_id
 * @property string $kind
 * @property int $points
 * @property CarbonImmutable $entry_date
 * @property ?CarbonImmutable $expires_on
 * @property string $lot
 * @property ?string $source_type
 * @property ?int $source_id
 * @property ?string $source_number
 * @property ?int $rate
 * @property ?string $reason
 * @property ?int $reverses_id
 * @property ?int $gives_back_id
 * @property ?int $created_by
 */
class CustomerPointEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'shared.customer_point_entries';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer', 'company_id' => 'integer', 'points' => 'integer', 'entry_date' => 'immutable_date', 'expires_on' => 'immutable_date',
            'source_id' => 'integer', 'rate' => 'integer', 'reverses_id' => 'integer', 'gives_back_id' => 'integer', 'created_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** The line that used the points this one gives back. */
    public function givesBack(): BelongsTo
    {
        return $this->belongsTo(self::class, 'gives_back_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
