<?php

declare(strict_types=1);

namespace App\Client\Access;

use App\Domain\Access\BranchLimit;
use App\Models\Company\Employee;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Manager heads sales in its branches (REV-003). A salesperson's branch is
 * its team: the Manager reads the invoices of its branches and the salespeople
 * who sell there (and those tied to no branch), never another branch's. The
 * Owner sets a Manager's branches as for any login; one holding every branch
 * heads every salesperson.
 */
final class SalesManager
{
    public static function is(?User $user): bool
    {
        return $user !== null && ! $user->isAdministrator() && CentralGroups::isMember($user, CentralGroups::MANAGER);
    }

    /** @return Closure(Builder): void narrows a sales-invoice query to the Manager's branches */
    public static function invoices(User $user): Closure
    {
        return function (Builder $query) use ($user): void {
            BranchLimit::apply($query, $user);
        };
    }

    /** @return Builder<Employee> the salespeople the Manager heads */
    public static function salespeople(User $user): Builder
    {
        return BranchLimit::apply(Employee::query()->where('is_salesman', true), $user);
    }

    /** @return list<int> */
    public static function teamIds(User $user): array
    {
        return self::salespeople($user)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
