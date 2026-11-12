<?php

declare(strict_types=1);

namespace App\Client\Access;

use App\Models\User;

/**
 * The staff panel's mail-domain rule: once STAFF_EMAIL_DOMAIN is set, only an address on that
 * domain may hold an active login (and sign-in already refuses an inactive one). The Portal
 * and System service accounts are exempt: nobody holds their passwords and they never sign in.
 */
final class StaffDomain
{
    public static function domain(): string
    {
        return strtolower(trim((string) config('client.staff.email_domain', ''), " \t@"));
    }

    public static function enforced(): bool
    {
        return self::domain() !== '';
    }

    public static function allows(string $email): bool
    {
        return ! self::enforced() || str_ends_with(strtolower(trim($email)), '@'.self::domain());
    }

    public static function isService(string $email): bool
    {
        $services = array_map('strtolower', array_filter([(string) config('portal.actor_email'), (string) config('stock.system_email')]));

        return in_array(strtolower(trim($email)), $services, true);
    }

    /** An active login the rule does not allow. */
    public static function refuses(User $user): bool
    {
        return self::enforced() && (bool) $user->is_active && ! self::isService((string) $user->email) && ! self::allows((string) $user->email);
    }
}
