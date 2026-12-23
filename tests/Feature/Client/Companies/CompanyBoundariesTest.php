<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\CompanyMemo;
use App\Client\Domain\Companies\CompanyStaff;
use App\Client\Domain\Notify\Notify;
use App\Client\Domain\Ops\Health\OpsHealth;
use App\Client\Http\OpenCompany;
use App\Domain\Printing\PrintJob;
use App\Models\Sales\SalesInvoice;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Tests\TestCase;

/** Where one company stops: pages, people, prints and the server's own checks. */
final class CompanyBoundariesTest extends TestCase
{
    private function company(string $slug): Company
    {
        return Company::query()->where('slug', $slug)->firstOrFail();
    }

    private function staffIn(string ...$slugs): User
    {
        $user = User::factory()->create(['access_type' => 'operator', 'is_active' => true]);
        DB::table('shared.company_user')->where('user_id', $user->id)->delete();
        foreach ($slugs as $slug) {
            DB::table('shared.company_user')->insert(['company_id' => $this->company($slug)->id, 'user_id' => $user->id, 'created_at' => now()]);
        }

        return $user;
    }

    public function test_a_login_without_a_chosen_company_reaches_only_the_choice_page_and_sign_out(): void
    {
        $this->actingAs($this->staffIn('other'));
        DB::table('shared.company_user')->where('company_id', $this->company('other')->id)->delete();
        session()->forget(OpenCompany::SESSION_KEY);

        $this->get('/admin/profile')->assertRedirect(route(OpenCompany::CHOICE_ROUTE));
        $this->get(route(OpenCompany::CHOICE_ROUTE))->assertOk();
        $this->post(route('filament.admin.auth.logout'))->assertRedirect();
        $this->assertGuest('web');
    }

    public function test_a_page_of_another_company_is_answered_with_a_reload_before_anything_hydrates(): void
    {
        $this->openCompany('other');
        $snapshot = json_encode(['data' => [], 'memo' => ['id' => 'x', 'name' => 'page', CompanyMemo::MEMO => $this->company('test')->id], 'checksum' => 'c']);

        try {
            CompanyMemo::refuseStale([['snapshot' => $snapshot, 'updates' => [], 'calls' => []]]);
            $this->fail('A stale page was let through.');
        } catch (HttpResponseException $e) {
            $body = json_decode((string) $e->getResponse()->getContent(), true);
            $this->assertSame($snapshot, $body['components'][0]['snapshot']);
            $this->assertStringEndsWith('/admin?'.CompanyMemo::RELOADED.'=1', $body['components'][0]['effects']['redirect']);
        }

        // A page of the open company passes.
        $fresh = json_encode(['data' => [], 'memo' => ['id' => 'y', 'name' => 'page', CompanyMemo::MEMO => $this->company('other')->id], 'checksum' => 'c']);
        CompanyMemo::refuseStale([['snapshot' => $fresh, 'updates' => [], 'calls' => []]]);
    }

    public function test_a_login_taken_off_a_company_loses_its_roles_there_and_hears_nothing_from_it(): void
    {
        $owner = $this->actingAsAdmin();
        $finance = $this->staffIn('test', 'other');
        $other = $this->openCompany('other');
        $group = CentralGroups::claim(CentralGroups::FINANCE);
        $group->users()->attach($finance->id);
        DB::table('user_right_overrides')->insert(['user_id' => $finance->id, 'menu_key' => 'sales_invoice', 'right' => 'view', 'allowed' => true]);
        $this->assertTrue(app(Notify::class)->role(CentralGroups::FINANCE)->contains('id', $finance->id));

        // Assigned again by hand only in `shared`, the role still in place: Notify asks the assignment too.
        DB::table('shared.company_user')->where('company_id', $other->id)->where('user_id', $finance->id)->delete();
        $this->assertFalse(app(Notify::class)->role(CentralGroups::FINANCE)->contains('id', $finance->id));
        DB::table('shared.company_user')->insert(['company_id' => $other->id, 'user_id' => $finance->id, 'created_at' => now()]);

        $this->openCompany('test');
        app(CompanyStaff::class)->sync($other, [], $owner);

        $this->openCompany('other');
        $this->assertSame(0, DB::table('access_group_users')->where('user_id', $finance->id)->count());
        $this->assertSame(0, DB::table('user_right_overrides')->where('user_id', $finance->id)->count());
        $log = DB::table('audit_logs')->where('action', 'company_user_removed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Finance', (string) $log->meta);
    }

    public function test_a_print_link_prints_only_in_the_company_it_was_made_in(): void
    {
        $this->actingAsAdmin();
        $customer = $this->sampleCustomer();
        $invoice = SalesInvoice::query()->create(['number' => 'INV-X-1', 'trans_date' => '2026-11-05', 'customer_id' => $customer->id, 'created_by' => auth()->id()]);
        $url = PrintJob::url($invoice);
        $this->assertStringContainsString('company=test', (string) $url);

        session([OpenCompany::SESSION_KEY => $this->company('other')->id]);
        $this->get((string) $url)->assertStatus(409)->assertSee('This print belongs to Test Company');
    }

    public function test_the_server_checks_read_the_home_company_whichever_is_open(): void
    {
        // A store that keeps its entries across a company switch, by prefix (the array store starts empty).
        config(['cache.default' => 'database']);
        $this->openCompany('test');
        OpsHealth::beat();

        $this->openCompany('other');
        $this->assertNull(Cache::get(OpsHealth::HEARTBEAT_KEY));
        $scheduler = collect(app(OpsHealth::class)->checks())->firstWhere('key', 'scheduler');
        $this->assertNotNull($scheduler);
        $this->assertStringNotContainsString('No heartbeat', (string) $scheduler->finding);
        $this->assertSame('other', app(CompanyContext::class)->current()?->slug);
    }

    public function test_a_save_from_a_tab_left_open_in_another_company_runs_nothing(): void
    {
        $admin = $this->actingAsAdmin();
        session([OpenCompany::SESSION_KEY => $this->company('test')->id]);
        $html = (string) $this->get('/admin/profile')->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $all);
        $snapshot = collect($all[1])->map(fn (string $s): string => html_entity_decode($s, ENT_QUOTES))
            ->first(fn (string $s): bool => str_ends_with((string) json_decode($s, true)['memo']['name'], 'EditProfile'));
        $this->assertNotNull($snapshot);
        $this->assertStringContainsString(CompanyMemo::MEMO, $snapshot);
        $save = fn (string $name) => $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            '_token' => csrf_token(),
            'components' => [['snapshot' => $snapshot, 'updates' => ['data.name' => $name], 'calls' => [['method' => 'save', 'params' => [], 'metadata' => []]]]],
        ]);

        // Another tab switched the browser to `other`; this tab saves the profile it still shows.
        session([OpenCompany::SESSION_KEY => $this->company('other')->id]);
        $response = $save('Stale Save')->assertOk();
        $to = (string) $response->json('components.0.effects.redirect');
        $this->assertStringEndsWith('/admin?'.CompanyMemo::RELOADED.'=1', $to);
        $this->assertNotSame('Stale Save', $admin->fresh()->name);
        $this->get($to)->assertOk();
        Notification::assertNotified('This page belonged to another company; it was reloaded.');

        // Back in its own company, the same save goes through.
        session([OpenCompany::SESSION_KEY => $this->company('test')->id]);
        $save('Fresh Save')->assertOk();
        $this->assertSame('Fresh Save', $admin->fresh()->name);
    }
}
