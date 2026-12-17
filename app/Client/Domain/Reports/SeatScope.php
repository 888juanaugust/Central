<?php

declare(strict_types=1);

namespace App\Client\Domain\Reports;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Sales\SalesPeople;
use App\Domain\Access\BranchLimit;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a sales or marketing seat may read of the receivables: the invoices
 * of the customers they sit on (a sales seat within their branches), and for
 * a sales seat also the invoices that name them as salesperson on a line.
 * The rule the claims follow. Anyone else reads nothing here; the report
 * catalogue is theirs.
 */
final class SeatScope
{
    public function __construct(public readonly User $user) {}

    public function isSeat(): bool
    {
        return CentralGroups::isMember($this->user, CentralGroups::SALES) || CentralGroups::isMember($this->user, CentralGroups::MARKETING);
    }

    /** The salesperson the user sells as, if any. */
    public function employeeId(): ?int
    {
        return SalesPeople::employeeIdOf($this->user);
    }

    /** @return Closure(Builder): void narrows a sales-invoice query to the seat's own */
    public function invoices(): Closure
    {
        $user = $this->user;
        $sales = CentralGroups::isMember($user, CentralGroups::SALES);
        $marketing = CentralGroups::isMember($user, CentralGroups::MARKETING);
        $employeeId = $this->employeeId();

        return function (Builder $query) use ($user, $sales, $marketing, $employeeId): void {
            if (! $sales && ! $marketing) {
                $query->whereRaw('1 = 0');

                return;
            }
            if ($sales && ! $marketing) {
                BranchLimit::apply($query, $user);
            }
            $query->where(function (Builder $q) use ($user, $sales, $marketing, $employeeId): void {
                if ($sales) {
                    $q->orWhereHas('customer', fn (Builder $c) => $c->where('sales_user_id', $user->id));
                    if ($employeeId !== null) {
                        $q->orWhereHas('lines', fn (Builder $l) => $l->where('salesman_id', $employeeId));
                    }
                }
                if ($marketing) {
                    $q->orWhereHas('customer', fn (Builder $c) => $c->where('marketing_user_id', $user->id));
                }
            });
        };
    }

    /** @return list<int> the salespeople whose commission the user may read: their own */
    public function commissionOf(): array
    {
        $id = $this->employeeId();

        return $id === null ? [] : [$id];
    }
}
