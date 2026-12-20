<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Pages\Reports\IncomeTaxArt21Return;
use App\Filament\Pages\Reports\WithholdingSlips;
use App\Filament\Resources\Company\Employees\EmployeeResource;
use App\Filament\Resources\Company\SalaryComponents\SalaryComponentResource;
use App\Filament\Resources\GeneralLedger\PayrollEntries\PayrollEntryResource;
use App\Models\Company\SalaryComponent;
use App\Models\User;
use App\Modules\ModuleRegistry;
use Tests\TestCase;

/** Central runs payroll, and Keuangan keeps the employees, the pay and the Art. 21 forms (Drive: "Fitur Keuangan"). */
class PayrollForFinanceTest extends TestCase
{
    private function member(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        CentralGroups::claim($role)->users()->attach($user);

        return $user;
    }

    /** @return array<string, string> what each screen is called → its URL */
    private function payrollScreens(): array
    {
        return [
            'Employees' => EmployeeResource::getUrl('index'),
            'Salary components' => SalaryComponentResource::getUrl('index'),
            'Payroll entries' => PayrollEntryResource::getUrl('index'),
            'Art. 21 return' => IncomeTaxArt21Return::getUrl(),
            'A1 slips' => WithholdingSlips::getUrl(),
        ];
    }

    public function test_a_fresh_install_starts_with_payroll_and_its_salary_components(): void
    {
        $this->assertTrue((bool) config('client.features.payroll'));

        $this->artisan('erp:install', ['--no-interaction' => true, '--company' => 'Example Co', '--admin-email' => 'owner@example.test', '--admin-password' => 'secret-pass-12', '--no-demo' => true])
            ->assertSuccessful();

        $this->assertTrue(app(ModuleRegistry::class)->isEnabled('payroll'));
        $this->assertGreaterThanOrEqual(4, SalaryComponent::query()->count(), 'the module\'s default components');
    }

    public function test_finance_opens_the_employees_the_pay_and_the_art21_forms_and_sales_does_not(): void
    {
        $this->seed();
        app(Preferensi::class)->set(PreferensiKey::Payroll, true);
        $finance = $this->member(CentralGroups::FINANCE);
        $sales = $this->member(CentralGroups::SALES);

        foreach ($this->payrollScreens() as $name => $url) {
            $this->freshRequest();
            $this->actingAs($finance)->get($url)->assertOk();
            $this->freshRequest();
            $this->actingAs($sales)->get($url)->assertForbidden();
        }
    }

    public function test_with_payroll_off_finance_keeps_the_employees_but_not_the_pay(): void
    {
        $this->seed();
        app(Preferensi::class)->set(PreferensiKey::Payroll, false);
        $finance = $this->member(CentralGroups::FINANCE);
        $this->actingAs($finance);

        $this->get(EmployeeResource::getUrl('index'))->assertOk();
        foreach (['Salary components', 'Payroll entries', 'Art. 21 return', 'A1 slips'] as $name) {
            $this->freshRequest();
            $this->get($this->payrollScreens()[$name])->assertForbidden();
        }
    }
}
