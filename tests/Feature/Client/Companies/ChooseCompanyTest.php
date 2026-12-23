<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\CompanyMemo;
use App\Client\Filament\Companies\ChooseCompany;
use App\Client\Http\OpenCompany;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

final class ChooseCompanyTest extends TestCase
{
    private function company(string $slug): Company
    {
        return Company::query()->where('slug', $slug)->firstOrFail();
    }

    /** A staff login assigned to the given companies, signed in, nothing chosen yet. */
    private function staffIn(string ...$slugs): User
    {
        $user = User::factory()->create(['access_type' => 'operator', 'is_active' => true]);
        DB::table('shared.company_user')->where('user_id', $user->id)->delete();
        foreach ($slugs as $slug) {
            DB::table('shared.company_user')->insert(['company_id' => $this->company($slug)->id, 'user_id' => $user->id, 'created_at' => now()]);
        }
        $this->actingAs($user);
        session()->forget(OpenCompany::SESSION_KEY);

        return $user;
    }

    public function test_several_companies_go_to_the_choice_page(): void
    {
        $this->staffIn('test', 'other');

        $this->get('/admin')->assertRedirect(route(OpenCompany::CHOICE_ROUTE));
        $this->get(route(OpenCompany::CHOICE_ROUTE))->assertOk()->assertSee('Test Company')->assertSee('Other Company');
    }

    public function test_one_company_goes_straight_in(): void
    {
        $this->staffIn('test');

        $this->get('/admin')->assertOk();
        $this->assertSame($this->company('test')->id, session(OpenCompany::SESSION_KEY));
    }

    public function test_no_company_shows_ask_the_owner(): void
    {
        $this->staffIn();

        $this->get('/admin')->assertRedirect(route(OpenCompany::CHOICE_ROUTE));
        $this->get(route(OpenCompany::CHOICE_ROUTE))->assertOk()->assertSee('ask the Owner to assign you')->assertDontSee('Test Company');
    }

    public function test_a_new_login_joins_the_open_company(): void
    {
        $user = User::factory()->create();

        $this->assertSame([$this->company('test')->id], DB::table('shared.company_user')->where('user_id', $user->id)->pluck('company_id')->all());
    }

    public function test_choice_lists_only_assigned_active_companies(): void
    {
        $this->actingAsAdmin();
        session()->forget(OpenCompany::SESSION_KEY);
        Livewire::test(ChooseCompany::class)->assertSee('Test Company')->assertSee('Other Company');

        $this->company('other')->update(['is_active' => false]);
        Livewire::test(ChooseCompany::class)->assertSee('Test Company')->assertDontSee('Other Company');

        $this->staffIn('test');
        Livewire::test(ChooseCompany::class)->assertSee('Test Company')->assertDontSee('Other Company');
    }

    public function test_choosing_opens_the_company_and_records_it(): void
    {
        $this->staffIn('test', 'other');
        $other = $this->company('other');

        Livewire::test(ChooseCompany::class)->call('choose', $other->id)->assertRedirect();

        $this->assertSame($other->id, session(OpenCompany::SESSION_KEY));
        app(CompanyContext::class)->run($other, fn () => $this->assertTrue(DB::table('audit_logs')->where('action', 'company_opened')->exists()));
    }

    public function test_an_unassigned_company_cannot_be_chosen(): void
    {
        $user = $this->staffIn('test', 'other');
        Livewire::test(ChooseCompany::class)->call('choose', $this->company('other')->id);

        // The Owner takes the login off the company it chose: its next request does not open it.
        DB::table('shared.company_user')->where('user_id', $user->id)->where('company_id', $this->company('other')->id)->delete();
        Livewire::test(ChooseCompany::class)->call('choose', $this->company('other')->id)->assertForbidden();
        $this->get('/admin')->assertOk();
        $this->assertSame('test', app(CompanyContext::class)->current()?->slug);
        $this->assertSame($this->company('test')->id, session(OpenCompany::SESSION_KEY));
    }

    public function test_switch_company_is_beside_sign_out(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin')->assertOk()->assertSeeInOrder(['Switch company', 'Sign out']);
    }

    public function test_switch_company_is_hidden_with_one_company(): void
    {
        $this->staffIn('test');

        $this->get('/admin')->assertOk()->assertDontSee('Switch company');
    }

    public function test_topbar_names_the_open_company(): void
    {
        $this->actingAsAdmin();
        session([OpenCompany::SESSION_KEY => $this->company('other')->id]);

        $this->get('/admin')->assertOk()->assertSee('ae-company-name', false)->assertSee('Other Company');
        $this->assertSame('other', app(CompanyContext::class)->current()?->slug);
    }

    public function test_stale_page_from_another_company_is_refused(): void
    {
        $this->staffIn('test', 'other');
        $page = Livewire::test(ChooseCompany::class);

        // Another tab switched the browser to company `other`; this page still belongs to `test`.
        $this->openCompany('other');
        $page->call('choose', $this->company('test')->id)
            ->assertRedirect(url('/admin').'?'.CompanyMemo::RELOADED.'=1');

        $this->assertNull(session(OpenCompany::SESSION_KEY));
    }

    public function test_site_and_portal_open_the_home_company(): void
    {
        $this->actingAsAdmin();
        session([OpenCompany::SESSION_KEY => $this->company('other')->id]);
        $this->openCompany('other');

        $this->get('/')->assertOk();
        $this->assertSame('test', app(CompanyContext::class)->current()?->slug);

        $this->openCompany('other');
        $this->get('/portal/login')->assertOk();
        $this->assertSame('test', app(CompanyContext::class)->current()?->slug);
    }
}
