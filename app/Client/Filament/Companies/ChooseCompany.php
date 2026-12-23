<?php

declare(strict_types=1);

namespace App\Client\Filament\Companies;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\StaffCompanies;
use App\Client\Http\OpenCompany;
use App\Domain\Audit\Auditor;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\SimplePage;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * "Choose company": where a login assigned to several companies lands after
 * signing in, and where "Switch company" in the profile menu leads. One card
 * per company it may enter; choosing one opens the workspace in it.
 */
final class ChooseCompany extends SimplePage
{
    protected string $view = 'client.companies.choose-company';

    public function mount(): void
    {
        if (! Filament::auth()->check()) {
            $this->redirect(Filament::getLoginUrl());
        }
    }

    /** No topbar: the page carries its own "Sign out", and no company is open yet for the bell or the menu. */
    public function hasTopbar(): bool
    {
        return false;
    }

    /** "Switch company" shows only for a login that may enter more than one. */
    public static function canSwitch(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && app(StaffCompanies::class)->companiesOf($user)->count() > 1;
    }

    public function getTitle(): string|Htmlable
    {
        return __('Choose company');
    }

    /** @return Collection<int, Company> */
    public function companies(): Collection
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? app(StaffCompanies::class)->companiesOf($user) : collect();
    }

    /** @return array<int, string> company id → the login's access groups there, joined ("Administrator" for an administrator) */
    public function groupsByCompany(): array
    {
        $user = Filament::auth()->user();
        if (! $user instanceof User) {
            return [];
        }
        $groups = [];
        foreach ($this->companies() as $company) {
            $groups[$company->id] = $user->isAdministrator()
                ? __('Administrator')
                : app(CompanyContext::class)->run($company, fn (): string => $user->accessGroups()->orderBy('name')->pluck('name')->implode(', '));
        }

        return $groups;
    }

    public function openCompanyId(): ?int
    {
        $id = session(OpenCompany::SESSION_KEY);

        return $id === null ? null : (int) $id;
    }

    public function choose(int $companyId): void
    {
        $user = Filament::auth()->user();
        $company = $user instanceof User ? $this->companies()->firstWhere('id', $companyId) : null;
        if ($company === null) {
            abort(403, __('You are not assigned to that company.'));
        }

        session()->put(OpenCompany::SESSION_KEY, $company->id);
        session()->regenerate();

        app(CompanyContext::class)->run($company, fn () => Auditor::log('company_opened', $user, null, ['company' => $company->slug]));

        $this->redirect(Filament::getUrl(), navigate: false);
    }
}
