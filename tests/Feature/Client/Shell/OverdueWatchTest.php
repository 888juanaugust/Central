<?php

namespace Tests\Feature\Client\Shell;

use App\Client\Access\CentralGroups;
use App\Client\Filament\Pages\Collections;
use App\Client\Screens\CentralScreen;
use App\Client\Shell\OverdueWatch;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Shell\Menu;
use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Models\Sales\SalesInvoice;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Client\Support\HomeFixtures;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The home's block of overdue invoices: the oldest ones a user may chase, and the count the Collections tile shows. */
class OverdueWatchTest extends TestCase
{
    use HomeFixtures;
    use OrderFlow;

    private User $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 50, date: '2026-01-02');
        $this->gudang = $this->warehouseUser();
        app(Preferensi::class)->setMany([PreferensiKey::CreditNoticeDays->value => 120, PreferensiKey::CreditFreezeDays->value => 150]);
    }

    /** An invoice accepted $age days before today (2026-10-17); its term is 30 days. */
    private function aged(int $age): SalesInvoice
    {
        $this->actingAs($this->owner); // only the Owner holds the right to back-date

        return $this->invoice(1, date: today()->subDays($age)->toDateString());
    }

    /** The same age, entered below cost on its own day by someone who is not the Owner, so it waits for the Owner. */
    private function agedBelowCost(int $age): SalesInvoice
    {
        $today = now()->toDateTimeString();
        $this->setNow(now()->subDays($age)->toDateTimeString());
        $this->actingAs($this->finance);
        $invoice = $this->invoice(1, 50_000, enteredBy: $this->finance);
        $this->setNow($today);

        return $invoice;
    }

    private function setNow(string $now): void
    {
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
    }

    /** @return list<string> */
    private function numbers(User $user): array
    {
        return array_map(fn (WaitingRow $row) => $row->number, $this->watchRows($user, 'overdue'));
    }

    private function tileCount(User $user): int
    {
        $this->actingAs($user);

        return app(WaitingRegistry::class)->countsByScreen($user)[CentralScreen::Collections->value] ?? 0;
    }

    public function test_the_oldest_overdue_invoices_show_with_their_age_and_never_add_to_the_total(): void
    {
        $registry = app(WaitingRegistry::class);
        $this->actingAs($this->finance);
        $totalBefore = $registry->total($this->finance);
        $invoices = [];
        foreach ([50, 90, 40, 80, 60, 70] as $age) {
            $invoices[$age] = $this->aged($age);
        }
        $notDue = $this->aged(10);
        $this->actingAs($this->finance);

        $watch = $registry->watchesFor($this->finance)[0];
        $this->assertSame('overdue', $watch['key']);
        $this->assertSame('Overdue invoices', $watch['label']);
        $this->assertSame(array_map(fn (int $age) => $invoices[$age]->number, [90, 80, 70, 60, 50]), array_column($watch['rows'], 'number'));
        $this->assertSame(['90 days', '80 days', '70 days', '60 days', '50 days'], array_column($watch['rows'], 'chip'));
        $this->assertNotContains($notDue->number, array_column($watch['rows'], 'number'));
        $this->assertSame($totalBefore, $registry->total($this->finance));

        $row = $watch['rows'][0];
        $this->assertSame($this->customer->name, $row->party);
        $this->assertSame($invoices[90]->balance(), $row->amount);
        $this->assertSame(today()->subDays(90)->toDateString(), $row->at->toDateString());
        $this->assertSame(Menu::path(Collections::getUrl()), $row->url);
        $this->assertSame(CentralScreen::Collections->value, $row->screen);
    }

    public function test_an_invoice_past_due_below_the_notice_days_shows_the_block_without_a_count(): void
    {
        $invoice = $this->aged(40);
        $this->actingAs($this->finance);

        $watch = app(WaitingRegistry::class)->watchesFor($this->finance)[0];
        $this->assertSame([$invoice->number], array_column($watch['rows'], 'number'));
        $this->assertSame(0, $watch['count']);
        $this->assertSame([CentralScreen::Collections->value], array_column($watch['screens'], 'key'));
    }

    public function test_an_invoice_due_today_is_not_yet_overdue(): void
    {
        $this->aged(30);

        $this->assertSame([], $this->numbers($this->finance));
    }

    public function test_the_age_is_counted_from_the_acceptance_not_the_invoice_date(): void
    {
        $delivered = $this->aged(100);
        $delivered->forceFill(['accepted_at' => today()->subDays(45)->toDateString()])->saveQuietly();
        $other = $this->aged(60);

        $this->assertSame([$other->number, $delivered->number], $this->numbers($this->finance));
        $this->assertSame('45 days', $this->watchRows($this->finance, 'overdue')[1]->chip);
    }

    #[TestWith([119, 'neutral'])]
    #[TestWith([120, 'warning'])]
    #[TestWith([150, 'warning'])]
    #[TestWith([151, 'danger'])]
    public function test_the_chip_follows_the_notice_and_freeze_days(int $age, string $tone): void
    {
        $this->aged($age);

        $this->assertSame($tone, $this->watchRows($this->finance, 'overdue')[0]->tone);
    }

    public function test_a_rule_switched_off_colours_and_counts_nothing(): void
    {
        $this->aged(200);
        $preferences = app(Preferensi::class);

        $preferences->set(PreferensiKey::CreditFreezeDays, 0);
        $this->assertSame('warning', $this->watchRows($this->finance, 'overdue')[0]->tone);

        $preferences->set(PreferensiKey::CreditNoticeDays, 0);
        $this->assertSame('neutral', $this->watchRows($this->finance, 'overdue')[0]->tone);
        $this->assertSame(0, $this->tileCount($this->finance));
    }

    public function test_the_collections_count_is_the_invoices_that_reached_the_notice_days(): void
    {
        foreach ([40, 119, 120, 151] as $age) {
            $this->aged($age);
        }

        $this->assertSame(2, $this->tileCount($this->finance));
    }

    public function test_an_invoice_waiting_for_the_owner_is_not_chased_and_the_limit_is_still_filled(): void
    {
        $belowCost = $this->agedBelowCost(200);
        $this->assertFalse(app(ApprovalEngine::class)->isApproved($belowCost));
        $older = $this->aged(130);
        $newer = $this->aged(125);
        $this->actingAs($this->finance);

        $watch = app(WaitingRegistry::class)->watchesFor($this->finance, 2)[0];
        $this->assertSame([$older->number, $newer->number], array_column($watch['rows'], 'number'));
        $this->assertSame(2, $watch['count']);
    }

    public function test_sales_sees_only_their_own_customers_invoices(): void
    {
        $mine = $this->aged(130);
        $stranger = $this->member(CentralGroups::SALES, [$this->jakarta]);
        $this->customer = $this->sampleCustomer(['number' => 'C-00002', 'name' => 'Bengkel Lain', 'branch_id' => $this->jakarta->id, 'default_warehouse_id' => $this->gudangJakarta->id, 'sales_user_id' => $stranger->id, 'marketing_user_id' => $this->secondMarketing()->id]);
        $theirs = $this->aged(140);

        $this->assertSame([$mine->number], $this->numbers($this->sales));
        $this->assertSame(1, $this->tileCount($this->sales));
        $this->assertSame([$mine->number], $this->numbers($this->marketing));
        $this->assertSame([$theirs->number], $this->numbers($stranger));
        $this->assertSame([$theirs->number, $mine->number], $this->numbers($this->finance));
    }

    public function test_the_row_shows_the_balance_the_collections_screen_shows_the_same_user(): void
    {
        $invoice = $this->aged(130);

        $amount = $this->watchRows($this->sales, 'overdue')[0]->amount;

        $this->assertSame($invoice->balance(), $amount);
        Livewire::test(Collections::class)->assertTableColumnStateSet('balance', $amount, $invoice);
    }

    public function test_a_user_who_may_not_open_collections_sees_no_block(): void
    {
        $this->aged(130);
        $this->actingAs($this->gudang);

        $this->assertSame([], app(WaitingRegistry::class)->watchesFor($this->gudang));
        $this->assertSame(0, $this->tileCount($this->gudang));
    }

    public function test_no_invoice_is_read_for_a_user_who_may_not_open_collections(): void
    {
        $this->aged(130);

        $this->assertSame(0, $this->invoiceQueriesOf($this->gudang));
        $this->assertGreaterThan(0, $this->invoiceQueriesOf($this->finance), 'whoever may open the screen has the invoices read');
    }

    /** How many queries on the invoices it takes to read the block and its count for the user. */
    private function invoiceQueriesOf(User $user): int
    {
        $this->actingAs($user);
        $watch = new OverdueWatch;
        DB::flushQueryLog();
        DB::enableQueryLog();
        $watch->rows($user, 5);
        $watch->counts($user);
        app(WaitingRegistry::class)->read($user);
        DB::disableQueryLog();

        return count(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, '"sales_invoices"')));
    }

    public function test_the_walk_stops_at_the_limit_with_the_oldest_invoices(): void
    {
        $this->aged(50);
        $oldest = $this->aged(90);
        $second = $this->aged(70);
        $this->actingAs($this->finance);

        $rows = (new OverdueWatch)->rows($this->finance, 2);

        $this->assertSame([$oldest->number, $second->number], array_column($rows, 'number'));
    }

    public function test_reading_the_block_stamps_nothing(): void
    {
        $invoice = $this->invoice(5, date: '2026-05-01');
        $invoice->forceFill(['accepted_at' => null])->saveQuietly();
        $this->actingAs($this->finance);

        app(WaitingRegistry::class)->watchesFor($this->finance);
        app(WaitingRegistry::class)->countsByScreen($this->finance);

        $this->assertNull($invoice->fresh()->accepted_at);
    }
}
