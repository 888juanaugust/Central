<?php

namespace Tests\Feature\Client\Portal;

use App\Client\Models\CustomerUser;
use App\Client\Portal\Filament\Pages\CartPage;
use App\Client\Portal\Filament\Pages\Home;
use App\Client\Portal\Filament\Resources\Catalogue\CatalogueResource;
use App\Client\Portal\Filament\Resources\Claims\ClaimResource;
use App\Client\Portal\Filament\Resources\Invoices\InvoiceResource;
use App\Client\Portal\Filament\Resources\Orders\OrderResource;
use App\Client\Portal\Shell\Crumb;
use App\Client\Site\Copy;
use App\Domain\Approval\ApprovalEngine;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Client\Support\Buyer;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The portal's bar and menu: where the buyer is, who is signed in and for whom, the trading name and the fold control. */
class PortalShellTest extends TestCase
{
    use Buyer, OrderFlow;

    private CustomerUser $buyer;

    private SalesOrder $order;

    private SalesInvoice $invoice;

    private SalesOrder $foreignOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 50, date: '2026-05-01');

        $this->order = $this->order(5, $this->gudangJakarta);
        app(ApprovalEngine::class)->approve($this->order, $this->marketing);
        $this->deliver($this->order, 2);
        $this->invoice = $this->invoice(1, 100_000);

        $other = $this->sampleCustomer(['name' => 'Other shop', 'number' => 'C-OTHER', 'branch_id' => $this->jakarta->id, 'default_warehouse_id' => $this->gudangJakarta->id]);
        $mine = $this->customer;
        $this->customer = $other;
        $this->foreignOrder = $this->order(1, $this->gudangJakarta);
        $this->customer = $mine;

        $this->buyer = $this->actingAsBuyer($this->buyer());
    }

    public function test_the_home_names_itself_on_the_bar(): void
    {
        $xpath = $this->page($this->get('/portal')->assertOk());

        $this->assertSame(__('Where you are'), $this->one($xpath, '//nav['.$this->is('ae-crumb').']')->getAttribute('aria-label'));
        $home = $this->one($xpath, '//nav//a['.$this->is('ae-crumb-home').']');
        $this->assertSame('page', $home->getAttribute('aria-current'));
        $this->assertSame(Home::getNavigationLabel(), $home->getAttribute('aria-label'));
        $this->assertSame(Home::getUrl(), $home->getAttribute('href'));
        $this->assertSame(Home::getNavigationLabel(), trim($this->one($xpath, '//span['.$this->is('ae-crumb-home-name').']')->textContent));
        $this->assertCount(0, $xpath->query('//*['.$this->is('ae-crumb-chevron').']'));
    }

    public function test_a_list_page_is_named_after_the_home(): void
    {
        $pages = [
            '/portal/catalogue' => CatalogueResource::getNavigationLabel(),
            '/portal/cart' => CartPage::getNavigationLabel(),
            '/portal/orders' => OrderResource::getNavigationLabel(),
            '/portal/invoices' => InvoiceResource::getNavigationLabel(),
            '/portal/claims' => ClaimResource::getNavigationLabel(),
        ];

        foreach ($pages as $path => $label) {
            $xpath = $this->page($this->get($path)->assertOk());

            $this->assertCount(1, $xpath->query('//*['.$this->is('ae-crumb-chevron').']'), $path);
            $current = $this->one($xpath, '//nav['.$this->is('ae-crumb').']//span[@aria-current="page"]');
            $this->assertSame($label, trim($current->textContent), $path);
            $this->assertFalse($this->one($xpath, '//a['.$this->is('ae-crumb-home').']')->hasAttribute('aria-current'), $path);
            $this->assertCount(0, $xpath->query('//span['.$this->is('ae-crumb-home-name').']'), $path);
        }
    }

    public function test_an_opened_order_shows_its_section_and_its_number(): void
    {
        $this->assertOpenedDocument(OrderResource::getUrl('view', ['record' => $this->order]), OrderResource::getNavigationLabel(), OrderResource::getUrl('index'), $this->order->number);
    }

    public function test_an_opened_invoice_shows_its_section_and_its_number(): void
    {
        $this->assertOpenedDocument(InvoiceResource::getUrl('view', ['record' => $this->invoice]), InvoiceResource::getNavigationLabel(), InvoiceResource::getUrl('index'), $this->invoice->number);
    }

    public function test_another_customers_order_is_still_refused(): void
    {
        $response = $this->get(OrderResource::getUrl('view', ['record' => $this->foreignOrder]));

        $this->assertContains($response->status(), [403, 404]);
        $this->assertStringNotContainsString($this->foreignOrder->number, (string) $response->getContent());
    }

    public function test_a_request_that_is_no_portal_page_has_an_empty_trail(): void
    {
        $this->assertSame([], Crumb::parts());

        auth('customer')->logout();
        $this->assertSame([], Crumb::parts());
    }

    public function test_the_bar_says_who_is_signed_in_and_for_whom(): void
    {
        $this->buyer->forceFill(['name' => 'Rina <b>Pembeli</b>'])->saveQuietly();

        $response = $this->get('/portal')->assertOk();

        $response->assertSee('Rina &lt;b&gt;Pembeli&lt;/b&gt;', false);
        $xpath = $this->page($response);
        $this->assertSame('Rina <b>Pembeli</b>', trim($this->one($xpath, '//div['.$this->is('ae-user-id').']/span['.$this->is('ae-user-name').']')->textContent));
        $this->assertSame($this->customer->name, trim($this->one($xpath, '//div['.$this->is('ae-user-id').']/span['.$this->is('ae-user-role').']')->textContent));
    }

    public function test_the_menu_carries_the_trading_name_and_a_fold_control(): void
    {
        $response = $this->get('/portal')->assertOk();
        $xpath = $this->page($response);

        $fold = $this->one($xpath, '//div[@id="fi-main-sidebar"]//div['.$this->is('ae-side-foot').']/button['.$this->is('ae-side-fold').']');
        $this->assertSame('button', $fold->getAttribute('type'));
        $this->assertSame('false', $fold->getAttribute('aria-pressed'));
        $this->assertSame(__('Expand menu'), $fold->getAttribute('data-tip'));
        $this->assertSame(__('Collapse menu'), trim($this->one($xpath, '//button['.$this->is('ae-side-fold').']/span['.$this->is('ae-side-name').']')->textContent));
        $this->assertSame(Copy::shortName(), trim($this->one($xpath, '//div[@id="fi-main-sidebar"]//span['.$this->is('ae-brand-name').']')->textContent));
        $this->assertMatchesRegularExpression('/<title>[^<]*'.preg_quote(e(__('Portal')), '/').'/', (string) $response->getContent());
    }

    public function test_the_sign_in_and_profile_pages_keep_their_look(): void
    {
        $profile = $this->get('/portal/profile')->assertOk()->getContent();
        auth('customer')->logout();
        $login = $this->get('/portal/login')->assertOk()->getContent();

        foreach (['ae-crumb', 'ae-user-id', 'ae-side-fold', 'ae-brand-name'] as $class) {
            $this->assertStringNotContainsString($class, $profile);
            $this->assertStringNotContainsString($class, $login);
        }
    }

    public function test_the_staff_panel_does_not_get_the_portals_parts(): void
    {
        $this->actingAsStaff($this->owner);

        $xpath = $this->page($this->get('/admin')->assertOk());

        // The staff shell has a foot, a fold row and a crumb of its own: what must be missing is the portal's form of each.
        $this->assertCount(0, $xpath->query('//button[@class="ae-side-fold"]'));
        $this->assertCount(0, $xpath->query('//a['.$this->is('ae-crumb-home').']'));
        $this->assertCount(0, $xpath->query('//span['.$this->is('ae-user-name').' and normalize-space()="'.$this->buyer->name.'"]'));
    }

    private function assertOpenedDocument(string $url, string $section, string $index, string $number): void
    {
        $xpath = $this->page($this->get($url)->assertOk());

        $this->assertCount(2, $xpath->query('//*['.$this->is('ae-crumb-chevron').']'));
        $link = $this->one($xpath, '//nav['.$this->is('ae-crumb').']//li['.$this->is('ae-crumb-part').']/a[not('.$this->is('ae-crumb-home').')]');
        $this->assertSame($section, trim($link->textContent));
        $this->assertSame($index, $link->getAttribute('href'));
        $this->assertSame($number, trim($this->one($xpath, '//nav['.$this->is('ae-crumb').']//span[@aria-current="page"]')->textContent));
    }

    private function page(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8"?>'.$response->getContent());

        return new DOMXPath($document);
    }

    /** An XPath predicate: the element has this class. */
    private function is(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }

    private function one(DOMXPath $xpath, string $query): DOMElement
    {
        $found = $xpath->query($query);
        $this->assertCount(1, $found, $query);

        return $found->item(0);
    }
}
