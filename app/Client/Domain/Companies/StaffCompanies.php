<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Models\User;
use Illuminate\Support\Collection;

/** Which companies a staff login may enter: the active ones it is assigned to (an administrator, every active one). */
final class StaffCompanies
{
    /** @return Collection<int, Company> */
    public function companiesOf(User $user): Collection
    {
        return Company::query()
            ->where('is_active', true)
            ->when(! $user->isAdministrator(), fn ($query) => $query->whereIn('id', fn ($sub) => $sub->select('company_id')->from('shared.company_user')->where('user_id', $user->getKey())))
            ->orderByDesc('is_home')->orderBy('sort')->orderBy('name')
            ->get();
    }

    public function onlyCompany(User $user): ?Company
    {
        $companies = $this->companiesOf($user);

        return $companies->count() === 1 ? $companies->first() : null;
    }

    public function mayEnter(User $user, Company $company): bool
    {
        return $this->companiesOf($user)->contains('id', $company->id);
    }
}
