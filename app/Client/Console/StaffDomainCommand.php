<?php

declare(strict_types=1);

namespace App\Client\Console;

use App\Client\Access\StaffDomain;
use App\Domain\Audit\Auditor;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * The active staff logins outside the company's mail domain: listed, and with --apply
 * switched off (they then cannot sign in). Each one switched off is in the Activity Log.
 */
class StaffDomainCommand extends Command
{
    protected $signature = 'central:staff-domain
        {--apply : Switch off the logins outside the domain}';

    protected $description = 'List, and with --apply switch off, the staff logins outside STAFF_EMAIL_DOMAIN';

    public function handle(): int
    {
        if (! StaffDomain::enforced()) {
            $this->error(__('STAFF_EMAIL_DOMAIN is not set; set it in .env and run php artisan config:cache.'));

            return self::FAILURE;
        }

        $outside = User::query()->where('is_active', true)->orderBy('email')->get()
            ->filter(fn (User $user): bool => StaffDomain::refuses($user))->values();

        if ($outside->isEmpty()) {
            $this->info(__('Every active login is on @:domain.', ['domain' => StaffDomain::domain()]));

            return self::SUCCESS;
        }

        $this->table([__('Email'), __('Name'), __('Access type')], $outside->map(fn (User $user): array => [$user->email, $user->name, $user->isAdministrator() ? __('Administrator') : __('Operator')])->all());

        if (! $this->option('apply')) {
            $this->info(__(':n login(s) outside @:domain. Run again with --apply to switch them off.', ['n' => $outside->count(), 'domain' => StaffDomain::domain()]));

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($outside as $user) {
            try {
                $user->is_active = false;
                $user->save();
                Auditor::log('staff_outside_domain_deactivated', $user, $user->email, ['domain' => StaffDomain::domain()]);
            } catch (ValidationException $e) {
                $this->warn(__(':email kept: :reason', ['email' => $user->email, 'reason' => collect($e->errors())->flatten()->first()]));
                $failed++;
            }
        }
        $this->info(__(':n login(s) switched off.', ['n' => $outside->count() - $failed]));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
