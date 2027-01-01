<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Portal\PortalDocuments;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Printing\PrintJob;
use App\Domain\Shared\Locales;
use App\Domain\Tax\TaxInvoiceMailer;
use App\Mail\TaxInvoiceMessage;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Feature\Client\Support\Buyer;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** Under the total of a printed order, invoice or sales return: what points take off or what came back as points, and what is left. The balance stays out of it. */
final class PointsOnPrintTest extends TestCase
{
    use Buyer, PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
    }

    /** An accepted order of ten pieces (1.665.000) with so many points on it, of the 877 more the shop has. */
    private function orderWith(int $points): SalesOrder
    {
        $order = $this->order(10, $this->gudangJakarta);
        if ($points > 0) {
            $this->given($points + 777);
            $this->putOn($order, $points);
        }

        return $this->accepted($order);
    }

    private function html(Model $document, bool $pdf = false): string
    {
        return view('print.document', app(PrintJob::class)->data($document->getMorphClass(), $document->getKey(), $this->owner) + ($pdf ? ['pdf' => true] : []))->render();
    }

    /** @return list<array{0: string, 1: string, 2: bool}> the rows under the lines: label, amount, and whether it is a strong one */
    private function totals(string $html): array
    {
        $this->assertSame(1, preg_match('/<table class="totals">(.*?)<\/table>/s', $html, $table));
        preg_match_all('/<tr([^>]*)><td>(.*?)<\/td><td class="num">(.*?)<\/td><\/tr>/s', $table[1], $rows, PREG_SET_ORDER);

        return array_map(fn (array $row): array => [trim($row[2]), trim($row[3]), str_contains($row[1], 'grand')], $rows);
    }

    public function test_a_printed_order_and_invoice_show_the_points_and_what_is_left_to_pay(): void
    {
        $order = $this->orderWith(100);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20');
        $this->pay($invoice, '2026-10-30', 50_000);

        $expected = [
            'en' => [['Subtotal', '1.500.000', false], ['VAT', '165.000', false], ['Total', 'Rp 1.665.000', true], ['Points (100)', '−100.000', false], ['Left to pay', 'Rp 1.565.000', true]],
            'id' => [['Subtotal', '1.500.000', false], ['PPN', '165.000', false], ['Total', 'Rp 1.665.000', true], ['Poin (100)', '−100.000', false], ['Sisa yang harus dibayar', 'Rp 1.565.000', true]],
        ];
        foreach ($expected as $locale => $rows) {
            foreach ([$order, $invoice] as $document) {
                foreach ([false, true] as $pdf) {
                    $this->assertSame($rows, $this->totals(Locales::using($locale, fn (): string => $this->html($document, $pdf))), $locale.' '.$document->getMorphClass().($pdf ? ' pdf' : ''));
                }
            }
        }
    }

    public function test_what_is_left_to_pay_comes_after_the_down_payment(): void
    {
        $downPayment = SalesDownPayment::query()->create(['number' => 'DP-1', 'trans_date' => '2026-10-17', 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'amount' => 1_000_000, 'taxable' => false, 'inclusive_tax' => false, 'created_by' => $this->owner->id]);
        $downPayment->refreshTotal();
        $this->docs->created($downPayment);
        $invoice = $this->invoicedFrom($this->orderWith(100), 10, '2026-10-20', less: $downPayment);

        $this->assertSame([['Down payment', '−1.000.000', false], ['Total', 'Rp 665.000', true], ['Points (100)', '−100.000', false], ['Left to pay', 'Rp 565.000', true]], array_slice($this->totals($this->html($invoice)), -4));
    }

    public function test_the_invoice_mailed_and_the_one_in_the_portal_show_them_too(): void
    {
        $order = $this->orderWith(100);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20');
        $invoice->forceFill(['nsfp' => '04002600000000123'])->saveQuietly();
        $this->customer->forceFill(['tax_invoice_email' => 'pajak@example.test'])->saveQuietly();
        app(Preferensi::class)->set(PreferensiKey::Language, 'id');
        $shown = [];
        View::composer('print.document', function (ViewContract $view) use (&$shown): void {
            $shown[] = array_map(fn (array $row): string => $row['label'].' '.$row['amount'], $view->getData()['underTotal'] ?? []);
        });

        Mail::fake();
        Storage::fake('local');
        Storage::disk('local')->put('tax-invoices/uploads/a.pdf', '%PDF-1.4 test');
        $this->actingAs($this->owner);
        app(TaxInvoiceMailer::class)->attach($invoice, 'tax-invoices/uploads/a.pdf');
        app(TaxInvoiceMailer::class)->queue($invoice->fresh());
        Mail::assertSent(TaxInvoiceMessage::class);
        $this->assertSame([['Poin (100) −100.000', 'Sisa yang harus dibayar Rp 1.565.000']], $shown);

        $shown = [];
        $this->actingAsBuyer($this->buyer());
        foreach ([$order, $invoice] as $document) {
            $this->assertStringStartsWith('%PDF', $this->get((string) PortalDocuments::url($document))->assertOk()->getContent());
        }
        $this->assertSame(array_fill(0, 2, ['Poin (100) −100.000', 'Sisa yang harus dibayar Rp 1.565.000']), $shown);
    }

    public function test_a_document_without_points_prints_as_before(): void
    {
        $order = $this->orderWith(0);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20');
        $paid = $this->invoicedFrom($this->orderWith(100), 10, '2026-10-20');
        $return = $this->giveBack($invoice, 2, '2026-10-25');
        $receipt = $this->pay($paid, '2026-10-30');
        $documents = [$order, $invoice, $return, $receipt];
        $with = array_map($this->html(...), $documents);
        $this->assertCount(5, $this->totals($this->html($paid)));

        View::getDispatcher()->forget('composing: print.document'); // without the module's rows
        $this->assertCount(3, $this->totals($this->html($paid)));
        $this->assertSame(array_map($this->html(...), $documents), $with);
    }

    public function test_a_print_shows_no_balance(): void
    {
        $order = $this->orderWith(100);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20');

        $this->assertSame(777, $this->points());
        foreach ([$order, $invoice] as $document) {
            $text = strip_tags($this->html($document));
            $this->assertStringContainsString('Points (100)', $text);
            $this->assertStringNotContainsString('777', $text);
        }
    }

    public function test_a_printed_return_shows_the_points_given_back_and_the_credit(): void
    {
        $return = $this->giveBack($this->invoicedFrom($this->orderWith(340), 10, '2026-10-20'), 2, '2026-10-25');

        $expected = [
            'en' => [['Total', 'Rp 333.000', true], ['Points given back (68)', '−68.000', false], ['Left as credit', 'Rp 265.000', true]],
            'id' => [['Total', 'Rp 333.000', true], ['Poin dikembalikan (68)', '−68.000', false], ['Sisa sebagai kredit', 'Rp 265.000', true]],
        ];
        foreach ($expected as $locale => $rows) {
            $this->assertSame($rows, array_slice($this->totals(Locales::using($locale, fn (): string => $this->html($return))), -3));
        }
        $this->assertSame(-265_000, $return->fresh()->balance(), 'what the books still owe the shop');
    }

    /** What the print says is what the invoice page and the books say: an invoice that took part of an order's points shows that part. */
    public function test_each_invoice_shows_the_points_it_took(): void
    {
        $order = $this->orderWith(1_000);
        $first = $this->invoicedFrom($order, 4, '2026-10-20');
        $second = $this->invoicedFrom($order, 6, '2026-10-21');

        $points = fn (SalesInvoice $invoice): array => array_slice($this->totals($this->html($invoice)), -2);
        $this->assertSame([['Points (666)', '−666.000', false], ['Left to pay', 'Rp 0', true]], $points($first));
        $this->assertSame([['Points (334)', '−334.000', false], ['Left to pay', 'Rp 665.000', true]], $points($second));
        $this->assertSame([['Points (1.000)', '−1.000.000', false], ['Left to pay', 'Rp 665.000', true]], array_slice($this->totals($this->html($order)), -2));
    }
}
