<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Filament\Resources\Companies\CompanyResource;
use App\Client\Filament\Resources\Companies\Pages\ManageCompanies;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

final class CompanyScreenTest extends TestCase
{
    private function company(string $slug): Company
    {
        return Company::query()->where('slug', $slug)->firstOrFail();
    }

    /** @return list<int> */
    private function staffOf(Company $company): array
    {
        return DB::table('shared.company_user')->where('company_id', $company->id)->orderBy('user_id')->pluck('user_id')->map(fn ($id): int => (int) $id)->all();
    }

    public function test_only_an_administrator_sees_companies(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $this->actingAs($operator);
        $this->get(CompanyResource::getUrl())->assertForbidden();

        $this->actingAsAdmin();
        $this->get(CompanyResource::getUrl())->assertOk()->assertSee('Test Company')->assertSee('Other Company');
    }

    public function test_creates_a_company_from_the_screen(): void
    {
        $owner = $this->actingAsAdmin();

        Livewire::test(ManageCompanies::class)
            ->callAction('create', data: ['name' => 'PT Contoh Tiga', 'slug' => 'tiga', 'tax_id' => '0123456789012345', 'fiscal_year_start' => 1, 'modules' => ['payroll']])
            ->assertHasNoActionErrors();

        $company = $this->company('tiga');
        $this->assertContains($owner->id, $this->staffOf($company));
        app(CompanyContext::class)->run($company, function () {
            $this->assertSame('PT Contoh Tiga', app(Preferensi::class)->get(PreferensiKey::CompanyName));
            $this->assertTrue(DB::table('audit_logs')->where('action', 'company_created')->exists());
        });
    }

    public function test_a_taken_or_bad_short_name_is_refused(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ManageCompanies::class)
            ->callAction('create', data: ['name' => 'Again', 'slug' => 'other', 'fiscal_year_start' => 1])
            ->assertHasActionErrors(['slug']);
        Livewire::test(ManageCompanies::class)
            ->callAction('create', data: ['name' => 'Bad', 'slug' => 'Bad Name', 'fiscal_year_start' => 1])
            ->assertHasActionErrors(['slug']);
    }

    public function test_assigns_and_removes_staff_audited(): void
    {
        $owner = $this->actingAsAdmin();
        $other = $this->company('other');
        $clerk = User::factory()->create(['name' => 'Rina Kasir', 'is_active' => true]);

        Livewire::test(ManageCompanies::class)
            ->callTableAction('edit', $other, data: ['name' => 'Other Company', 'staff' => [$clerk->id]])
            ->assertHasNoTableActionErrors();
        $this->assertContains($clerk->id, $this->staffOf($other));

        Livewire::test(ManageCompanies::class)
            ->callTableAction('edit', $other, data: ['name' => 'Other Company', 'staff' => []])
            ->assertHasNoTableActionErrors();
        $this->assertNotContains($clerk->id, $this->staffOf($other));
        $this->assertContains($owner->id, $this->staffOf($other), 'an administrator stays');

        app(CompanyContext::class)->run($other, function () {
            $this->assertSame(['company_user_assigned', 'company_user_removed'], DB::table('audit_logs')->where('reference', 'Rina Kasir')->orderBy('id')->pluck('action')->all());
        });
        $this->assertFalse(DB::table('audit_logs')->where('reference', 'Rina Kasir')->where('action', 'like', 'company_user_%')->exists(), 'logged in the company concerned only');
    }

    public function test_the_home_company_stays_active(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ManageCompanies::class)
            ->callTableAction('edit', $this->company('test'), data: ['name' => 'Test Company', 'is_active' => false])
            ->assertHasNoTableActionErrors();

        $this->assertTrue($this->company('test')->is_active);
    }

    public function test_a_company_switched_off_is_not_offered(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ManageCompanies::class)
            ->callTableAction('edit', $this->company('other'), data: ['name' => 'Other Company', 'is_active' => false])
            ->assertHasNoTableActionErrors();

        $this->assertFalse($this->company('other')->is_active);
        app(CompanyContext::class)->run($this->company('other'), fn () => $this->assertTrue(DB::table('audit_logs')->where('action', 'company_changed')->exists()));
    }
}
