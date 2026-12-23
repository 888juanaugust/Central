<?php

declare(strict_types=1);

namespace App\Client\Domain\Teams;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Customers\CustomerMirror;
use App\Client\Domain\Sales\SalesPeople;
use App\Domain\Access\BranchLimit;
use App\Domain\Audit\Auditor;
use App\Models\Company\Branch;
use App\Models\Sales\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The team in charge of a customer: one sales and one marketing seat. Only
 * an administrator assigns them. The sales must be able to work in the
 * customer's branch; the marketing is global and must see every branch.
 * The sales seat also becomes the customer's salesperson (Penjual), so its
 * lines name the seat. Every change is audited with both seats before and after.
 */
final class TeamAssigner
{
    /** @var array<string, string> a seat's column => the role its holder must have where it counts */
    private const SEATS = ['sales_user_id' => CentralGroups::SALES, 'marketing_user_id' => CentralGroups::MARKETING];

    public function assign(Customer $customer, ?User $sales, ?User $marketing, User $actor): void
    {
        if (! $actor->isAdministrator()) {
            throw new RuntimeException(__('Only an administrator assigns a customer\'s team.'));
        }
        if ($sales !== null) {
            $this->assertActive($sales);
            if (! CentralGroups::isMember($sales, CentralGroups::SALES)) {
                throw new RuntimeException(__(':name is not in the Sales group, so cannot hold the sales seat.', ['name' => $sales->name]));
            }
            if (! BranchLimit::allows($sales, $customer->branch_id)) {
                throw new RuntimeException(__(':name cannot work in :branch, the customer\'s branch.', ['name' => $sales->name, 'branch' => $customer->branch?->name ?? '—']));
            }
        }
        if ($marketing !== null) {
            $this->assertActive($marketing);
            if (! CentralGroups::isMember($marketing, CentralGroups::MARKETING)) {
                throw new RuntimeException(__(':name is not in the Marketing group, so cannot hold the marketing seat.', ['name' => $marketing->name]));
            }
            if (Branch::limitsOf($marketing) !== null) {
                throw new RuntimeException(__(':name must see every branch to hold a marketing seat.', ['name' => $marketing->name]));
            }
        }

        DB::transaction(function () use ($customer, $sales, $marketing): void {
            $before = ['sales_user_id' => $customer->sales_user_id, 'marketing_user_id' => $customer->marketing_user_id, 'salesman_id' => $customer->salesman_id];
            // The sales seat is the customer's salesperson too: its lines default to the seat's Penjual.
            $salesman = $sales !== null ? app(SalesPeople::class)->forUser($sales)?->id : null;
            $after = ['sales_user_id' => $sales?->id, 'marketing_user_id' => $marketing?->id, 'salesman_id' => $salesman ?? $customer->salesman_id];
            if ($before === $after) {
                return;
            }
            $customer->forceFill($after)->saveQuietly();
            app(CustomerMirror::class)->push($customer);
            Auditor::log('team_assigned', $customer, $customer->number, ['before' => $before, 'after' => $after]);
        });
    }

    /**
     * The seats that count for the user in the open company: the sales seat
     * as a member of Sales here, the marketing seat as a member of Marketing
     * here. A customer's seats are shared by every company; a seat is held
     * only where its holder works in that role.
     *
     * @return list<string> the customer columns
     */
    public static function seatColumns(?User $user): array
    {
        if ($user === null || ! $user->is_active) {
            return [];
        }
        $columns = [];
        foreach (self::SEATS as $column => $role) {
            if (CentralGroups::isMember($user, $role)) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    /** Whether the user sits on this customer's team here: its sales seat or its marketing seat, in that role. */
    public static function holdsSeat(?User $user, Customer $customer): bool
    {
        foreach (self::seatColumns($user) as $column) {
            if ($customer->{$column} !== null && (int) $customer->{$column} === $user->id) {
                return true;
            }
        }

        return false;
    }

    /** Whether the user may approve this customer's orders here: the owner, or the customer's marketing seat as Marketing here. */
    public static function holdsApprovalSeat(?User $user, Customer $customer): bool
    {
        if ($user === null || ! $user->is_active) {
            return false;
        }

        return $user->isAdministrator() || ($customer->marketing_user_id !== null && (int) $customer->marketing_user_id === $user->id && CentralGroups::isMember($user, CentralGroups::MARKETING));
    }

    /**
     * Narrows a customer query to the customers whose seat the user holds here.
     *
     * @param  Builder<Customer>  $customers
     * @return Builder<Customer>
     */
    public static function whereSeat(Builder $customers, User $user): Builder
    {
        $columns = self::seatColumns($user);

        return $customers->where(function (Builder $q) use ($columns, $user): void {
            $q->whereRaw('1 = 0');
            foreach ($columns as $column) {
                $q->orWhere($column, $user->id);
            }
        });
    }

    /** @return list<int> the logins holding the customer's seats here, each in its role here */
    public static function seatHolderIds(Customer $customer): array
    {
        $ids = [];
        foreach (self::SEATS as $column => $role) {
            $holder = $customer->{$column} !== null ? User::query()->find($customer->{$column}) : null;
            if ($holder !== null && $holder->is_active && CentralGroups::isMember($holder, $role)) {
                $ids[] = (int) $holder->id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function assertActive(User $user): void
    {
        if (! $user->is_active) {
            throw new RuntimeException(__(':name is not an active user.', ['name' => $user->name]));
        }
    }
}
