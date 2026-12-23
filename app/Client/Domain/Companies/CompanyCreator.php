<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Client\Domain\Customers\CustomerCopy;
use App\Client\Domain\Customers\Mirroring;
use App\Domain\Audit\Auditor;
use App\Domain\Setup\Installer;
use App\Domain\Setup\InstallOptions;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A new company: its row in the shared schema, its own schema built by the
 * migrations, then everything a first install does (company details, base
 * currency, modules, defaults, Central's groups and masters), all in one
 * transaction. Every active administrator is assigned to it.
 */
final class CompanyCreator
{
    public const SLUG = '/^[a-z][a-z0-9]{1,30}$/';

    public function __construct(private readonly CompanyContext $context) {}

    /** The row and its migrated schema, without installing anything into it. */
    public function register(string $slug, string $name, bool $home = false): Company
    {
        if (preg_match(self::SLUG, $slug) !== 1) {
            throw new InvalidArgumentException(__('The short name takes 2 to 31 lower-case letters and digits, starting with a letter.'));
        }
        if (Company::query()->where('slug', $slug)->exists()) {
            throw new InvalidArgumentException(__('A company with the short name :slug exists already.', ['slug' => $slug]));
        }
        $company = Company::query()->create([
            'slug' => $slug,
            'name' => $name,
            'schema' => SharedSchema::companySchema($slug),
            'storage_root' => $home ? null : 'companies/'.$slug,
            'sort' => (int) Company::query()->max('sort') + 1,
            'is_active' => true,
            'is_home' => $home,
        ]);
        $this->context->run($company, fn () => app('migrator')->migrateCompany($company, ['pretend' => false]));

        return $company;
    }

    public function create(string $slug, InstallOptions $options, ?User $by = null): Company
    {
        // Every migration and the install's seeders, in one go: more than a web request's usual limit.
        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }

        return DB::transaction(function () use ($slug, $options, $by): Company {
            $company = $this->register($slug, $options->company);
            // The install seeds the new company's own defaults, and nobody else's.
            Mirroring::paused(fn () => $this->context->run($company, function () use ($company, $options, $by): void {
                app(Installer::class)->installCompany($options);
                Auditor::log('company_created', null, $company->name, ['slug' => $company->slug], userId: $by?->getKey());
            }));
            $this->assignAdministrators($company, $by);
            // Customers are shared: the new company starts with every one of them and the terms behind them.
            $home = Company::query()->where('is_home', true)->first();
            if ($home !== null && $home->isNot($company)) {
                app(CustomerCopy::class)->into($company, $home);
            }

            return $company;
        });
    }

    public function assignAdministrators(Company $company, ?User $by = null): void
    {
        $now = now();
        foreach (User::query()->where('access_type', 'administrator')->where('is_active', true)->pluck('id') as $id) {
            DB::table('shared.company_user')->insertOrIgnore(['company_id' => $company->id, 'user_id' => $id, 'created_by' => $by?->getKey(), 'created_at' => $now]);
        }
    }
}
