<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Imports\CustomerImport;
use App\Client\Models\AuthorizationRequest;
use App\Client\Models\CustomerType;
use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Imports\MasterImporter;
use App\Domain\Shared\Enums\TaxDocumentCode;
use App\Domain\Shared\Enums\WpType;
use App\Models\Company\Employee;
use App\Models\Company\PaymentTerm;
use App\Models\Sales\Customer;
use App\Models\Sales\CustomerAddress;
use App\Models\Sales\CustomerCategory;
use App\Models\Sales\CustomerContact;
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

    public function test_the_template_holds_every_field_of_the_form_and_each_heading_reads_as_one_column(): void
    {
        $import = app(CustomerImport::class);
        $this->assertSame($import->columns(), MasterImporter::columns('customers'));
        $this->assertStringStartsWith('number,name,category,work_phone,', MasterImporter::template('customers'));
        $this->assertCount(count($import->columns()), $import->example());
        $this->assertSame($import->hint(), MasterImporter::hint('customers'));

        $seen = [];
        foreach ($import->columns() as $column) {
            foreach ([$column, ...(CustomerImport::aliases()[$column] ?? [])] as $heading) {
                $this->assertSame($column, $import->column($heading), "\"{$heading}\" reads as {$column}");
                $normal = trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($heading)));
                $this->assertArrayNotHasKey($normal, $seen, "\"{$heading}\" is read once");
                $seen[$normal] = true;
            }
        }
        $this->assertSame([], array_diff(array_keys(CustomerImport::aliases()), $import->columns()));
        $this->assertSame('number', $import->column("\u{FEFF}No. Pelanggan"), 'the mark Excel puts before the first heading');
        $this->assertSame('ship_street', $import->column('Alamat Pengiriman'));
        $this->assertNull($import->column('Saldo'));

        // The example row imports as it stands.
        file_put_contents($this->file, MasterImporter::template('customers'));
        $result = app(MasterImporter::class)->import('customers', $this->file);
        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => []], $result);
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
