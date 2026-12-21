<?php

declare(strict_types=1);

namespace App\Client\Domain\Imports;

use App\Client\Models\CustomerType;
use App\Domain\Access\BranchLimit;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Access\MenuKey;
use App\Domain\Imports\Contracts\RowImport;
use App\Domain\Numbering\NumberGenerator;
use App\Domain\Numbering\TransactionType;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Shared\Enums\TaxDocumentCode;
use App\Domain\Shared\Enums\WpType;
use App\Domain\Shared\Locales;
use App\Domain\Shared\Money;
use App\Models\Company\Branch;
use App\Models\Company\Employee;
use App\Models\Company\PaymentTerm;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\Customer;
use App\Models\Sales\CustomerAddress;
use App\Models\Sales\CustomerCategory;
use App\Models\Sales\CustomerContact;
use App\Models\Sales\PriceCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Central's customer import: every field of the customer form, read under
 * the template's column names or the headings of another system's export
 * (Nama, Kota, NPWP, Batas kredit…).
 *
 * A row whose number exists updates that customer with the cells that hold
 * something: a column the file leaves out, or a blank cell, changes nothing,
 * and a field is cleared on the form. A number not yet used is kept, as the
 * form's "enter the number by hand" keeps it; a row without one is numbered
 * from the series. A contact person and another delivery address are found
 * again by name and by text, so a second row for the same customer adds the
 * next one. The form's rules hold: key data waits for the Owner
 * (KeyDataGuard), a customer type copies its terms over the row's, the
 * credit columns take "see credit data", and a branch must be the user's.
 */
final class CustomerImport implements RowImport
{
    /** The template's columns, grouped as the form groups them. */
    private const COLUMNS = [
        'number', 'name', 'category', 'work_phone', 'mobile_phone', 'whatsapp', 'email', 'fax', 'website', 'branch', 'active',
        'bill_street', 'bill_city', 'bill_province', 'bill_zip_code', 'bill_country',
        'contact_name', 'contact_position', 'contact_email', 'contact_mobile', 'contact_birthday',
        'ship_street', 'ship_city', 'ship_province', 'ship_zip_code', 'ship_country', 'other_address',
        'customer_type', 'price_category', 'discount_category', 'salesperson', 'payment_term', 'default_discount', 'invoice_description',
        'prices_include_tax', 'wp_type', 'wp_number', 'wp_name', 'nitku', 'country_tax_code', 'transaction_type', 'tax_invoice_email',
        'tax_street', 'tax_city', 'tax_province', 'tax_zip_code', 'tax_country',
        'credit_limit', 'credit_days', 'parent_customer', 'default_warehouse', 'notes',
    ];

