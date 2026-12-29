<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Settings\AccessGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may be a member of which access group. The base lets anyone into any
 * group; a layer with a group that is not a person's (Central's Portal group)
 * narrows what the two screens offer and refuses the link itself, whatever
 * makes it (AccessGroupMember).
 */
class GroupMembership
{
    /** The groups the Users screen offers for a login; no login yet on the create page. */
    public function groupsFor(Builder $groups, ?User $user): Builder
    {
        return $groups;
    }

    /** The logins the Access Groups screen offers for a group; no group yet on the create page. */
    public function usersFor(Builder $users, ?AccessGroup $group): Builder
    {
        return $users;
    }

    /** Throws a RuntimeException when the login may not join the group. */
    public function assertMayJoin(int $groupId, int $userId): void {}
}
