<?php

namespace App\Models\Settings;

use App\Domain\Access\GroupMembership;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** A login's place in an access group: every link, whichever side makes it, is checked before it is written. */
class AccessGroupMember extends Pivot
{
    protected $table = 'access_group_users';

    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(fn (self $member) => app(GroupMembership::class)->assertMayJoin((int) $member->getAttribute('access_group_id'), (int) $member->getAttribute('user_id')));
    }
}
