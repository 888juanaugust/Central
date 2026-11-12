<?php

namespace Tests\Feature\Client;

use App\Models\Company\AuditLog;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Only addresses on the company's mail domain sign in to the ERP, once STAFF_EMAIL_DOMAIN is set. */
class StaffDomainTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_the_rule_is_off_until_a_domain_is_set(): void
    {
        config(['client.staff.email_domain' => '']);

        $user = User::factory()->create(['email' => 'someone@gmail.com', 'is_active' => true]);

        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_an_active_login_outside_the_domain_is_refused_and_one_inside_is_made(): void
    {
        config(['client.staff.email_domain' => 'javaindo.org']);

        User::factory()->create(['email' => 'Keuangan@JavaIndo.org', 'is_active' => true]);
        $this->assertDatabaseHas('users', ['email' => 'Keuangan@JavaIndo.org']);

        try {
            User::factory()->create(['email' => 'someone@gmail.com', 'is_active' => true]);
            $this->fail('an address outside javaindo.org was given a login');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.email', $e->errors());
        }
        $this->assertDatabaseMissing('users', ['email' => 'someone@gmail.com']);

        // An inactive account outside the domain may stay on file; it cannot sign in.
        $inactive = User::factory()->create(['email' => 'old@example.com', 'is_active' => false]);
        $this->expectException(ValidationException::class);
        $inactive->update(['is_active' => true]);
    }

    public function test_the_portal_and_system_service_accounts_are_exempt(): void
    {
        config(['client.staff.email_domain' => 'javaindo.org']);

        foreach ([config('portal.actor_email'), config('stock.system_email')] as $email) {
            $service = User::query()->where('email', $email)->first() ?? User::factory()->create(['email' => $email, 'is_active' => true]);
            $service->update(['name' => 'Service '.$email, 'is_active' => true]); // saved under the rule without refusal
            $this->assertTrue($service->fresh()->is_active);
        }
    }

    public function test_the_command_lists_then_switches_off_the_logins_outside_the_domain(): void
    {
        // The seeded administrator is outside the domain too: an owner on it takes over first.
        User::factory()->create(['email' => 'owner@javaindo.org', 'access_type' => 'administrator', 'is_active' => true]);
        $outside = User::factory()->create(['email' => 'old.sales@gmail.com', 'is_active' => true]);
        $inside = User::factory()->create(['email' => 'marketing01@javaindo.org', 'is_active' => true]);
        config(['client.staff.email_domain' => 'javaindo.org']);

        $this->artisan('central:staff-domain')->assertSuccessful()->expectsOutputToContain('old.sales@gmail.com');
        $this->assertTrue($outside->fresh()->is_active, 'a dry run changes nothing');

        $this->artisan('central:staff-domain', ['--apply' => true])->assertSuccessful();
        $this->assertFalse($outside->fresh()->is_active);
        $this->assertTrue($inside->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_outside_domain_deactivated', 'document_id' => $outside->id]);
        $this->assertSame(0, AuditLog::query()->where('action', 'staff_outside_domain_deactivated')->where('document_id', $inside->id)->count());
    }

    public function test_the_command_refuses_without_a_domain(): void
    {
        config(['client.staff.email_domain' => '']);

        $this->artisan('central:staff-domain', ['--apply' => true])->assertFailed();
    }
}
