<?php

declare(strict_types=1);

namespace App\Client\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo of the goods a buyer sends with a return claim from the portal; kept on the private disk. */
class ReturnClaimPhoto extends Model
{
    public const DISK = 'local';

    public const DIRECTORY = 'return-claims';

    /** Photos only: an SVG or HTML file could carry script to the staff who open it. */
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    protected $guarded = [];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ReturnClaim::class, 'return_claim_id');
    }
}
