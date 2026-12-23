<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies\Console;

use App\Client\Domain\Companies\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/** Run one artisan command in every active company in turn: `central:each-company "central:health --alert"`. */
final class EachCompany extends Command
{
    protected $signature = 'central:each-company {line : The command and its options, in quotes}';

    protected $description = 'Run a command once in every active company';

    public function handle(): int
    {
        $failed = 0;
        foreach (Company::query()->where('is_active', true)->orderByDesc('is_home')->orderBy('sort')->orderBy('id')->get() as $company) {
            $this->components->info($company->name);
            $code = Artisan::call($this->argument('line').' --in-company='.$company->slug, outputBuffer: $this->output);
            $failed += $code === self::SUCCESS ? 0 : 1;
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
