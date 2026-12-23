<?php

declare(strict_types=1);

namespace App\Client\Domain\Sales;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Customers\CustomerMirror;
use App\Domain\Audit\Auditor;
use App\Domain\Numbering\NumberGenerator;
use App\Domain\Numbering\TransactionType;
use App\Models\Company\Employee;
use App\Models\Sales\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The salesperson (Penjual) behind each Sales login. A selling line, the
 * commission and the sales targets name an employee flagged as salesman; the
 * team seat of a customer names a login. Every active Sales login has its
 * employee, found by the link, else by the same email, else made from the
 * login; so a new salesperson appears in the Penjual list the day they get
 * their login, and a customer's sales seat gives its lines their salesperson.
 */
final class SalesPeople
{
    public function __construct(private readonly NumberGenerator $numbers) {}

    /** The employee a user sells as: linked (and made, for a Sales login, when missing); null for anyone else. */
    public function forUser(User $user): ?Employee
    {
        $linked = Employee::query()->where('user_id', $user->id)->first();
        if (! CentralGroups::isMember($user, CentralGroups::SALES)) {
            return $linked;
        }

        return DB::transaction(function () use ($user, $linked): Employee {
            $employee = $linked
                ?? Employee::query()->whereNull('user_id')->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $user->email)])->lockForUpdate()->first()
                ?? $this->make($user);
            $employee->fill(['user_id' => $user->id, 'is_salesman' => true, 'is_active' => (bool) $user->is_active]);
            if ($employee->isDirty()) {
                $employee->save(); // logged with what changed
            }

            return $employee;
        });
    }

    /** The salesperson a login sells as, without making one. */
    public static function employeeIdOf(?User $user): ?int
    {
        return $user === null ? null : Employee::query()->where('user_id', $user->id)->value('id');
    }

    /**
     * Every Sales login gets its salesperson, and every customer whose sales
     * seat is filled but whose salesperson is not takes the seat's. Safe to
     * run again: what is linked stays linked.
     *
     * @return array{linked: int, customers: int}
     */
    public function sync(): array
    {
        $linked = 0;
        foreach (CentralGroups::claim(CentralGroups::SALES)->users()->orderBy('users.id')->get() as $user) {
            $before = Employee::query()->where('user_id', $user->id)->exists();
            $this->forUser($user);
            $linked += $before ? 0 : 1;
        }

        $customers = 0;
        $missing = Customer::query()->whereNotNull('sales_user_id')->whereNull('salesman_id')->orderBy('id')->get();
        foreach ($missing as $customer) {
            $employeeId = self::employeeIdOf(User::query()->find($customer->sales_user_id));
            if ($employeeId === null) {
                continue;
            }
            DB::transaction(function () use ($customer, $employeeId): void {
                $customer->forceFill(['salesman_id' => $employeeId])->saveQuietly();
                app(CustomerMirror::class)->push($customer);
                Auditor::log('salesperson_set', $customer, $customer->number, ['before' => ['salesman_id' => null], 'after' => ['salesman_id' => $employeeId], 'from' => 'sales seat']);
            });
            $customers++;
        }

        return ['linked' => $linked, 'customers' => $customers];
    }

    private function make(User $user): Employee
    {
        $branch = $user->branches()->orderBy('branches.id')->first();
        $series = $this->numbers->defaultSeries(TransactionType::Employee);
        $number = $series !== null ? $this->numbers->next($series, CarbonImmutable::today(), $branch?->code) : 'EMP-U'.$user->id;

        return new Employee([
            'number' => $number,
            'series_id' => $series?->id,
            'name' => $user->name,
            'email' => $user->email,
            'branch_id' => $branch?->id,
            'is_salesman' => true,
            'is_active' => (bool) $user->is_active,
        ]);
    }
}
