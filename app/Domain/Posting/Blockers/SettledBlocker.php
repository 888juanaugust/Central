<?php

declare(strict_types=1);

namespace App\Domain\Posting\Blockers;

use App\Domain\Posting\Contracts\Blocker;
use App\Domain\Posting\Contracts\Postable;
use App\Domain\Settlement\SettlementService;
use Illuminate\Database\Eloquent\Model;

/** A document with payments applied to it cannot change or go until the payments are undone. */
final class SettledBlocker implements Blocker
{
    /** @var list<string> the payment types that follow their document when it changes, so they do not lock it */
    private static array $following = [];

    public function __construct(private readonly SettlementService $settlement) {}

    /** A module names a payment of its own that is worked out again from the document it pays. */
    public static function followedBy(string $paymentType): void
    {
        self::$following = array_values(array_unique([...self::$following, $paymentType]));
    }

    public function blocks(Postable|Model $document): ?string
    {
        if (! $document instanceof Model || ! $document->getConnection()->getSchemaBuilder()->hasColumn($document->getTable(), 'paid_amount')) {
            return null;
        }

        return $this->settlement->hasAllocations($document, self::$following) ? 'payments have been applied to it; undo them first.' : null;
    }
}
