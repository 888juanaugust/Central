<?php

namespace Tests\Feature\Client;

use App\Domain\Posting\DocumentRepository;
use App\Filament\Resources\Budgeting\Budgets\Pages\CreateBudget;
use App\Filament\Resources\Budgeting\Budgets\Pages\EditBudget;
use App\Filament\Resources\Budgeting\BudgetTransfers\Pages\CreateBudgetTransfer;
use App\Filament\Resources\Budgeting\BudgetTransfers\Pages\EditBudgetTransfer;
use App\Models\Budgeting\Budget;
use App\Models\Budgeting\BudgetLine;
use App\Models\Budgeting\BudgetTransfer;
use App\Models\GeneralLedger\Account;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** A budget transfer moves its amount once however often it is saved, and no budget falls below zero. */
class BudgetTransferTest extends TestCase
{
    private int $rent;

    private int $freight;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-15 09:00:00');
        $this->seed();
        $this->actingAsAdmin();
        $this->rent = Account::query()->where('no', '6200')->value('id');
        $this->freight = Account::query()->where('no', '6500')->value('id');
    }

    private function budget(int $month, array $amounts): Budget
    {
        $budget = Budget::query()->create(['year' => 2026, 'month' => $month, 'created_by' => auth()->id()]);
        $sort = 0;
        foreach ($amounts as $account => $amount) {
            $budget->lines()->create(['sort' => $sort++, 'account_id' => $account, 'amount' => $amount]);
        }

        return $budget;
    }

    private function amount(int $month, int $account): ?int
    {
        $value = BudgetLine::query()->where('account_id', $account)->whereHas('budget', fn ($q) => $q->where('year', 2026)->where('month', $month))->value('amount');

        return $value === null ? null : (int) $value;
    }

    private function transferForm(array $overrides = []): array
    {
        return [
            'year' => 2026,
            'scope' => 'general',
            'trans_date' => '2026-11-10',
            'from_month' => 11,
            'from_account_id' => $this->freight,
            'to_month' => 11,
            'to_account_id' => $this->rent,
            'amount' => 400_000,
            ...$overrides,
        ];
    }

    public function test_saving_a_transfer_again_moves_the_budget_once(): void
    {
        $this->budget(11, [$this->freight => 1_000_000]);

        Livewire::test(CreateBudgetTransfer::class)->fillForm($this->transferForm())->call('create')->assertHasNoFormErrors();
        $transfer = BudgetTransfer::query()->sole();
        $this->assertSame(600_000, $this->amount(11, $this->freight));
        $this->assertSame(400_000, $this->amount(11, $this->rent));

        // Saved again with only its note changed: nothing moves.
        Livewire::test(EditBudgetTransfer::class, ['record' => $transfer->getRouteKey()])->fillForm(['description' => 'Rent went up'])->call('save')->assertHasNoFormErrors();
        Livewire::test(EditBudgetTransfer::class, ['record' => $transfer->getRouteKey()])->call('save')->assertHasNoFormErrors();
        $this->assertSame(600_000, $this->amount(11, $this->freight), 'a second save takes nothing more');
        $this->assertSame(400_000, $this->amount(11, $this->rent));

        // A smaller amount gives the difference back.
        Livewire::test(EditBudgetTransfer::class, ['record' => $transfer->getRouteKey()])->fillForm(['amount' => 300_000])->call('save')->assertHasNoFormErrors();
        $this->assertSame(700_000, $this->amount(11, $this->freight));
        $this->assertSame(300_000, $this->amount(11, $this->rent));

        // A new target month takes the amount off the old one.
        Livewire::test(EditBudgetTransfer::class, ['record' => $transfer->getRouteKey()])->fillForm(['to_month' => 12])->call('save')->assertHasNoFormErrors();
        $this->assertSame(700_000, $this->amount(11, $this->freight));
        $this->assertSame(0, $this->amount(11, $this->rent));
        $this->assertSame(300_000, $this->amount(12, $this->rent));
    }

    public function test_a_transfer_may_not_take_more_than_the_month_holds(): void
    {
        $this->budget(11, [$this->freight => 100_000]);

        Livewire::test(CreateBudgetTransfer::class)->fillForm($this->transferForm(['from_month' => 1]))->call('create')->assertNotified(__('Cannot save'));
        Livewire::test(CreateBudgetTransfer::class)->fillForm($this->transferForm())->call('create')->assertNotified(__('Cannot save'));

        $this->assertSame(0, BudgetTransfer::query()->count());
        $this->assertSame(100_000, $this->amount(11, $this->freight));
        $this->assertNull($this->amount(11, $this->rent));
        $this->assertFalse(Budget::query()->where('month', 1)->exists(), 'a refused transfer leaves no empty budget behind');
    }

    public function test_deleting_a_transfer_whose_amount_has_moved_on_is_refused(): void
    {
        $this->budget(11, [$this->freight => 1_000_000]);
        $docs = app(DocumentRepository::class);
        $first = BudgetTransfer::query()->create(['number' => 'BTR-1', 'year' => 2026, 'trans_date' => '2026-11-10', 'from_month' => 11, 'from_account_id' => $this->freight, 'to_month' => 12, 'to_account_id' => $this->freight, 'amount' => 400_000, 'created_by' => auth()->id()]);
        $docs->created($first);
        $second = BudgetTransfer::query()->create(['number' => 'BTR-2', 'year' => 2026, 'trans_date' => '2026-11-11', 'from_month' => 12, 'from_account_id' => $this->freight, 'to_month' => 12, 'to_account_id' => $this->rent, 'amount' => 400_000, 'created_by' => auth()->id()]);
        $docs->created($second);

        try {
            $docs->delete($first->fresh());
            $this->fail('the delete should be refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('6500', $e->getMessage());
        }

        $this->assertTrue(BudgetTransfer::query()->whereKey($first->id)->exists());
        $this->assertSame(600_000, $this->amount(11, $this->freight));
        $this->assertSame(0, $this->amount(12, $this->freight));

        $docs->delete($second->fresh());
        $docs->delete($first->fresh());
        $this->assertSame(1_000_000, $this->amount(11, $this->freight), 'in the right order both go');
    }

    public function test_a_budget_line_is_never_negative(): void
    {
        Livewire::test(CreateBudget::class)
            ->fillForm(['month' => 11, 'year' => 2026, 'scope' => 'general', 'lines' => [['account_id' => $this->rent, 'amount' => -500_000]]])
            ->call('create')
            ->assertHasErrors(['data.lines']);
        $this->assertSame(0, Budget::query()->count());

        // A line already below zero from before does not stop the rest of its budget from saving.
        $budget = $this->budget(1, [$this->rent => 1_000_000]);
        BudgetLine::withoutEvents(fn () => $budget->lines()->create(['sort' => 1, 'account_id' => $this->freight, 'amount' => -800_000]));
        $edit = Livewire::test(EditBudget::class, ['record' => $budget->getRouteKey()]);
        $lines = $edit->get('data.lines');
        $key = collect($lines)->search(fn (array $line) => (int) $line['account_id'] === $this->rent);
        $edit->set("data.lines.{$key}.amount", 1_200_000)->call('save')->assertHasNoErrors();
        $this->assertSame(1_200_000, $this->amount(1, $this->rent));
    }
}
