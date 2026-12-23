<?php

namespace Tests\Feature;

use App\Domain\Posting\DocumentRepository;
use App\Filament\Pages\Reports\GeneralLedgerReport;
use App\Filament\Resources\Sales\SalesInvoices\Pages\ListSalesInvoices;
use App\Models\Company\TaxCode;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\SalesInvoice;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Livewire\Livewire;
use Tests\Support\ComputedRows;
use Tests\TestCase;

/**
 * A row that opens its record makes every cell a link to it, and a link with nothing in it has no name: a screen
 * reader says "link" and no more. So in a list of records a cell with nothing to show shows a dash, and so does any
 * cell that opens something. A report's rows keep their blanks.
 */
class EmptyCellTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAsAdmin();
    }

    public function test_every_cell_of_a_row_that_opens_its_record_is_a_link_with_text(): void
    {
        $this->paidInvoice();

        $cells = $this->cellLinks(Livewire::test(ListSalesInvoices::class)->html());

        $this->assertArrayHasKey('age', $cells, 'the list shows the age of an invoice in a cell that opens it');
        $this->assertSame('—', $cells['age']);
        $this->assertSame([], array_keys($cells, '', true), 'cells that are a link without text');
    }

    public function test_a_reports_rows_keep_their_blanks(): void
    {
        $this->paidInvoice();

        $html = Livewire::test(GeneralLedgerReport::class)->html();

        $this->assertStringContainsString('ae-report-heading', $html, 'the report shows the postings of the invoice under their accounts');
        $this->assertStringNotContainsString('fi-ta-placeholder', $html);
    }

    public function test_rows_worked_out_show_a_dash_only_where_they_open_something(): void
    {
        $html = Livewire::test(ComputedRows::class)->html();
        $this->assertSame([], $this->cellLinks($html));
        $this->assertSame(1, substr_count($html, 'fi-ta-placeholder'), 'only the column that says "never" itself');

        $this->assertSame(
            ['name' => 'Cash', 'note' => '—', 'counted' => 'never', 'cleared' => '—'],
            $this->cellLinks(Livewire::test(ComputedRows::class, ['opens' => true])->html()),
        );
    }

    /** A paid invoice has no age, which is the cell the scan found empty; how it came to be paid is not the point here. */
    private function paidInvoice(): SalesInvoice
    {
        $item = $this->sampleItem(['item_type' => 'service']);
        $invoice = SalesInvoice::query()->create(['number' => 'INV-1', 'trans_date' => today()->toDateString(), 'customer_id' => $this->sampleCustomer()->id, 'taxable' => true, 'inclusive_tax' => false, 'created_by' => auth()->id()]);
        $invoice->lines()->create(['sort' => 0, 'item_id' => $item->id, 'quantity' => 1, 'unit_id' => $item->unit1_id, 'base_quantity' => 1, 'unit_price' => 1_000_000, 'tax_code_id' => TaxCode::default()->id, 'warehouse_id' => Warehouse::default()->id]);
        $invoice->refreshTotal();
        app(DocumentRepository::class)->created($invoice);
        $invoice->forceFill(['payment_status' => 'paid'])->save();

        return $invoice;
    }

    /** Filament's grey for a placeholder reads 2.6:1 on white; the theme gives it the muted ink, which reads on a card, the canvas and a hovered or selected row. */
    public function test_a_placeholder_reads_on_every_ground_in_both_themes(): void
    {
        $theme = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/filament/admin/theme.css'));
        $this->assertMatchesRegularExpression('/\.fi-ta-cell \.fi-ta-placeholder \{\s*color: var\(--ae-muted\);/', $theme);

        foreach (['light' => [':root'], 'dark' => [':root', '\.dark']] as $name => $blocks) {
            $tokens = [];
            foreach ($blocks as $selector) {
                $this->assertSame(1, preg_match('/^'.$selector.' \{(.*?)^\}/ms', $theme, $block), "No {$selector} block");
                preg_match_all('/(--ae-[a-z0-9-]+)\s*:\s*(#[0-9a-f]{6})\s*;/i', $block[1], $declarations, PREG_SET_ORDER);
                $tokens = array_merge($tokens, array_column($declarations, 2, 1));
            }

            foreach (['--ae-surface', '--ae-canvas', '--ae-accent-soft'] as $ground) {
                $lights = [$this->luminance($tokens['--ae-muted']), $this->luminance($tokens[$ground])];
                $this->assertGreaterThanOrEqual(4.5, (max($lights) + 0.05) / (min($lights) + 0.05), "--ae-muted on {$ground}, {$name}");
            }
        }
    }

    /** The WCAG relative luminance of a `#rrggbb` colour. */
    private function luminance(string $hex): float
    {
        [$red, $green, $blue] = array_map(function (string $channel): float {
            $share = hexdec($channel) / 255;

            return $share <= 0.04045 ? $share / 12.92 : (($share + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /**
     * The text of each cell that is a link or a button, by column.
     *
     * @return array<string, string>
     */
    private function cellLinks(string $html): array
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $cells = [];

        foreach ((new DOMXPath($document))->query('//td//*[self::a or self::button][contains(concat(" ", normalize-space(@class), " "), " fi-ta-col ")]') ?: [] as $link) {
            $cell = $link->parentNode;
            while ($cell instanceof DOMElement && $cell->tagName !== 'td') {
                $cell = $cell->parentNode;
            }
            $column = $cell instanceof DOMElement && preg_match('/\bfi-ta-cell-([\w.-]+)/', $cell->getAttribute('class'), $found) === 1 ? $found[1] : 'cell '.count($cells);
            $cells[$column] = trim((string) preg_replace('/\s+/u', ' ', $link->textContent));
        }

        return $cells;
    }
}
