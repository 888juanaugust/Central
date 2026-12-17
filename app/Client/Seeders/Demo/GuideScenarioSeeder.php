<?php

declare(strict_types=1);

namespace App\Client\Seeders\Demo;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Authorization\Authorizations;
use App\Client\Domain\Claims\ExpenseClaims;
use App\Client\Domain\Claims\ReturnClaims;
use App\Client\Domain\Claims\SettlementClaims;
use App\Client\Domain\Debt\CollectionDesk;
use App\Client\Domain\Orders\OrderSplitter;
use App\Client\Domain\PriceList\PriceListImporter;
use App\Client\Domain\PriceList\PriceListPublisher;
use App\Client\Domain\Stock\DamagedGoods;
use App\Client\Domain\Stock\OpnameScheduler;
use App\Client\Domain\Teams\TeamAssigner;
use App\Client\Domain\Warehouse\DeliveryMaker;
use App\Client\Domain\Warehouse\WarehouseBinder;
use App\Client\Jobs\ParsePriceListImport;
use App\Client\Models\CustomerType;
use App\Client\Models\CustomerUser;
use App\Client\Models\PortalCart;
use App\Client\Models\PriceListImport;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Numbering\NumberGenerator;
use App\Domain\Numbering\TransactionType;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Posting\DocumentRepository;
use App\Domain\Shared\Enums\AccountType;
use App\Models\Company\Branch;
use App\Models\Company\TaxCode;
use App\Models\GeneralLedger\Account;
use App\Models\Inventory\InventoryAdjustment;
use App\Models\Inventory\Item;
use App\Models\Inventory\Warehouse;
use App\Models\Purchasing\GoodsReceipt;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Vendor;
use App\Models\Sales\Customer;
use App\Models\Sales\Delivery;
use App\Models\Sales\InvoiceExchange;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The working day the user guide's screenshots are taken on: one demo user
 * per role, a team on each demo customer, a published price list of
 * automotive parts and a second file waiting in its preview, stock in two
 * cabang, orders at every step (awaiting approval, reserved, split,
 * delivered and invoiced, overdue for delivery), invoices aged across the
 * notice and freeze days, claims of each kind, a collection contact, a
 * buyer with a cart, a purchase order half received and a count sheet.
 *
 * Demo only: run on a development database after `erp:install --demo`, with
 * `php artisan db:seed --class="App\Client\Seeders\Demo\GuideScenarioSeeder"`.
 * Every document goes through the same services the screens use; nothing is
 * written to a ledger by hand. Dates are counted back from today, so the
 * aging always lands where the guide describes it. The demo users sign in
 * with the password "password" and an example.test address.
 */
class GuideScenarioSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public const MARKER = 'guide-scenario';

    private DocumentRepository $docs;

    private NumberGenerator $numbers;

    private User $owner;

    private TaxCode $vat;

    private Branch $pusat;

    private Branch $surabaya;

    private Warehouse $main;

    private Warehouse $gudangSurabaya;

    /** @var array<string, User> */
    private array $staff = [];

    /** @var array<string, Item> by KODE */
    private array $items = [];

    /** The invoice made from the surat jalan, paid and claimed against. */
    private ?SalesInvoice $paidInvoice = null;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(__('The guide scenario is demo data; it never runs in production.'));
        }
        if (InventoryAdjustment::query()->where('description', self::MARKER)->exists()) {
            $this->command?->info('The guide scenario is already seeded.');

            return;
        }

        $this->docs = app(DocumentRepository::class);
        $this->numbers = app(NumberGenerator::class);
        $this->owner = User::query()->where('access_type', 'administrator')->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->vat = TaxCode::default();
        $prefs = app(Preferensi::class);
        $prefs->set(PreferensiKey::MultiBranch, true);
        $prefs->set(PreferensiKey::SalesOrderApproval, true);
        $prefs->set(PreferensiKey::Language, 'id');
        $this->owner->forceFill(['locale' => 'id'])->save();

        try {
            $this->branches();
            $this->people();
            $this->customers();
            $this->priceList();
            $this->stock();
            $this->agedInvoices();
            $this->orders();
            $this->claims();
            $this->purchasing();
            $this->handover();
            $this->counting();
            $this->buyer();
            $this->pendingPriceFile();
            $this->authorizations();
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    private function branches(): void
    {
        $this->pusat = Branch::default();
        $this->pusat->forceFill(['name' => 'Jakarta (Pusat)', 'code' => $this->pusat->code ?: 'PST'])->save();
        $this->surabaya = Branch::query()->firstOrCreate(['code' => 'SBY'], ['name' => 'Surabaya', 'is_active' => true, 'used_all_user' => false]);
        $this->main = Warehouse::default();
        $this->main->forceFill(['name' => 'Gudang Jakarta', 'branch_id' => $this->pusat->id])->save();
        $this->gudangSurabaya = Warehouse::query()->firstOrCreate(['name' => 'Gudang Surabaya'], ['branch_id' => $this->surabaya->id, 'is_active' => true, 'used_all_user' => true]);
    }

    private function people(): void
    {
        $both = [$this->pusat, $this->surabaya];
        $this->staff = [
            'owner' => $this->member('owner@example.test', 'Hendra Wijaya', CentralGroups::ADMINISTRATOR, $both, 'administrator'),
            'finance' => $this->member('keuangan@example.test', 'Rina Kartika', CentralGroups::FINANCE, $both),
            'marketing' => $this->member('marketing@example.test', 'Siti Rahayu', CentralGroups::MARKETING, $both),
            'sales' => $this->member('sales@example.test', 'Budi Santoso', CentralGroups::SALES, [$this->pusat]),
            'purchasing' => $this->member('pembelian@example.test', 'Agus Pratama', CentralGroups::PURCHASING, $both),
            'warehouse' => $this->member('gudang@example.test', 'Joko Susilo', CentralGroups::WAREHOUSE, [$this->pusat]),
        ];
        app(WarehouseBinder::class)->bind($this->main, $this->staff['warehouse'], $this->owner);
    }

    /** @param  list<Branch>  $branches */
    private function member(string $email, string $name, string $group, array $branches, string $access = 'operator'): User
    {
        $user = User::query()->where('email', $email)->first() ?? new User(['email' => $email]);
        $user->forceFill(['name' => $name, 'access_type' => $access, 'is_active' => true, 'locale' => 'id', 'password' => Hash::make(self::PASSWORD), 'password_change_required' => false])->save();
        CentralGroups::claim($group)->users()->syncWithoutDetaching([$user->id]);
        $user->branches()->sync(collect($branches)->map(fn (Branch $b) => $b->id)->all());

        return $user;
    }

    private function customers(): void
    {
        $types = CustomerType::query()->pluck('id', 'code');
        $assigner = app(TeamAssigner::class);
        foreach (['Acme Trading' => 'DIST', 'Northwind Workshop' => 'BKL', 'Globex Distribution' => 'TOKO'] as $name => $type) {
            $customer = Customer::query()->where('name', $name)->firstOrFail();
            $customer->forceFill(['branch_id' => $this->pusat->id, 'default_warehouse_id' => $this->main->id, 'customer_type_id' => $types[$type] ?? null])->save();
            $assigner->assign($customer, $this->staff['sales'], $this->staff['marketing'], $this->owner);
        }
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: int, 8: string, 9: int}> */
    private function catalogue(): array
    {
        return [
            ['YH-1001', 'YUHOLI', 'HYDRAULIC PART', 'MASTER REM', 'AVANZA', 'YH-47201', 'Master rem atas Avanza', 20, 'PCS', 185_000],
            ['YH-1002', 'YUHOLI', 'HYDRAULIC PART', 'SILINDER RODA', 'XENIA', 'YH-47550', 'Silinder roda belakang Xenia', 40, 'PCS', 96_000],
            ['OS-2001', 'OSBORN', 'SUSPENSION PART', 'SHOCK ABSORBER', 'INNOVA', 'OS-48510', 'Shock absorber depan Innova', 10, 'PCS', 425_000],
            ['OS-2002', 'OSBORN', 'SUSPENSION PART', 'TIE ROD', 'ERTIGA', 'OS-45460', 'Tie rod end Ertiga', 50, 'PCS', 78_000],
            ['AS-3001', 'ASTRO', 'ELECTRIC PART', 'REGULATOR', 'CARRY', 'AS-27700', 'Regulator alternator Carry', 30, 'PCS', 135_000],
            ['AS-3002', 'ASTRO', 'ELECTRIC PART', 'SAKLAR', 'L300', 'AS-84310', 'Saklar lampu kombinasi L300', 24, 'PCS', 210_000],
            ['ST-4001', 'STAVO', 'BEARING PART', 'BEARING RODA', 'AVANZA', 'ST-90369', 'Bearing roda depan Avanza', 40, 'PCS', 115_000],
            ['SV-5001', 'SERVO', 'HYDRAULIC PART', 'KAMPAS REM', 'BRIO', 'SV-04465', 'Kampas rem depan Brio', 20, 'SET', 165_000],
            ['BD-6001', 'BDAX', 'SUSPENSION PART', 'KARET STABIL', 'GRAN MAX', 'BD-48815', 'Karet stabil Gran Max', 100, 'PCS', 32_000],
            ['SX-7001', 'STAVIX', 'BEARING PART', 'BEARING KOPLING', 'CARRY', 'SX-31230', 'Bearing kopling Carry', 30, 'PCS', 145_000],
        ];
    }

    /** The first list in force, published through the same pipeline as an upload. */
    private function priceList(): void
    {
        $this->at(today()->subDays(200), function (): void {
            $import = $this->import('daftar-harga-2026-05.csv', array_map(fn (array $r) => [...$r, 'Y', ''], $this->catalogue()));
            app(PriceListPublisher::class)->publish($import, $this->owner, null, 'first list of the demo company', 'Daftar harga Mei');
        });
        foreach ($this->catalogue() as $row) {
            $this->items[$row[0]] = Item::query()->where('number', $row[0])->firstOrFail();
        }
    }

    /** A second file, parsed and waiting in its preview: three prices moved, one new part, one row in error, one part not in the file. */
    private function pendingPriceFile(): void
    {
        $rows = [];
        foreach ($this->catalogue() as $row) {
            $row = [...$row, 'Y', ''];
            match ($row[0]) {
                'YH-1001' => $row[9] = 195_000,
                'OS-2001' => $row[9] = 445_000,
                'BD-6001' => $row[9] = 52_000,
                'SX-7001' => $row = null,
                default => null,
            };
            if ($row !== null) {
                $rows[] = $row;
            }
        }
        $rows[] = ['YH-1003', 'YUHOLI', 'HYDRAULIC PART', 'MASTER KOPLING', 'APV', 'YH-31410', 'Master kopling atas APV', 20, 'PCS', 172_000, 'Y', 'baru'];
        $rows[] = ['AS-3003', 'ASTRO', 'ELECTRIC PART', 'RELAY', 'CARRY', 'AS-28300', 'Relay starter Carry', 50, 'PCS', 'hubungi', 'Y', ''];
        $this->import('daftar-harga-2026-12.csv', $rows);
    }

    /** @param  list<list<int|string>>  $rows */
    private function import(string $name, array $rows): PriceListImport
    {
        $header = ['KODE', 'MERK', 'KATEGORI', 'TIPE_PRODUK', 'MOBIL', 'PART_NUMBER', 'DESCRIPTION', 'QTY_PER_CTN', 'SATUAN_DASAR', 'HARGA', 'AKTIF', 'CATATAN'];
        $handle = fopen('php://temp', 'w+');
        foreach ([$header, ...$rows] as $row) {
            fputcsv($handle, $row, ';', '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        $stored = 'price-lists/'.now()->format('YmdHis').'-'.$name;
        Storage::disk('local')->put($stored, $csv);
        $import = PriceListImport::query()->create(['original_filename' => $name, 'stored_path' => $stored, 'checksum' => hash('sha256', $csv), 'format' => PriceListImport::CANONICAL,
            'is_full_replacement' => false, 'status' => PriceListImport::UPLOADED, 'uploaded_by' => $this->staff['purchasing']->id]);
        (new ParsePriceListImport($import->id))->handle(app(PriceListImporter::class));

        return $import->fresh();
    }

    /** Opening stock in both cabang, well before the first invoice, plus a few pieces already in the damaged warehouse. */
    private function stock(): void
    {
        $date = today()->subDays(190)->toDateString();
        $jakarta = ['YH-1001' => 120, 'YH-1002' => 200, 'OS-2001' => 60, 'OS-2002' => 300, 'AS-3001' => 90, 'AS-3002' => 48, 'ST-4001' => 30, 'SV-5001' => 80, 'BD-6001' => 500, 'SX-7001' => 15];
        $surabaya = ['YH-1001' => 40, 'OS-2001' => 20, 'ST-4001' => 80, 'BD-6001' => 200, 'SX-7001' => 60];
        $this->adjust($date, $this->main, $jakarta, self::MARKER);
        $this->adjust($date, $this->gudangSurabaya, $surabaya, 'Stok awal Surabaya');
    }

    /** @param  array<string, int>  $quantities */
    private function adjust(string $date, Warehouse $warehouse, array $quantities, string $description): void
    {
        $this->at(Carbon::parse($date), function () use ($date, $warehouse, $quantities, $description): void {
            $adjustment = InventoryAdjustment::query()->create(['number' => $this->number(TransactionType::InventoryAdjustment, $date, $warehouse->branch?->code), 'trans_date' => $date, 'description' => $description, 'branch_id' => $warehouse->branch_id, 'created_by' => $this->owner->id]);
            $sort = 0;
            foreach ($quantities as $kode => $qty) {
                $item = $this->items[$kode];
                $price = collect($this->catalogue())->firstWhere(0, $kode)[9];
                $adjustment->lines()->create(['sort' => $sort++, 'item_id' => $item->id, 'adjustment_type' => 'quantity', 'quantity' => $qty, 'unit_id' => $item->unit1_id, 'base_quantity' => $qty,
                    'unit_cost' => (int) round($price * 0.68, -2), 'total_cost' => 0, 'warehouse_id' => $warehouse->id]);
            }
            $this->docs->created($adjustment);
        });
    }

    /** Invoices with no order behind them age from their own date: one past the freeze, one past the notice, one recent. */
    private function agedInvoices(): void
    {
        $this->invoice('Globex Distribution', 160, ['OS-2001' => 6, 'BD-6001' => 40]);
        $this->invoice('Northwind Workshop', 128, ['YH-1002' => 24, 'OS-2002' => 30]);
        $this->invoice('Northwind Workshop', 25, ['AS-3001' => 10]);
    }

    /** @param  array<string, int>  $lines */
    private function invoice(string $customerName, int $daysAgo, array $lines): SalesInvoice
    {
        $customer = Customer::query()->where('name', $customerName)->firstOrFail();
        $date = today()->subDays($daysAgo);

        return $this->at($date, function () use ($customer, $date, $lines): SalesInvoice {
            $invoice = SalesInvoice::query()->create(['number' => $this->number(TransactionType::SalesInvoice, $date->toDateString(), $this->pusat->code), 'trans_date' => $date->toDateString(), 'customer_id' => $customer->id, 'branch_id' => $this->pusat->id,
                'taxable' => true, 'inclusive_tax' => false, 'payment_term_id' => $customer->payment_term_id, 'created_by' => $this->staff['finance']->id]);
            $sort = 0;
            foreach ($lines as $kode => $qty) {
                $item = $this->items[$kode];
                $invoice->lines()->create(['sort' => $sort++, 'item_id' => $item->id, 'quantity' => $qty, 'unit_id' => $item->unit1_id, 'base_quantity' => $qty, 'unit_price' => $this->price($kode), 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->main->id]);
            }
            $invoice->refreshTotal();
            $this->docs->created($invoice);

            return $invoice->fresh();
        });
    }

    /** Orders at each step of the flow. */
    private function orders(): void
    {
        $approvals = app(ApprovalEngine::class);
        $marketing = $this->staff['marketing'];

        // Overdue for delivery: approved forty days ago, nothing has gone out.
        $late = $this->order('Acme Trading', 42, ['SV-5001' => 10, 'AS-3002' => 6]);
        $this->at(today()->subDays(40), fn () => $approvals->approve($late, $marketing));

        // Delivered, then invoiced from the surat jalan; the sales files the settlement once paid, Finance verifies it.
        $delivered = $this->order('Acme Trading', 20, ['YH-1001' => 12, 'ST-4001' => 8]);
        $this->at(today()->subDays(19), fn () => $approvals->approve($delivered, $marketing));
        $shipped = today()->subDays(18);
        $delivery = $this->at($shipped, fn () => app(DeliveryMaker::class)->make($delivered->fresh(), $this->main,
            $delivered->lines()->pluck('quantity', 'id')->map(fn ($q) => (string) $q)->all(), $this->staff['warehouse'], $shipped->toDateString(),
            ['carrier' => 'Ekspedisi demo', 'tracking_number' => 'RESI-0001']));
        $paidInvoice = $this->invoiceFromDelivery($delivery, today()->subDays(17));

        // Delivered yesterday and invoiced: still inside the claim days, so the buyer may file a claim from the portal.
        $recent = $this->order('Acme Trading', 3, ['AS-3001' => 6, 'OS-2001' => 4]);
        $this->at(today()->subDays(2), fn () => $approvals->approve($recent, $marketing));
        $yesterday = today()->subDay();
        $recentDelivery = $this->at($yesterday, fn () => app(DeliveryMaker::class)->make($recent->fresh(), $this->main,
            $recent->lines()->pluck('quantity', 'id')->map(fn ($q) => (string) $q)->all(), $this->staff['warehouse'], $yesterday->toDateString(),
            ['carrier' => 'Ekspedisi demo', 'tracking_number' => 'RESI-0002']));
        $this->invoiceFromDelivery($recentDelivery, $yesterday);

        // Reserved, waiting at the warehouse.
        $ready = $this->order('Northwind Workshop', 3, ['OS-2002' => 40, 'BD-6001' => 60]);
        $this->at(today()->subDays(2), fn () => $approvals->approve($ready, $marketing));

        // Split: Jakarta holds 22 bearings once the delivery above has gone, Surabaya the rest.
        $split = $this->order('Acme Trading', 2, ['ST-4001' => 50]);
        $splitter = app(OrderSplitter::class);
        $this->at(today()->subDay(), fn () => $splitter->execute($split, $splitter->plan($split), $marketing));

        // Awaiting the marketing seat.
        $this->order('Acme Trading', 1, ['YH-1002' => 20, 'AS-3001' => 12, 'OS-2001' => 4]);
        $this->order('Northwind Workshop', 0, ['SX-7001' => 10, 'YH-1001' => 6]);
        $this->order('Globex Distribution', 0, ['BD-6001' => 80]);

        $this->paidInvoice = $paidInvoice;
    }

    /** @param  array<string, int>  $lines */
    private function order(string $customerName, int $daysAgo, array $lines): SalesOrder
    {
        $customer = Customer::query()->where('name', $customerName)->firstOrFail();
        $date = today()->subDays($daysAgo);

        return $this->at($date, function () use ($customer, $date, $lines): SalesOrder {
            $order = SalesOrder::query()->create(['number' => $this->number(TransactionType::SalesOrder, $date->toDateString(), $this->pusat->code), 'trans_date' => $date->toDateString(), 'customer_id' => $customer->id, 'branch_id' => $customer->branch_id,
                'taxable' => true, 'inclusive_tax' => false, 'payment_term_id' => $customer->payment_term_id, 'approval_status' => SalesOrder::AWAITING, 'created_by' => $this->staff['sales']->id]);
            $sort = 0;
            foreach ($lines as $kode => $qty) {
                $item = $this->items[$kode];
                $order->lines()->create(['sort' => $sort++, 'item_id' => $item->id, 'quantity' => $qty, 'unit_id' => $item->unit1_id, 'base_quantity' => $qty, 'unit_price' => $this->price($kode), 'tax_code_id' => $this->vat->id]);
            }
            $order->refreshTotal();
            $this->docs->created($order);

            return $order->fresh();
        });
    }

    private function invoiceFromDelivery(Delivery $delivery, CarbonImmutable|Carbon $date): SalesInvoice
    {
        return $this->at($date, function () use ($delivery, $date): SalesInvoice {
            $invoice = SalesInvoice::query()->create(['number' => $this->number(TransactionType::SalesInvoice, $date->toDateString(), $this->pusat->code), 'trans_date' => $date->toDateString(), 'customer_id' => $delivery->customer_id, 'branch_id' => $delivery->branch_id,
                'taxable' => true, 'inclusive_tax' => false, 'payment_term_id' => $delivery->customer->payment_term_id, 'created_by' => $this->staff['finance']->id]);
            foreach ($delivery->lines()->orderBy('sort')->get() as $line) {
                $invoice->lines()->create(['sort' => $line->sort, 'item_id' => $line->item_id, 'quantity' => $line->quantity, 'unit_id' => $line->unit_id, 'base_quantity' => $line->base_quantity, 'unit_price' => $line->unit_price,
                    'tax_code_id' => $line->tax_code_id, 'warehouse_id' => $line->warehouse_id, 'source_line_type' => 'delivery_line', 'source_line_id' => $line->id]);
            }
            $invoice->refreshTotal();
            $this->docs->created($invoice);

            return $invoice->fresh();
        });
    }

    /** One claim of each kind: a settlement verified and one waiting, an expense, a return verified as damaged and one waiting. */
    private function claims(): void
    {
        $sales = $this->staff['sales'];
        $finance = $this->staff['finance'];
        $bank = Account::query()->ofType(AccountType::CashBank)->orderBy('no')->firstOrFail();
        $settlements = app(SettlementClaims::class);

        $paid = $this->paidInvoice;
        $claim = $this->at(today()->subDays(6), fn () => $settlements->file($paid, (int) $paid->total, 'Transfer ke rekening perusahaan', $sales));
        $received = today()->subDays(6)->toDateString();
        $this->at(today()->subDays(5), fn () => $settlements->verify($claim, $finance, $bank->id, $received, 'Dana masuk, dicocokkan dengan mutasi'));

        $open = SalesInvoice::query()->whereHas('customer', fn ($q) => $q->where('name', 'Northwind Workshop'))->orderByDesc('trans_date')->firstOrFail();
        $this->at(today()->subDay(), fn () => $settlements->file($open, (int) $open->total, 'Transfer, bukti di grup WhatsApp', $sales));

        $acme = Customer::query()->where('name', 'Acme Trading')->firstOrFail();
        $spent = today()->subDays(2);
        $this->at($spent, fn () => app(ExpenseClaims::class)->file($sales, $acme, $spent->toDateString(), 145_000, 'Bensin dan parkir kunjungan ke Acme Trading'));

        $returns = app(ReturnClaims::class);
        $line = $paid->lines()->orderBy('sort')->firstOrFail();
        $damaged = $this->at(today()->subDays(4), fn () => $returns->file($paid, $this->main, [['sales_invoice_line_id' => $line->id, 'quantity' => 2]], 'Dua unit bocor saat dipasang', $sales));
        $checked = today()->subDays(3);
        $this->at($checked, fn () => $returns->verify($damaged, $this->staff['purchasing'], $checked->toDateString(), 'Diperiksa gudang: rusak',
            $damaged->lines()->pluck('id')->mapWithKeys(fn ($id) => [$id => DamagedGoods::DAMAGED])->all()));
        $second = $paid->lines()->orderBy('sort')->skip(1)->first();
        if ($second !== null) {
            $returns->file($paid, $this->main, [['sales_invoice_line_id' => $second->id, 'quantity' => 1]], 'Salah tipe, pelanggan minta tukar', $sales);
        }

        $frozen = SalesInvoice::query()->whereHas('customer', fn ($q) => $q->where('name', 'Globex Distribution'))->orderBy('trans_date')->firstOrFail();
        $promised = today()->addDays(4)->toDateString();
        $this->at(today()->subDays(3), fn () => app(CollectionDesk::class)->record($frozen, $this->staff['marketing'], ['method' => 'phone', 'outcome' => 'promise',
            'promise_date' => $promised, 'promise_amount' => (int) round($frozen->total / 2), 'note' => 'Bayar separuh setelah tagihan proyek cair']));
    }

    /** Two requests for the Owner: a customer's name changed by the sales, and a delete the marketing asked for. */
    private function authorizations(): void
    {
        $guard = Auth::guard();
        try {
            $guard->setUser($this->staff['sales']);
            $customer = Customer::query()->where('name', 'Northwind Workshop')->firstOrFail();
            $customer->forceFill(['name' => 'Northwind Workshop Bekasi', 'notes' => 'Pindah ke Bekasi'])->save();

            $guard->setUser($this->staff['marketing']);
            $invoice = SalesInvoice::query()->whereHas('customer', fn ($q) => $q->where('id', $customer->id))->orderByDesc('trans_date')->firstOrFail();
            app(Authorizations::class)->askDelete($invoice, $this->staff['marketing'], 'Faktur dobel dengan surat jalan yang sama');
        } finally {
            $guard->forgetUser();
        }
    }

    /** A purchase order to a demo vendor, half of it received. */
    private function purchasing(): void
    {
        $vendor = Vendor::query()->orderBy('id')->firstOrFail();
        $buyer = $this->staff['purchasing'];
        $date = today()->subDays(9);
        $po = $this->at($date, function () use ($vendor, $buyer, $date): PurchaseOrder {
            $po = PurchaseOrder::query()->create(['number' => $this->number(TransactionType::PurchaseOrder, $date->toDateString(), $this->pusat->code), 'trans_date' => $date->toDateString(), 'vendor_id' => $vendor->id, 'branch_id' => $this->pusat->id,
                'taxable' => true, 'inclusive_tax' => false, 'created_by' => $buyer->id]);
            $sort = 0;
            foreach (['ST-4001' => 100, 'SX-7001' => 60, 'AS-3002' => 48] as $kode => $qty) {
                $item = $this->items[$kode];
                $po->lines()->create(['sort' => $sort++, 'item_id' => $item->id, 'quantity' => $qty, 'unit_id' => $item->unit1_id, 'base_quantity' => $qty, 'unit_price' => (int) round($this->price($kode) * 0.66, -2), 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->main->id]);
            }
            $po->refreshTotal();
            $this->docs->created($po);

            return $po->fresh();
        });

        $date = today()->subDays(4);
        $this->at($date, function () use ($po, $vendor, $buyer, $date): void {
            $gr = GoodsReceipt::query()->create(['number' => $this->number(TransactionType::GoodsReceipt, $date->toDateString(), $this->pusat->code), 'trans_date' => $date->toDateString(), 'vendor_id' => $vendor->id, 'branch_id' => $this->pusat->id,
                'taxable' => $po->taxable, 'inclusive_tax' => $po->inclusive_tax, 'created_by' => $buyer->id]);
            $line = $po->lines()->orderBy('sort')->firstOrFail();
            $gr->lines()->create(['sort' => 0, 'item_id' => $line->item_id, 'quantity' => 60, 'unit_id' => $line->unit_id, 'base_quantity' => 60, 'unit_price' => $line->unit_price, 'tax_code_id' => $line->tax_code_id,
                'warehouse_id' => $line->warehouse_id, 'source_line_type' => 'purchase_order_line', 'source_line_id' => $line->id]);
            $gr->refreshTotal();
            $this->docs->created($gr);
        });
    }

    /** A Tanda Terima Faktur: Northwind's open invoices handed over for collection next week. */
    private function handover(): void
    {
        $northwind = Customer::query()->where('name', 'Northwind Workshop')->firstOrFail();
        $date = today()->subDays(2);
        $this->at($date, function () use ($northwind, $date): void {
            $exchange = InvoiceExchange::query()->create(['number' => $this->number(TransactionType::InvoiceExchange, $date->toDateString(), $this->pusat->code), 'trans_date' => $date->toDateString(), 'customer_id' => $northwind->id,
                'collect_date' => $date->copy()->addDays(7)->toDateString(), 'due_date' => $date->copy()->addDays(30)->toDateString(), 'created_by' => $this->staff['finance']->id]);
            $sort = 0;
            foreach (SalesInvoice::query()->where('customer_id', $northwind->id)->orderBy('trans_date')->get() as $invoice) {
                $exchange->lines()->create(['sort' => $sort++, 'sales_invoice_id' => $invoice->id]);
            }
        });
    }

    /** The daily count sheet of the day the delivery left Jakarta, left open for the warehouse. */
    private function counting(): void
    {
        app(OpnameScheduler::class)->daily($this->main, today()->subDays(18));
    }

    /** A buyer at Acme Trading with three lines in the cart. */
    private function buyer(): void
    {
        $acme = Customer::query()->where('name', 'Acme Trading')->firstOrFail();
        $buyer = CustomerUser::query()->where('email', 'buyer@example.test')->first()
            ?? CustomerUser::query()->create(['customer_id' => $acme->id, 'name' => 'Pembeli Acme (demo)', 'email' => 'buyer@example.test', 'password' => self::PASSWORD, 'is_active' => true, 'locale' => 'id', 'created_by' => $this->owner->id]);
        $cart = PortalCart::query()->firstOrCreate(['customer_user_id' => $buyer->id], ['customer_id' => $acme->id]);
        foreach (['YH-1002' => 20, 'OS-2002' => 50, 'BD-6001' => 100] as $kode => $qty) {
            $item = $this->items[$kode];
            $cart->lines()->firstOrCreate(['item_id' => $item->id, 'unit_id' => $item->unit1_id], ['quantity' => $qty]);
        }
    }

    private function price(string $kode): int
    {
        return (int) collect($this->catalogue())->firstWhere(0, $kode)[9];
    }

    private function number(TransactionType $type, string $date, ?string $branch): string
    {
        $series = $this->numbers->defaultSeries($type, $this->owner);

        return $series !== null ? $this->numbers->next($series, Carbon::parse($date), $branch) : strtoupper(substr($type->value, 0, 3)).'-'.uniqid();
    }

    /**
     * Runs the step as if it were that day, so its timestamps, approval and
     * aging read as they would have.
     *
     * @template T
     *
     * @param  callable(): T  $step
     * @return T
     */
    private function at(\DateTimeInterface $day, callable $step): mixed
    {
        $moment = Carbon::parse($day)->setTime(10, 0);
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
        try {
            return $step();
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }
}
