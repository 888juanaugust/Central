<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Authorization\Authorizations;
use App\Client\Filament\Pages\Authorizations as AuthorizationsPage;
use App\Client\Filament\Widgets\InvoicesAwaitingOwner;
use App\Client\Models\AuthorizationRequest;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Access\MenuKey;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Printing\PrintJob;
use App\Domain\Shared\Enums\AccountType;
use App\Filament\Resources\Inventory\Items\ItemResource;
use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Filament\Resources\Sales\SalesInvoices\Pages\EditSalesInvoice;
use App\Filament\Resources\Sales\SalesInvoices\SalesInvoiceResource;
use App\Models\GeneralLedger\Account;
use App\Models\Inventory\ItemUnit;
use App\Models\Inventory\Unit;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesReceipt;
use App\Models\Settings\AccessGroup;
use App\Models\Settings\UserRightOverride;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/**
 * The Owner's authorisation: a revised sales invoice waits for the Owner, a
 * delete or a change to a customer's or an item's key data is asked of the
 * Owner, and the Owner's own entries need no one's yes.
 */
class OwnerAuthorizationTest extends TestCase
{
    use OrderFlow;

    private ApprovalEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 100);
        $this->engine = app(ApprovalEngine::class);
    }

    private function invoiceBy(User $user, int $price = 150_000): SalesInvoice
    {
        $this->actingAs($user);
        $invoice = SalesInvoice::query()->create(['number' => 'INV-'.uniqid(), 'trans_date' => today()->toDateString(), 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'taxable' => true, 'inclusive_tax' => false,
            'payment_term_id' => $this->customer->payment_term_id, 'created_by' => $user->id]);
        $invoice->lines()->create(['sort' => 0, 'item_id' => $this->item->id, 'quantity' => 1, 'unit_id' => $this->item->unit1_id, 'base_quantity' => 1, 'unit_price' => $price, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->gudangJakarta->id]);
        $invoice->refreshTotal();
        $this->docs->created($invoice);

        return $invoice->fresh();
    }

    /** Changes the invoice's price the way its edit page does, as the given user. */
    private function revise(SalesInvoice $invoice, User $by, int $price): SalesInvoice
    {
        $this->actingAs($by);
        $before = $this->docs->beforeUpdate($invoice->fresh());
        $invoice->forceFill(['updated_by' => $by->id])->save();
        $invoice->lines()->first()->update(['unit_price' => $price]);
        $invoice->refreshTotal();
        $this->docs->updated($invoice->fresh(), $before);

        return $invoice->fresh();
    }

    public function test_a_revised_invoice_waits_for_the_owner_and_neither_prints_nor_is_approved_by_staff(): void
    {
        $invoice = $this->invoiceBy($this->marketing);
        $this->assertTrue($this->engine->isApproved($invoice), 'a first save at a fair price is approved on save');

        $invoice = $this->revise($invoice, $this->marketing, 160_000);

        $this->assertFalse($this->engine->isApproved($invoice), 'the revision waits');
        $this->assertThrows(fn () => app(PrintJob::class)->prepare('sales_invoice', $invoice->id, $this->marketing), RuntimeException::class, 'cannot be printed');
        $otherMarketing = $this->member(CentralGroups::MARKETING, [$this->jakarta, $this->surabaya]);
        $this->assertThrows(fn () => $this->engine->approve($invoice, $otherMarketing), RuntimeException::class, 'revised');
        $this->assertTrue($this->engine->approve($invoice->fresh(), $this->owner));
        $this->assertTrue($this->engine->isApproved($invoice->fresh()));
    }

    public function test_the_owner_approves_a_revision_of_their_own_invoice_and_their_own_edit_needs_no_one(): void
    {
        $invoice = $this->invoiceBy($this->owner);
        // The Owner lets this marketing change others' documents (no Central role holds that right).
        $editors = AccessGroup::query()->create(['name' => 'Editors']);
        $editors->syncSpecialRights([HakKhusus::EditOthersTransactions->value]);
        $editors->users()->attach($this->marketing);

        $invoice = $this->revise($invoice, $this->marketing, 160_000);
        $this->assertFalse($this->engine->isApproved($invoice));
        $this->assertTrue($this->engine->canApprove($invoice, $this->owner), 'the reviser asked, so the Owner who entered it is a second person');
        $this->assertTrue($this->engine->approve($invoice, $this->owner));

        $invoice = $this->revise($invoice->fresh(), $this->owner, 170_000);
        $this->assertTrue($this->engine->isApproved($invoice), "the Owner's own change is the Owner's decision");
    }

    public function test_the_owners_own_price_below_cost_is_settled_by_their_entry(): void
    {
        $invoice = $this->invoiceBy($this->owner, 80_000);
        $this->assertTrue($this->engine->isApproved($invoice), 'no deadlock: no one else could approve it');

        $order = $this->order(2, price: 80_000, enteredBy: $this->owner);
        $this->assertTrue($this->engine->approve($order, $this->marketing), 'the seat approves the price the Owner chose');
    }

    public function test_a_delete_is_asked_of_the_owner_who_deletes_it_and_never_decides_their_own_request(): void
    {
        $invoice = $this->invoiceBy($this->marketing);
        $service = app(Authorizations::class);

        $request = $service->askDelete($invoice, $this->marketing, 'Entered twice');
        $this->assertThrows(fn () => $service->askDelete($invoice, $this->marketing, 'Again'), RuntimeException::class, 'already waiting');
        $this->assertThrows(fn () => $service->approve($request, $this->marketing), RuntimeException::class, 'Only the Owner');

        $this->actingAs($this->owner);
        $this->assertSame(AuthorizationRequest::APPROVED, $service->approve($request, $this->owner, 'Fine'));
        $this->assertNull(SalesInvoice::query()->find($invoice->id), 'deleted through the repository');
        $this->assertSame($this->marketing->id, (int) $request->fresh()->requested_by);

        $own = $service->askDelete($this->invoiceBy($this->marketing), $this->owner, 'Mine');
        $this->assertThrows(fn () => $service->approve($own, $this->owner), RuntimeException::class, 'another administrator');
    }

    public function test_a_settled_invoice_stays_however_the_owner_answers(): void
    {
        $invoice = $this->invoiceBy($this->marketing);
        $bank = Account::query()->ofType(AccountType::CashBank)->orderBy('no')->firstOrFail();
        $this->actingAs($this->owner);
        $receipt = SalesReceipt::query()->create(['number' => 'CB-1', 'trans_date' => today()->toDateString(), 'customer_id' => $invoice->customer_id, 'branch_id' => $invoice->branch_id, 'bank_account_id' => $bank->id, 'payment_method' => 'cash', 'amount' => 0, 'created_by' => $this->owner->id]);
        $receipt->lines()->create(['sort' => 0, 'receivable_type' => 'sales_invoice', 'receivable_id' => $invoice->id, 'amount' => 50_000, 'discount' => 0]);
        $receipt->refreshTotal();
        $this->docs->created($receipt);

        $request = app(Authorizations::class)->askDelete($invoice, $this->marketing, 'Wrong customer');
        $this->actingAs($this->owner);
        $this->assertThrows(fn () => DB::transaction(fn () => app(Authorizations::class)->approve($request, $this->owner)), RuntimeException::class);
        $this->assertNotNull(SalesInvoice::query()->find($invoice->id));
        $this->assertTrue($request->fresh()->isWaiting(), 'the refusal leaves the request waiting');
    }

    public function test_a_customers_key_data_waits_for_the_owner_while_the_rest_saves(): void
    {
        $this->actingAs($this->sales);
        $customer = $this->customer->fresh();
        $customer->name = 'Acme Trading Baru';
        $customer->wp_number = '0123456789012345';
        $customer->notes = 'Gate on the left';
        $customer->save();

        $stored = $customer->fresh();
        $this->assertSame('Acme Trading', $stored->name);
        $this->assertNull($stored->wp_number);
        $this->assertSame('Gate on the left', $stored->notes, 'the rest of the edit saves');

        $request = AuthorizationRequest::query()->sole();
        $this->assertSame(AuthorizationRequest::CUSTOMER_CHANGE, $request->kind);
        $this->assertSame(['from' => 'Acme Trading', 'to' => 'Acme Trading Baru'], $request->changes['name']);
        $raw = DB::table('authorization_requests')->value('changes');
        $this->assertStringNotContainsString('0123456789012345', $raw, 'the asked tax ID is encrypted at rest');
        $this->assertStringNotContainsString('0123456789012345', (string) DB::table('audit_logs')->pluck('meta')->implode(' '));

        $this->actingAs($this->owner);
        $this->assertSame(AuthorizationRequest::APPROVED, app(Authorizations::class)->approve($request, $this->owner));
        $this->assertSame('Acme Trading Baru', $customer->fresh()->name);
        $this->assertSame('0123456789012345', $customer->fresh()->wp_number);
    }

    public function test_a_record_made_earlier_in_the_request_is_held_back_to_its_stored_row(): void
    {
        $this->actingAs($this->sales);
        $customer = Customer::query()->create(['number' => 'C-NEW', 'name' => 'Bengkel Baru', 'branch_id' => $this->customer->branch_id]);
        $customer->update(['credit_limit_amount_enabled' => true, 'credit_limit_amount' => 1_000_000, 'notes' => 'Opens at eight']);

        $stored = $customer->fresh();
        $this->assertFalse((bool) $stored->credit_limit_amount_enabled, 'a field the model was not created with is still held back');
        $this->assertSame('Opens at eight', $stored->notes);
        $changes = AuthorizationRequest::query()->sole()->changes;
        $this->assertSame(['from' => '0', 'to' => '1'], $changes['credit_limit_amount_enabled'], 'the stored value is the from');
    }

    public function test_a_change_that_went_stale_is_not_written_and_a_rejection_leaves_the_data(): void
    {
        $this->actingAs($this->finance);
        $customer = $this->customer->fresh();
        $customer->credit_limit_amount = 50_000_000;
        $customer->save();
        $customer->refresh()->forceFill(['name' => 'Acme Lama'])->save();
        [$limit, $name] = AuthorizationRequest::query()->orderBy('id')->get()->all();

        $this->actingAs($this->owner);
        $owner = $this->customer->fresh();
        $owner->credit_limit_amount = 75_000_000;
        $owner->save();
        $this->assertSame(75_000_000, $owner->fresh()->credit_limit_amount, "the Owner's own change applies at once");

        $this->assertSame(AuthorizationRequest::STALE, app(Authorizations::class)->approve($limit, $this->owner));
        $this->assertSame(75_000_000, $this->customer->fresh()->credit_limit_amount);
        app(Authorizations::class)->reject($name, $this->owner, 'Keep the name');
        $this->assertSame('Acme Trading', $this->customer->fresh()->name);
        $this->assertSame(AuthorizationRequest::REJECTED, $name->fresh()->status);
    }

    public function test_an_items_key_data_and_unit_ratio_wait_for_the_owner_and_quiet_saves_pass(): void
    {
        $dus = Unit::query()->firstOrCreate(['name' => 'DUS']);
        $unit = ItemUnit::query()->create(['item_id' => $this->item->id, 'sort' => 0, 'unit_id' => $dus->id, 'ratio' => 12]);

        $this->actingAs($this->inventory);
        $item = $this->item->fresh();
        $item->name = 'Widget Pro';
        $item->min_stock = 5;
        $item->save();
        $unit->ratio = 24;
        $unit->save();
        $this->assertSame('Widget', $item->fresh()->name);
        $this->assertSame('12.000000', (string) $unit->fresh()->ratio);
        $this->assertSame(2, AuthorizationRequest::query()->where('kind', AuthorizationRequest::ITEM_CHANGE)->count());

        $item->fresh()->forceFill(['name' => 'Widget Quiet'])->saveQuietly();
        $this->assertSame('Widget Quiet', $item->fresh()->name, 'a quiet save (price list publishing) passes');

        $this->actingAs($this->owner);
        $ratio = AuthorizationRequest::query()->orderByDesc('id')->first();
        $this->assertSame(AuthorizationRequest::APPROVED, app(Authorizations::class)->approve($ratio, $this->owner));
        $this->assertSame('24.000000', (string) $unit->fresh()->ratio);
    }

    /** REV-034/036: the answer's View opens what was asked about, where the requester may open it, else the requests, else nothing. */
    public function test_the_owners_answer_links_to_a_page_the_requester_may_open(): void
    {
        $answer = function (string $name): ?string {
            DB::table('notifications')->where('notifiable_id', $this->inventory->id)->delete();
            $this->actingAs($this->inventory);
            $item = $this->item->fresh();
            $item->name = $name;
            $item->save();
            $this->actingAs($this->owner);
            app(Authorizations::class)->approve(AuthorizationRequest::query()->latest('id')->first(), $this->owner);
            $told = DB::table('notifications')->where('notifiable_id', $this->inventory->id)->pluck('data');
            $this->assertCount(1, $told, 'told every time');
            $data = json_decode((string) $told->first(), true);

            return $data['actions'][0]['url'] ?? null;
        };
        $revoke = function (MenuKey|CentralScreen $screen): void {
            foreach ([Hak::View, Hak::Update] as $right) {
                UserRightOverride::query()->create(['user_id' => $this->inventory->id, 'menu_key' => $screen->value, 'right' => $right->value, 'allowed' => false]);
            }
            app(HakAkses::class)->forget($this->inventory);
        };

        $url = $answer('Widget Pro');
        $this->assertSame(ItemResource::getUrl('edit', ['record' => $this->item]), $url, 'the item itself');
        $this->actingAs($this->inventory)->get($url)->assertOk();

        // A group that predates the Authorizations screen (an install before it came) still gets a page it may open.
        $revoke(CentralScreen::Authorizations);
        $url = $answer('Widget Max');
        $this->actingAs($this->inventory)->get($url)->assertOk();

        $revoke(MenuKey::ItemsAndServices);
        $this->assertNull($answer('Widget Mini'), 'no page it may open, no link');
    }

    public function test_the_invoice_page_asks_and_the_owner_reads_the_requests(): void
    {
        $invoice = $this->invoiceBy($this->marketing);

        Livewire::actingAs($this->marketing)->test(EditSalesInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertActionVisible('askDelete')
            ->callAction('askDelete', ['reason' => 'Entered twice'])
            ->assertHasNoActionErrors()
            ->assertActionHidden('askDelete');
        $this->assertSame(1, AuthorizationRequest::query()->where('kind', AuthorizationRequest::DELETE_INVOICE)->count());

        $this->actingAs($this->owner)->get(AuthorizationsPage::getUrl())->assertOk()->assertSee($invoice->number);
        $this->actingAs($this->finance)->get(AuthorizationsPage::getUrl())->assertOk()->assertDontSee('Entered twice');
        $this->actingAs($this->sales)->get(AuthorizationsPage::getUrl())->assertOk();
    }

    public function test_an_invoice_waiting_for_the_owner_is_a_link_only_for_staff_who_may_open_it(): void
    {
        $invoice = $this->revise($this->invoiceBy($this->marketing), $this->marketing, 140_000);
        $url = SalesInvoiceResource::getUrl('edit', ['record' => $invoice]);
        $staff = ['owner' => $this->owner, 'marketing' => $this->marketing, 'finance' => $this->finance, 'sales' => $this->sales, 'head of sales' => $this->member(CentralGroups::MANAGER, [$this->jakarta])];

        $linked = $opened = [];
        foreach ($staff as $role => $user) {
            $this->actingAs($user);
            $linked[$role] = str_contains(Livewire::test(InvoicesAwaitingOwner::class)->assertCanSeeTableRecords([$invoice])->html(), 'href="'.$url.'"');
            $opened[$role] = $this->get($url)->isOk();
        }

        $expected = ['owner' => true, 'marketing' => true, 'finance' => true, 'sales' => false, 'head of sales' => false];
        $this->assertSame($expected, $opened);
        $this->assertSame($expected, $linked);
    }

    /** A request stays on its requester's list after the record left their reach: another salesperson's customer now, or a right taken away. */
    public function test_a_request_opens_its_record_only_while_the_reader_may_open_it(): void
    {
        $linked = fn (User $reader, string $url): bool => str_contains(Livewire::actingAs($reader)->test(AuthorizationsPage::class)->assertCountTableRecords($reader->isAdministrator() ? 2 : 1)->html(), 'href="'.$url.'"');
        $invoice = $this->invoiceBy($this->marketing);
        app(Authorizations::class)->askDelete($invoice, $this->marketing, 'Entered twice');
        $this->actingAs($this->sales);
        $customer = $this->customer->fresh();
        $customer->name = 'Bengkel Maju Jaya';
        $customer->save();
        $customerUrl = CustomerResource::getUrl('edit', ['record' => $customer]);
        $invoiceUrl = SalesInvoiceResource::getUrl('edit', ['record' => $invoice]);

        $this->assertTrue($linked($this->sales, $customerUrl));
        $this->actingAs($this->sales)->get($customerUrl)->assertOk();
        $this->assertTrue($linked($this->marketing, $invoiceUrl));
        $this->actingAs($this->marketing)->get($invoiceUrl)->assertOk();

        $this->actingAs($this->owner);
        $this->customer->fresh()->forceFill(['sales_user_id' => $this->member(CentralGroups::SALES, [$this->jakarta])->id])->saveQuietly();
        foreach ([Hak::View, Hak::Update] as $right) {
            UserRightOverride::query()->create(['user_id' => $this->marketing->id, 'menu_key' => MenuKey::SalesInvoices->value, 'right' => $right->value, 'allowed' => false]);
        }
        app(HakAkses::class)->forget($this->marketing);

        $this->actingAs($this->sales)->get($customerUrl)->assertNotFound();
        $this->assertFalse($linked($this->sales, $customerUrl), 'another salesperson\'s customer now');
        $this->actingAs($this->marketing)->get($invoiceUrl)->assertForbidden();
        $this->assertFalse($linked($this->marketing, $invoiceUrl), 'the right is gone');
        $this->assertTrue($linked($this->owner, $customerUrl));
        $this->assertTrue($linked($this->owner, $invoiceUrl));
    }
}
