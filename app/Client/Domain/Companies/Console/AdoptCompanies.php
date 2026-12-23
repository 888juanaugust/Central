<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies\Console;

use App\Client\Domain\Companies\AdoptLegacySchema;
use App\Client\Domain\Companies\CompanyCreator;
use App\Client\Domain\Companies\SharedSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Once, on the server, after the code for several companies is deployed:
 * today's database becomes the first company (docs/DEPLOY.md, several companies).
 */
final class AdoptCompanies extends Command
{
    protected $signature = 'central:adopt-companies
        {--slug=javaindo : The company\'s short name, letters and digits}
        {--name= : The company\'s name (default: the company name in Preferences)}
        {--if-needed : Do nothing, successfully, when there is nothing to adopt (already adopted, or a new database)}
        {--without-backup : Adopt without first taking a backup with central:backup}';

    protected $description = 'Make this single-company database the first of several companies';

    public function handle(AdoptLegacySchema $adopt): int
    {
        $slug = (string) $this->option('slug');
        if (preg_match(CompanyCreator::SLUG, $slug) !== 1) {
            $this->components->error(__('The short name takes 2 to 31 lower-case letters and digits, starting with a letter.'));

            return self::FAILURE;
        }
        if ($this->option('if-needed') && ! $this->needed()) {
            $this->line(__('Nothing to adopt: the database already keeps its companies apart, or holds none yet.'));

            return self::SUCCESS;
        }
        $name = (string) ($this->option('name') ?: $this->companyName() ?: $slug);

        // A copy of the books as they stand, before anything moves (the run is recorded with them).
        if (! $this->option('without-backup')) {
            $db = DB::connection();
            $path = $db->getConfig('search_path');
            $db->useSearchPath('public');
            try {
                $code = $this->call('central:backup', ['--note' => 'Before several companies', '--no-prune' => true]);
            } finally {
                $db->useSearchPath((string) $path);
            }
            if ($code !== self::SUCCESS) {
                $this->components->error(__('The backup failed, so nothing was adopted. Fix the backup, or pass --without-backup once a copy is safe.'));

                return self::FAILURE;
            }
        }

        try {
            $company = $adopt->run('public', SharedSchema::NAME, SharedSchema::companySchema($slug), $slug, $name);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(__(':name is now the company :slug, in the schema :schema; every login is assigned to it.', ['name' => $company->name, 'slug' => $company->slug, 'schema' => $company->schema]));

        return self::SUCCESS;
    }

    /** Adoption is needed while the logins still live in the single-company schema and no company is registered. */
    private function needed(): bool
    {
        // A database out of reach fails here, loudly: "nothing to adopt" would be a guess.
        return Schema::hasTable('public.users') && ! Schema::hasTable(SharedSchema::NAME.'.companies');
    }

    private function companyName(): ?string
    {
        try {
            // Preferences hold JSON: "PT Contoh" is stored with its quotes.
            $value = DB::table('public.preferences')->where('key', 'company.name')->value('value');
            $decoded = is_string($value) ? json_decode($value, true) : null;

            return is_string($decoded) ? $decoded : $value;
        } catch (Throwable) {
            return null;
        }
    }
}
