<?php

namespace Tests\Feature\Client\Shell;

use App\Client\Screens\CentralScreen;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Livewire\WaitingColumn;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Client\Support\HomeFixtures;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The home as Central's roles see it: their shortcuts, the figures only for whoever may read them, and their own waiting column. */
class HomeRolesTest extends TestCase
{
    use HomeFixtures;
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        app(Preferensi::class)->setMany([PreferensiKey::CreditNoticeDays->value => 120, PreferensiKey::CreditFreezeDays->value => 150]);
        $this->stock($this->gudangJakarta, 50, date: '2026-01-05');
    }

    private function column(User $user): Testable
    {
        $this->actingAs($user);
        $this->freshRequest();

        return Livewire::withoutLazyLoading()->test(WaitingColumn::class);
    }

    public function test_sales_sees_shortcuts_and_no_figures(): void
    {
        $this->actingAs($this->sales);

        $this->get('/admin/dashboard')->assertOk()->assertDontSee('Sales this month')->assertSee('ae-shortcuts', false);
    }

    public function test_the_column_lists_each_section_once_with_its_count_and_the_overdue_block_outside_the_total(): void
    {
        $overdue = $this->invoice(1, date: today()->subDays(130)->toDateString());
        $this->settlementClaimFiledBy($this->sales);

        $column = $this->column($this->finance)
            ->assertSeeInOrder([__('Waiting for you'), __('Claims to verify'), __('Overdue invoices'), $overdue->number, '130 days', __('Open :screen', ['screen' => CentralScreen::Collections->label()])])
            ->assertSee('<span class="ae-wait-total">1</span>', false)
            ->assertDispatched('ae-counts', counts: [CentralScreen::SettlementClaims->value => 1, CentralScreen::Collections->value => 1]);

        $this->assertSame(1, substr_count($column->html(), 'role="tab"'));
        $this->assertMatchesRegularExpression('/role="tab".*?'.preg_quote(__('Claims to verify')).'\s*<span class="ae-wait-tab-count">1<\/span>/s', $column->html());
        $this->assertStringContainsString('ae-chip ae-chip-warning', $column->html());
    }

    public function test_choosing_a_tab_shows_that_sections_rows(): void
    {
        $gudang = $this->warehouseUser();
        $order = $this->order(5, $this->gudangJakarta);
        app(ApprovalEngine::class)->approve($order, $this->marketing);

        $this->column($gudang)->call('select', 'ready-to-pick')
            ->assertSee($order->number)
            ->assertSee(__('Open :screen', ['screen' => CentralScreen::Fulfilment->label()]))
            ->assertDontSee(__('Nothing waits for you'));

        $this->settlementClaimFiledBy($this->sales);
        $waiting = $this->order(2, $this->gudangJakarta);
        $this->column($this->owner)->assertSee($waiting->number)->assertSee($this->customer->name)
            ->call('select', 'claims')
            ->assertDontSee($waiting->number)
            ->assertSee(__('Open :screen', ['screen' => CentralScreen::SettlementClaims->label()]));
    }

    public function test_with_no_section_the_overdue_block_still_stands_under_the_line(): void
    {
        $overdue = $this->invoice(1, date: today()->subDays(40)->toDateString());

        $this->column($this->sales)->assertSeeInOrder([__('Waiting for you'), __('Nothing waits for you'), __('Overdue invoices'), $overdue->number])
            ->assertDontSee('role="tab"', false)->assertDontSee('ae-wait-total', false);
    }
}
