<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Access\CentralGroups;
use App\Client\Console\BirthdaysCommand;
use App\Client\Domain\Customers\Birthdays;
use App\Client\Domain\Customers\CustomerTypeTerms;
use App\Client\Domain\Imports\CustomerImport;
use App\Client\Filament\Support\CustomerPageTabs;
use App\Client\Models\CustomerType;
use App\Client\Screens\CentralScreen;
use App\Client\Seeders\CustomerTypeSeeder;
use App\Client\Seeders\PaymentTermSeeder;
use App\Domain\Access\BranchLimit;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Domain\Company\CalendarFeed;
use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Models\Sales\Customer;
use App\Models\Sales\CustomerContact;
use App\Models\User;
use App\Modules\BaseModule;
use App\Modules\ModuleContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Builder;
use WeakMap;

/** Customer types and the terms they set on their customers. */
final class CustomersModule extends BaseModule
{
    public static function key(): string
    {
        return 'central-customers';
    }

    public static function menuKeys(): array
    {
        return [CentralScreen::CustomerTypes];
    }

    public static function morphMap(): array
    {
        return ['customer_type' => CustomerType::class];
    }

    /** What a save changed through the type, kept until the customer is saved and the audit can name it. @var WeakMap<Customer, array<string, mixed>>|null */
    private static ?WeakMap $pending = null;

    public static function boot(ModuleContext $context): void
    {
        self::$pending ??= new WeakMap;
        // The customer import reads every field of the form, under the template's names or another system's headings.
        $context->app->bind('imports.customers', CustomerImport::class);
        // Birthdays of the people at a customer, for whoever may open Customers, within their branches.
        CalendarFeed::extend('birthday', fn () => __('Birthday'), 'bg-(--ae-hue-pink-soft) text-(--ae-ink) dark:text-(--ae-hue-pink)', function (CarbonImmutable $from, CarbonImmutable $until, callable $add): void {
            $user = auth()->user();
            if ($user !== null && ! app(HakAkses::class)->allows($user, MenuKey::Customers, Hak::View)) {
                return;
            }
            $contacts = CustomerContact::query()->with('customer')->whereNotNull('birth_date')
                ->whereHas('customer', fn ($q) => BranchLimit::apply($q->where('is_active', true), $user))->get();
            foreach ($contacts as $contact) {
                for ($year = $from->year; $year <= $until->year; $year++) {
                    $day = CarbonImmutable::parse($contact->birth_date)->setYear($year);
                    if ($day->between($from, $until)) {
                        $add($day->toDateString(), 'birthday', __('Birthday: :name · :customer', ['name' => $contact->name, 'customer' => $contact->customer?->name ?? '']));
                    }
                }
            }
        });
        CustomerContact::resolveRelationUsing('customer', fn (CustomerContact $contact) => $contact->belongsTo(Customer::class, 'customer_id', 'id', 'customer'));
        Customer::resolveRelationUsing('customerType', fn (Customer $customer) => $customer->belongsTo(CustomerType::class, 'customer_type_id', 'id', 'customerType'));
        // One page per customer: its orders, invoices, credit and claims in tabs after its own (REV-004/015).
        CustomerResource::extendTabs('central', fn () => CustomerPageTabs::make());
        // A salesperson reads its own customers and the new ones not yet given a sales seat, never another salesperson's;
        // Marketing (global), Finance, Purchasing, a Manager and the Owner read every customer of their branches.
        CustomerResource::narrowUsing('central-sales-seat', function (Builder $query, ?User $user): void {
            if ($user === null || $user->isAdministrator() || ! CentralGroups::isMember($user, CentralGroups::SALES)) {
                return;
            }
            foreach ([CentralGroups::MARKETING, CentralGroups::FINANCE, CentralGroups::PURCHASING, CentralGroups::MANAGER] as $wider) {
                if (CentralGroups::isMember($user, $wider)) {
                    return;
                }
            }
            $query->where(fn (Builder $q) => $q->where($q->qualifyColumn('sales_user_id'), $user->id)->orWhereNull($q->qualifyColumn('sales_user_id')));
        });
        // A customer given a type, or a new one, takes the type's terms; the copy is audited once the customer is saved.
        Customer::saving(function (Customer $customer) use ($context): void {
            if ($customer->customer_type_id && ($customer->isDirty('customer_type_id') || ! $customer->exists)) {
                self::$pending[$customer] = $context->app->make(CustomerTypeTerms::class)->fill($customer);
            }
        });
        Customer::saved(function (Customer $customer) use ($context): void {
            $diff = self::$pending[$customer] ?? [];
            unset(self::$pending[$customer]);
            if ($diff !== []) {
                $context->app->make(CustomerTypeTerms::class)->audit($customer, $diff);
            }
        });
    }

    public static function defaultSeeders(): array
    {
        return [CustomerTypeSeeder::class, PaymentTermSeeder::class];
    }

    public static function commands(): array
    {
        return [BirthdaysCommand::class];
    }

    public static function schedule(Schedule $schedule): void
    {
        $schedule->command('central:birthdays')->dailyAt('07:00')->withoutOverlapping()->onOneServer();
    }
}
