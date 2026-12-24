<?php

declare(strict_types=1);

namespace App\Filament\Shell;

use App\Models\User;
use Closure;

/**
 * The menu index, the screens' rights and the branch limit all read the
 * signed-in user, so an answer about anyone else is worked out with them
 * signed in for the length of the call.
 */
final class SignedInAs
{
    /**
     * @template T
     *
     * @param  Closure(): T  $answer
     * @return T
     */
    public static function run(User $user, Closure $answer): mixed
    {
        $guard = auth()->guard();
        $before = $guard->hasUser() ? $guard->user() : null;
        if ($before !== null && $before->is($user)) {
            return $answer();
        }

        $guard->setUser($user);
        try {
            return $answer();
        } finally {
            $before !== null ? $guard->setUser($before) : $guard->forgetUser();
        }
    }
}
