<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\CompanyCreator;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Setup\InstallOptions;
use App\Models\Company\Currency;
use App\Models\Settings\AccessGroup;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CreateCompanyTest extends TestCase
{
    private function installOptions(string $name = 'PT Contoh Tiga'): InstallOptions
    {
        return new InstallOptions(company: $name, taxId: '0123456789012345', adminEmail: 'owner@example.test', adminPassword: 'secret-pass-12');
    }

    public function test_creates_a_company_ready_to_use(): void
    {
        $owner = $this->actingAsAdmin();
        app(Preferensi::class)->set(PreferensiKey::CompanyName, 'Test Company');

        $company = app(CompanyCreator::class)->create('third', $this->installOptions(), $owner);

        $this->assertSame(['third', 'company_third', false, 'companies/third'], [$company->slug, $company->schema, $company->is_home, $company->storage_root]);
        $this->assertTrue(DB::table('shared.company_user')->where('company_id', $company->id)->where('user_id', $owner->id)->exists());
        app(CompanyContext::class)->run($company, function () {
            $this->assertSame('PT Contoh Tiga', app(Preferensi::class)->get(PreferensiKey::CompanyName));
            $this->assertSame('IDR', Currency::query()->where('is_base', true)->value('code'));
            $this->assertNotNull(AccessGroup::query()->where('role_key', CentralGroups::FINANCE)->first());
            $this->assertTrue(DB::table('audit_logs')->where('action', 'company_created')->exists());
        });
        // the company that was open is untouched and open again
        $this->assertSame('test', app(CompanyContext::class)->current()?->slug);
        $this->assertSame('Test Company', app(Preferensi::class)->get(PreferensiKey::CompanyName));
    }

    public function test_refuses_a_bad_or_taken_slug(): void
    {
        foreach (['Third', 'x', 'test'] as $slug) {
            try {
                app(CompanyCreator::class)->create($slug, $this->installOptions());
                $this->fail("{$slug} was accepted");
            } catch (InvalidArgumentException) {
                $this->assertFalse(Company::query()->where('slug', $slug)->where('name', 'PT Contoh Tiga')->exists());
            }
        }
    }
}