    /** Other headings a column is read under: the form's labels in both languages and the words of other systems' exports. */
    private const ALIASES = [
        'number' => ['no', 'nomor', 'no pelanggan', 'nomor pelanggan', 'kode', 'kode pelanggan', 'id pelanggan', 'customer id', 'customer no', 'customer number', 'customer code', 'code'],
        'name' => ['nama', 'nama pelanggan', 'pelanggan', 'customer name', 'customer'],
        'category' => ['kategori', 'kategori pelanggan', 'customer category'],
        'work_phone' => ['phone', 'telepon', 'telp', 'tlp', 'no telepon', 'no telp', 'telepon kantor', 'telepon bisnis', 'business phone'],
        'mobile_phone' => ['mobile', 'hp', 'no hp', 'handphone', 'ponsel', 'telepon seluler'],
        'whatsapp' => ['wa', 'no wa', 'nomor whatsapp'],
        'email' => ['e mail', 'surel', 'alamat email'],
        'fax' => ['faks', 'faksimili', 'no fax', 'no faks'],
        'website' => ['web', 'situs', 'situs web'],
        'branch' => ['cabang', 'kode cabang', 'digunakan di cabang', 'used in branch'],
        'active' => ['aktif', 'is active', 'status'],
        'bill_street' => ['alamat', 'alamat penagihan', 'alamat tagih', 'jalan', 'street', 'address', 'billing address'],
        'bill_city' => ['kota', 'kabupaten', 'kota kabupaten', 'city'],
        'bill_province' => ['provinsi', 'propinsi', 'province'],
        'bill_zip_code' => ['kode pos', 'kodepos', 'zip', 'zip code', 'postal code'],
        'bill_country' => ['negara', 'country'],
        'contact_name' => ['kontak', 'nama kontak', 'kontak person', 'contact', 'contact person', 'pic'],
        'contact_position' => ['jabatan', 'jabatan kontak', 'position'],
        'contact_email' => ['email kontak'],
        'contact_mobile' => ['hp kontak', 'no hp kontak', 'ponsel kontak'],
        'contact_birthday' => ['ulang tahun', 'tanggal lahir', 'tgl lahir', 'birthday', 'birth date'],
        'ship_street' => ['alamat kirim', 'alamat pengiriman', 'shipping address', 'ship address'],
        'ship_city' => ['kota kirim', 'kota pengiriman'],
        'ship_province' => ['provinsi kirim', 'provinsi pengiriman'],
        'ship_zip_code' => ['kode pos kirim', 'kode pos pengiriman'],
        'ship_country' => ['negara kirim', 'negara pengiriman'],
        'other_address' => ['alamat lain', 'alamat kirim lain', 'alamat pengiriman lainnya', 'other delivery address', 'other delivery addresses'],
        'customer_type' => ['tipe', 'tipe pelanggan', 'jenis pelanggan'],
        'price_category' => ['kategori harga', 'kategori penjualan', 'level harga', 'tingkat harga', 'price level'],
        'discount_category' => ['kategori diskon', 'level diskon'],
        'salesperson' => ['sales', 'salesman', 'penjual', 'penjual bawaan', 'tenaga penjual', 'default salesperson'],
        'payment_term' => ['syarat pembayaran', 'syarat bayar', 'termin', 'term', 'terms', 'top', 'term of payment'],
        'default_discount' => ['diskon', 'diskon bawaan', 'diskon default', 'discount', 'default sales disc'],
        'invoice_description' => ['keterangan faktur', 'keterangan faktur bawaan', 'default invoice description', 'default invoice desc'],
        'prices_include_tax' => ['termasuk pajak', 'harga termasuk pajak', 'include tax', 'inclusive tax', 'tax included', 'default inc tax'],
        'wp_type' => ['jenis identitas pajak', 'jenis id pajak', 'jenis wp', 'tipe wp', 'tax id type'],
        'wp_number' => ['npwp', 'no npwp', 'nomor npwp', 'nomor identitas pajak', 'tax id', 'tax id number'],
        'wp_name' => ['nama npwp', 'nama wp', 'nama wajib pajak', 'nama pkp', 'taxpayer name'],
        'nitku' => ['nomor nitku', 'id tku', 'id tempat kegiatan usaha nitku', 'business location id nitku'],
        'country_tax_code' => ['kode negara', 'country code'],
        'transaction_type' => ['jenis transaksi', 'kode transaksi', 'document code'],
        'tax_invoice_email' => ['email faktur pajak', 'email pajak', 'faktur pajak dikirim ke', 'tax invoices go to'],
        'tax_street' => ['alamat pajak', 'alamat npwp', 'tax address'],
        'tax_city' => ['kota pajak', 'kota npwp'],
        'tax_province' => ['provinsi pajak', 'provinsi npwp'],
        'tax_zip_code' => ['kode pos pajak', 'kode pos npwp'],
        'tax_country' => ['negara pajak', 'negara npwp'],
        'credit_limit' => ['batas kredit', 'limit kredit', 'limit', 'plafon', 'plafon kredit', 'batas piutang', 'credit limit amount'],
        'credit_days' => ['batas umur piutang', 'umur piutang', 'batas umur', 'batas hari kredit', 'credit age', 'credit limit age days', 'max overdue days'],
        'parent_customer' => ['induk', 'pelanggan induk', 'parent'],
        'default_warehouse' => ['gudang', 'gudang bawaan', 'gudang default', 'warehouse'],
        'notes' => ['catatan', 'keterangan', 'memo', 'note'],
    ];

