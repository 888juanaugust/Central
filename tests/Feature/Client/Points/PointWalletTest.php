<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Points\PointCorrections;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointRow;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointWallet;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\TeamCustomer;
use App\Domain\Shared\RecordInUse;
use App\Models\Company\AuditLog;
use App\Models\Sales\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/** One balance of points per customer, worked out from the ledger for a date: what expires, what fills a debt, what counts nowhere. */
final class PointWalletTest extends TestCase
{
    private User $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-01 09:00:00');
        $this->owner = $this->actingAsAdmin();
        $this->customer = Customer::query()->create(['number' => 'C-90001', 'name' => 'Bengkel Maju']);
    }

    private function ledger(): PointLedger
    {
        return app(PointLedger::class);
    }

    private function row(int $points, string $on, ?string $expires = null, string $lot = 'A', string $kind = PointLedger::EARNED, ?int $customerId = null, ?int $sourceId = null): PointRow
    {
        return new PointRow(
            customerId: $customerId ?? $this->customer->id,
            companyId: app(CompanyContext::class)->current()->id,
            kind: $kind,
            points: $points,
            on: CarbonImmutable::parse($on),
            lot: $lot,
            expiresOn: $expires === null ? null : CarbonImmutable::parse($expires),
            sourceType: $sourceId === null ? null : 'sales_invoice',
            sourceId: $sourceId,
        );
    }

    private function write(int $points, string $on, ?string $expires = null, string $lot = 'A', string $kind = PointLedger::EARNED): CustomerPointEntry
    {
        return $this->ledger()->write($this->row($points, $on, $expires, $lot, $kind));
    }

    private function balance(string $on): int
    {
        return app(PointWallet::class)->of($this->customer->id, CarbonImmutable::parse($on))->points;
    }

    /** @return array<string, int> lot => points left */
    private function lots(string $on): array
    {
        return array_column(app(PointWallet::class)->of($this->customer->id, CarbonImmutable::parse($on))->lots, 'points', 'lot');
    }

    private function settings(array $terms = []): void
    {
        app(PointSettings::class)->save($terms + ['starts_on' => today(), 'enabled' => true, 'purchase_per_point' => 100_000, 'value_per_point' => 1_000, 'return_percent' => 100, 'months' => 12], $this->owner);
    }

    public function test_points_last_through_their_expiry_date(): void
    {
        $this->write(300, '2026-11-14', '2027-11-14');

        $this->assertSame(0, $this->balance('2026-11-13'), 'not before they are earned');
        $this->assertSame(300, $this->balance('2026-11-14'));
        $this->assertSame(300, $this->balance('2027-11-14'));
        $this->assertSame(0, $this->balance('2027-11-15'));
    }

    public function test_months_end_on_the_last_day_when_the_day_does_not_exist(): void
    {
        $this->travelTo('2026-08-31 09:00:00');
        $this->settings(['months' => 6]);

        $entry = app(PointCorrections::class)->make($this->customer, 10, 'Opening gift', $this->owner);

        $this->assertSame('2027-02-28', $entry->expires_on?->toDateString());
        $this->assertSame(10, $this->balance('2027-02-28'));
        $this->assertSame(0, $this->balance('2027-03-01'));
    }

    public function test_a_balance_below_zero_is_filled_by_the_next_points(): void
    {
        $this->write(300, '2026-11-14', '2027-11-14', 'A');
        $this->write(-300, '2026-11-20', lot: 'A', kind: PointLedger::USED);
        $this->write(-40, '2026-12-01', lot: 'A', kind: PointLedger::TAKEN_BACK);
        $this->assertSame(-40, $this->balance('2026-12-01'));

        $this->write(180, '2026-12-14', '2027-12-14', 'B');

        $this->assertSame(140, $this->balance('2026-12-14'));
        $this->assertSame(['B' => 140], $this->lots('2026-12-14'));
        $this->assertSame(0, $this->balance('2027-12-15'), 'the debt was filled: it does not come back when the points that filled it expire');
    }

    public function test_points_taken_back_from_a_lot_already_expired_cost_nothing(): void
    {
        $this->write(300, '2026-11-14', '2027-11-14', 'A');
        $this->write(50, '2027-06-01', '2028-06-01', 'B');
        $this->write(-40, '2027-12-01', lot: 'A', kind: PointLedger::TAKEN_BACK);

        $this->assertSame(50, $this->balance('2027-12-01'));
    }

    public function test_a_debt_made_after_points_expired_is_not_filled_by_them(): void
    {
        $this->write(100, '2026-11-14', '2027-11-14', 'A');
        $this->write(-30, '2027-12-01', lot: 'gone', kind: PointLedger::TAKEN_BACK);

        $this->assertSame(-30, $this->balance('2027-12-01'));
    }

    public function test_the_soonest_to_expire_fill_a_debt_first(): void
    {
        $this->write(50, '2026-10-02', '2027-06-30', 'June');
        $this->write(50, '2026-10-03', '2027-03-31', 'March');
        $this->write(-30, '2026-10-04', lot: 'correction:1', kind: PointLedger::CORRECTED);

        $this->assertSame(['March' => 20, 'June' => 50], $this->lots('2026-10-04'));
        $this->assertSame(70, $this->balance('2026-10-04'));
        $this->assertSame(50, $this->balance('2027-04-01'));
    }

    public function test_what_ends_soon_and_what_points_are_worth(): void
    {
        $this->write(20, '2026-10-01', '2026-10-31', 'A');
        $this->write(50, '2026-10-01', '2026-11-01', 'B');
        $balance = app(PointWallet::class)->of($this->customer->id);

        $this->assertSame(20, $balance->expiringWithin(30, CarbonImmutable::parse('2026-10-01')));
        $this->assertSame(70, $balance->expiringWithin(31, CarbonImmutable::parse('2026-10-01')));
        $this->assertSame(0, $balance->worth(null), 'no settings, no worth');
        $this->settings(['value_per_point' => 1_250]);
        $this->assertSame(87_500, $balance->worth(app(PointSettings::class)->on(today())));

        $this->write(-100, '2026-10-01', lot: 'C', kind: PointLedger::TAKEN_BACK);
        $below = app(PointWallet::class)->of($this->customer->id);
        $this->assertSame(-30, $below->points);
        $this->assertSame(0, $below->worth(app(PointSettings::class)->on(today())), 'a shop never owes its debt in rupiah');
    }

    public function test_one_balance_for_every_company(): void
    {
        $this->write(300, '2026-10-01', '2027-10-01', 'A');
        $this->openCompany('other');
        $this->write(180, '2026-10-01', '2027-10-01', 'B');
        $this->assertSame(480, $this->balance('2026-10-01'));

        $this->openCompany('test');
        $this->assertSame(480, $this->balance('2026-10-01'));
        $this->assertSame(2, CustomerPointEntry::query()->distinct()->count('company_id'), 'each line names its company');
    }

    public function test_a_reversed_row_counts_nowhere_and_the_ledger_refuses_change(): void
    {
        $entry = $this->write(300, '2026-10-01', '2027-10-01');
        $this->ledger()->reverse($entry);

        $this->assertSame(0, $this->balance('2026-10-01'));
        $this->assertSame(0, $this->ledger()->live()->count());
        $this->assertSame([300, -300], CustomerPointEntry::query()->orderBy('id')->pluck('points')->all(), 'both rows stay');
        $this->assertThrows(fn () => DB::transaction(fn () => $this->ledger()->reverse($entry)), QueryException::class, 'unique');
        foreach (['update shared.customer_point_entries set points = 1', 'delete from shared.customer_point_entries', 'truncate shared.customer_point_entries'] as $sql) {
            $this->assertThrows(fn () => DB::transaction(fn () => DB::statement($sql)), QueryException::class, 'customer_point_entries is append-only');
        }
    }

    public function test_replacing_the_rows_of_a_lot_writes_only_what_differs(): void
    {
        $this->ledger()->replace('L', [$this->row(15, '2026-10-01', '2027-10-01', 'L', sourceId: 7), $this->row(-3, '2026-10-05', null, 'L', PointLedger::TAKEN_BACK, sourceId: 8)]);
        $this->write(-10, '2026-10-06', lot: 'L', kind: PointLedger::USED);
        $this->assertSame(2, $this->balance('2026-10-06'));

        $this->ledger()->replace('L', [$this->row(15, '2026-10-01', '2027-10-01', 'L', sourceId: 7), $this->row(-3, '2026-10-05', null, 'L', PointLedger::TAKEN_BACK, sourceId: 8)]);
        $this->assertSame(3, CustomerPointEntry::query()->count(), 'the same rows again write nothing');

        $this->ledger()->replace('L', [$this->row(20, '2026-10-01', '2027-10-01', 'L', sourceId: 7)]);
        $this->assertSame(10, $this->balance('2026-10-06'), 'the points used on an order are not a document\'s to withdraw');
        $this->assertSame(6, CustomerPointEntry::query()->count(), 'two reversed, one new');

        $this->ledger()->replace('L', []);
        $this->assertSame(-10, $this->balance('2026-10-06'));
    }

    public function test_a_lot_that_moves_to_another_customer_leaves_the_first(): void
    {
        $second = Customer::query()->create(['number' => 'C-90002', 'name' => 'Toko Sinar']);
        $this->ledger()->replace('L', [$this->row(15, '2026-10-01', '2027-10-01', 'L', sourceId: 7)]);
        $this->ledger()->replace('L', [$this->row(15, '2026-10-01', '2027-10-01', 'L', customerId: $second->id, sourceId: 7)]);

        $balances = app(PointWallet::class)->many([$this->customer->id, $second->id]);
        $this->assertSame([0, 15], [$balances[$this->customer->id]->points, $balances[$second->id]->points]);
    }

    public function test_points_given_without_an_expiry_are_refused(): void
    {
        $this->assertThrows(fn () => $this->write(10, '2026-10-01'), InvalidArgumentException::class);
        $this->assertSame(0, CustomerPointEntry::query()->count());
    }

    public function test_only_the_owner_corrects_and_never_below_zero(): void
    {
        $this->settings();
        $corrections = app(PointCorrections::class);
        $clerk = User::factory()->create(['is_active' => true]);

        $this->assertThrows(fn () => $corrections->make($this->customer, 10, 'Gift', $clerk), RuntimeException::class, 'Only an administrator');
        $this->assertThrows(fn () => $corrections->make($this->customer, 10, '  ', $this->owner), RuntimeException::class, 'reason');
        $this->assertThrows(fn () => $corrections->make($this->customer, 0, 'Nothing', $this->owner), RuntimeException::class, 'zero');
        $corrections->make($this->customer, 25, 'Gift', $this->owner);
        $this->assertThrows(fn () => $corrections->make($this->customer, -26, 'Mistake', $this->owner), RuntimeException::class, '25');
        $this->assertSame(1, CustomerPointEntry::query()->count());

        $entry = $corrections->make($this->customer, -25, 'Mistake', $this->owner);
        $this->assertSame(0, $this->balance('2026-10-01'));
        $this->assertSame([PointLedger::CORRECTED, 'Mistake', $this->owner->id], [$entry->kind, $entry->reason, (int) $entry->created_by]);
        $log = AuditLog::query()->where('action', 'points_corrected')->latest('id')->firstOrFail();
        $this->assertSame([$this->customer->id, 25, 0, 'Mistake'], [(int) $log->document_id, $log->meta['before']['points'], $log->meta['after']['points'], $log->meta['reason']]);
    }

    public function test_no_points_are_given_by_hand_before_the_settings_exist(): void
    {
        $this->assertThrows(fn () => app(PointCorrections::class)->make($this->customer, 10, 'Gift', $this->owner), RuntimeException::class, 'settings');
    }

    public function test_many_customers_take_one_query(): void
    {
        $ids = [];
        foreach (range(1, 30) as $i) {
            $ids[] = $id = $i + 1000;
            $this->ledger()->write($this->row($i, '2026-10-01', '2027-10-01', "L{$i}", customerId: $id));
        }
        $ids[] = 5000; // no points at all

        DB::enableQueryLog();
        $balances = app(PointWallet::class)->many($ids);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
        $this->assertSame([1, 30, 0], [$balances[1001]->points, $balances[1030]->points, $balances[5000]->points]);
    }

    public function test_a_customer_with_points_is_not_deleted_in_any_company(): void
    {
        $this->write(300, '2026-10-01', '2027-10-01');

        $this->openCompany('other');
        $this->assertThrows(fn () => Customer::query()->findOrFail($this->customer->id)->delete(), RecordInUse::class, 'Customer Points');
        $this->openCompany('test');
        $this->assertThrows(fn () => TeamCustomer::query()->findOrFail($this->customer->id)->delete(), RecordInUse::class, 'Customer Points');
        $this->assertNotNull($this->customer->fresh());
    }
}
