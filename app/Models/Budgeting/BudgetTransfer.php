<?php

namespace App\Models\Budgeting;

use App\Domain\Posting\Contracts\AppliesEffects;
use App\Domain\Shared\Format;
use App\Filament\Support\Months;
use App\Models\GeneralLedger\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use RuntimeException;

/**
 * Budget moved from one account and month to another within a year (G-08); no journal, the budget lines follow.
 *
 * The move counts once however often the transfer is saved: an edit first gives back what the stored
 * row moved, then moves what it says now, and only the net change touches a line. No move leaves a
 * budget line below zero.
 */
class BudgetTransfer extends Model implements AppliesEffects
{
    /** The columns that decide what a transfer moves. */
    private const EFFECT = ['year', 'scope', 'from_month', 'from_account_id', 'to_month', 'to_account_id', 'amount'];

    protected $guarded = [];

    /** @var array<string, mixed>|false|null what the stored row had moved before this save: false for a new row, null until a save */
    private array|false|null $moved = null;

    protected static function booted(): void
    {
        static::saving(function (self $transfer): void {
            $transfer->moved ??= $transfer->exists ? Arr::only($transfer->getOriginal(), self::EFFECT) : false;
        });
    }

    protected function casts(): array
    {
        return ['trans_date' => 'date', 'year' => 'integer', 'from_month' => 'integer', 'to_month' => 'integer', 'amount' => 'integer'];
    }

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function applyEffects(): void
    {
        $before = $this->moved ?? $this->effect();
        $this->moved = null;
        $deltas = $this->deltas($this->effect(), 1);
        if ($before !== false) {
            $deltas = $this->deltas($before, -1, $deltas);
        }
        $this->moveAll($deltas);
    }

    public function revertEffects(): void
    {
        $this->moved = null;
        $this->moveAll($this->deltas($this->effect(), -1));
    }

    /** @return array<string, mixed> */
    private function effect(): array
    {
        return Arr::only($this->getAttributes(), self::EFFECT);
    }

    /**
     * What a transfer does to each budget line it touches, added to $into; $sign -1 undoes it.
     *
     * @param  array<string, mixed>  $effect
     * @param  array<string, array{year: int, scope: string, month: int, account: int, delta: int}>  $into
     * @return array<string, array{year: int, scope: string, month: int, account: int, delta: int}>
     */
    private function deltas(array $effect, int $sign, array $into = []): array
    {
        $scope = (string) (($effect['scope'] ?? null) ?: 'general');
        foreach ([[$effect['from_month'], $effect['from_account_id'], -1], [$effect['to_month'], $effect['to_account_id'], 1]] as [$month, $account, $direction]) {
            $key = "{$effect['year']}|{$scope}|{$month}|{$account}";
            $into[$key] ??= ['year' => (int) $effect['year'], 'scope' => $scope, 'month' => (int) $month, 'account' => (int) $account, 'delta' => 0];
            $into[$key]['delta'] += $sign * $direction * (int) $effect['amount'];
        }

        return $into;
    }

    /**
     * Every line that gives is checked before any line moves, so a refused transfer changes nothing.
     *
     * @param  array<string, array{year: int, scope: string, month: int, account: int, delta: int}>  $deltas
     */
    private function moveAll(array $deltas): void
    {
        $deltas = array_filter($deltas, fn (array $line): bool => $line['delta'] !== 0);
        foreach ($deltas as $line) {
            if ($line['delta'] < 0) {
                $held = (int) BudgetLine::query()->where('account_id', $line['account'])
                    ->whereHas('budget', fn ($q) => $q->where('year', $line['year'])->where('month', $line['month'])->where('scope', $line['scope']))
                    ->lockForUpdate()->value('amount');
                if ($held + $line['delta'] < 0) {
                    $account = Account::query()->find($line['account']);
                    throw new RuntimeException(__('The budget of :account for :month :year holds :amount; moving :delta out of it would leave it below zero.', [
                        'account' => $account ? "[{$account->no}] {$account->name}" : (string) $line['account'],
                        'month' => Months::name($line['month']),
                        'year' => $line['year'],
                        'amount' => Format::rupiah($held),
                        'delta' => Format::rupiah(-$line['delta']),
                    ]));
                }
            }
        }
        foreach ($deltas as $line) {
            $budget = Budget::query()->firstOrCreate(['year' => $line['year'], 'month' => $line['month'], 'scope' => $line['scope']], ['created_by' => $this->created_by]);
            $row = $budget->lines()->firstOrCreate(['account_id' => $line['account']], ['sort' => $budget->lines()->count(), 'amount' => 0]);
            $row->update(['amount' => (int) $row->amount + $line['delta']]);
        }
    }
}
