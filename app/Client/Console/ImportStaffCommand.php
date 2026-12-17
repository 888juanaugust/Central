<?php

declare(strict_types=1);

namespace App\Client\Console;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Sales\SalesPeople;
use App\Domain\Audit\Auditor;
use App\Models\Company\Branch;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff logins from a CSV the Owner writes on the server: email, role, name, branches and,
 * optionally, password. With a password in the file (12 characters or more) the login uses
 * it as given and is not asked to change it; without one it gets a temporary password,
 * printed once here and changed at the first sign-in. A password from the file is never
 * printed or logged; delete the file afterwards. A login that already exists is left as it
 * is, unless --update-existing: then its password (and role, when given) follow the file.
 * Marketing reads every branch; the others get the listed branch codes (separated by |),
 * else the default branch. Administrators are made on the Users screen.
 */
class ImportStaffCommand extends Command
{
    protected $signature = 'central:import-staff
        {file : A CSV with the header email,role,name,branches[,password]}
        {--update-existing : Set the password (and role) of logins that already exist}
        {--dry-run : Check the file and show what would be made, without writing}';

    protected $description = 'Create staff logins from a CSV, each with a temporary password to change at first sign-in';

    private const ROLES = [CentralGroups::FINANCE, CentralGroups::MARKETING, CentralGroups::SALES, CentralGroups::PURCHASING, CentralGroups::WAREHOUSE];

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (! is_readable($path)) {
            $this->error(__('The file :path cannot be read.', ['path' => $path]));

            return self::FAILURE;
        }

        $handle = fopen($path, 'r');
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), (array) fgetcsv($handle, null, ',', '"', ''));
        $dry = (bool) $this->option('dry-run');
        $updateExisting = (bool) $this->option('update-existing');
        $made = [];
        $failed = 0;

        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($row === [null] || trim(implode('', $row)) === '') {
                continue;
            }
            $data = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));
            $email = strtolower(trim((string) ($data['email'] ?? '')));
            $role = strtolower(trim((string) ($data['role'] ?? '')));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->warn(__('Skipped :email: not an email address.', ['email' => $email]));
                $failed++;

                continue;
            }
            if ($role !== '' && ! in_array($role, self::ROLES, true)) {
                $this->warn(__('Skipped :email: the role :role is not one this command gives (:roles).', ['email' => $email, 'role' => $role, 'roles' => implode(', ', self::ROLES)]));
                $failed++;

                continue;
            }
            $given = rtrim((string) ($data['password'] ?? ''), "\r\n");
            if ($given !== '' && mb_strlen($given) < 12) {
                $this->warn(__('Skipped :email: the password needs 12 characters or more.', ['email' => $email]));
                $failed++;

                continue;
            }

            $existing = User::query()->whereRaw('lower(email) = ?', [$email])->first();
            if ($existing !== null) {
                if (! $updateExisting || $given === '') {
                    $this->line(__(':email already exists; left as it is.', ['email' => $email]));

                    continue;
                }
                if (! $dry) {
                    DB::transaction(function () use ($existing, $given, $role): void {
                        $existing->forceFill(['password' => Hash::make($given), 'password_change_required' => false])->save();
                        if ($role !== '' && ! CentralGroups::isMember($existing, $role)) {
                            (CentralGroups::find($role) ?? CentralGroups::claim($role))->users()->attach($existing);
                        }
                        Auditor::log('staff_password_set', $existing, $existing->email, ['role' => $role ?: null]);
                    });
                }
                $made[] = [$email, $existing->name, $role ?: '-', $existing->branches()->orderBy('code')->pluck('code')->implode('|'), __('password set from the file')];

                continue;
            }

            $codes = array_values(array_filter(array_map('trim', explode('|', (string) ($data['branches'] ?? '')))));
            $branches = $role === CentralGroups::MARKETING
                ? Branch::query()->where('is_active', true)->pluck('id')->all()
                : ($codes === [] ? array_filter([Branch::default()?->id]) : Branch::query()->whereIn('code', $codes)->pluck('id')->all());
            if ($codes !== [] && $role !== CentralGroups::MARKETING && count($branches) !== count($codes)) {
                $this->warn(__('Skipped :email: unknown branch code in :codes.', ['email' => $email, 'codes' => implode('|', $codes)]));
                $failed++;

                continue;
            }

            $name = trim((string) ($data['name'] ?? '')) ?: self::nameFrom($email);
            $password = $given !== '' ? $given : Str::password(16, symbols: false);

            if (! $dry) {
                try {
                    DB::transaction(function () use ($email, $name, $password, $given, $role, $branches): void {
                        $user = new User(['name' => $name, 'email' => $email, 'access_type' => 'operator', 'is_active' => true, 'locale' => 'id']);
                        $user->forceFill(['password' => Hash::make($password), 'password_change_required' => $given === ''])->save();
                        if ($role !== '') {
                            (CentralGroups::find($role) ?? CentralGroups::claim($role))->users()->attach($user);
                        }
                        $user->branches()->sync(array_values($branches));
                        Auditor::log('staff_imported', $user, $email, ['role' => $role ?: null, 'branches' => array_values($branches)]);
                    });
                } catch (ValidationException $e) {
                    $this->warn(__('Skipped :email: :reason', ['email' => $email, 'reason' => collect($e->errors())->flatten()->first()]));
                    $failed++;

                    continue;
                }
            }

            $made[] = [$email, $name, $role ?: '-', Branch::query()->whereIn('id', $branches)->orderBy('code')->pluck('code')->implode('|'), $dry ? '-' : ($given !== '' ? __('from the file') : $password)];
        }
        fclose($handle);
        if (! $dry) {
            app(SalesPeople::class)->sync(); // every Sales login is a salesperson (Penjual) from today
        }

        if ($made !== []) {
            $this->table([__('Email'), __('Name'), __('Role'), __('Branches'), __('Temporary password')], $made);
        }
        $this->info($dry
            ? __('Dry run: :n login(s) would be made; nothing was written.', ['n' => count($made)])
            : __(':n login(s) made or updated. Hand each temporary password over privately; it is asked to be changed at the first sign-in and is not shown again. Delete the file now.', ['n' => count($made)]));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** "adminmarketing01" → "Adminmarketing 01", "keuangan.pajak" → "Keuangan Pajak". */
    private static function nameFrom(string $email): string
    {
        $local = Str::before($email, '@');
        $words = preg_replace('/(\d+)$/', ' $1', str_replace(['.', '_', '-'], ' ', $local));

        return Str::title(trim((string) $words));
    }
}
