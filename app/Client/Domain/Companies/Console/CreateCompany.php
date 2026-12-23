<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies\Console;

use App\Client\Domain\Companies\CompanyCreator;
use App\Domain\Setup\InstallOptions;
use App\Models\User;
use Illuminate\Console\Command;
use Throwable;

/** A new company from the command line, set up as a first install sets one up (the Companies screen does the same). */
final class CreateCompany extends Command
{
    protected $signature = 'central:create-company
        {slug : The short name: 2 to 31 lower-case letters and digits, starting with a letter}
        {--name= : The company\'s name}
        {--tax-id= : The company\'s NPWP}
        {--fiscal-year-start=1 : The month its fiscal year starts in (1-12)}
        {--enable=* : Optional modules to switch on}
        {--disable=* : Optional modules to switch off}';

    protected $description = 'Create a company with its own books';

    public function handle(CompanyCreator $creator): int
    {
        $owner = User::query()->where('access_type', 'administrator')->where('is_active', true)->orderBy('id')->first();
        if ($owner === null) {
            $this->components->error(__('No active administrator: install first.'));

            return self::FAILURE;
        }
        $options = new InstallOptions(
            company: (string) ($this->option('name') ?: $this->argument('slug')),
            taxId: $this->option('tax-id') ?: null,
            fiscalYearStart: (int) $this->option('fiscal-year-start'),
            adminName: $owner->name,
            adminEmail: $owner->email,
            enable: (array) $this->option('enable'),
            disable: (array) $this->option('disable'),
        );

        try {
            $company = $creator->create((string) $this->argument('slug'), $options, $owner);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
        $this->components->info(__(':name is ready, in the schema :schema.', ['name' => $company->name, 'schema' => $company->schema]));

        return self::SUCCESS;
    }
}
