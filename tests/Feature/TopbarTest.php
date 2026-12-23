<?php

namespace Tests\Feature;

use App\Domain\Access\MenuKey;
use App\Domain\Posting\DocumentRepository;
use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Livewire\ApprovalsWaiting;
use App\Models\Company\TransactionApprover;
use App\Models\Inventory\Warehouse;
use App\Models\Purchasing\PurchaseOrder;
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

    /** A second administrator, set as the approver of purchase orders; the first one stays signed in. */
    private function approverOfPurchaseOrders(): User
    {
        $rule = TransactionApprover::query()->create(['transaction_type' => 'purchase_order', 'min_amount' => 1_000_000, 'rule' => TransactionApprover::ANY_ONE, 'is_active' => true]);
        $approver = $this->actingAsAdmin();
        $rule->approvers()->attach($approver->id, ['sort' => 0]);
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
        $this->assertSame(MenuKey::PurchaseOrders->value, $items[0]['screen']);

        $section = app(WaitingRegistry::class)->sectionsFor($approver)[0];
        $this->assertSame('approvals', $section['key']);
        $this->assertSame('PO-2611-0001', $section['rows'][0]->number);
        $this->assertSame([], app(WaitingRegistry::class)->sectionsFor($this->admin), 'whoever entered it sees no section');

        Livewire::withoutLazyLoading()->test(ApprovalsWaiting::class)
            ->assertSee('PO-2611-0001')
            ->assertSee(__('Waiting for your approval'));
    }

    public function test_each_of_several_documents_names_its_party_and_since_when_it_waits(): void
    {
        $approver = $this->approverOfPurchaseOrders();
        $first = $this->order('PO-2611-0001');
        $second = $this->order('PO-2611-0002');
        $this->actingAs($approver);

        $items = ApprovalsWaiting::itemsFor($approver);

        $this->assertSame(['PO-2611-0002', 'PO-2611-0001'], array_column($items, 'number'));
        $this->assertSame([$second->vendor->name, $first->vendor->name], array_column($items, 'party'));
        $this->assertSame('2026-11-16 10:00:00', $items[0]['at']->format('Y-m-d H:i:s'));
    }

    public function test_a_client_can_send_a_waiting_document_to_another_screen(): void
    {
        $approver = $this->approverOfPurchaseOrders();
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

    public function test_an_empty_bell_says_so(): void
    {
        Livewire::withoutLazyLoading()->test(ApprovalsWaiting::class)->assertSee(__('Nothing is waiting for your approval.'));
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
