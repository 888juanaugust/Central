<?php

namespace Tests\Feature\Client\Portal;

use App\Client\Filament\Resources\BuyerAccounts\Pages\ManageBuyerAccounts;
use App\Client\Models\CustomerUser;
use App\Client\Portal\Domain\BuyerAccounts;
use App\Client\Portal\Mail\PortalInvitation;
use App\Client\Portal\PortalActor;
use App\Domain\Company\CompanyIdentity;
use App\Models\Company\AuditLog;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** Staff open the portal's doors: an invitation with a set-password link, invited again, deactivated; the Portal user is seeded. */
class BuyerAccountsTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        Mail::fake();
    }

    private function accounts(): BuyerAccounts
    {
        return app(BuyerAccounts::class);
    }

    public function test_the_portal_user_and_its_group_are_seeded_once(): void
    {
        $portal = PortalActor::user();
        $this->assertSame('operator', $portal->access_type);
        $this->assertTrue($portal->is_active);
        $this->assertSame(['Portal'], $portal->accessGroups()->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['view', 'create', 'print'], AccessGroup::query()->where('name', 'Portal')->firstOrFail()->load('rights')->rightsMatrix()['customer__sales-order']);
        $this->assertCount(2, $portal->branches()->get(), 'every branch');

        $this->seed();
        $this->assertSame(1, User::query()->where('email', PortalActor::email())->count());
    }

    public function test_marketing_invites_a_buyer_and_the_link_sets_a_password(): void
    {
        $this->actingAs($this->marketing);
        $buyer = $this->accounts()->invite($this->customer, 'Budi', 'Budi@Toko.test', '0812', $this->marketing);

        $this->assertSame('budi@toko.test', $buyer->email, 'lower-cased');
        $this->assertSame($this->marketing->id, $buyer->created_by);
        $this->assertNotNull($buyer->fresh()->invited_at);
        $this->assertTrue($buyer->is_active);

        $url = null;
        Mail::assertQueued(PortalInvitation::class, function (PortalInvitation $mail) use ($buyer, &$url): bool {
            $url = $mail->url;

            return $mail->hasTo('budi@toko.test') && $mail->hasFrom((string) config('mail.from.address'), 'Javaindo') && $mail->hasSubject('Your portal account at Javaindo') && $mail->buyer->is($buyer) && str_contains($mail->url, '/portal/password-reset/reset') && str_contains($mail->url, 'signature=');
        });
        $text = (new PortalInvitation($buyer, (string) $url))->render();
        $this->assertStringContainsString($buyer->name, $text);
        // The customer reads the trading name, in the text and the signature, never the legal name.
        $this->assertStringContainsString('Javaindo opened a portal account', $text);
        $this->assertStringEndsWith('Javaindo', trim($text));
        $this->assertStringNotContainsString(app(CompanyIdentity::class)->letterhead()['name'], $text);
        auth()->forgetUser();
        $this->get((string) $url)->assertOk();

        $actions = AuditLog::query()->where('document_type', 'customer_user')->pluck('action')->all();
        $this->assertContains('portal_access_granted', $actions);
        $this->assertContains('portal_invitation_sent', $actions);
    }

    public function test_an_invitation_needs_an_active_customer_a_valid_address_and_a_new_one(): void
    {
        $this->actingAs($this->marketing);
        try {
            $this->accounts()->invite($this->customer, 'X', 'not-an-address', null, $this->marketing);
            $this->fail('bad email');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('valid email', $e->getMessage());
        }
        $this->accounts()->invite($this->customer, 'Budi', 'budi@toko.test', null, $this->marketing);
        try {
            $this->accounts()->invite($this->customer, 'Budi again', 'BUDI@toko.test', null, $this->marketing);
            $this->fail('duplicate');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already has a portal account', $e->getMessage());
        }
        $closed = $this->sampleCustomer(['name' => 'Closed', 'number' => 'C-CLOSED', 'is_active' => false, 'branch_id' => $this->jakarta->id]);
        try {
            $this->accounts()->invite($closed, 'Y', 'y@toko.test', null, $this->marketing);
            $this->fail('inactive customer');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not an active customer', $e->getMessage());
        }
        $this->assertSame(1, CustomerUser::query()->count());
    }

    public function test_inviting_again_deactivating_and_a_password_reset_are_on_the_record(): void
    {
        $this->actingAs($this->finance);
        $buyer = $this->accounts()->invite($this->customer, 'Budi', 'budi@toko.test', null, $this->finance);
        $this->accounts()->sendInvitation($buyer);
        Mail::assertQueuedCount(2);

        $this->accounts()->deactivate($buyer, $this->finance);
        $this->assertFalse($buyer->fresh()->is_active);
        $this->assertFalse($buyer->fresh()->canAccessPanel(Filament::getPanel('portal')));
        try {
            $this->accounts()->sendInvitation($buyer->fresh());
            $this->fail('invited a deactivated account');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('deactivated', $e->getMessage());
        }
        $this->accounts()->activate($buyer->fresh(), $this->finance);
        $this->assertTrue($buyer->fresh()->is_active);

        event(new PasswordReset($buyer->fresh()));
        $actions = AuditLog::query()->where('document_type', 'customer_user')->pluck('action')->all();
        $this->assertContains('portal_access_revoked', $actions);
        $this->assertContains('portal_password_reset', $actions);
    }

    public function test_the_screen_invites_and_sales_only_reads(): void
    {
        $this->actingAs($this->marketing);
        $this->get('/admin/client/buyer-accounts')->assertOk();
        Livewire::test(ManageBuyerAccounts::class)
            ->callAction('create', ['customer_id' => $this->customer->id, 'name' => 'Budi', 'email' => 'budi@toko.test', 'phone' => '0812'])
            ->assertHasNoActionErrors();
        $buyer = CustomerUser::query()->sole();
        $this->assertSame($this->marketing->id, $buyer->created_by);
        Mail::assertQueuedCount(1);

        Livewire::test(ManageBuyerAccounts::class)->callTableAction('invite', $buyer)->assertHasNoTableActionErrors();
        Mail::assertQueuedCount(2);
        Livewire::test(ManageBuyerAccounts::class)->callTableAction('edit', $buyer, ['name' => 'Budi S.', 'phone' => '0813', 'is_active' => false])->assertHasNoTableActionErrors();
        $this->assertFalse($buyer->fresh()->is_active);
        $this->assertSame('Budi S.', $buyer->fresh()->name);

        $this->actingAs($this->sales);
        $this->get('/admin/client/buyer-accounts')->assertOk();
        Livewire::test(ManageBuyerAccounts::class)->assertActionHidden('create');
    }

    public function test_finance_reads_the_buyer_accounts_and_changes_nothing(): void
    {
        $buyer = $this->accounts()->invite($this->customer, 'Budi', 'budi@toko.test', null, $this->marketing);

        $this->actingAs($this->finance);
        $this->get('/admin/client/buyer-accounts')->assertOk();
        Livewire::test(ManageBuyerAccounts::class)->assertCanSeeTableRecords([$buyer])
            ->assertActionHidden('create')
            ->assertTableActionHidden('edit', $buyer)
            ->assertTableActionHidden('invite', $buyer)
            ->assertTableActionHidden('delete', $buyer)
            ->assertTableActionHidden('setPassword', $buyer);
    }

    public function test_an_administrator_sets_a_buyers_password_and_nobody_else_can(): void
    {
        $buyer = $this->accounts()->invite($this->customer, 'Budi', 'budi@toko.test', null, $this->marketing);
        $token = $buyer->fresh()->remember_token;

        $this->actingAs($this->owner);
        Livewire::test(ManageBuyerAccounts::class)
            ->assertTableActionVisible('setPassword', $buyer)
            ->callTableAction('setPassword', $buyer, ['password' => '#WZB3*Lw?P%RYJ'])
            ->assertHasNoTableActionErrors();
        $buyer->refresh();
        $this->assertTrue(Hash::check('#WZB3*Lw?P%RYJ', $buyer->password));
        $this->assertNotSame($token, $buyer->remember_token, 'remember-me stops working');

        $log = AuditLog::query()->where('action', 'portal_password_set')->sole();
        $this->assertSame($this->owner->id, $log->user_id);
        $this->assertStringNotContainsString('WZB3', json_encode($log->meta), 'no password in the log');

        // The same strength rule as a buyer's own password.
        Livewire::test(ManageBuyerAccounts::class)
            ->callTableAction('setPassword', $buyer, ['password' => 'test123'])
            ->assertHasTableActionErrors(['password']);
        $this->assertTrue(Hash::check('#WZB3*Lw?P%RYJ', $buyer->fresh()->password));

        // Marketing holds every right on the screen, yet the action is the administrator's alone, on the screen and in the service.
        $this->actingAs($this->marketing);
        Livewire::test(ManageBuyerAccounts::class)->assertTableActionHidden('setPassword', $buyer);
        try {
            $this->accounts()->setPassword($buyer, 'Another-long-pass-9', $this->marketing);
            $this->fail('a non-administrator set a buyer password');
        } catch (RuntimeException) {
        }
        $this->assertTrue(Hash::check('#WZB3*Lw?P%RYJ', $buyer->fresh()->password));
    }

    public function test_a_suggested_password_passes_the_strength_rule(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $password = BuyerAccounts::suggestPassword();
            $this->assertSame(14, strlen($password));
            $this->assertMatchesRegularExpression('/[A-Z]/', $password);
            $this->assertMatchesRegularExpression('/[a-z]/', $password);
            $this->assertMatchesRegularExpression('/[0-9]/', $password);
            $this->assertMatchesRegularExpression('/[#&!@%*?+]/', $password);
            $this->assertDoesNotMatchRegularExpression('/[0O1lI,\'"$ ]/', $password);
        }
    }

    public function test_an_administrator_changes_a_buyers_email_and_marketing_edits_the_rest(): void
    {
        $buyer = $this->accounts()->invite($this->customer, 'Budi', 'budi@toko.test', null, $this->marketing);
        $other = $this->accounts()->invite($this->customer, 'Sari', 'sari@toko.test', null, $this->marketing);

        $this->actingAs($this->owner);
        Livewire::test(ManageBuyerAccounts::class)
            ->callTableAction('edit', $buyer, ['name' => 'Budi S.', 'email' => 'Budi.S@Toko.test', 'phone' => '0813', 'is_active' => true])
            ->assertHasNoTableActionErrors();
        $this->assertSame('budi.s@toko.test', $buyer->fresh()->email, 'lower-cased');
        $this->assertSame('Budi S.', $buyer->fresh()->name);
        $log = AuditLog::query()->where('action', 'portal_email_changed')->sole();
        $this->assertSame(['budi@toko.test', 'budi.s@toko.test'], [$log->meta['before'], $log->meta['after']]);

        // Another buyer's address is refused, and nothing of the edit is saved.
        Livewire::test(ManageBuyerAccounts::class)
            ->callTableAction('edit', $buyer, ['name' => 'Budi X', 'email' => 'sari@toko.test', 'phone' => '0813', 'is_active' => true]);
        $this->assertSame('budi.s@toko.test', $buyer->fresh()->email);
        $this->assertSame('Budi S.', $buyer->fresh()->name);
        $this->assertSame('sari@toko.test', $other->fresh()->email);

        // Marketing edits the name and phone; the address stays as it is, on the screen and in the service.
        $this->actingAs($this->marketing);
        Livewire::test(ManageBuyerAccounts::class)
            ->callTableAction('edit', $buyer, ['name' => 'Budi Santoso', 'email' => 'mine@toko.test', 'phone' => '0814', 'is_active' => true])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Budi Santoso', $buyer->fresh()->name);
        $this->assertSame('budi.s@toko.test', $buyer->fresh()->email);
        $this->expectException(RuntimeException::class);
        $this->accounts()->changeEmail($buyer->fresh(), 'mine@toko.test', $this->marketing);
    }

    public function test_an_unused_buyer_account_is_deleted_and_one_on_an_order_is_kept(): void
    {
        $unused = $this->accounts()->invite($this->customer, 'Salah', 'salah@toko.test', null, $this->marketing);
        $ordering = $this->accounts()->invite($this->customer, 'Budi', 'budi@toko.test', null, $this->marketing);
        $order = $this->order(1);
        $order->forceFill(['placed_by_customer_user_id' => $ordering->id])->saveQuietly();

        $this->actingAs($this->marketing);
        Livewire::test(ManageBuyerAccounts::class)->callTableAction('delete', $unused);
        $this->assertNull(CustomerUser::query()->find($unused->id));
        $this->assertSame('salah@toko.test', AuditLog::query()->where('action', 'portal_access_deleted')->sole()->meta['email']);

        Livewire::test(ManageBuyerAccounts::class)->callTableAction('delete', $ordering);
        $this->assertNotNull(CustomerUser::query()->find($ordering->id), 'the order keeps who placed it');
        $this->assertSame($ordering->id, $order->fresh()->placed_by_customer_user_id);

        // Sales only reads the screen: no delete.
        $this->actingAs($this->sales);
        Livewire::test(ManageBuyerAccounts::class)->assertTableActionHidden('delete', $ordering);
    }
}
