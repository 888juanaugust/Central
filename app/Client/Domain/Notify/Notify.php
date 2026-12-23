<?php

declare(strict_types=1);

namespace App\Client\Domain\Notify;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\SharedSchema;
use App\Client\Domain\Teams\TeamAssigner;
use App\Domain\Shared\Locales;
use App\Models\Sales\Customer;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * One way to tell staff something: a bell notification in the panel for
 * each user, and one mail in the company's language to their addresses.
 * The ops alert keeps its own incident mailbox; everything else (the
 * delivery watch, counts due, birthdays, the month to close) comes here.
 */
final class Notify
{
    /** @return Collection<int, User> */
    public function administrators(): Collection
    {
        return User::query()->where('is_active', true)
            ->where(fn ($q) => $q->where('access_type', 'administrator')->orWhere(fn ($member) => $this->inCompany($member->whereHas('accessGroups', fn ($g) => $g->where('role_key', CentralGroups::ADMINISTRATOR)))))
            ->orderBy('name')->get();
    }

    /** The customer's sales and marketing seats, active, each holding its role in this company. @return Collection<int, User> */
    public function team(Customer $customer): Collection
    {
        return $this->inCompany(User::query()->where('is_active', true)->whereKey(TeamAssigner::seatHolderIds($customer)))->get();
    }

    /** The active members of a role. @return Collection<int, User> */
    public function role(string $role): Collection
    {
        return $this->inCompany(User::query()->where('is_active', true)->whereHas('accessGroups', fn ($g) => $g->where('role_key', $role)))->orderBy('name')->get();
    }

    /**
     * A bell for each user and, when a mailable is given, one mail to all their addresses.
     *
     * @param  iterable<User>  $users
     * @return list<string> the addresses mailed
     */
    public function send(iterable $users, string $title, ?string $body = null, ?string $url = null, ?Mailable $mail = null): array
    {
        $users = collect($users)->unique('id')->values();
        foreach ($users as $user) {
            $notification = Notification::make()->title($title)->body($body);
            if ($url !== null) {
                $notification->actions([Action::make('open')->label(__('View'))->url($url)->markAsRead()]);
            }
            $notification->sendToDatabase($user);
        }
        $addresses = $users->pluck('email')->map(fn ($e) => trim((string) $e))->filter()->unique()->values()->all();
        if ($mail !== null && $addresses !== []) {
            Locales::using(Locales::companyDefault(), fn () => Mail::to($addresses)->send($mail));
        }

        return $addresses;
    }

    /**
     * Only the logins assigned to the open company (an administrator is assigned to every one).
     *
     * @template T of \Illuminate\Database\Eloquent\Builder
     *
     * @param  T  $query
     * @return T
     */
    private function inCompany($query)
    {
        $company = app(CompanyContext::class)->current();

        return $company === null ? $query : $query->where(fn ($q) => $q->where('access_type', 'administrator')
            ->orWhereIn('id', DB::table(SharedSchema::NAME.'.company_user')->where('company_id', $company->id)->select('user_id')));
    }
}
