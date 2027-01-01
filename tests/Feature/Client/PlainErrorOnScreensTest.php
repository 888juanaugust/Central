<?php

namespace Tests\Feature\Client;

use App\Client\Domain\Authorization\Authorizations;
use App\Client\Domain\PriceList\PriceListImporter;
use App\Client\Filament\Pages\Authorizations as AuthorizationsPage;
use App\Client\Filament\Pages\OrderApprovals;
use App\Client\Models\AuthorizationRequest;
use App\Client\Models\CustomerPriceRule;
use App\Client\Models\PriceListImport;
use App\Client\Models\StockReservation;
use App\Client\Portal\Domain\Cart;
use App\Client\Portal\Filament\Pages\CartPage;
use App\Client\Portal\PortalDocuments;
use App\Filament\Resources\Sales\SalesInvoices\Pages\EditSalesInvoice;
use App\Models\GeneralLedger\DocumentRevision;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Client\Support\Buyer;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\Feature\Client\Support\Workbooks;
use Tests\TestCase;
use Throwable;

/** A database fault on a screen: the person reads a plain sentence, the query goes to the log, and nothing is half done. */
class PlainErrorOnScreensTest extends TestCase
{
    use Buyer, OrderFlow, Workbooks;

    private const STAFF = 'Something went wrong in the system. Try again in a moment. If it happens again, tell the administrator.';

    private const BUYER = 'Something went wrong in the system. Try again in a moment. If it happens again, let us know.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 50);
        Exceptions::fake();
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkbooks();
        parent::tearDown();
    }

    /** What the database does when a table is not as the code expects: a real fault, its query in the message. */
    private function breaks(): void
    {
        DB::transaction(fn () => DB::select('select secret_note from no_such_table'));
    }

    private function said(string $title, string $body): Notification
    {
        return Notification::make()->title($title)->body($body)->danger()->persistent();
    }

    public function test_a_buyer_who_cannot_place_an_order_reads_a_plain_sentence(): void
    {
        CustomerPriceRule::query()->create(['customer_id' => $this->customer->id, 'item_id' => $this->item->id, 'price' => 150_000, 'reason' => 'tender']);
        $buyer = $this->actingAsBuyer($this->buyer());
        app(Cart::class)->add($buyer, $this->item, $this->item->unit1_id, 2);
        SalesOrder::creating(fn () => $this->breaks());

        Livewire::test(CartPage::class)
            ->callAction('checkout', ['po_number' => '', 'note' => '', 'terms' => true])
            ->assertNotified($this->said('Cannot place the order', self::BUYER));

        Exceptions::assertReported(QueryException::class);
        $this->assertSame(0, SalesOrder::query()->count());
        $this->assertSame(1, app(Cart::class)->count($buyer), 'the cart is as it was');
    }

    public function test_marketing_who_cannot_approve_an_order_reads_a_plain_sentence(): void
    {
        $order = $this->order(5, $this->gudangJakarta);
        $this->actingAs($this->marketing);
        StockReservation::creating(fn () => $this->breaks()); // the yes and the stock it reserves are one step

        Livewire::test(OrderApprovals::class)
            ->callAction(TestAction::make('approve')->table($order))
            ->assertNotified($this->said('Cannot approve', self::STAFF));

        Exceptions::assertReported(QueryException::class);
        $this->assertSame(SalesOrder::AWAITING, $order->fresh()->approval_status);
    }

    public function test_a_document_that_cannot_be_saved_reads_a_plain_sentence(): void
    {
        $invoice = $this->invoice(1, 100_000);
        $this->actingAs($this->owner);
        DocumentRevision::creating(fn () => $this->breaks());

        Livewire::test(EditSalesInvoice::class, ['record' => $invoice->id])
            ->call('save')
            ->assertNotified($this->said('Cannot save', self::STAFF));

        Exceptions::assertReported(QueryException::class);
    }

    /** The Owner's yes runs the delete somewhere else and hands its refusal on. */
    public function test_the_owners_yes_to_a_delete_that_fails_reads_a_plain_sentence(): void
    {
        $invoice = $this->invoice(1, 100_000);
        $this->actingAs($this->finance);
        $request = app(Authorizations::class)->askDelete($invoice, $this->finance, 'Entered twice');
        SalesInvoice::deleting(fn () => $this->breaks());

        $this->actingAs($this->owner);
        Livewire::test(AuthorizationsPage::class)
            ->callAction(TestAction::make('approve')->table($request), [])
            ->assertNotified($this->said('Cannot approve', self::STAFF));

        Exceptions::assertReported(QueryException::class);
        Exceptions::assertReportedCount(1);
        $this->assertSame(AuthorizationRequest::WAITING, $request->fresh()->status);
    }

    /** One value too long fails the insert of hundreds of rows, and the query holds them all. */
    public function test_a_price_list_that_cannot_be_read_says_why_without_its_rows(): void
    {
        Storage::fake('local');
        $row = $this->canonicalRow('A1');
        $row[4] = str_repeat('AVANZA ', 40); // MOBIL
        $path = $this->canonicalWorkbook([$row]);
        Storage::disk('local')->put('price-lists/long.xlsx', (string) file_get_contents($path));
        $import = PriceListImport::query()->create(['original_filename' => 'long.xlsx', 'stored_path' => 'price-lists/long.xlsx', 'checksum' => 'x', 'format' => PriceListImport::CANONICAL, 'status' => PriceListImport::UPLOADED, 'uploaded_by' => $this->owner->id]);

        try {
            app(PriceListImporter::class)->parseToStaging($import, Storage::disk('local')->path($import->stored_path));
            $this->fail('the job rethrows so the queue records the failure');
        } catch (Throwable $e) {
            $this->assertInstanceOf(QueryException::class, $e);
        }
        $this->assertSame('A value is longer than its field allows.', $import->fresh()->parse_error);
    }

    /** A document that may not be printed is refused with its reason; a fault is the error page's, never a reason. */
    public function test_a_document_that_fails_to_render_is_an_error_and_not_a_refusal(): void
    {
        $invoice = $this->invoice(1, 100_000);
        $this->actingAsBuyer($this->buyer());
        $url = (string) PortalDocuments::url($invoice);
        config(['app.debug' => false]); // as on the server
        $read = 0;
        SalesInvoice::retrieved(function () use (&$read): void {
            if (++$read > 1) { // the first is the route's own look at whose document it is
                $this->breaks();
            }
        });

        $this->get($url)->assertStatus(500)->assertDontSee('no_such_table');
    }
}
