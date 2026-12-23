<?php

namespace Tests\Feature;

use App\Domain\Access\MenuKey;
use App\Domain\Posting\DocumentRepository;
use App\Domain\Shared\Format;
use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Livewire\ApprovalsWaiting;
use App\Models\Company\TransactionApprover;
use App\Models\Inventory\InventoryAdjustment;
use App\Models\Inventory\Warehouse;
use App\Models\Purchasing\GoodsReceipt;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\PurchaseRequisition;
use App\Models\Sales\Delivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** The workspace topbar: the breadcrumb, the approvals bell and who is signed in. */
class TopbarTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-16 10:00:00'));
        $this->seed();
        $this->enableAllModules();
        $this->admin = $this->actingAsAdmin();
    }

    private function order(string $number): PurchaseOrder
    {
        $vendor = $this->sampleVendor(['number' => 'V-'.$number]);
        $item = $this->sampleItem(['number' => 'I-'.$number]);
        $po = PurchaseOrder::query()->create(['number' => $number, 'trans_date' => '2026-11-10', 'vendor_id' => $vendor->id, 'taxable' => false, 'inclusive_tax' => false, 'created_by' => $this->admin->id]);
        $po->lines()->create(['sort' => 0, 'item_id' => $item->id, 'quantity' => 30, 'unit_id' => $item->unit1_id, 'base_quantity' => 30, 'unit_price' => 100_000, 'warehouse_id' => Warehouse::default()->id]);
        $po->refreshTotal();
        app(DocumentRepository::class)->created($po);

        return $po->fresh();
    }

    /** A second administrator, set as the approver of these types of document; the first one stays signed in. */
    private function approverOf(string ...$types): User
    {
        $approver = $this->actingAsAdmin();
        foreach ($types as $type) {
            $rule = TransactionApprover::query()->create(['transaction_type' => $type, 'min_amount' => 0, 'rule' => TransactionApprover::ANY_ONE, 'is_active' => true]);
            $rule->approvers()->attach($approver->id, ['sort' => 0]);
        }
        $this->actingAs($this->admin);

        return $approver;
    }

    public function test_the_bell_lists_what_waits_for_the_user_and_nothing_for_whoever_entered_it(): void
    {
        $rule = TransactionApprover::query()->create(['transaction_type' => 'purchase_order', 'min_amount' => 1_000_000, 'rule' => TransactionApprover::ANY_ONE, 'is_active' => true]);
        $approver = $this->actingAsAdmin();
        $rule->approvers()->attach($approver->id, ['sort' => 0]);
        $this->actingAs($this->admin);
        $this->order('PO-2611-0001');

        $this->assertSame([], ApprovalsWaiting::itemsFor($this->admin), 'whoever entered it does not approve it');

        $this->actingAs($approver);
        $items = ApprovalsWaiting::itemsFor($approver);
        $this->assertCount(1, $items);
        $this->assertStringContainsString('PO-2611-0001', $items[0]['title']);
        $this->assertStringStartsWith('/admin/', $items[0]['url']);
        $this->assertStringEndsWith('/edit', $items[0]['url']);

        $order = PurchaseOrder::query()->where('number', 'PO-2611-0001')->firstOrFail();
        $this->assertSame('PO-2611-0001', $items[0]['number']);
        $this->assertSame($order->vendor->name, $items[0]['party']);
        $this->assertSame(3_000_000, $items[0]['amount']);
        $this->assertSame(Format::date(Carbon::parse('2026-11-10')).' · '.Format::money(3_000_000), $items[0]['detail']);
        $this->assertSame(MenuKey::PurchaseOrders->value, $items[0]['screen']);

        $section = app(WaitingRegistry::class)->sectionsFor($approver)[0];
        $this->assertSame('approvals', $section['key']);
        $this->assertSame('PO-2611-0001', $section['rows'][0]->number);
        $this->assertSame([], app(WaitingRegistry::class)->sectionsFor($this->admin), 'whoever entered it sees no section');

        Livewire::withoutLazyLoading()->test(ApprovalsWaiting::class)
            ->assertSee('PO-2611-0001')
            ->assertSee(__('Waiting for your approval'))
            ->assertSeeHtml('aria-label="'.e(__(':count waiting for your approval', ['count' => 1])).'"'); // the bell's name starts with the count it shows
    }

    public function test_each_of_several_documents_names_its_party_and_since_when_it_waits(): void
    {
        $approver = $this->approverOf('purchase_order');
        $first = $this->order('PO-2611-0001');
        $second = $this->order('PO-2611-0002');
        $this->actingAs($approver);

        $items = ApprovalsWaiting::itemsFor($approver);

        $this->assertSame(['PO-2611-0002', 'PO-2611-0001'], array_column($items, 'number'));
        $this->assertSame([$second->vendor->name, $first->vendor->name], array_column($items, 'party'));
        $this->assertSame('2026-11-16 10:00:00', $items[0]['at']->format('Y-m-d H:i:s'));
    }

    public function test_a_document_whose_screen_shows_no_total_carries_no_amount(): void
    {
        $vendor = $this->sampleVendor();
        $item = $this->sampleItem();
        $line = ['sort' => 0, 'item_id' => $item->id, 'quantity' => 5, 'unit_id' => $item->unit1_id, 'base_quantity' => 5];
        $warehouse = Warehouse::default()->id;
        $documents = app(DocumentRepository::class);
        $header = ['trans_date' => '2026-11-10', 'created_by' => $this->admin->id];

        // Stock first, so that the delivery below has goods to take; no rule covers it yet.
        $opening = InventoryAdjustment::query()->create([...$header, 'number' => 'ADJ-0']);
        $opening->lines()->create([...$line, 'quantity' => 50, 'base_quantity' => 50, 'adjustment_type' => 'quantity', 'unit_cost' => 80_000, 'warehouse_id' => $warehouse]);
        $documents->created($opening);

        $approver = $this->approverOf('goods_receipt', 'delivery_order', 'inventory_adjustment', 'purchase_requisition');

        $receipt = GoodsReceipt::query()->create([...$header, 'number' => 'GR-1', 'vendor_id' => $vendor->id, 'taxable' => false, 'inclusive_tax' => false]);
        $receipt->lines()->create([...$line, 'unit_price' => 100_000, 'warehouse_id' => $warehouse]);
        $receipt->refreshTotal();
        $documents->created($receipt);

        $delivery = Delivery::query()->create([...$header, 'number' => 'SJ-1', 'customer_id' => $this->sampleCustomer()->id, 'taxable' => false, 'inclusive_tax' => false]);
        $delivery->lines()->create([...$line, 'unit_price' => 120_000, 'warehouse_id' => $warehouse]);
        $delivery->refreshTotal();
        $documents->created($delivery);

        $adjustment = InventoryAdjustment::query()->create([...$header, 'number' => 'ADJ-1']);
        $adjustment->lines()->create([...$line, 'adjustment_type' => 'quantity', 'unit_cost' => 80_000, 'warehouse_id' => $warehouse]);
        $documents->created($adjustment);

        $requisition = PurchaseRequisition::query()->create([...$header, 'number' => 'PR-1']);
        $requisition->lines()->create([...$line, 'estimated_price' => 50_000]);
        $requisition->refreshTotal();
        $documents->created($requisition);

        $this->assertSame(500_000, (int) $receipt->fresh()->total, 'the receipt holds a cost that must not show');
        $this->assertSame(600_000, (int) $delivery->fresh()->total);
        $this->assertSame(250_000, (int) $requisition->fresh()->estimated_total);

        $this->actingAs($approver);
        $items = array_column(ApprovalsWaiting::itemsFor($approver), null, 'number');
        $date = Format::date(Carbon::parse('2026-11-10'));

        foreach (['GR-1', 'SJ-1', 'ADJ-1'] as $number) {
            $this->assertArrayHasKey($number, $items);
            $this->assertNull($items[$number]['amount'], $number);
            $this->assertSame($date, $items[$number]['detail'], $number);
            $this->assertStringNotContainsString(Format::symbol(), $items[$number]['detail'], $number);
        }
        $this->assertSame(250_000, $items['PR-1']['amount']);
        $this->assertSame($date.' · '.Format::money(250_000), $items['PR-1']['detail']);

        $rows = app(WaitingRegistry::class)->sectionsFor($approver)[0]['rows'];
        $this->assertSame(
            ['PR-1' => 250_000, 'ADJ-1' => null, 'SJ-1' => null, 'GR-1' => null],
            array_column($rows, 'amount', 'number'),
        );
    }

    public function test_a_client_can_send_a_waiting_document_to_another_screen(): void
    {
        $approver = $this->approverOf('purchase_order');
        $order = $this->order('PO-2611-0001');
        $this->actingAs($approver);
        ApprovalsWaiting::routeUsing(PurchaseOrder::class, fn (Model $document, User $user): ?array => $document->is($order) && $user->is($approver)
            ? ['screen' => MenuKey::Vendors->value, 'url' => '/admin/elsewhere']
            : null);

        try {
            $routed = ApprovalsWaiting::itemsFor($approver)[0];
        } finally {
            ApprovalsWaiting::forgetRoutes();
        }
        $own = ApprovalsWaiting::itemsFor($approver)[0];

        $this->assertSame([MenuKey::Vendors->value, '/admin/elsewhere'], [$routed['screen'], $routed['url']]);
        $this->assertSame($own['title'], $routed['title']);
        $this->assertSame(MenuKey::PurchaseOrders->value, $own['screen']);
        $this->assertStringEndsWith('/edit', $own['url']);
    }

    public function test_a_client_can_narrow_who_a_waiting_document_waits_for(): void
    {
        $approver = $this->approverOf('purchase_order');
        $order = $this->order('PO-2611-0001');
        $this->actingAs($approver);
        ApprovalsWaiting::decidableUsing(PurchaseOrder::class, fn (Model $document, User $user): bool => ! ($document->is($order) && $user->is($approver)));

        try {
            $narrowed = ApprovalsWaiting::itemsFor($approver);
        } finally {
            ApprovalsWaiting::forgetRoutes();
        }

        $this->assertSame([], $narrowed);
        $this->assertSame(['PO-2611-0001'], array_column(ApprovalsWaiting::itemsFor($approver), 'number'), 'no rule, as the base lists it');
    }

    public function test_an_empty_bell_says_so(): void
    {
        Livewire::withoutLazyLoading()->test(ApprovalsWaiting::class)->assertSee(__('Nothing is waiting for your approval.'));
    }

    public function test_the_label_of_the_bell_names_the_count_its_badge_shows(): void
    {
        $approver = $this->approverOf('purchase_order');
        $this->order('PO-2611-0001');
        $this->order('PO-2611-0002');

        Livewire::withoutLazyLoading()->test(ApprovalsWaiting::class)
            ->assertSeeHtml('aria-label="'.__('Waiting for your approval').'"');

        $this->actingAs($approver);
        Livewire::withoutLazyLoading()->test(ApprovalsWaiting::class)
            ->assertSeeHtml('aria-label="'.e(__(':count waiting for your approval', ['count' => 2])).'"')
            ->assertDontSeeHtml('aria-label="'.__('Waiting for your approval').'"');
    }

    public function test_the_bar_carries_a_breadcrumb(): void
    {
        $html = view('filament.shell.crumb')->render();

        $this->assertStringContainsString('ae-crumb', $html);
        $this->assertStringContainsString('aria-label="'.__('Where you are').'"', $html);
        $this->assertStringContainsString(__('Dashboard'), $html);
    }

    public function test_the_topbar_names_the_user_and_their_role(): void
    {
        $this->admin->forceFill(['name' => 'Ayu Lestari'])->save();

        $html = view('filament.shell.user-bar')->render();

        $this->assertStringContainsString('Ayu Lestari', $html);
        $this->assertStringContainsString(__('Administrator'), $html);
    }
}
