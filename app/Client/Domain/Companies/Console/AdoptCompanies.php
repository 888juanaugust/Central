<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies\Console;

use App\Client\Domain\Companies\AdoptLegacySchema;
use App\Client\Domain\Companies\SharedSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Once, on the server, after the code for several companies is deployed:
 * today's database becomes the first company (docs/DEPLOY.md, several companies).
 */
final class AdoptCompanies extends Command
{
    protected $signature = 'central:adopt-companies
        {--slug=javaindo : The company\'s short name, letters and digits}
        {--name= : The company\'s name (default: the company name in Preferences)}';

    protected $description = 'Make this single-company database the first of several companies';

    public function handle(AdoptLegacySchema $adopt): int
    {
        $slug = (string) $this->option('slug');
        if (preg_match('/^[a-z][a-z0-9]{1,30}$/', $slug) !== 1) {
            $this->components->error('The slug takes 2 to 31 lower-case letters and digits, starting with a letter.');

            return self::FAILURE;
        }
        $name = (string) ($this->option('name') ?: $this->companyName() ?: $slug);

        try {
            $company = $adopt->run('public', SharedSchema::NAME, SharedSchema::companySchema($slug), $slug, $name);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$company->name} is now the company {$company->slug}, in the schema {$company->schema}; every login is assigned to it.");

        return self::SUCCESS;
    }

    private function companyName(): ?string
    {
        try {
            return DB::table('public.preferences')->where('key', 'company.name')->value('value');
        } catch (Throwable) {
            return null;
        }
    }
}
