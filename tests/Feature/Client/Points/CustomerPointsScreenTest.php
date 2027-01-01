<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Points\PointCorrections;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointRow;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\SpentPoints;
use App\Client\Filament\Livewire\CustomerPointsTab;
use App\Client\Filament\Pages\CustomerPoints;
use App\Client\Models\CustomerPointSetting;
use App\Client\Screens\CentralScreen;
use App\Domain\Approval\ApprovalEngine;
use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Filament\Resources\Sales\Customers\Pages\EditCustomer;
use App\Filament\Resources\Sales\SalesInvoices\SalesInvoiceResource;
use App\Filament\Resources\Sales\SalesOrders\SalesOrderResource;
use App\Filament\Resources\Sales\SalesReturns\SalesReturnResource;
use App\Filament\Shell\Menu;
use App\Models\Sales\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** The Customer Points screen, its settings and the customer's Points tab: who finds them, what they say, what only the Owner may do. */
final class CustomerPointsScreenTest extends TestCase
{
    use PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
    }

    /** Points of a customer as a document of a company would give them. */
    private function give(Customer $customer, int $points, string $on, ?string $expires = null, ?Company $company = null, string $kind = PointLedger::EARNED, ?string $lot = null, string $type = 'sales_invoice', int $id = 1, string $number = 'SI-1'): void
    {
        app(PointLedger::class)->write(new PointRow(
            customerId: $customer->id,
            companyId: ($company ?? app(CompanyContext::class)->current())->id,
            kind: $kind,
            points: $points,
            on: CarbonImmutable::parse($on),
            lot: $lot ?? uniqid('lot'),
            expiresOn: $expires === null ? null : CarbonImmutable::parse($expires),
            sourceType: $type,
            sourceId: $id,
            sourceNumber: $number,
        ));
    }

    private function as(User $user): void
    {
        $this->freshRequest();
        $this->actingAs($user);
    }

    private function screen(): Testable
    {
        return Livewire::test(CustomerPoints::class);
    }

    private function tab(?Customer $customer = null): Testable
    {
        return Livewire::test(CustomerPointsTab::class, ['customerId' => ($customer ?? $this->customer)->getKey()]);
    }

    /** @param  array<string, mixed>  $more */
    private function terms(array $more = []): array
    {
        return $more + ['enabled' => true, 'purchase_per_point' => '100.000', 'value_per_point' => '1.000', 'return_percent' => '100', 'months' => '12', 'starts_on' => '2026-10-17'];
    }

    public function test_while_points_are_off_only_the_owner_finds_them(): void
    {
        $this->give($this->customer, 40, '2026-10-10', '2027-10-10');
        foreach ([$this->sales, $this->marketing, $this->finance] as $user) {
            $this->as($user);
            $this->screen()->assertForbidden();
            $this->tab()->assertForbidden();
            $this->assertArrayNotHasKey(CentralScreen::CustomerPoints->value, Menu::index());
        }
        Livewire::test(EditCustomer::class, ['record' => $this->customer->getKey()])->assertOk()->assertDontSeeHtml('data-customer-tab="points"');

        $this->as($this->owner);
        $this->assertArrayHasKey(CentralScreen::CustomerPoints->value, Menu::index());
        $this->screen()->assertOk()->assertSee(__('Customer points are switched off. Only the Owner sees this page.'))->assertActionVisible('settings');
        Livewire::test(EditCustomer::class, ['record' => $this->customer->getKey()])->assertOk()->assertDontSeeHtml('data-customer-tab="points"');

        $this->pointsOn();
        $this->as($this->sales);
        $this->assertArrayHasKey(CentralScreen::CustomerPoints->value, Menu::index());
        $this->screen()->assertOk();
        Livewire::test(EditCustomer::class, ['record' => $this->customer->getKey()])->assertOk()->assertSeeHtml('data-customer-tab="points"');
    }

    public function test_the_owner_switches_points_on_from_the_screen(): void
    {
        $this->screen()
            ->callAction('settings', $this->terms(['purchase_per_point' => null, 'value_per_point' => null]))
            ->assertHasActionErrors(['purchase_per_point' => 'required', 'value_per_point' => 'required']);
        $this->screen()->callAction('settings', $this->terms(['starts_on' => '2026-10-16']))->assertHasActionErrors(['starts_on']);
        $this->screen()->callAction('settings', $this->terms(['months' => '0', 'return_percent' => '201']))->assertHasActionErrors(['months', 'return_percent']);
        $this->assertSame(0, CustomerPointSetting::query()->count());

        $this->screen()->callAction('settings', $this->terms())->assertHasNoActionErrors()->assertNotified(__('Points settings saved'))
            ->assertSee(__('1 point for every :purchase of purchases before tax. 1 point is worth :value.', ['purchase' => 'Rp 100.000', 'value' => 'Rp 1.000']));

        $this->freshRequest();
        $this->assertTrue(app(PointSettings::class)->isOn());
        $terms = app(PointSettings::class)->on(today());
        $this->assertSame([100_000, 1_000, 100, 12], [$terms->purchasePerPoint, $terms->valuePerPoint, $terms->returnPercent, $terms->months], 'a grouped amount is read whole');
    }

    public function test_the_settings_may_be_kept_without_amounts_while_points_stay_off(): void
    {
        $this->screen()->callAction('settings', $this->terms(['enabled' => false, 'purchase_per_point' => null, 'value_per_point' => null]))->assertHasNoActionErrors();

        $this->freshRequest();
        $this->assertFalse(app(PointSettings::class)->isOn());
        $this->assertSame(1, CustomerPointSetting::query()->count());
    }

    public function test_only_the_owner_sees_and_changes_the_settings(): void
    {
        $this->pointsOn();
        foreach ([$this->sales, $this->marketing, $this->finance] as $user) {
            $this->as($user);
            $this->screen()->assertOk()->assertActionHidden('settings')->assertDontSee(__('Settings history'));
        }

        $this->as($this->owner);
        $this->screen()->assertSee(__('Settings history'))->assertSee($this->owner->name);
    }

    public function test_the_form_says_what_a_change_touches_and_which_plan_it_replaces(): void
    {
        $this->pointsOn();
        $this->give($this->customer, 340, '2026-10-10', '2027-10-10');
        app(PointSettings::class)->save(['starts_on' => '2027-03-01', 'enabled' => true, 'purchase_per_point' => 100_000, 'value_per_point' => 1_000, 'return_percent' => 150, 'months' => 12], $this->owner);
        $replaces = __('Replaces the change planned from :date (:what).', ['date' => '1 Mar 2027', 'what' => __('taken back on a return :percent', ['percent' => '150%'])]);

        $form = $this->screen()->mountAction('settings')
            ->assertSchemaStateSet(['enabled' => true, 'return_percent' => 100, 'months' => 12])
            ->assertMountedActionModalSee($replaces)
            ->assertMountedActionModalSee(__(':points unused points. Worth :now now.', ['points' => '340', 'now' => 'Rp 340.000']))
            ->fillForm(['value_per_point' => '1.250', 'starts_on' => '2027-02-01'])
            ->assertMountedActionModalSee(__(':points unused points. Worth :now now, :then from :date.', ['points' => '340', 'now' => 'Rp 340.000', 'then' => 'Rp 425.000', 'date' => '1 Feb 2027']))
            ->assertMountedActionModalSee($replaces);

        $form->fillForm(['starts_on' => '2027-03-02'])->assertMountedActionModalDontSee($replaces);
        $form->fillForm(['enabled' => false])->assertMountedActionModalSee(__(':points unused points. They are kept and go on expiring, but while points are off nobody uses them.', ['points' => '340']));
    }

    public function test_the_form_warns_that_a_later_change_ends_the_one_planned_before_it(): void
    {
        $this->pointsOn();
        app(PointSettings::class)->save(['starts_on' => '2026-12-01', 'enabled' => true, 'purchase_per_point' => 200_000, 'value_per_point' => 1_000, 'return_percent' => 100, 'months' => 12], $this->owner);
        $ends = __('Ends the change planned from :date (:what) as well: enter it here too if it should go on.', ['date' => '1 Dec 2026', 'what' => __('1 point for every :purchase', ['purchase' => 'Rp 200.000'])]);

        $form = $this->screen()->mountAction('settings')->assertMountedActionModalDontSee($ends);
        $form->fillForm(['starts_on' => '2027-02-01'])->assertMountedActionModalSee($ends);
        $form->fillForm(['starts_on' => '2026-12-01'])->assertMountedActionModalDontSee($ends);
    }

    public function test_a_customer_is_a_link_only_for_staff_who_may_open_the_customer(): void
    {
        $this->pointsOn();
        $this->give($this->customer, 40, '2026-10-10', '2027-10-10');
        $url = CustomerResource::getUrl('edit', ['record' => $this->customer->getKey()]);
        $staff = ['owner' => $this->owner, 'sales' => $this->sales, 'head of sales' => $this->member(CentralGroups::MANAGER, [$this->jakarta])];

        $linked = $opened = [];
        foreach ($staff as $role => $user) {
            $this->as($user);
            $linked[$role] = str_contains($this->screen()->assertSee($this->customer->name)->html(), 'href="'.$url.'"');
            $opened[$role] = $this->get($url)->isOk();
        }

        $expected = ['owner' => true, 'sales' => true, 'head of sales' => false];
        $this->assertSame($expected, $opened);
        $this->assertSame($expected, $linked);
    }

    public function test_each_role_sees_its_own_customers(): void
    {
        $this->pointsOn();
        $colleague = $this->member(CentralGroups::SALES, [$this->jakarta]);
        $theirs = $this->sampleCustomer(['number' => 'C-THEIRS', 'name' => 'Bengkel Tetangga', 'branch_id' => $this->jakarta->id, 'sales_user_id' => $colleague->id, 'marketing_user_id' => $this->marketing->id]);
        $this->give($this->customer, 340, '2026-10-10', '2027-10-10');
        $this->give($theirs, 100, '2026-10-10', '2027-10-10');

        $this->as($this->sales);
        $this->screen()->assertSee($this->customer->name)->assertDontSee('Bengkel Tetangga')->assertSee('Rp 340.000')->assertDontSee('Rp 440.000');
        $this->tab($theirs)->assertForbidden();
        foreach ([$this->marketing, $this->finance, $this->owner] as $user) {
            $this->as($user);
            $this->screen()->assertSee($this->customer->name)->assertSee('Bengkel Tetangga')->assertSee('Rp 440.000');
            $this->tab($theirs)->assertOk();
        }
        $warehouse = $this->member(CentralGroups::WAREHOUSE, [$this->jakarta]);
        foreach ([$this->inventory, $warehouse] as $user) {
            $this->as($user);
            $this->screen()->assertForbidden();
            $this->tab()->assertForbidden();
        }
    }

    public function test_the_list_shows_balance_worth_and_what_ends_soon(): void
    {
        $this->pointsOn();
        $this->customer->forceFill(['bill_city' => 'Bekasi'])->save();
        $large = $this->sampleCustomer(['number' => 'C-LARGE', 'name' => 'CV Karya Sparepart', 'branch_id' => $this->jakarta->id]);
        $debtor = $this->sampleCustomer(['number' => 'C-DEBT', 'name' => 'Toko Minus', 'branch_id' => $this->jakarta->id]);
        $this->sampleCustomer(['number' => 'C-NONE', 'name' => 'Toko Tanpa Poin', 'branch_id' => $this->jakarta->id]);
        $this->give($this->customer, 150, '2026-10-01', '2026-11-16');
        $this->give($this->customer, 200, '2026-10-02', '2026-11-17');
        $this->give($large, 4_000, '2026-10-01', '2027-03-05');
        $this->give($debtor, -20, '2026-10-01', kind: PointLedger::TAKEN_BACK);

        $page = $this->screen();
        $rows = $page->instance()->getTableRecords()->values()->all();
        $this->assertSame(['CV Karya Sparepart', $this->customer->name, 'Toko Minus'], array_column($rows, 'name'), 'the most points first; a customer without a history is not listed');
        $this->assertSame([4_000, 350, -20], array_column($rows, 'points'));
        $this->assertSame([4_000_000, 350_000, null], array_column($rows, 'worth'));
        $this->assertSame([null, 150, null], array_column($rows, 'soon'), 'the thirtieth day counts, the day after does not');
        $this->assertSame(['2027-03-05', '2026-11-16', null], array_column($rows, 'next'));

        $page->assertSee('4.350')->assertSee('Rp 4.350.000')->assertSee('Bekasi')->assertSee('16 Nov 2026')
            ->assertSeeHtml(CustomerResource::getUrl('edit', ['record' => $large]));
        $this->assertSame(['points' => 4_350, 'customers' => 2, 'worth' => 4_350_000, 'soon' => 150, 'soon_worth' => 150_000, 'soon_customers' => 1], $page->instance()->figures());

        $page->searchTable('karya');
        $this->assertSame(['CV Karya Sparepart'], $page->instance()->getTableRecords()->pluck('name')->all());
        $page->searchTable('c-debt');
        $this->assertSame(['Toko Minus'], $page->instance()->getTableRecords()->pluck('name')->all());
        $page->searchTable(null)->sortTable('next');
        $this->assertSame([$this->customer->name, 'CV Karya Sparepart', 'Toko Minus'], $page->instance()->getTableRecords()->pluck('name')->all(), 'nothing to expire comes last');
    }

    public function test_a_long_list_comes_in_pages(): void
    {
        $this->pointsOn();
        for ($i = 1; $i <= 27; $i++) {
            $this->give($this->sampleCustomer(['number' => "C-P{$i}", 'name' => "Toko {$i}", 'branch_id' => $this->jakarta->id]), $i, '2026-10-01', '2027-10-01');
        }

        $records = $this->screen()->instance()->getTableRecords();
        $this->assertCount(25, $records);
        $this->assertSame(27, $records->total());
        $this->assertSame('Toko 27', $records->first()['name']);
    }

    public function test_the_history_names_the_other_company_and_does_not_link_there(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $this->pay($invoice, '2026-10-17');
        $return = $this->giveBack($invoice, 4, '2026-10-17');
        $other = Company::query()->where('slug', 'other')->firstOrFail();
        // The other company's invoice has the same id as this one's: only the company tells them apart.
        $this->give($this->customer, 180, '2026-10-12', '2027-10-12', $other, id: $invoice->id, number: 'SI-OTHER');

        $here = SalesInvoiceResource::getUrl('edit', ['record' => $invoice]);
        foreach ([$this->owner, $this->sales] as $user) {
            $this->as($user);
            $opens = $user === $this->owner ? 1 : 0; // a salesperson reads invoices and returns in their lists, and has no page to open
            $html = $this->tab()->assertSee($other->name)->assertSee('SI-OTHER')->assertSee($invoice->number)->assertSee($return->number)
                ->assertSee(__('Paid on time'))->assertSee(__('Return of goods on :number', ['number' => $invoice->number]))
                ->assertSee('+15')->assertSee('+180')->assertSee('-6')->assertSee('189')->html();
            $this->assertSame($opens, substr_count($html, 'href="'.SalesReturnResource::getUrl('edit', ['record' => $return]).'"'));
            $this->assertSame($opens, substr_count($html, 'href="'.$here.'"'), 'the invoice of this company opens, the other company\'s does not');
        }
    }

    public function test_a_document_the_user_may_not_open_is_named_without_a_link(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $this->pay($invoice, '2026-10-17');
        $invoice->forceFill(['branch_id' => $this->surabaya->id])->saveQuietly();

        $this->as($this->sales);
        $this->tab()->assertSee($invoice->number)->assertDontSeeHtml('href="'.SalesInvoiceResource::getUrl('edit', ['record' => $invoice]).'"');
    }

    public function test_the_history_shows_an_exchange_as_one_line_with_a_link_and_a_reason(): void
    {
        $this->pointsOn();
        $this->given(40, '2026-10-01', 6);
        $this->given(400);
        $order = $this->order(10, $this->gudangJakarta);
        $this->putOn($order, 100); // from two lots
        $url = 'href="'.SalesOrderResource::getUrl('edit', ['record' => $order]).'"';
        $rows = fn (Testable $tab): array => $tab->instance()->getTableRecords()->map(fn ($entry): array => [$entry->kind, (int) $entry->together])->all();

        $this->as($this->sales);
        $tab = $this->tab()->assertSee('-100')->assertSeeHtml($url)->assertSee(__('Exchanged by :name', ['name' => $this->sales->name]));
        $this->assertSame([PointLedger::USED, -100], $rows($tab)[0]);
        $this->assertCount(3, $rows($tab));

        $this->onDay('2026-10-19', fn () => app(ApprovalEngine::class)->reject($order->fresh(), $this->marketing, 'Batal'));
        $tab = $this->tab()->assertSee('+100')->assertSee(__('Order rejected'))->assertSee('1 Apr 2027')->assertSee(__('until :date', ['date' => '1 Oct 2027']));
        $this->assertSame([[PointLedger::GIVEN_BACK, 100], [PointLedger::USED, -100]], array_slice($rows($tab), 0, 2));
        $this->assertSame(1, substr_count($tab->html(), __('until :date', ['date' => ''])), 'only where lots end on different days');
    }

    public function test_the_history_names_the_invoice_that_goods_paid_with_points_came_back_from(): void
    {
        $this->pointsOn();
        $this->given(1_000);
        $order = $this->order(10, $this->gudangJakarta);
        $this->putOn($order, 1_000);
        $invoice = $this->invoicedFrom($this->accepted($order), 10, '2026-10-17');
        $return = $this->giveBack($invoice, 5, '2026-10-17');

        $this->tab()->assertSee('+500')->assertSee($return->number)->assertSee(__('Return of goods on :number', ['number' => $invoice->number]))->assertSeeHtml('href="'.SalesReturnResource::getUrl('edit', ['record' => $return]).'"');
    }

    public function test_every_reason_points_come_back_for_has_words(): void
    {
        foreach ([SpentPoints::CHANGED, SpentPoints::REJECTED, SpentPoints::DELETED, SpentPoints::LOWERED, SpentPoints::SPLIT, SpentPoints::INVOICED, SpentPoints::RETURNED] as $code) {
            foreach (['en', 'id'] as $locale) {
                $this->assertTrue(trans()->hasForLocale("status.point_back.{$code}", $locale), "{$locale}: {$code}");
            }
        }
    }

    public function test_the_history_shows_no_reversed_lines(): void
    {
        $this->pointsOn();
        $invoice = $this->billed();
        $receipt = $this->pay($invoice, '2026-10-17');
        $this->docs->delete($receipt->fresh());
        $this->revise($invoice, fn ($document) => $document->lines()->first()->update(['quantity' => 12, 'base_quantity' => 12]));
        $this->pay($invoice->fresh(), '2026-10-17');

        $tab = $this->tab();
        $this->assertCount(1, $tab->instance()->getTableRecords());
        $tab->assertSee('+18')->assertDontSee('+15');
    }

    public function test_the_tab_shows_the_balance_its_worth_and_the_next_expiry(): void
    {
        $this->pointsOn();
        $this->give($this->customer, 150, '2026-10-01', '2027-11-14');
        $this->give($this->customer, 50, '2026-10-02', '2027-11-14');
        $this->give($this->customer, 140, '2026-10-03', '2027-12-14');

        $this->tab()->assertSee('340')->assertSee('Rp 340.000')->assertSee('14 Nov 2027')->assertSee(__(':points points', ['points' => '200']));
    }

    public function test_the_owner_corrects_points_with_a_reason_and_others_cannot(): void
    {
        $this->pointsOn();
        $correct = fn (array $data): Testable => $this->tab()->callTableAction('correct', data: $data + ['direction' => 'add', 'points' => '1.200', 'reason' => 'Kesalahan hitung']);
        $correct(['points' => null, 'reason' => ''])->assertHasTableActionErrors(['points' => 'required', 'reason' => 'required']);
        $this->assertSame(0, $this->points('2026-10-17'));

        $correct([])->assertHasNoTableActionErrors()->assertNotified(__('Points corrected'))->assertSee('+1.200')->assertSee('Kesalahan hitung')->assertSee($this->owner->name);
        $this->assertSame(1_200, $this->points('2026-10-17'), 'a grouped number is read whole');
        $correct(['direction' => 'remove', 'points' => '200'])->assertHasNoTableActionErrors()->assertSee('-200');
        $this->assertSame(1_000, $this->points('2026-10-17'));
        $correct(['direction' => 'remove', 'points' => '1.001'])->assertNotified(__('Cannot correct the points'));
        $this->assertSame(1_000, $this->points('2026-10-17'), 'never more than there are');

        foreach ([$this->sales, $this->finance] as $user) {
            $this->as($user);
            $this->tab()->assertTableActionHidden('correct');
            $this->assertThrows(fn () => app(PointCorrections::class)->make($this->customer, 5, 'Hadiah', $user));
        }
    }
}