    /** Template column → customer attribute, for the cells kept as written. */
    private const TEXT = [
        'name' => 'name', 'work_phone' => 'work_phone', 'mobile_phone' => 'mobile_phone', 'whatsapp' => 'whatsapp',
        'email' => 'email', 'fax' => 'fax', 'website' => 'website',
        'bill_street' => 'bill_street', 'bill_city' => 'bill_city', 'bill_province' => 'bill_province', 'bill_zip_code' => 'bill_zip_code', 'bill_country' => 'bill_country',
        'ship_street' => 'ship_street', 'ship_city' => 'ship_city', 'ship_province' => 'ship_province', 'ship_zip_code' => 'ship_zip_code', 'ship_country' => 'ship_country',
        'invoice_description' => 'default_invoice_desc',
        'wp_number' => 'wp_number', 'wp_name' => 'wp_name', 'nitku' => 'nitku', 'country_tax_code' => 'country_tax_code', 'tax_invoice_email' => 'tax_invoice_email',
        'tax_street' => 'tax_street', 'tax_city' => 'tax_city', 'tax_province' => 'tax_province', 'tax_zip_code' => 'tax_zip_code', 'tax_country' => 'tax_country',
        'notes' => 'notes',
    ];

    private const EMAILS = ['email', 'tax_invoice_email', 'contact_email'];

    /** @var array<string, string>|null normalised heading → column */
    private ?array $headings = null;

    /** @var array<string, array<string, int|null>> table → column → longest text it holds */
    private array $lengths = [];

    public function __construct(private readonly NumberGenerator $numbers) {}

    public function columns(): array
    {
        return self::COLUMNS;
    }

    public function example(): array
    {
        $example = [
            'name' => 'Acme Motor Parts', 'work_phone' => '031-5551234', 'mobile_phone' => '0812-3456-7890', 'whatsapp' => '0812-3456-7890',
            'email' => 'acme@example.test', 'active' => 'yes',
            'bill_street' => 'Jl. Raya Darmo 1', 'bill_city' => 'Surabaya', 'bill_province' => 'Jawa Timur', 'bill_zip_code' => '60241', 'bill_country' => 'Indonesia',
            'contact_name' => 'Budi Santoso', 'contact_position' => 'Pemilik', 'contact_email' => 'budi@example.test', 'contact_mobile' => '0812-3456-7890', 'contact_birthday' => '1985-04-17',
            'customer_type' => 'Bengkel', 'default_discount' => '0',
            'wp_type' => 'npwp', 'wp_number' => '0123456789012345', 'wp_name' => 'Acme Motor Parts', 'country_tax_code' => 'IDN', 'transaction_type' => 'tax_invoice',
            'credit_limit' => '25000000',
        ];

        return array_map(fn (string $column) => $example[$column] ?? '', self::COLUMNS);
    }

    public function column(string $heading): ?string
    {
        if ($this->headings === null) {
            $this->headings = [];
            foreach (self::COLUMNS as $column) {
                foreach ([$column, ...(self::ALIASES[$column] ?? [])] as $name) {
                    $this->headings[self::normal($name)] ??= $column;
                }
            }
        }

        return $this->headings[self::normal($heading)] ?? null;
    }

    /** @return array<string, list<string>> every heading read, by column; for the tests */
    public static function aliases(): array
    {
        return self::ALIASES;
    }

    public function hint(): string
    {
        return __('The first row names the columns: the template\'s, or the headings of another system\'s export (Nama, Kota, NPWP, Batas kredit…). A row whose number exists updates that customer with the cells that hold something; a new number is kept, and a row without one is numbered from the series.');
    }

