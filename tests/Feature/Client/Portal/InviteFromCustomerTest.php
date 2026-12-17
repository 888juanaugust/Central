<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Portal;

use App\Client\Models\CustomerUser;
use App\Client\Portal\Mail\PortalInvitation;
use App\Filament\Resources\Sales\Customers\Pages\EditCustomer;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** "Undang pembeli" on the customer form: the same invitation as Buyer Accounts, prefilled from the customer. */
class InviteFromCustomerTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        Mail::fake();
    }

    public function test_marketing_invites_a_buyer_from_the_customer_form_prefilled_from_its_contact(): void
    {
        $this->customer->contacts()->create(['sort' => 0, 'name' => 'Pak Budi', 'email' => 'budi@toko.test', 'mobile_phone' => '0812']);
        $this->actingAs($this->marketing);

        Livewire::test(EditCustomer::class, ['record' => $this->customer->getRouteKey()])
            ->assertActionVisible('inviteBuyer')
            ->mountAction('inviteBuyer')
            ->assertSchemaStateSet(['name' => 'Pak Budi', 'email' => 'budi@toko.test', 'phone' => '0812'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified(__('Invitation sent to :email', ['email' => 'budi@toko.test']));

        $buyer = CustomerUser::query()->sole();
        $this->assertSame($this->customer->id, $buyer->customer_id);
        $this->assertSame($this->marketing->id, $buyer->created_by);
        Mail::assertQueued(PortalInvitation::class, fn (PortalInvitation $mail): bool => $mail->hasTo('budi@toko.test'));
    }

    public function test_an_email_already_in_the_portal_is_refused_with_the_reason(): void
    {
        CustomerUser::query()->create(['customer_id' => $this->customer->id, 'name' => 'Ada', 'email' => 'ada@toko.test', 'password' => 'x', 'is_active' => true]);
        $this->actingAs($this->marketing);

        Livewire::test(EditCustomer::class, ['record' => $this->customer->getRouteKey()])
            ->callAction(TestAction::make('inviteBuyer'), ['name' => 'Ada', 'email' => 'ada@toko.test'])
            ->assertNotified(__('Cannot invite'));
        $this->assertSame(1, CustomerUser::query()->count());
    }

    public function test_without_the_right_to_invite_or_on_an_inactive_customer_there_is_no_button(): void
    {
        $this->actingAs($this->owner);
        $this->customer->update(['is_active' => false]);
        Livewire::test(EditCustomer::class, ['record' => $this->customer->getRouteKey()])->assertActionHidden('inviteBuyer');

        $this->customer->update(['is_active' => true]);
        $this->actingAs($this->sales);
        Livewire::test(EditCustomer::class, ['record' => $this->customer->getRouteKey()])->assertActionHidden('inviteBuyer');
    }
}
