<?php

declare(strict_types=1);

namespace App\Client\Models;

use App\Domain\Audit\HasAuditReference;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A request for the Owner's authorisation (Permintaan Otorisasi): delete a
 * sales invoice, or change the key data of a customer or an item. `changes`
 * maps each field to {from, to} as stored values, encrypted at rest; the
 * activity log names the fields only.
 *
 * @property string $kind
 * @property string $status
 * @property array<string, array{from: ?string, to: ?string}>|null $changes
 */
class AuthorizationRequest extends Model implements HasAuditReference
{
    public const DELETE_INVOICE = 'delete_invoice';

    public const CUSTOMER_CHANGE = 'customer_change';

    public const ITEM_CHANGE = 'item_change';

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    public const STALE = 'stale';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'encrypted:array', 'decided_at' => 'datetime'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isWaiting(): bool
    {
        return $this->status === self::WAITING;
    }

    /** The Owner decides a waiting request, never one they filed. */
    public function decidableBy(?User $user): bool
    {
        return $this->isWaiting() && $user !== null && $user->isAdministrator() && (int) $this->requested_by !== (int) $user->id;
    }

    /** The Owner sees every request; anyone else the requests they filed. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        return $user->isAdministrator() ? $query : $query->where('requested_by', $user->id);
    }

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            self::DELETE_INVOICE => __('Delete sales invoice'),
            self::CUSTOMER_CHANGE => __('Customer change'),
            self::ITEM_CHANGE => __('Item change'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::WAITING => __('Waiting for the Owner'),
            self::APPROVED => __('Approved'),
            self::REJECTED => __('Rejected'),
            self::WITHDRAWN => __('Withdrawn'),
            self::STALE => __('Changed since'),
        ];
    }

    public function auditReference(): string
    {
        return $this->subject_label;
    }
}
