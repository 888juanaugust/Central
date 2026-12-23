<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Domain\Audit\Auditor;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may enter a company: the Owner assigns logins to it and takes them off
 * again. An administrator stays assigned to every company. Each change is
 * written to the activity log of the company concerned, with the login's
 * name; a login taken off keeps its history there.
 */
final class CompanyStaff
{
    public function __construct(private readonly CompanyContext $context) {}

    /** @return list<int> the ids of the logins assigned to the company */
    public function assignedIds(Company $company): array
    {
        return DB::table('shared.company_user')->where('company_id', $company->id)->orderBy('user_id')->pluck('user_id')->map(fn ($id): int => (int) $id)->all();
    }

    /** @return Collection<int, User> every active login the Owner may assign, administrators first */
    public function candidates(): Collection
    {
        return User::query()->where('is_active', true)->orderByRaw("access_type = 'administrator' desc")->orderBy('name')->get();
    }

    /**
     * Assign exactly the given logins (and every active administrator) among
     * the logins the Owner was shown; a login not among them (switched off,
     * say) keeps its place.
     *
     * @param  list<int>  $userIds
     * @param  list<int>|null  $among  the logins offered (default: every active login)
     * @return array{added: list<int>, removed: list<int>}
     */
    public function sync(Company $company, array $userIds, User $by, ?array $among = null): array
    {
        $among ??= $this->candidates()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $administrators = User::query()->where('access_type', 'administrator')->where('is_active', true)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $wanted = array_values(array_unique([...array_map('intval', $userIds), ...$administrators]));
        $before = $this->assignedIds($company);
        $added = array_values(array_diff($wanted, $before));
        $removed = array_values(array_diff(array_intersect($before, $among), $wanted));

        DB::transaction(function () use ($company, $added, $removed, $by): void {
            $now = now();
            foreach ($added as $id) {
                DB::table('shared.company_user')->insertOrIgnore(['company_id' => $company->id, 'user_id' => $id, 'created_by' => $by->getKey(), 'created_at' => $now]);
            }
            DB::table('shared.company_user')->where('company_id', $company->id)->whereIn('user_id', $removed)->delete();

            $names = User::query()->whereIn('id', [...$added, ...$removed])->pluck('name', 'id');
            $this->context->run($company, function () use ($added, $removed, $names, $by): void {
                foreach ($added as $id) {
                    Auditor::log('company_user_assigned', null, (string) $names[$id], ['user_id' => $id], userId: $by->getKey());
                }
                foreach ($removed as $id) {
                    Auditor::log('company_user_removed', null, (string) $names[$id], ['user_id' => $id] + $this->release($id), userId: $by->getKey());
                }
            });
        });

        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * A login taken off a company leaves its roles there: its access groups, its warehouse seat and
     * its own grants and revocations go, so no bell, mail or seat of that company still counts it,
     * and an assignment later starts from nothing. Returns what went, for the log.
     *
     * @return array{groups: list<string>, warehouses: list<int>, overrides: int}
     */
    private function release(int $userId): array
    {
        $groups = DB::table('access_group_users')->join('access_groups', 'access_groups.id', '=', 'access_group_users.access_group_id')
            ->where('access_group_users.user_id', $userId)->orderBy('access_groups.name')->pluck('access_groups.name')->all();
        $warehouses = DB::table('warehouse_users')->where('user_id', $userId)->orderBy('warehouse_id')->pluck('warehouse_id')->map(fn ($id): int => (int) $id)->all();
        $overrides = DB::table('user_right_overrides')->where('user_id', $userId)->delete();
        DB::table('access_group_users')->where('user_id', $userId)->delete();
        DB::table('warehouse_users')->where('user_id', $userId)->delete();

        return ['groups' => $groups, 'warehouses' => $warehouses, 'overrides' => $overrides];
    }
}
