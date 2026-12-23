<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies\Console;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Customers\CustomerCopy;
use Illuminate\Console\Command;
use RuntimeException;

/** Brings the other companies level with one company's customers and the terms behind them. */
final class ShareCustomers extends Command
{
    protected $signature = 'central:share-customers
        {--from= : The company to copy from (default: the home company)}
        {--into=* : The companies to bring level (default: every other company)}';

    protected $description = "Copy one company's customers and their terms into the other companies";

    public function handle(CustomerCopy $copy): int
    {
        $from = $this->option('from') ? Company::bySlug((string) $this->option('from')) : Company::home();
        if ($from === null) {
            $this->components->error(__('No company :slug.', ['slug' => (string) $this->option('from')]));

            return self::FAILURE;
        }
        $into = Company::query()->where('id', '!=', $from->id)
            ->when($this->option('into') !== [], fn ($q) => $q->whereIn('slug', (array) $this->option('into')))
            ->orderBy('sort')->get();

        $failed = false;
        foreach ($into as $company) {
            try {
                $done = $copy->into($company, $from);
                $this->components->info(__(':company: :customers customer(s) and :masters term row(s) from :from.', ['company' => $company->name, 'customers' => $done['customers'], 'masters' => $done['masters'], 'from' => $from->name]));
            } catch (RuntimeException $e) {
                $this->components->error($e->getMessage());
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
