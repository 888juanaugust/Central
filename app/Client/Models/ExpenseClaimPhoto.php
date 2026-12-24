<?php

declare(strict_types=1);

namespace App\Client\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo of the receipt a sales user sends with an expense claim; kept on the private disk. */
class ExpenseClaimPhoto extends Model
{
    public const DISK = 'local';

    public const DIRECTORY = 'expense-claims';

    public const MAX = 5;

    /** Photos only: an SVG or HTML file could carry script to the staff who open it. */
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    protected $guarded = [];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }
}
