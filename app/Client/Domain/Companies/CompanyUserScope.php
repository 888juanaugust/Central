<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Domain\Access\UserListScope;
use Illuminate\Database\Eloquent\Builder;

/** The Users screen of a company lists the logins assigned to it. */
final class CompanyUserScope extends UserListScope
{
    public function __construct(private readonly CompanyContext $context) {}

    public function apply(Builder $query): Builder
    {
        $open = $this->context->current();
        if ($open === null) {
            return $query->whereRaw('false');
        }

        return $query->whereIn($query->getModel()->qualifyColumn('id'), fn ($assigned) => $assigned->select('user_id')->from('shared.company_user')->where('company_id', $open->id));
    }
}
