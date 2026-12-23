<?php

declare(strict_types=1);

namespace App\Domain\Access;

use Illuminate\Database\Eloquent\Builder;

/**
 * Which logins the Users screen lists. The base lists them all; a layer that
 * keeps several sets of books with one list of logins (Central's companies)
 * narrows it to the logins of the books open now.
 */
class UserListScope
{
    public function apply(Builder $query): Builder
    {
        return $query;
    }
}
