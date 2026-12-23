<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\CompanyStaff;
use App\Domain\Audit\Auditor;
use App\Filament\Resources\Settings\Users\Pages\ListUsers;
use App\Models\Company\AuditLog;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

final class UsersPerCompanyTest extends TestCase
{
    private function company(string $slug): Company
    {
        return Company::query()->where('slug', $slug)->firstOrFail();
    }

    public function test_users_screen_lists_the_open_companys_logins(): void
    {
        $this->actingAsAdmin();
        $here = User::factory()->create(['name' => 'Dewi Di Sini']);
        $there = app(CompanyContext::class)->run($this->company('other'), fn () => User::factory()->create(['name' => 'Budi Di Sana']));

        Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$here])->assertCanNotSeeTableRecords([$there]);

        $this->openCompany('other');
        Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$there])->assertCanNotSeeTableRecords([$here]);
    }

    public function test_groups_are_per_company(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->accessGroups()->attach(CentralGroups::claim(CentralGroups::SALES)->id);

        app(CompanyContext::class)->run($this->company('other'), function () use ($user) {
            $this->seed();
            $user->accessGroups()->attach(CentralGroups::claim(CentralGroups::FINANCE)->id);
            $this->assertTrue(CentralGroups::isMember($user->fresh(), CentralGroups::FINANCE));
            $this->assertFalse(CentralGroups::isMember($user->fresh(), CentralGroups::SALES));
        });

        $this->assertTrue(CentralGroups::isMember($user->fresh(), CentralGroups::SALES));
        $this->assertFalse(CentralGroups::isMember($user->fresh(), CentralGroups::FINANCE));
    }

    public function test_removed_login_still_named_on_history(): void
    {
        $owner = $this->actingAsAdmin();
        $other = $this->company('other');
        $clerk = User::factory()->create(['name' => 'Rina Kasir']);
        app(CompanyStaff::class)->sync($other, [$clerk->id], $owner);
        app(CompanyContext::class)->run($other, fn () => Auditor::log('note_made', null, 'A note', userId: $clerk->id));

        app(CompanyStaff::class)->sync($other, [], $owner);

        app(CompanyContext::class)->run($other, fn () => $this->assertSame('Rina Kasir', AuditLog::query()->where('action', 'note_made')->firstOrFail()->user?->name));
    }
}