    public function save(array $row, ?int $userId): string
    {
        $filled = fn (string $column): bool => ($row[$column] ?? '') !== '';
        if (! $filled('name')) {
            throw new RuntimeException(__('":field" is required.', ['field' => 'name']));
        }
        foreach (self::EMAILS as $column) {
            if ($filled($column) && filter_var($row[$column], FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException(__('":value" in :column is not an email address.', ['value' => $row[$column], 'column' => $column]));
            }
        }
        $user = auth()->user();
        $number = $row['number'] ?? '';
        $customer = $number !== '' ? Customer::query()->where('number', $number)->first() : null;
        $creating = $customer === null;
        if ($creating) {
            $customer = new Customer;
        } else {
            $this->assertMayUpdate($customer, $user);
        }

        foreach (self::TEXT as $column => $attribute) {
            if ($filled($column)) {
                $customer->setAttribute($attribute, $this->fit('customers', $attribute, $row[$column], $column));
            }
        }
        if ($filled('category')) {
            $customer->category_id = $this->find(CustomerCategory::query(), $row['category'], __('customer category'));
        }
        if ($filled('branch')) {
            $branch = $this->find(Branch::query(), $row['branch'], __('branch'), ['code', 'name']);
            if ($user !== null && ! BranchLimit::allows($user, $branch)) {
                throw new RuntimeException(__('You are not assigned to that branch.'));
            }
            $customer->branch_id = $branch;
        }
        if ($filled('active')) {
            $customer->is_active = $this->yes($row['active'], 'active');
        }
        if ($filled('customer_type')) {
            $customer->customer_type_id = $this->find(CustomerType::query()->where('is_active', true), $row['customer_type'], __('customer type'), ['code', 'name']);
        }
        if ($filled('price_category')) {
            $customer->price_category_id = $this->find(PriceCategory::query(), $row['price_category'], __('price category'));
        }
        if ($filled('discount_category')) {
            $customer->discount_price_category_id = $this->find(PriceCategory::query(), $row['discount_category'], __('discount category'));
        }
        if ($filled('salesperson')) {
            $customer->salesman_id = $this->find(Employee::query()->salesmen(), $row['salesperson'], __('salesperson'), ['number', 'name']);
        }
        if ($filled('payment_term')) {
            $customer->payment_term_id = $this->paymentTerm($row['payment_term']);
        }
        if ($filled('default_discount')) {
            $customer->default_sales_disc = $this->percent($row['default_discount'], 'default_discount');
        }
        if ($filled('prices_include_tax')) {
            $customer->default_inc_tax = $this->yes($row['prices_include_tax'], 'prices_include_tax');
        }
        if ($filled('wp_type')) {
            $customer->wp_type = $this->wpType($row['wp_type']);
        } elseif ($filled('wp_number') && $customer->wp_type === null) {
            $customer->wp_type = WpType::Npwp;
        }
        if ($filled('transaction_type')) {
            $customer->document_code = $this->documentCode($row['transaction_type']);
        }
        if (array_filter(['ship_street', 'ship_city', 'ship_province', 'ship_zip_code', 'ship_country'], $filled) !== []) {
            $customer->ship_same_as_bill = false;
        }
        if (array_filter(['tax_street', 'tax_city', 'tax_province', 'tax_zip_code', 'tax_country'], $filled) !== []) {
            $customer->tax_same_as_bill = false;
        }
        $this->credit($customer, $row, $filled, $user);
        if ($filled('default_warehouse')) {
            $customer->default_warehouse_id = $this->find(Warehouse::query()->where('is_active', true), $row['default_warehouse'], __('warehouse'));
        }

        if ($creating) {
            $customer->number = $number !== '' ? $this->fit('customers', 'number', $number, 'number') : $this->nextNumber($userId);
            $this->defaults($customer, $user);
        }
        $customer->save();
        $this->contact($customer, $row);
        $this->otherAddress($customer, $row['other_address'] ?? '');

        return $creating ? 'created' : 'updated';
    }

    /** The credit limit, by amount and by age, or the parent customer whose limit is shared: "see credit data" only. */
    private function credit(Customer $customer, array $row, \Closure $filled, ?User $user): void
    {
        if (! $filled('credit_limit') && ! $filled('credit_days') && ! $filled('parent_customer')) {
            return;
        }
        if ($user !== null && ! app(HakAkses::class)->allowsSpecial($user, HakKhusus::SeeCreditData)) {
            throw new RuntimeException(__('A credit limit takes the "see credit data" right.'));
        }
        if ($filled('parent_customer')) {
            $query = Customer::query()->when($customer->exists, fn (Builder $q) => $q->whereKeyNot($customer->getKey()));
            $customer->parent_customer_id = $this->find($query, $row['parent_customer'], __('parent customer'), ['number', 'name']);
            $customer->credit_limit_mode = 'parent';
        } else {
            $customer->credit_limit_mode = 'per_customer';
        }
        if ($filled('credit_limit')) {
            try {
                $amount = Money::parse($row['credit_limit']);
            } catch (InvalidArgumentException) {
                throw new RuntimeException(__('":value" in :column is not an amount.', ['value' => $row['credit_limit'], 'column' => 'credit_limit']));
            }
            if ($amount < 0) {
                throw new RuntimeException(__('":value" in :column is not an amount.', ['value' => $row['credit_limit'], 'column' => 'credit_limit']));
            }
            // Zero is no limit, as other systems' exports write it: the amount check goes off.
            $customer->credit_limit_amount_enabled = $amount > 0;
            $customer->credit_limit_amount = $amount;
        }
        if ($filled('credit_days')) {
            if (preg_match('/^(\d+)\s*(hari|days?)?$/i', $row['credit_days'], $m) !== 1) {
                throw new RuntimeException(__('":value" in :column is not a number of days.', ['value' => $row['credit_days'], 'column' => 'credit_days']));
            }
            $customer->credit_limit_age_enabled = (int) $m[1] > 0;
            $customer->credit_limit_age_days = (int) $m[1];
        }
    }

    /** What the form puts on a new customer when the row leaves it out. */
    private function defaults(Customer $customer, ?User $user): void
    {
        $fallback = [
            'branch_id' => fn () => ($user !== null ? Branch::defaultFor($user) : Branch::default())?->id,
            'is_active' => fn () => true,
            'category_id' => fn () => CustomerCategory::query()->where('is_default', true)->value('id'),
            'price_category_id' => fn () => PriceCategory::query()->where('is_default', true)->value('id'),
            'payment_term_id' => fn () => PaymentTerm::default()?->id,
            'ship_same_as_bill' => fn () => true,
            'tax_same_as_bill' => fn () => true,
            'country_tax_code' => fn () => 'IDN',
            'default_inc_tax' => fn () => app(Preferensi::class)->isOn(PreferensiKey::NewCustomerInclusiveTax),
            'default_sales_disc' => fn () => 0,
            'credit_limit_mode' => fn () => 'per_customer',
        ];
        foreach ($fallback as $attribute => $value) {
            if ($customer->getAttribute($attribute) === null) {
                $customer->setAttribute($attribute, $value());
            }
        }
    }

    /** One contact person a row: found again by name, its other cells fill what they hold. */
    private function contact(Customer $customer, array $row): void
    {
        $fields = ['contact_position' => 'position', 'contact_email' => 'email', 'contact_mobile' => 'mobile_phone', 'contact_birthday' => 'birth_date'];
        $name = $row['contact_name'] ?? '';
        if ($name === '') {
            foreach (array_keys($fields) as $column) {
                if (($row[$column] ?? '') !== '') {
                    throw new RuntimeException(__('The contact columns need "contact_name".'));
                }
            }

            return;
        }
        $contact = CustomerContact::query()->where('customer_id', $customer->id)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? new CustomerContact([
                'customer_id' => $customer->id,
                'name' => $this->fit('customer_contacts', 'name', $name, 'contact_name'),
                'sort' => (int) CustomerContact::query()->where('customer_id', $customer->id)->max('sort') + 1,
            ]);
        foreach ($fields as $column => $attribute) {
            $value = $row[$column] ?? '';
            if ($value === '') {
                continue;
            }
            $contact->setAttribute($attribute, $attribute === 'birth_date' ? $this->birthday($value) : $this->fit('customer_contacts', $attribute, $value, $column));
        }
        $contact->save();
    }

    /** Another delivery address, added once. */
    private function otherAddress(Customer $customer, string $text): void
    {
        if ($text === '') {
            return;
        }
        $addresses = CustomerAddress::query()->where('customer_id', $customer->id);
        if ((clone $addresses)->whereRaw('lower(trim(address)) = ?', [mb_strtolower($text)])->exists()) {
            return;
        }
        CustomerAddress::query()->create(['customer_id' => $customer->id, 'address' => $text, 'sort' => (int) (clone $addresses)->max('sort') + 1]);
    }

    /** Changing a customer that exists takes the update right on Customers, and its branch. */
    private function assertMayUpdate(Customer $customer, ?User $user): void
    {
        if ($user === null) {
            return; // the console
        }
        if (! app(HakAkses::class)->allows($user, MenuKey::Customers, Hak::Update)) {
            throw new RuntimeException(__(':number exists; changing it takes the update right.', ['number' => $customer->number]));
        }
        if (! BranchLimit::allows($user, $customer->branch_id !== null ? (int) $customer->branch_id : null)) {
            throw new RuntimeException(__('You are not assigned to that branch.'));
        }
    }

    /**
     * The one record whose column reads as the cell, case aside; the columns are tried in turn (a code before a name).
     *
     * @param  list<string>  $columns
     */
    private function find(Builder $query, string $value, string $what, array $columns = ['name']): int
    {
        foreach ($columns as $column) {
            $ids = (clone $query)->whereRaw('lower('.$column.') = ?', [mb_strtolower($value)])->limit(2)->pluck($query->getModel()->getQualifiedKeyName());
            if ($ids->count() > 1) {
                throw new RuntimeException(__('More than one :what reads ":name"; use its code or number.', ['what' => $what, 'name' => $value]));
            }
            if ($ids->count() === 1) {
                return (int) $ids->first();
            }
        }

        throw new RuntimeException(__('The :what ":name" does not exist; add it first or leave the column blank.', ['what' => $what, 'name' => $value]));
    }

    /** A term by name; else, from a number of days ("30", "30 Hari", "n/30"), the one active term due then without an early-payment discount. */
    private function paymentTerm(string $value): int
    {
        try {
            return $this->find(PaymentTerm::query(), $value, __('payment term'));
        } catch (RuntimeException $notFound) {
            if (preg_match('/^\D*(\d+)\D*$/', $value, $m) !== 1) {
                throw $notFound;
            }
            $ids = PaymentTerm::query()->where('is_active', true)->where('due_days', (int) $m[1])
                ->where(fn (Builder $q) => $q->whereNull('discount_percent')->orWhere('discount_percent', 0))
                ->limit(2)->pluck('id');
            if ($ids->count() !== 1) {
                throw $notFound;
            }

            return (int) $ids->first();
        }
    }

    private function yes(string $value, string $column): bool
    {
        return match (self::normal($value)) {
            'y', 'ya', 'yes', '1', 'true', 'aktif', 'active', 'benar' => true,
            'n', 'tidak', 'no', '0', 'false', 'non aktif', 'nonaktif', 'tidak aktif', 'inactive', 'salah' => false,
            default => throw new RuntimeException(__('":value" in :column is not yes or no.', ['value' => $value, 'column' => $column])),
        };
    }

    private function percent(string $value, string $column): string
    {
        $number = str_replace(',', '.', str_replace(['%', ' '], '', $value));
        if (! is_numeric($number) || (float) $number < 0 || (float) $number > 100) {
            throw new RuntimeException(__('":value" in :column is not a percentage from 0 to 100.', ['value' => $value, 'column' => $column]));
        }

        return $number;
    }

    private function wpType(string $value): WpType
    {
        $read = self::normal($value);
        $type = match ($read) {
            'npwp' => WpType::Npwp,
            'nik', 'ktp' => WpType::Nik,
            'passport', 'paspor' => WpType::Passport,
            'other', 'lainnya', 'lain lain' => WpType::Other,
            default => null,
        };

        return $type ?? $this->byLabel(WpType::cases(), $read)
            ?? throw new RuntimeException(__('":value" in :column is not a tax ID type (npwp, nik, passport, other).', ['value' => $value, 'column' => 'wp_type']));
    }

    private function documentCode(string $value): TaxDocumentCode
    {
        $read = self::normal($value);
        foreach (TaxDocumentCode::forCustomers() as $code) {
            if (self::normal($code->value) === $read) {
                return $code;
            }
        }

        return $this->byLabel(TaxDocumentCode::forCustomers(), $read)
            ?? throw new RuntimeException(__('":value" in :column is not a transaction type of a customer.', ['value' => $value, 'column' => 'transaction_type']));
    }

    /**
     * The case whose label, in English or Indonesian, reads as the cell.
     *
     * @template T of \BackedEnum
     *
     * @param  list<T>  $cases
     * @return T|null
     */
    private function byLabel(array $cases, string $read): ?\BackedEnum
    {
        foreach ($cases as $case) {
            foreach (['en', 'id'] as $locale) {
                if (self::normal(Locales::using($locale, fn () => $case->getLabel())) === $read) {
                    return $case;
                }
            }
        }

        return null;
    }

    /** A birth date as a workbook gives it (Y-m-d) or as people write it (17/04/1985, 17-04-1985, 17.04.1985). */
    private function birthday(string $value): string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                if (CarbonImmutable::instance($date)->isAfter(CarbonImmutable::today())) {
                    break;
                }

                return $date->format('Y-m-d');
            }
        }

        throw new RuntimeException(__('":value" in :column is not a date of birth (17/04/1985).', ['value' => $value, 'column' => 'contact_birthday']));
    }

    /** The cell, refused when longer than the column holds. */
    private function fit(string $table, string $attribute, string $value, string $column): string
    {
        $this->lengths[$table] ??= collect(Schema::getColumns($table))
            ->mapWithKeys(fn (array $c) => [$c['name'] => preg_match('/\((\d+)\)/', (string) $c['type'], $m) === 1 ? (int) $m[1] : null])
            ->all();
        $limit = $this->lengths[$table][$attribute] ?? null;
        if ($limit !== null && mb_strlen($value) > $limit) {
            throw new RuntimeException(__(':column holds at most :max characters.', ['column' => $column, 'max' => $limit]));
        }

        return $value;
    }

    /** The series' next number that no customer holds. */
    private function nextNumber(?int $userId): string
    {
        $user = $userId ? User::query()->find($userId) : auth()->user();
        $series = $this->numbers->defaultSeries(TransactionType::Customer, $user)
            ?? throw new RuntimeException(__('No number series for :type.', ['type' => TransactionType::Customer->getLabel()]));

        // A number typed by hand (an old system's, kept) may sit where the series runs: it is passed over.
        for ($try = 0; $try < 1000; $try++) {
            $number = $this->numbers->next($series, CarbonImmutable::today());
            if (! Customer::query()->where('number', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException(__('The customer number series has no free number near its counter; move the counter on the numbering screen.'));
    }

    /** A heading or a word as it is compared: lower case, letters and digits, single spaces. */
    private static function normal(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
    }
}
