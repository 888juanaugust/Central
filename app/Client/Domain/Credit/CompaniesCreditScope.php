<?php

declare(strict_types=1);

namespace App\Client\Domain\Credit;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Domain\Sales\CreditScope;

/**
 * Central's credit counts every active company: a customer is the same
 * record everywhere, so its debt in each company is computed by the same
 * code with that company's tables on the search path for the moment.
 */
final class CompaniesCreditScope extends CreditScope
{
    public function __construct(private readonly CompanyContext $context) {}

    public function each(callable $count): array
    {
        $results = [['', $count(true)]];
        $open = $this->context->current();
        if ($open === null) {
            return $results;
        }
        foreach (Company::query()->where('is_active', true)->whereKeyNot($open->id)->orderBy('sort')->orderBy('id')->get() as $company) {
            $results[] = [(string) $company->name, $this->context->readIn($company, fn () => $count(false))];
        }

        return $results;
    }
}
