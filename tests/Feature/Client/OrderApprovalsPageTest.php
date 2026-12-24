<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Filament\Pages\OrderApprovals;
use App\Models\Sales\SalesOrder;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Enums\RecordActionsPosition;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The Order Approvals worklist: what it shows, who may act, and that approving runs the split. */
class OrderApprovalsPageTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 6);
        $this->stock($this->gudangSurabaya, 10);
    }

    public function test_the_worklist_shows_awaiting_orders_with_their_stock_coverage(): void
    {
        $scattered = $this->order(10, $this->gudangJakarta);
        $covered = $this->order(5, $this->gudangJakarta);

        $this->actingAs($this->marketing);
        Livewire::test(OrderApprovals::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$scattered, $covered])
            ->assertTableColumnStateSet('coverage', '2 warehouses', $scattered)
            ->assertTableColumnStateSet('coverage', 'one warehouse', $covered);
    }

    public function test_a_rows_decisions_stand_before_the_open_link_which_is_an_icon_that_keeps_its_name(): void
    {
        $this->order(5, $this->gudangJakarta);

        $this->actingAs($this->marketing);
        $actions = array_values(Livewire::test(OrderApprovals::class)->instance()->getTable()->getRecordActions());

        // The two decisions come first; the link follows them as an icon and keeps its spoken name.
        $this->assertSame(['approve', 'reject', 'open'], array_map(fn (Action $action) => $action->getName(), $actions));
        $this->assertSame(__('Open order'), $actions[2]->getLabel());
        $this->assertTrue($actions[2]->isLabelHidden());
    }

    public function test_a_rows_actions_stand_before_its_columns_so_a_narrow_window_cuts_data_and_never_a_decision(): void
    {
        $this->order(5, $this->gudangJakarta);

        $this->actingAs($this->marketing);
        $table = Livewire::test(OrderApprovals::class)->instance()->getTable();

        $this->assertSame(RecordActionsPosition::BeforeColumns, $table->getRecordActionsPosition());
    }

    public function test_free_credit_names_the_company_holding_debt(): void
    {
        $this->customer->forceFill(['credit_limit_amount_enabled' => true, 'credit_limit_amount' => 50_000_000])->save();
        DB::table('company_other.sales_invoices')->insert(['number' => 'INV-OTHER-1', 'trans_date' => '2026-12-01', 'customer_id' => $this->customer->id, 'total' => 2_000_000, 'payment_status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);
        $order = $this->order(5, $this->gudangJakarta);

        $this->actingAs($this->owner);
        Livewire::test(OrderApprovals::class)
            ->assertCanSeeTableRecords([$order])
            ->assertSee('Other Company');
    }

    public function test_sales_opens_the_screen_only_with_the_right_and_never_sees_approve(): void
    {
        $order = $this->order(5, $this->gudangJakarta);

        $this->actingAs($this->sales);
        $this->get('/admin/client/order-approvals')->assertForbidden();

        $this->actingAs($this->marketing);
        $this->get('/admin/client/order-approvals')->assertOk()->assertSee($order->number);
        Livewire::test(OrderApprovals::class)->assertActionVisible(TestAction::make('approve')->table($order));
    }

    public function test_approving_a_scattered_order_from_the_worklist_splits_it(): void
    {
        $order = $this->order(10, $this->gudangJakarta);

        $this->actingAs($this->marketing);
        Livewire::test(OrderApprovals::class)
            ->callAction(TestAction::make('approve')->table($order))
            ->assertNotified();

        $this->assertSame('approved', $order->fresh()->approval_status);
        $sibling = SalesOrder::query()->where('split_parent_id', $order->id)->sole();
        $this->assertSame('approved', $sibling->approval_status);
        $this->assertStringStartsWith('SO-SBY-', $sibling->number);
        Livewire::test(OrderApprovals::class)->assertCanNotSeeTableRecords([$order, $sibling]);
    }

    public function test_another_marketing_sees_the_order_but_not_the_approve_button(): void
    {
        $order = $this->order(5, $this->gudangJakarta);
        $other = $this->member(CentralGroups::MARKETING, [$this->jakarta, $this->surabaya]);

        $this->actingAs($other);
        Livewire::test(OrderApprovals::class)
            ->assertCanSeeTableRecords([$order])
            ->assertActionHidden(TestAction::make('approve')->table($order));
    }
}
