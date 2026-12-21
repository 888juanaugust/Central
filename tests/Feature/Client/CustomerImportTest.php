<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Imports\CustomerImport;
use App\Client\Models\AuthorizationRequest;
use App\Client\Models\CustomerType;
use App\Client\Seeders\PaymentTermSeeder;
use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Imports\MasterImporter;
use App\Domain\Imports\SpreadsheetReader;
use App\Domain\Shared\Enums\TaxDocumentCode;
use App\Domain\Shared\Enums\WpType;
use App\Models\Company\Employee;
use App\Models\Company\PaymentTerm;
use App\Models\Sales\Customer;
use App\Models\Sales\CustomerAddress;
use App\Models\Sales\CustomerCategory;
use App\Models\Sales\CustomerContact;
use App\Models\Sales\PriceCategory;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The customer import reads every field of the form, under the template's names or the headings of another system's export. */
class CustomerImportTest extends TestCase
{
    use OrderFlow;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->file = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    /** @param  list<string>  $lines */
    private function import(array $lines): array
    {
        file_put_contents($this->file, implode("\n", $lines)."\n");

        return app(MasterImporter::class)->import('customers', $this->file);
    }

    public function test_the_template_is_the_exported_customer_list_and_each_heading_reads_as_one_column(): void
    {
        $import = app(CustomerImport::class);
        $this->assertSame($import->columns(), MasterImporter::columns('customers'));
        $this->assertStringStartsWith('"ID Pelanggan",Nama,Kategori,Kontak,"No. Telp. Bisnis",Handphone,', MasterImporter::template('customers'));
        $this->assertCount(count($import->columns()), $import->header());
        $this->assertCount(count($import->columns()), $import->example());
        $this->assertSame($import->hint(), MasterImporter::hint('customers'));
        foreach ($import->header() as $i => $heading) {
            $this->assertSame($import->columns()[$i], $import->column($heading), "the template's \"{$heading}\" reads back");
        }

        $seen = [];
        foreach ($import->columns() as $column) {
            foreach ([$column, ...CustomerImport::aliases()[$column]] as $heading) {
                $this->assertSame($column, $import->column($heading), "\"{$heading}\" reads as {$column}");
                $normal = trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($heading)));
                $this->assertSame($column, $seen[$normal] ??= $column, "\"{$heading}\" is read as one column only");
            }
        }
        $this->assertSame('number', $import->column("\u{FEFF}No. Pelanggan"), 'the mark Excel puts before the first heading');
        $this->assertSame('ship_street', $import->column('Alamat Pengiriman'));
        foreach (['No.', 'Saldo', 'Mata Uang Utama', 'Default Penjual 2', 'Detail Transaksi', 'Akun Piutang', 'Karakter 1', 'Nomor VA'] as $skipped) {
            $this->assertNull($import->column($skipped), "\"{$skipped}\" is passed over");
        }

        // The example row imports as it stands, and so does the downloaded workbook.
        file_put_contents($this->file, MasterImporter::template('customers'));
        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => []], app(MasterImporter::class)->import('customers', $this->file));
        $workbook = MasterImporter::workbook('customers');
        $rows = SpreadsheetReader::rows($workbook);
        $this->assertSame($import->header(), $rows[0]);
        $this->assertSame('0123456789012345', $rows[1][array_search('wp_number', $import->columns(), true)], 'the tax ID stays text');
        Customer::query()->where('name', 'ACME MOTOR PARTS')->delete();
        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => []], app(MasterImporter::class)->import('customers', $workbook));
        @unlink($workbook);
    }

    public function test_the_previous_systems_customer_list_imports_as_it_is_exported(): void
    {
        // Every heading of the export, in its order; the rows are made up.
        $headings = ['No.', 'Kategori', 'ID Pelanggan', 'Nama', 'Kontak', 'No. Telp. Bisnis', 'Handphone', 'Email', 'Faximili', 'Website', 'Mata Uang Utama', 'Catatan',
            'Alamat Penagihan', 'Kota', 'Provinsi', 'Negara', 'Kode Pos', 'Alamat Pengiriman', 'Dipakai di Cabang', 'Kategori Harga', 'Kategori Diskon', 'Syarat Pembayaran',
            'Default Penjual', 'Default Penjual 2', 'Default Penjual 3', 'Default Penjual 4', 'Default Penjual 5', 'Default Diskon (%)', 'Default Deskripsi', 'Konsinyasi',
            'Akun Piutang', 'Akun Uang muka', 'Akun Penjualan', 'Akun Beban Pokok Penjualan', 'Akun Retur Penjualan', 'Akun Diskon Barang', 'Akun Diskon Penjualan',
            'Default Total Faktur sudah termasuk Pajak', 'Tipe Wajib Pajak', 'Nomor Wajib Pajak', 'Nama Wajib Pajak', 'NITKU', 'NPPKP', 'Detail Transaksi', 'Jenis Dokumen',
            'Alamat (Pajak)', 'Saldo awal', 'Saldo awal per tanggal', 'Mata Uang Saldo', 'No. Faktur Saldo', 'Cabang Saldo', 'Syarat Bayar Saldo', 'Kurs Saldo (Jika Asing)',
            'Nilai Umur Piutang (hari)', 'Jumlah Limit Piutang', 'Karakter 1', 'Karakter 2', 'Karakter 3', 'Karakter 4', 'Karakter 5', 'Karakter 6', 'Karakter 7', 'Karakter 8',
            'Karakter 9', 'Karakter 10', 'Angka 1', 'Angka 2', 'Angka 3', 'Angka 4', 'Angka 5', 'Angka 6', 'Angka 7', 'Angka 8', 'Angka 9', 'Angka 10', 'Tanggal 1', 'Tanggal 2',
            'Nomor VA', 'Gudang Default'];
        $row = fn (array $cells) => array_map(fn (string $h) => $cells[$h] ?? '', $headings);
        $this->seed(PaymentTermSeeder::class);
        $this->surabaya->forceFill(['name' => 'GUDANG B'])->save();

        $path = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($headings));
        $writer->addRow(Row::fromValues($row([
            'No.' => '1001', 'Kategori' => 'PULAU CONTOH', 'ID Pelanggan' => 'PCX-001', 'Nama' => 'BENGKEL CONTOH JAYA', 'Kontak' => 'KO ANDI',
            'Handphone' => '0811 0000 001', 'Mata Uang Utama' => 'IDR', 'Catatan' => "BENGKEL CONTOH\nJL. CONTOH 1", 'Alamat Pengiriman' => 'JL. CONTOH 1 - KOTA CONTOH',
            'Dipakai di Cabang' => 'Kantor Pusat', 'Kategori Harga' => '-', 'Kategori Diskon' => '-', 'Syarat Pembayaran' => 'net 120',
            'Default Total Faktur sudah termasuk Pajak' => 'YA', 'Tipe Wajib Pajak' => 'NPWP', 'Nomor Wajib Pajak' => '0000000000000001', 'Nama Wajib Pajak' => 'BENGKEL CONTOH JAYA',
            'NITKU' => '0000000000000001000000', 'Detail Transaksi' => 'CTAS_KEPADA_SELAIN_PEMUNGUT_PPN', 'Jenis Dokumen' => 'CTAS_INVOICE', 'Alamat (Pajak)' => 'JL. PAJAK 2, KOTA CONTOH',
            'Nilai Umur Piutang (hari)' => '150', 'Jumlah Limit Piutang' => '0.000000',
        ])));
        $writer->addRow(Row::fromValues($row([
            'No.' => '1002', 'Kategori' => 'PULAU CONTOH', 'ID Pelanggan' => 'PCX-002', 'Nama' => 'TOKO CONTOH (02)', 'No. Telp. Bisnis' => '0411-000002',
            'Alamat Penagihan' => 'JL. CONTOH 2', 'Alamat Pengiriman' => 'JL. CONTOH 2', 'Dipakai di Cabang' => 'GUDANG B', 'Kategori Harga' => 'ZONA1,ZONA2',
            'Kategori Diskon' => 'ZONA1,ZONA2', 'Syarat Pembayaran' => 'C.O.D', 'Default Diskon (%)' => '13', 'Default Total Faktur sudah termasuk Pajak' => 'YA',
            'Tipe Wajib Pajak' => 'NIK', 'Jenis Dokumen' => 'DIGUNGGUNG', 'Nilai Umur Piutang (hari)' => '90', 'Jumlah Limit Piutang' => '50000.000000',
        ])));
        $writer->addRow(Row::fromValues($row([
            'No.' => '1003', 'Kategori' => 'PULAU LAIN', 'ID Pelanggan' => 'PCX-003', 'Nama' => 'BENGKEL SEMUA', 'Dipakai di Cabang' => '[Semua Cabang]',
            'Syarat Pembayaran' => 'net 90', 'Nilai Umur Piutang (hari)' => '120', 'Jumlah Limit Piutang' => '5000000.000000',
        ])));
        $writer->close();

        $result = app(MasterImporter::class)->import('customers', $path);
        @unlink($path);
        $this->assertSame(['created' => 3, 'updated' => 0, 'errors' => []], $result);

        $first = Customer::query()->where('number', 'PCX-001')->firstOrFail();
        $this->assertSame('BENGKEL CONTOH JAYA', $first->name);
        $this->assertSame('PULAU CONTOH', $first->category?->name, 'a region the list has not seen comes in with its customer');
        $this->assertSame('KO ANDI', $first->contacts()->sole()->name);
        $this->assertSame(['0811 0000 001', "BENGKEL CONTOH\nJL. CONTOH 1"], [$first->mobile_phone, $first->notes]);
        $this->assertNull($first->bill_street);
        $this->assertFalse($first->ship_same_as_bill);
        $this->assertSame('JL. CONTOH 1 - KOTA CONTOH', $first->ship_street);
        $this->assertSame($this->jakarta->id, $first->branch_id, '"Kantor Pusat" is the default branch');
        $this->assertSame(PriceCategory::query()->where('is_default', true)->value('id'), $first->price_category_id, '"-" leaves the default');
        $this->assertSame(PaymentTerm::query()->where('name', 'Net 120')->value('id'), $first->payment_term_id);
        $this->assertTrue($first->default_inc_tax);
        $this->assertSame(WpType::Npwp, $first->wp_type);
        $this->assertSame(['0000000000000001', '0000000000000001000000'], [$first->wp_number, $first->nitku]);
        $this->assertSame(TaxDocumentCode::TaxInvoice, $first->document_code);
        $this->assertFalse($first->tax_same_as_bill);
        $this->assertSame('JL. PAJAK 2, KOTA CONTOH', $first->tax_street);
        $this->assertSame([true, 150], [$first->credit_limit_age_enabled, $first->credit_limit_age_days]);
        $this->assertFalse($first->credit_limit_amount_enabled, '0.000000 is no limit');

        $second = Customer::query()->where('number', 'PCX-002')->firstOrFail();
        $this->assertSame($this->surabaya->id, $second->branch_id, 'a branch by its name');
        $this->assertSame('ZONA1,ZONA2', $second->priceCategory?->name, 'a price level comes in with its customer');
        $this->assertSame($second->price_category_id, $second->discount_price_category_id);
        $this->assertSame(PaymentTerm::query()->where('name', 'Cash on delivery')->value('id'), $second->payment_term_id, 'C.O.D is the 0-day term');
        $this->assertSame('13.0000', (string) $second->default_sales_disc);
        $this->assertSame(WpType::Nik, $second->wp_type);
        $this->assertSame(TaxDocumentCode::Aggregated, $second->document_code);
        $this->assertSame([true, 50_000], [$second->credit_limit_amount_enabled, $second->credit_limit_amount]);
        $this->assertSame(0, $second->contacts()->count());

        $third = Customer::query()->where('number', 'PCX-003')->firstOrFail();
        $this->assertNull($third->branch_id, '"[Semua Cabang]" is every branch');
        $this->assertSame(5_000_000, $third->credit_limit_amount);
        $this->assertSame(2, CustomerCategory::query()->whereIn('name', ['PULAU CONTOH', 'PULAU LAIN'])->count());
    }

    public function test_an_export_with_indonesian_headings_and_semicolons_creates_customers_with_every_field(): void
    {
        $category = CustomerCategory::query()->create(['name' => 'Bengkel Mobil']);
        $salesperson = Employee::query()->create(['number' => 'EMP-0101', 'name' => 'Andi Penjual', 'is_salesman' => true, 'is_active' => true]);
        $bengkel = CustomerType::query()->where('code', 'BKL')->firstOrFail();

        $result = $this->import([
            "\u{FEFF}No. Pelanggan;Nama Pelanggan;Kategori;Telepon;HP;WA;Email;Cabang;Alamat;Kota;Provinsi;Kode Pos;Negara;Kontak;Jabatan;Tanggal Lahir;Alamat Kirim;Kota Kirim;Jenis Pelanggan;Penjual;Syarat Pembayaran;Diskon;Termasuk Pajak;Jenis Identitas Pajak;NPWP;Nama WP;NITKU;Kode Transaksi;Batas Kredit;Batas Umur Piutang;Gudang;Catatan;Saldo",
            'OLD-001;Bengkel Sinar;Bengkel Mobil;031-555;0812-1;0812-2;sinar@example.test;SBY;Jl. Kenjeran 5;Surabaya;Jawa Timur;60134;Indonesia;Hadi;Pemilik;17/04/1985;Jl. Gudang 9;Sidoarjo;Bengkel;Andi Penjual;Net 14;2,5;Ya;NPWP;0123456789012345;CV Sinar;0123456789012345000000;Faktur pajak;0;;Gudang Surabaya;Pelanggan lama;1.250.000',
            'OLD-002;Toko Terang;;;;;;;Jl. Pasar 1;Malang;;;;;;;;;;;30 Hari;;Tidak;;;;;;Rp 50.000.000;150 hari;;;',
        ]);
        $this->assertSame(['created' => 2, 'updated' => 0, 'errors' => []], $result);

        $sinar = Customer::query()->where('number', 'OLD-001')->firstOrFail();
        $this->assertSame('Bengkel Sinar', $sinar->name);
        $this->assertSame($category->id, $sinar->category_id);
        $this->assertSame(['031-555', '0812-1', '0812-2', 'sinar@example.test'], [$sinar->work_phone, $sinar->mobile_phone, $sinar->whatsapp, $sinar->email]);
        $this->assertSame($this->surabaya->id, $sinar->branch_id, 'the branch by its code');
        $this->assertSame(['Jl. Kenjeran 5', 'Surabaya', 'Jawa Timur', '60134', 'Indonesia'], [$sinar->bill_street, $sinar->bill_city, $sinar->bill_province, $sinar->bill_zip_code, $sinar->bill_country]);
        $this->assertFalse($sinar->ship_same_as_bill);
        $this->assertSame(['Jl. Gudang 9', 'Sidoarjo'], [$sinar->ship_street, $sinar->ship_city]);
        $this->assertTrue($sinar->tax_same_as_bill);
        $this->assertSame($bengkel->id, $sinar->customer_type_id);
        $this->assertSame($salesperson->id, $sinar->salesman_id);
        $this->assertSame('2.5000', (string) $sinar->default_sales_disc);
        $this->assertTrue($sinar->default_inc_tax);
        $this->assertSame(WpType::Npwp, $sinar->wp_type);
        $this->assertSame(['0123456789012345', 'CV Sinar', '0123456789012345000000', 'IDN'], [$sinar->wp_number, $sinar->wp_name, $sinar->nitku, $sinar->country_tax_code]);
        $this->assertSame(TaxDocumentCode::TaxInvoice, $sinar->document_code);
        $this->assertFalse($sinar->credit_limit_amount_enabled, 'zero is no limit');
        $this->assertSame($this->gudangSurabaya->id, $sinar->default_warehouse_id);
        $this->assertSame('Pelanggan lama', $sinar->notes);
        $this->assertTrue($sinar->is_active);
        // The type's terms win over the row's, as on the form.
        $this->assertSame($bengkel->payment_term_id ?? PaymentTerm::query()->where('name', 'Net 14')->value('id'), $sinar->payment_term_id);
        $contact = $sinar->contacts()->sole();
        $this->assertSame(['Hadi', 'Pemilik', '1985-04-17'], [$contact->name, $contact->position, $contact->birth_date->toDateString()]);

        $terang = Customer::query()->where('number', 'OLD-002')->firstOrFail();
        $this->assertSame($this->jakarta->id, $terang->branch_id, 'the default branch');
        $this->assertSame(PaymentTerm::query()->where('name', 'Net 30')->value('id'), $terang->payment_term_id, '"30 Hari" is the one 30-day term without a discount');
        $this->assertFalse($terang->default_inc_tax);
        $this->assertTrue($terang->ship_same_as_bill);
        $this->assertTrue($terang->credit_limit_amount_enabled);
        $this->assertSame(50_000_000, $terang->credit_limit_amount);
        $this->assertTrue($terang->credit_limit_age_enabled);
        $this->assertSame(150, $terang->credit_limit_age_days);
        $this->assertSame('per_customer', $terang->credit_limit_mode);
        $this->assertNull($terang->wp_type);
        $this->assertSame(0, $terang->contacts()->count());
    }

    public function test_a_row_for_a_customer_that_exists_fills_only_the_cells_that_hold_something_and_adds_the_next_contact_once(): void
    {
        $this->customer->forceFill(['email' => 'acme@example.test', 'work_phone' => '021-1', 'notes' => 'keep me'])->saveQuietly();
        $before = Customer::query()->count();
        $lines = [
            'number,name,email,bill_city,contact_name,contact_mobile,other_address,parent_customer',
            "{$this->customer->number},Acme Trading,,Bekasi,Siti,0813-9,\"Gudang belakang, Jl. Raya 2\",",
            "{$this->customer->number},Acme Trading,,,Rudi,,\"Gudang belakang, Jl. Raya 2\",",
        ];

        $this->assertSame(['created' => 0, 'updated' => 2, 'errors' => []], $this->import($lines));
        $this->assertSame(['created' => 0, 'updated' => 2, 'errors' => []], $this->import($lines), 'run twice');

        $acme = $this->customer->fresh();
        $this->assertSame($before, Customer::query()->count());
        $this->assertSame(['acme@example.test', '021-1', 'keep me', 'Bekasi'], [$acme->email, $acme->work_phone, $acme->notes, $acme->bill_city], 'blank cells and missing columns change nothing');
        $this->assertSame(['Siti', 'Rudi'], CustomerContact::query()->where('customer_id', $acme->id)->orderBy('sort')->pluck('name')->all());
        $this->assertSame('0813-9', CustomerContact::query()->where('name', 'Siti')->value('mobile_phone'));
        $this->assertSame(1, CustomerAddress::query()->where('customer_id', $acme->id)->count());

        // A parent customer shares its limit; the customer cannot be its own.
        $this->sampleCustomer(['number' => 'C-00002', 'name' => 'Acme Group']);
        $result = $this->import(['number,name,parent_customer', "{$this->customer->number},Acme Trading,Acme Group", 'C-00002,Acme Group,C-00002']);
        $this->assertSame(1, $result['updated']);
        $this->assertStringContainsString('parent customer "C-00002" does not exist', $result['errors'][0]);
        $this->assertSame('parent', $this->customer->fresh()->credit_limit_mode);
        $this->assertSame(Customer::query()->where('number', 'C-00002')->value('id'), $this->customer->fresh()->parent_customer_id);
    }

    public function test_a_bad_cell_is_reported_with_its_row_and_nothing_of_that_row_is_kept(): void
    {
        $result = $this->import([
            'number,name,email,branch,active,contact_name,contact_position,contact_birthday,payment_term,default_discount,wp_type,credit_days',
            'N-1,Good Row,,,,,,,,,,',
            'N-2,Unknown Branch,,MDN,,,,,,,,',
            'N-3,Bad Email,not-an-email,,,,,,,,,',
            'N-4,Contact Without Name,,,,,Owner,,,,,',
            'N-5,Born Tomorrow,,,,Ani,,18/10/2026,,,,',
            'N-6,Maybe Active,,,mungkin,,,,,,,',
            'N-7,No Such Term,,,,,,,45,,,',
            'N-8,Too Much Discount,,,,,,,,120,,',
            'N-9,Strange Tax ID,,,,,,,,,ssn,',
            'N-10,Days In Words,,,,,,,,,,lama',
            'N-11,'.str_repeat('x', 151).',,,,,,,,,,',
        ]);

        $this->assertSame(1, $result['created']);
        $this->assertCount(10, $result['errors']);
        $expected = [
            'Row 3 (Unknown Branch): The branch "MDN" does not exist',
            'Row 4 (Bad Email): "not-an-email" in email is not an email address',
            'Row 5 (Contact Without Name): The contact columns need "contact_name"',
            'Row 6 (Born Tomorrow): "18/10/2026" in contact_birthday is not a date of birth',
            'Row 7 (Maybe Active): "mungkin" in active is not yes or no',
            'Row 8 (No Such Term): The payment term "45" does not exist',
            'Row 9 (Too Much Discount): "120" in default_discount is not a percentage',
            'Row 10 (Strange Tax ID): "ssn" in wp_type is not a tax ID type',
            'Row 11 (Days In Words): "lama" in credit_days is not a number of days',
            'name holds at most 150 characters',
        ];
        foreach ($expected as $i => $text) {
            $this->assertStringContainsString($text, $result['errors'][$i]);
        }
        $this->assertSame(['N-1'], Customer::query()->where('number', 'like', 'N-%')->pluck('number')->all());
        $this->assertSame(0, CustomerContact::query()->where('name', 'Ani')->count(), 'the contact went with its row');
    }

    public function test_the_credit_columns_the_branch_and_key_data_follow_the_users_rights(): void
    {
        // A Sales login whose group has lost "see credit data".
        CentralGroups::claim(CentralGroups::SALES)->syncSpecialRights([]);
        $this->actingAs($this->sales);
        $this->assertFalse(app(HakAkses::class)->allowsSpecial($this->sales, HakKhusus::SeeCreditData));

        $result = $this->import([
            'number,name,credit_limit,branch',
            'S-1,Credit Row,10000000,',
            'S-2,Surabaya Row,,SBY',
            'S-3,Jakarta Row,,JKT',
        ]);
        $this->assertSame(1, $result['created']);
        $this->assertStringContainsString('"see credit data"', $result['errors'][0]);
        $this->assertStringContainsString('You are not assigned to that branch', $result['errors'][1]);
        $this->assertSame($this->jakarta->id, Customer::query()->where('number', 'S-3')->value('branch_id'));

        // A region or price level the list has not seen comes in only with a user who may add one.
        $result = $this->import(['number,name,category,price_category', 'S-4,Region Row,PULAU BARU,', 'S-5,Level Row,,LEVEL BARU']);
        $this->assertSame(0, $result['created']);
        $this->assertStringContainsString('"PULAU BARU" does not exist', $result['errors'][0]);
        $this->assertStringContainsString('"LEVEL BARU" does not exist', $result['errors'][1]);
        $this->assertFalse(CustomerCategory::query()->where('name', 'PULAU BARU')->exists());
        $this->assertFalse(PriceCategory::query()->where('name', 'LEVEL BARU')->exists());

        // A name is key data: it waits for the Owner, the phone saves.
        $result = $this->import(['number,name,work_phone', "{$this->customer->number},Acme Renamed,021-999"]);
        $this->assertSame(['created' => 0, 'updated' => 1, 'errors' => []], $result);
        $this->assertSame(['Acme Trading', '021-999'], [$this->customer->fresh()->name, $this->customer->fresh()->work_phone]);
        $this->assertSame(1, AuthorizationRequest::query()->where('subject_id', $this->customer->id)->count());

        // The Owner's own change is the Owner's decision.
        $this->actingAs($this->owner);
        $this->assertSame(1, $this->import(['nama,no pelanggan', "Acme Renamed,{$this->customer->number}"])['updated']);
        $this->assertSame('Acme Renamed', $this->customer->fresh()->name);
    }
}
