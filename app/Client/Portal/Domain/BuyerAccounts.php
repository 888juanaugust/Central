<?php

declare(strict_types=1);

namespace App\Client\Portal\Domain;

use App\Client\Models\CustomerUser;
use App\Client\Portal\Mail\PortalInvitation;
use App\Client\Portal\PortalPanelProvider;
use App\Domain\Audit\Auditor;
use App\Domain\Shared\Locales;
use App\Models\Sales\Customer;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use RuntimeException;

/**
 * Staff open and close the portal's doors: a login is made under a customer
 * with a password nobody holds and an invitation to set one; it can be
 * invited again, deactivated and reactivated. An administrator may also set
 * a buyer's password by hand, for a buyer the email does not reach. Every
 * step is audited; no password is ever logged.
 */
final class BuyerAccounts
{
    public function invite(Customer $customer, string $name, string $email, ?string $phone, User $actor): CustomerUser
    {
        $customer = $customer->fresh() ?? $customer;
        if (! $customer->is_active) {
            throw new RuntimeException(__(':name is not an active customer.', ['name' => $customer->name]));
        }
        $email = mb_strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException(__('A valid email address is needed; the invitation goes there.'));
        }
        if (CustomerUser::query()->where('email', $email)->exists()) {
            throw new RuntimeException(__(':email already has a portal account.', ['email' => $email]));
        }

        $buyer = CustomerUser::query()->create([
            'customer_id' => $customer->id, 'name' => trim($name), 'email' => $email, 'phone' => $phone ? trim($phone) : null,
            'password' => Str::password(48), 'is_active' => true, 'created_by' => $actor->id,
        ]);
        Auditor::log('portal_access_granted', $buyer, null, ['customer' => $customer->name, 'email' => $email]);
        $this->sendInvitation($buyer);

        return $buyer;
    }

    public function sendInvitation(CustomerUser $buyer): void
    {
        if (! $buyer->is_active) {
            throw new RuntimeException(__(':email is deactivated; activate the account before inviting.', ['email' => $buyer->email]));
        }
        $token = Password::broker('customer_users')->createToken($buyer);
        $url = Filament::getPanel(PortalPanelProvider::ID)->getResetPasswordUrl($token, $buyer);
        Mail::to($buyer->email)->queue((new PortalInvitation($buyer, $url))->locale(Locales::companyDefault()));
        $buyer->forceFill(['invited_at' => now()])->saveQuietly();
        Auditor::log('portal_invitation_sent', $buyer, null, ['email' => $buyer->email]);
    }

    /**
     * An administrator sets the buyer's password by hand, under the same strength rule as everyone's. The buyer's
     * other sessions end (the portal checks the password on every request) and "remember me" stops working.
     */
    public function setPassword(CustomerUser $buyer, string $password, User $actor): void
    {
        if (! $actor->isAdministrator()) {
            throw new RuntimeException(__("Only an administrator sets a buyer's password."));
        }
        $validator = Validator::make(['password' => $password], ['password' => ['required', 'string', PasswordRule::defaults()]], [], ['password' => __('Password')]);
        if ($validator->fails()) {
            throw new RuntimeException($validator->errors()->first('password'));
        }

        $buyer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->saveQuietly();
        Auditor::log('portal_password_set', $buyer, null, ['email' => $buyer->email, 'by' => $actor->name]);
    }

    /** A password to suggest: 14 characters with capitals, small letters, digits and two symbols, none alike (0/O, 1/l/I). */
    public static function suggestPassword(): string
    {
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '#&!@%*?+'];
        $chars = [];
        foreach ([[0, 3], [1, 6], [2, 3], [3, 2]] as [$set, $count]) {
            for ($i = 0; $i < $count; $i++) {
                $chars[] = $sets[$set][random_int(0, strlen($sets[$set]) - 1)];
            }
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * The login address is an administrator's to change, as a staff login's is: whoever changes it could sign in as
     * the buyer. Earlier set-password links stop working; "Send invitation" sends one to the new address.
     */
    public function changeEmail(CustomerUser $buyer, string $email, User $actor): void
    {
        $email = mb_strtolower(trim($email));
        if ($email === $buyer->email) {
            return;
        }
        if (! $actor->isAdministrator()) {
            throw new RuntimeException(__("Only an administrator changes a buyer's email."));
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException(__('A valid email address is needed; the invitation goes there.'));
        }
        if (CustomerUser::query()->where('email', $email)->whereKeyNot($buyer->id)->exists()) {
            throw new RuntimeException(__(':email already has a portal account.', ['email' => $email]));
        }

        $before = $buyer->email;
        Password::broker('customer_users')->getRepository()->delete($buyer);
        $buyer->forceFill(['email' => $email, 'remember_token' => Str::random(60)])->saveQuietly();
        Auditor::log('portal_email_changed', $buyer, null, ['before' => $before, 'after' => $email, 'by' => $actor->name]);
    }

    /**
     * A buyer who never ordered nor filed a claim may be erased: an invitation to a wrong address, a duplicate. One on
     * the record of an order or a claim stays, so the document keeps who placed it; deactivate that one instead.
     */
    public function delete(CustomerUser $buyer, User $actor): void
    {
        if (DB::table('sales_orders')->where('placed_by_customer_user_id', $buyer->id)->exists()
            || DB::table('return_claims')->where('customer_user_id', $buyer->id)->exists()) {
            throw new RuntimeException(__(':email placed orders or filed claims in the portal; deactivate the account instead.', ['email' => $buyer->email]));
        }

        DB::transaction(function () use ($buyer, $actor): void {
            Password::broker('customer_users')->getRepository()->delete($buyer);
            Auditor::log('portal_access_deleted', $buyer, null, ['email' => $buyer->email, 'name' => $buyer->name, 'customer' => $buyer->customer?->name, 'by' => $actor->name]);
            $buyer->delete();
        });
    }

    public function deactivate(CustomerUser $buyer, User $actor): void
    {
        if (! $buyer->is_active) {
            return;
        }
        $buyer->forceFill(['is_active' => false])->saveQuietly();
        Auditor::log('portal_access_revoked', $buyer, null, ['email' => $buyer->email, 'by' => $actor->name]);
    }

    public function activate(CustomerUser $buyer, User $actor): void
    {
        if ($buyer->is_active) {
            return;
        }
        $buyer->forceFill(['is_active' => true])->saveQuietly();
        Auditor::log('portal_access_granted', $buyer, null, ['email' => $buyer->email, 'by' => $actor->name]);
    }
}
