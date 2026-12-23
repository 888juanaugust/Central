<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Console\BooksReminderCommand;
use App\Client\Domain\Books\YearEnd;
use App\Client\Models\FiscalYearClose;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Domain\Company\CalendarFeed;
use App\Domain\Company\FiscalYear;
use App\Domain\Pengaturan\BusinessRule;
use App\Domain\Shared\Enums\AccountType;
use App\Domain\Shared\Format;
use App\Models\Budgeting\BudgetLine;
use App\Models\GeneralLedger\Account;
use App\Models\GeneralLedger\AccountingPeriod;
use App\Models\GeneralLedger\JournalVoucherLine;
use App\Modules\BaseModule;
use App\Modules\ModuleContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** The year-end lock, the month-close reminder, journals kept off receivable, payable and stock accounts, and budgets never below zero. */
final class BooksModule extends BaseModule
{
    /** Accounts whose balance only documents write: receivables, payables, stock. */
    public const SUBLEDGER_TYPES = [AccountType::AccountsReceivable, AccountType::AccountsPayable, AccountType::Inventory];

    public static function key(): string
    {
        return 'central-books';
    }

    public static function menuKeys(): array
    {
        return [CentralScreen::YearEnd];
    }

    public static function morphMap(): array
    {
        return ['fiscal_year_close' => FiscalYearClose::class];
    }

    public static function boot(ModuleContext $context): void
    {
        // A month inside a closed fiscal year never reopens; the year is reopened first, by the Owner, with a reason.
        AccountingPeriod::updating(function (AccountingPeriod $period) use ($context): void {
            if ($period->isDirty('status') && $period->status === AccountingPeriod::OPEN && $period->getOriginal('status') === AccountingPeriod::CLOSED) {
                $date = CarbonImmutable::create((int) $period->year, (int) $period->month, 1);
                if ($context->app->make(YearEnd::class)->isClosed($date)) {
                    throw new RuntimeException(__('The fiscal year of :month is closed; reopen the year on Year-end Close first.', ['month' => $date->translatedFormat('F Y')]));
                }
            }
        });

        // Receivable, payable and stock balances come from their documents, so aging, collections and
        // stock always see them: with the Business Rules switch on, a journal voucher line may not post there.
        JournalVoucherLine::saving(function (JournalVoucherLine $line): void {
            if (! $line->isDirty('account_id') || ! BusinessRule::JournalSubledgerLock->isOn()) {
                return;
            }
            $account = Account::query()->find($line->account_id);
            if ($account !== null && in_array($account->account_type, self::SUBLEDGER_TYPES, true)) {
                throw ValidationException::withMessages(['data.lines' => __(':account is a receivable, payable or inventory account: its balance comes from invoices, payments and stock documents. Enter an opening receivable on the customer, or an opening payable on the vendor, instead of a journal.', ['account' => "[{$account->no}] {$account->name}"])]);
            }
        });

        // A budget is a plan figure and never below zero. A line that already is (from before) may still be raised.
        BudgetLine::saving(function (BudgetLine $line): void {
            $amount = (int) $line->amount;
            if ($line->isDirty('amount') && $amount < 0 && $amount < (int) $line->getOriginal('amount', 0)) {
                $account = Account::query()->find($line->account_id);
                throw ValidationException::withMessages(['data.lines' => __('A budget is never below zero: :account is set to :amount.', ['account' => $account ? "[{$account->no}] {$account->name}" : '—', 'amount' => Format::rupiah($amount)])]);
            }
        });

        // The calendar marks the year end for whoever may see the month-end process.
        CalendarFeed::extend('year-end', fn () => __('Year end'), 'bg-(--ae-neutral-bg) text-(--ae-neutral-fg)', function (CarbonImmutable $from, CarbonImmutable $until, callable $add): void {
            $user = auth()->user();
            if ($user !== null && ! app(HakAkses::class)->allows($user, MenuKey::MonthEndProcess, Hak::View)) {
                return;
            }
            for ($end = FiscalYear::endOf($from); $end->lte($until); $end = FiscalYear::endOf($end->addDay())) {
                if ($end->gte($from)) {
                    $add($end->toDateString(), 'year-end', __('Year end: close the year once every month is closed and depreciation is posted'));
                }
            }
        });
    }

    public static function commands(): array
    {
        return [BooksReminderCommand::class];
    }

    public static function schedule(Schedule $schedule): void
    {
        $schedule->command('central:books-reminder')->dailyAt('07:30')->withoutOverlapping()->onOneServer();
    }
}
