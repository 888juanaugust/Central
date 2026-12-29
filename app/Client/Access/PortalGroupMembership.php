<?php

declare(strict_types=1);

namespace App\Client\Access;

use App\Domain\Access\GroupMembership;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/**
 * The Portal group is the portal's own staff identity: it reads every customer
 * and writes orders for any of them, so it is the Portal user's alone. A buyer
 * signs in to the portal with a login made on Buyer Accounts. Whoever was put
 * in the group before this rule is still shown there, to be taken out.
 */
final class PortalGroupMembership extends GroupMembership
{
    public function groupsFor(Builder $groups, ?User $user): Builder
    {
        if ($user !== null && (self::isPortalUser((string) $user->email) || CentralGroups::isMember($user, CentralGroups::PORTAL))) {
            return $groups;
        }
        $key = $groups->getModel()->qualifyColumn('role_key');

        return $groups->where(fn (Builder $q) => $q->whereNull($key)->orWhere($key, '!=', CentralGroups::PORTAL));
    }

    public function usersFor(Builder $users, ?AccessGroup $group): Builder
    {
        if ($group?->getAttribute('role_key') !== CentralGroups::PORTAL) {
            return $users;
        }
        $model = $users->getModel();

        return $users->where(fn (Builder $q) => $q
            ->whereRaw('lower('.$model->qualifyColumn('email').') = ?', [self::portalEmail()])
            ->orWhereIn($model->qualifyColumn('id'), fn ($members) => $members->select('user_id')->from('access_group_users')->where('access_group_id', $group->getKey())));
    }

    public function assertMayJoin(int $groupId, int $userId): void
    {
        $group = AccessGroup::query()->find($groupId);
        if ($group?->getAttribute('role_key') !== CentralGroups::PORTAL || self::isPortalUser((string) User::query()->whereKey($userId)->value('email'))) {
            return;
        }

        throw new RuntimeException(__('The :name group belongs to the buyer portal itself, never to a person; give a buyer a login on Buyer Accounts.', ['name' => $group->name]));
    }

    private static function isPortalUser(string $email): bool
    {
        return strtolower(trim($email)) === self::portalEmail();
    }

    private static function portalEmail(): string
    {
        return strtolower(trim((string) config('portal.actor_email', 'portal@central.local')));
    }
}
