<?php

declare(strict_types=1);

namespace App\Client\Http;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\StaffCompanies;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens the company a request works in, before anything reads a company's
 * table. On the staff panel: the company the signed-in login chose (the only
 * one it is assigned to, chosen for it), else, on the sign-in and choice
 * pages, the home company, and on any other screen a redirect to the choice
 * page. The buyer portal and the public site (`OpenCompany:home`): always the
 * home company, Javaindo's. Any other web route (a signed photo link, the
 * Livewire endpoint before a page's own middleware replays): the company a
 * staff session chose, else the home company.
 */
final class OpenCompany
{
    public const SESSION_KEY = 'central.company';

    public const CHOICE_ROUTE = 'filament.admin.pages.choose-company';

    public function __construct(private readonly CompanyContext $context, private readonly StaffCompanies $staff) {}

    public const HOME = 'home';

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $panel = $this->panelOf($request);
        // A route that names the home company takes it, whichever of its two OpenCompany entries runs last.
        $home = $mode === self::HOME || in_array(self::class.':'.self::HOME, (array) $request->route()?->gatherMiddleware(), true);
        if ($home || $panel === 'portal') {
            $this->enter(Company::home());

            return $next($request);
        }

        $user = auth('web')->user();
        $chosen = $this->chosen($request);
        if ($panel !== 'admin') {
            $this->enter($chosen ?? Company::home());

            return $next($request);
        }

        if ($chosen === null && $user !== null && ($only = $this->staff->onlyCompany($user)) !== null) {
            $request->session()->put(self::SESSION_KEY, $only->id);
            $chosen = $only;
        }
        if ($chosen !== null) {
            $this->enter($chosen);

            return $next($request);
        }

        $this->enter(Company::home());
        if ($user === null || $this->needsNoCompany($request)) {
            return $next($request);
        }

        return redirect()->route(self::CHOICE_ROUTE);
    }

    /** The company in the session, while the signed-in login is still assigned to it and it is active. */
    private function chosen(Request $request): ?Company
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        $user = auth('web')->user();
        if ($id === null || $user === null) {
            return null;
        }
        $company = $this->staff->companiesOf($user)->firstWhere('id', (int) $id);
        if ($company === null) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return $company;
    }

    /** Open the company unless it is open already (what a request remembered of it stays). */
    private function enter(Company $company): void
    {
        if (! $company->is($this->context->current())) {
            $this->context->open($company);
        }
    }

    /** The panel a route belongs to, from its `panel:<id>` middleware (the Livewire endpoint carries none). */
    private function panelOf(Request $request): ?string
    {
        foreach ((array) $request->route()?->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'panel:')) {
                return substr($middleware, 6);
            }
        }

        return null;
    }

    private function needsNoCompany(Request $request): bool
    {
        $name = (string) $request->route()?->getName();

        return $name === self::CHOICE_ROUTE || str_starts_with($name, 'filament.admin.auth.');
    }
}
