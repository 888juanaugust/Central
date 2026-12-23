<?php

declare(strict_types=1);

namespace App\Client\Shell;

use App\Client\Domain\Debt\CollectionDesk;
use App\Client\Filament\Pages\Collections;
use App\Client\Screens\CentralScreen;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Sales\Contracts\AgingDate;
use App\Domain\Sales\CreditCheck;
use App\Filament\Shell\Menu;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Filament\Shell\Waiting\WaitingSection;
use App\Models\Sales\SalesInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\LazyCollection;

/**
 * The oldest overdue invoices the user may chase, each with its age, and the
 * count of those that reached the notice days. Reading writes nothing: the age
 * is worked out in the query from the column of the aging date, never through
 * AgingDate::issued(), which stamps a missing acceptance. Whoever may not open
 * Collections, asked the way the menu asks it, gets nothing and no invoice is read.
 */
final class OverdueWatch implements WaitingSection
{
    public function key(): string
    {
        return 'overdue';
    }

    public function label(): string
    {
        return __('Overdue invoices');
    }

    public function rows(User $user, int $limit): array
    {
        if (! Collections::canAccess()) {
            return [];
        }
        $column = app(AgingDate::class)->issuedColumn();
        $credit = app(CreditCheck::class);
        $notice = $credit->noticeDays();
        $freeze = $credit->freezeDays();

        $query = app(CollectionDesk::class)->chaseable($user)
            ->where('due_date', '<', today()->toDateString())
            ->selectRaw("sales_invoices.*, (?::date - ({$column})::date) AS age_days", [today()->toDateString()])
            ->orderByRaw($column)->orderBy('id');

        // A cursor loads no relation, so the customers of the few rows kept are loaded together.
        return (new Collection($this->approved($query)->take($limit)->all()))->load('customer')
            ->map(function (SalesInvoice $invoice) use ($notice, $freeze): WaitingRow {
                $age = (int) $invoice->getAttribute('age_days');

                return new WaitingRow(
                    party: $invoice->customer?->name ?? '',
                    number: (string) $invoice->number,
                    amount: $invoice->balance(),
                    at: today()->subDays($age),
                    url: Menu::path(Collections::getUrl()),
                    screen: CentralScreen::Collections->value,
                    chip: __(':count days', ['count' => $age]),
                    // The notice is reached on its day; the freeze is strictly after its day. 0 switches a rule off.
                    tone: match (true) {
                        $freeze > 0 && $age > $freeze => 'danger',
                        $notice > 0 && $age >= $notice => 'warning',
                        default => 'neutral',
                    },
                );
            })->values()->all();
    }

    public function counts(User $user): array
    {
        if (! Collections::canAccess()) {
            return [];
        }
        $notice = app(CreditCheck::class)->noticeDays();
        if ($notice === 0) {
            return [];
        }
        $column = app(AgingDate::class)->issuedColumn();
        $reached = app(CollectionDesk::class)->chaseable($user)
            ->whereRaw("?::date - ({$column})::date >= ?", [today()->toDateString(), $notice]);

        return [CentralScreen::Collections->value => $this->approved($reached)->count()];
    }

    /**
     * The query's invoices one at a time, without one that waits for the Owner:
     * the approval engine decides, as on the Collections worklist.
     *
     * @return LazyCollection<int, SalesInvoice>
     */
    private function approved(Builder $query): LazyCollection
    {
        $approvals = app(ApprovalEngine::class);

        return $query->cursor()->filter(fn (SalesInvoice $invoice): bool => $approvals->isApproved($invoice));
    }
}
