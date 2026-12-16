<?php

namespace Tests\Feature\Client;

use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Shared\Enums\AccountType;
use App\Filament\Resources\GeneralLedger\JournalVouchers\Pages\CreateJournalVoucher;
use App\Models\GeneralLedger\Account;
use App\Models\GeneralLedger\JournalVoucher;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** With the Business Rules switch on, a journal voucher never posts to a receivable, payable or stock account; their balances come from documents. */
class JournalSubledgerLockTest extends TestCase
{
    private Account $cash;

    private Account $receivable;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-15 09:00:00');
        $this->seed();
        $this->actingAsAdmin();
        $this->cash = Account::query()->where('no', '1101')->firstOrFail();
        $this->receivable = Account::query()->ofType(AccountType::AccountsReceivable)->orderBy('no')->firstOrFail();
    }

    private function journal(Account $debit, Account $credit): Testable
    {
        return Livewire::test(CreateJournalVoucher::class)
            ->fillForm([
                'trans_date' => '2026-11-10',
                'description' => 'Saldo awal',
                'lines' => [
                    ['account_id' => $debit->id, 'debit' => 8_000_000, 'credit' => 0],
                    ['account_id' => $credit->id, 'debit' => 0, 'credit' => 8_000_000],
                ],
            ])
            ->call('create');
    }

    public function test_off_by_default_so_the_base_behaves_as_before(): void
    {
        $this->assertFalse(app(Preferensi::class)->isOn(PreferensiKey::JournalSubledgerLock));

        $this->journal($this->receivable, $this->cash)->assertHasNoFormErrors();
        $this->assertSame(1, JournalVoucher::query()->count());
    }

    public function test_when_on_a_receivable_line_is_refused_and_nothing_is_saved(): void
    {
        app(Preferensi::class)->set(PreferensiKey::JournalSubledgerLock, true);

        $this->journal($this->receivable, $this->cash)->assertHasErrors(['data.lines']);
        $this->assertSame(0, JournalVoucher::query()->count(), 'the voucher is rolled back with its lines');
    }

    public function test_when_on_payable_and_stock_accounts_are_refused_too_and_other_accounts_pass(): void
    {
        app(Preferensi::class)->set(PreferensiKey::JournalSubledgerLock, true);
        $payable = Account::query()->ofType(AccountType::AccountsPayable)->orderBy('no')->firstOrFail();
        $stock = Account::query()->ofType(AccountType::Inventory)->orderBy('no')->firstOrFail();
        $expense = Account::query()->ofType(AccountType::Expense)->orderBy('no')->firstOrFail();

        $this->journal($this->cash, $payable)->assertHasErrors(['data.lines']);
        $this->journal($stock, $this->cash)->assertHasErrors(['data.lines']);
        $this->journal($expense, $this->cash)->assertHasNoFormErrors();
        $this->assertSame(1, JournalVoucher::query()->count());
    }

    public function test_a_voucher_made_outside_the_form_follows_the_same_rule(): void
    {
        app(Preferensi::class)->set(PreferensiKey::JournalSubledgerLock, true);
        $voucher = JournalVoucher::query()->create(['number' => 'JV-R', 'trans_date' => '2026-11-10', 'description' => 'recurring']);

        $this->expectException(ValidationException::class);
        $voucher->lines()->create(['sort' => 0, 'account_id' => $this->receivable->id, 'debit' => 1_000, 'credit' => 0]);
    }
}
