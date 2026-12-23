<?php

namespace Tests;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\SharedSchema;
use App\Client\Http\OpenCompany;
use App\Domain\Shared\Format;
use App\Models\User;
use App\Modules\ModuleRegistry;
use Database\Seeders\Demo\DemoCompanySeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\Fixtures;

abstract class TestCase extends BaseTestCase
{
    use Fixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Format::forgetSymbol();
    }

    /**
     * Once per run: the shared schema and two companies, `test` (the home
     * company, open in every test) and `other` (for isolation tests), each
     * migrated and empty. Each test then runs in a transaction, as before.
     */
    protected function refreshTestDatabase(): void
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());
            foreach ([['test', 'Test Company', true], ['other', 'Other Company', false]] as [$slug, $name, $home]) {
                $company = Company::query()->create(['slug' => $slug, 'name' => $name, 'schema' => SharedSchema::companySchema($slug), 'is_home' => $home, 'sort' => $home ? 0 : 1, 'storage_root' => $home ? null : 'companies/'.$slug]);
                $this->app->make('migrator')->migrateCompany($company);
            }
            $this->app[Kernel::class]->setArtisan(null);
            RefreshDatabaseState::$migrated = true;
        }

        // Every test works in company `test`, as a staff session that chose it.
        $company = $this->openCompany('test');
        $this->withSession([OpenCompany::SESSION_KEY => $company->id]);
        $this->beginDatabaseTransaction();
    }

    /** Open one of the test companies (`test`, `other`) for what follows. */
    protected function openCompany(string $slug): Company
    {
        $company = Company::query()->where('slug', $slug)->firstOrFail();
        $this->app->make(CompanyContext::class)->open($company);

        return $company;
    }

    /** The demo company on top of the defaults: brands, categories, customers, vendors, items with opening stock. */
    protected function seedDemo(): void
    {
        $this->seed(DemoCompanySeeder::class);
    }

    /** Switch every module on, so a test sees every screen whatever the defaults say. */
    protected function enableAllModules(): void
    {
        app(ModuleRegistry::class)->enableAll();
    }

    /** Drop the per-request singletons, as a new HTTP request would (Filament mounts the sidebar once per request). */
    protected function freshRequest(): void
    {
        app()->forgetScopedInstances();
    }

    /** Log in as an administrator, who passes every access check. */
    protected function actingAsAdmin(): User
    {
        auth()->forgetUser(); // made by the system: an operator signed in before may not make an administrator
        $user = User::factory()->create([
            'access_type' => 'administrator',
            'is_active' => true,
        ]);
        $this->actingAs($user);

        return $user;
    }
}
