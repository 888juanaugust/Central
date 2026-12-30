<?php

declare(strict_types=1);

namespace App\Client\Models;

use App\Models\Sales\CheckIn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo of the visit on a check-in; kept on the private disk. */
class CheckInPhoto extends Model
{
    public const DISK = 'local';

    public const DIRECTORY = 'check-ins';

    public const MAX = 3;

    /** Photos only: an SVG or HTML file could carry script to the staff who open it. */
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    protected $guarded = [];

    public function checkIn(): BelongsTo
    {
        return $this->belongsTo(CheckIn::class);
    }
}
