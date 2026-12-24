<?php

declare(strict_types=1);

namespace App\Client\Domain\Authorization;

use App\Client\Domain\Pricing\BelowCost;
use App\Models\Approval\ApprovalRequest;
use App\Models\Sales\SalesInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Which sales invoices are the Owner's to approve, and why. An invoice waits
 * for the Owner when someone other than the Owner entered or last changed it
 * and either it sells below cost with no approved order behind that price, or
 * it is a revision: it was changed after its first save in a way that asked
 * for approval again (its earlier approval request was superseded).
 *
 * Only stored data is read, never the signed-in user, because the approval
 * engine re-reads this whenever someone opens a waiting invoice.
 */
final class OwnersCall
{
    public const BELOW_COST = 'below_cost';

    public const REVISED = 'revised';

    public function __construct(private readonly BelowCost $belowCost) {}

    /** @return list<string> why the invoice waits for the Owner (BELOW_COST, REVISED); empty when it does not */
    public function reasons(SalesInvoice $invoice): array
    {
        if (self::byOwner($invoice)) {
            return [];
        }

        return array_values(array_filter([
            $this->belowCost->uncoveredOnInvoice($invoice) !== [] ? self::BELOW_COST : null,
            self::isRevision($invoice) ? self::REVISED : null,
        ]));
    }

    /** Whether the user may approve the invoice: the Owner, else one that neither sells below cost nor is a revision. */
    public function mayApprove(SalesInvoice $invoice, User $approver): bool
    {
        return $approver->isAdministrator() || $this->reasons($invoice) === [];
    }

    /** The invoice was changed after its first save in a way that superseded its earlier approval request. */
    public static function isRevision(SalesInvoice $invoice): bool
    {
        return $invoice->exists && ApprovalRequest::query()
            ->where('approvable_type', $invoice->getMorphClass())
            ->where('approvable_id', $invoice->getKey())
            ->whereNotNull('superseded_at')
            ->exists();
    }

    /** Whoever last changed the document (else entered it) is an administrator: the Owner's own entry is the Owner's decision. */
    public static function byOwner(Model $document): bool
    {
        $id = $document->getAttribute('updated_by') ?? $document->getAttribute('created_by');
        $user = $id !== null ? User::query()->find($id) : null;

        return $user !== null && $user->isAdministrator();
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [self::BELOW_COST => __('Below cost'), self::REVISED => __('Revised')];
    }
}
