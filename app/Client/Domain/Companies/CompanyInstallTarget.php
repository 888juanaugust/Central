<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Domain\Setup\Contracts\InstallTarget;
use App\Domain\Setup\InstallOptions;

/**
 * `erp:install` writes into the open company; with none open, into the home
 * company; with no company yet (a first install), into a new home company,
 * created here with the slug given (`main` by default).
 */
final class CompanyInstallTarget implements InstallTarget
{
    public function __construct(private readonly CompanyContext $context, private readonly CompanyCreator $creator) {}

    public function prepare(InstallOptions $options): void
    {
        $open = $this->context->current();
        if ($open !== null && Company::query()->whereKey($open->id)->exists()) {
            return;
        }
        $home = Company::query()->where('is_home', true)->first()
            ?? $this->creator->register($options->companySlug ?? 'main', $options->company, home: true);
        $this->context->open($home);
        $this->creator->assignAdministrators($home);
    }
}
