<?php

declare(strict_types=1);

namespace App\Client\Domain\Imports;

use App\Domain\Access\BranchLimit;
use App\Domain\Imports\Contracts\RowImport;
use App\Domain\Imports\DuplicateRow;
use App\Domain\Numbering\NumberGenerator;
use App\Domain\Numbering\TransactionType;
use App\Domain\Shared\Enums\PtkpStatus;
use App\Domain\Shared\Enums\WorkStatus;
use App\Domain\Shared\Format;
use App\Domain\Shared\Locales;
use App\Domain\Shared\Money;
use App\Models\Company\Bank;
use App\Models\Company\Employee;
use InvalidArgumentException;
use RuntimeException;

/**
 * Central's employee import. The template is the employee list in the
 * layout the previous system uses (No., Nama Lengkap, Sapaan … Atas Nama),
 * one row per employee, every field of the employee form that it holds:
 * personal data, employment, home address, income tax (Art. 21) and the
 * salary account. No. only counts the rows and Departemen is not kept
 * (Central runs without departments). An import only adds: a row whose
 * ID Karyawan is on file (or, without an ID, whose name is) is left out and
 * listed, the employee as it was. A new ID is kept; a row without one is
 * numbered from the series. A bank not yet on the list is added. The national ID, tax ID and account number are
 * personal data and stored encrypted, as the form stores them; the monthly
 * pay is set on the form.
 */
final class EmployeeImport implements RowImport
{
    use ReadsImportCells;

    /** Column → the template's heading, in the template's order. */
    private const HEADINGS = [
        'row_no' => 'No.',
        'name' => 'Nama Lengkap',
        'salutation' => 'Sapaan',
        'position' => 'Posisi Jabatan',
        'email' => 'Email',
        'mobile_phone' => 'Handphone',
        'work_phone' => 'No. Telp. Bisnis',
        'home_phone' => 'No. Telp. Rumah',
        'whatsapp' => 'No. WhatsApp',
        'nationality' => 'Kewarganegaraan',
        'number' => 'ID Karyawan',
        'join_date' => 'Tgl Masuk',
        'nik_no' => 'No. KTP',
        'branch' => 'Cabang',
        'department' => 'Departemen',
        'is_salesman' => 'Penjual',
        'notes' => 'Catatan',
        'street' => 'Jalan',
        'city' => 'Kota',
        'zip_code' => 'K.Pos',
        'province' => 'Provinsi',
        'country' => 'Negara',
        'withhold_income_tax' => 'Dikenakan PPh 21',
        'npwp_no' => 'No. NPWP',
        'work_status' => 'Status Pekerja',
        'ptkp_applies' => 'Dikenakan PTKP',
        'tax_status' => 'Status PTKP',
        'start_month_payment' => 'Bulan Mulai Gajian',
        'start_year_payment' => 'Tahun Mulai Gajian',
        'previous_income' => 'Penghasilan Sebelumnya',
        'previous_tax' => 'PPh Sebelumnya',
        'bank' => 'Nama Bank',
        'bank_account' => 'Rekening Gaji',
        'bank_account_name' => 'Atas Nama',
    ];

    /** Other headings read as a column: the form's words and common ones. */
    private const ALIASES = [
        'name' => ['nama', 'nama karyawan', 'full name'],
        'salutation' => ['salutation', 'panggilan'],
        'position' => ['jabatan', 'posisi'],
        'mobile_phone' => ['hp', 'no hp', 'mobile'],
        'work_phone' => ['telepon kantor', 'work phone'],
        'home_phone' => ['telepon rumah', 'home phone'],
        'whatsapp' => ['whatsapp', 'wa'],
        'nationality' => ['nationality'],
        'number' => ['no karyawan', 'nomor karyawan', 'employee id'],
        'join_date' => ['tanggal masuk', 'join date'],
        'nik_no' => ['ktp', 'nik', 'national id'],
        'branch' => ['branch'],
        'is_salesman' => ['salesperson', 'sales'],
        'notes' => ['memo', 'keterangan'],
        'street' => ['alamat', 'address'],
        'zip_code' => ['kode pos', 'zip code'],
        'withhold_income_tax' => ['pph 21', 'pph21'],
        'npwp_no' => ['npwp', 'tax id'],
        'work_status' => ['status karyawan', 'employment status'],
        'tax_status' => ['ptkp', 'status ptkp karyawan'],
        'bank' => ['bank'],
        'bank_account' => ['no rekening', 'nomor rekening', 'bank account'],
        'bank_account_name' => ['nama rekening', 'account holder'],
    ];

    /** Column → attribute for the cells kept as written. */
    private const TEXT = [
        'position' => 'position', 'email' => 'email', 'mobile_phone' => 'mobile_phone', 'work_phone' => 'work_phone',
        'home_phone' => 'home_phone', 'whatsapp' => 'whatsapp', 'nationality' => 'nationality', 'notes' => 'notes',
        'street' => 'street', 'city' => 'city', 'zip_code' => 'zip_code', 'province' => 'province', 'country' => 'country',
        'nik_no' => 'nik_no', 'npwp_no' => 'npwp_no', 'bank_account' => 'bank_account', 'bank_account_name' => 'bank_account_name',
    ];

    /** The form's limits for the columns stored encrypted, whose database type no longer says. */
    private const LIMITS = ['nik_no' => 30, 'npwp_no' => 30, 'bank_account' => 50];

    /** @var array<string, string>|null normalised heading → column */
    private ?array $headings = null;

    public function __construct(private readonly NumberGenerator $numbers) {}

    public function columns(): array
    {
        return array_keys(self::HEADINGS);
    }

    public function header(): array
    {
        return array_values(self::HEADINGS);
    }

    public function example(): array
    {
        $example = [
            'row_no' => '1', 'name' => 'BUDI SANTOSO', 'salutation' => 'Bapak', 'position' => 'Sales', 'email' => 'budi@example.test',
            'mobile_phone' => '0812 3456 7890', 'whatsapp' => '0812 3456 7890', 'nationality' => 'Indonesia', 'join_date' => '02/01/2024',
            'branch' => 'Kantor Pusat', 'is_salesman' => 'Ya', 'street' => 'JL. CONTOH 1', 'city' => 'SURABAYA', 'zip_code' => '60241',
            'province' => 'JAWA TIMUR', 'country' => 'INDONESIA', 'withhold_income_tax' => 'Ya', 'work_status' => 'Pegawai Tetap',
            'ptkp_applies' => 'Ya', 'tax_status' => 'K/1', 'start_month_payment' => '1', 'start_year_payment' => '2024',
            'previous_income' => '0', 'previous_tax' => '0', 'bank' => 'BCA', 'bank_account_name' => 'BUDI SANTOSO',
        ];

        return array_map(fn (string $column) => $example[$column] ?? '', $this->columns());
    }

    public function column(string $heading): ?string
    {
        if ($this->headings === null) {
            $this->headings = [];
            foreach (self::HEADINGS as $column => $title) {
                foreach ([$column, $title, ...(self::ALIASES[$column] ?? [])] as $name) {
                    $this->headings[self::normal($name)] ??= $column;
                }
            }
        }

        return $this->headings[self::normal($heading)] ?? null;
    }

    /** @return array<string, list<string>> every heading read, by column (the template's first); for the tests */
    public static function aliases(): array
    {
        $all = [];
        foreach (self::HEADINGS as $column => $title) {
            $all[$column] = [$title, ...(self::ALIASES[$column] ?? [])];
        }

        return $all;
    }

    public function hint(): string
    {
        return __('The template is the employee list in the previous system\'s layout (No., Nama Lengkap … Atas Nama); No. only counts the rows and Departemen is not kept. An import only adds: a row whose ID Karyawan is already on file (or, without an ID, whose name is) is left out and listed, the employee as it was. A new ID is kept, and a row without one is numbered from the series.');
    }

    public function save(array $row, ?int $userId): void
    {
        $filled = fn (string $column): bool => ($row[$column] ?? '') !== '' && $row[$column] !== '-';
        if (! $filled('name')) {
            throw new RuntimeException(__('":field" is required.', ['field' => self::HEADINGS['name']]));
        }
        if ($filled('email') && filter_var($row['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException(__('":value" in :column is not an email address.', ['value' => $row['email'], 'column' => self::HEADINGS['email']]));
        }
        $number = $filled('number') ? $row['number'] : '';
        DuplicateRow::check(Employee::query(), $number, $row['name']);

        $employee = new Employee(['name' => $this->fit('employees', 'name', $row['name'], self::HEADINGS['name']), 'nationality' => 'Indonesia', 'is_active' => true]);
        foreach (self::TEXT as $column => $attribute) {
            if ($filled($column)) {
                $employee->setAttribute($attribute, $this->limit($attribute, $row[$column], self::HEADINGS[$column]));
            }
        }
        if ($filled('salutation')) {
            $employee->salutation = $this->salutation($row['salutation']);
        }
        if ($filled('join_date')) {
            $employee->join_date = $this->date($row['join_date'], future: true)
                ?? throw new RuntimeException(__('":value" in :column is not a date (17/04/2020).', ['value' => $row['join_date'], 'column' => self::HEADINGS['join_date']]));
        }
        if ($filled('branch')) {
            $branch = $this->branch($row['branch']);
            $user = auth()->user();
            if ($user !== null && ! BranchLimit::allows($user, $branch)) {
                throw new RuntimeException(__('You are not assigned to that branch.'));
            }
            $employee->branch_id = $branch;
        }
        foreach (['is_salesman', 'withhold_income_tax'] as $column) {
            if ($filled($column)) {
                $employee->setAttribute($column, $this->yes($row[$column], self::HEADINGS[$column]));
            }
        }
        if ($filled('work_status')) {
            $employee->work_status = $this->workStatus($row['work_status']);
        }
        // "Dikenakan PTKP: Tidak" leaves the status empty: no allowance is counted.
        $ptkp = ! $filled('ptkp_applies') || $this->yes($row['ptkp_applies'], self::HEADINGS['ptkp_applies']);
        if ($ptkp && $filled('tax_status')) {
            $employee->tax_status = $this->ptkp($row['tax_status']);
        }
        if ($filled('start_month_payment')) {
            $employee->start_month_payment = $this->month($row['start_month_payment']);
        }
        if ($filled('start_year_payment')) {
            $year = $row['start_year_payment'];
            if (preg_match('/^\d{4}$/', $year) !== 1 || (int) $year < 1990 || (int) $year > 2100) {
                throw new RuntimeException(__('":value" in :column is not a year.', ['value' => $year, 'column' => self::HEADINGS['start_year_payment']]));
            }
            $employee->start_year_payment = (int) $year;
        }
        foreach (['previous_income', 'previous_tax'] as $column) {
            if ($filled($column)) {
                $employee->setAttribute($column, $this->amount($row[$column], self::HEADINGS[$column]));
            }
        }
        if ($filled('bank')) {
            $employee->bank_id = $this->bank($row['bank']);
        }

        $employee->number = $number !== ''
            ? $this->fit('employees', 'number', $number, self::HEADINGS['number'])
            : $this->nextNumber(TransactionType::Employee, Employee::class, $userId);
        $employee->save();
    }

    /** The cell, refused when longer than the form takes (the encrypted columns) or the column holds. */
    private function limit(string $attribute, string $value, string $column): string
    {
        $max = self::LIMITS[$attribute] ?? null;
        if ($max !== null && mb_strlen($value) > $max) {
            throw new RuntimeException(__(':column holds at most :max characters.', ['column' => $column, 'max' => $max]));
        }

        return $this->fit('employees', $attribute, $value, $column);
    }

    /** The form's three salutations, in the words people write: Bapak, Ibu, Nona… */
    private function salutation(string $value): string
    {
        return match (self::normal($value)) {
            'mr', 'bapak', 'bpk', 'pak', 'tuan', 'tn', 'sdr', 'saudara' => 'Mr',
            'mrs', 'ibu', 'bu', 'ny', 'nyonya' => 'Mrs',
            'ms', 'nona', 'nn', 'sdri', 'saudari' => 'Ms',
            default => throw new RuntimeException(__('":value" in :column is not a salutation (Bapak, Ibu, Nona).', ['value' => $value, 'column' => self::HEADINGS['salutation']])),
        };
    }

    private function workStatus(string $value): WorkStatus
    {
        $read = self::normal($value);
        $status = match ($read) {
            'tetap', 'pegawai tetap', 'karyawan tetap', 'permanent' => WorkStatus::Permanent,
            'tidak tetap', 'pegawai tidak tetap', 'karyawan tidak tetap', 'kontrak', 'harian', 'lepas', 'pegawai lepas', 'temporary' => WorkStatus::Temporary,
            default => WorkStatus::tryFrom(str_replace(' ', '_', $read)),
        };

        return $status ?? $this->byLabel(WorkStatus::cases(), $read)
            ?? throw new RuntimeException(__('":value" in :column is not an employment status (Pegawai Tetap, Pegawai Tidak Tetap…).', ['value' => $value, 'column' => self::HEADINGS['work_status']]));
    }

    /** TK/0 … K/3, however it is written (TK0, tk-0, K/1). */
    private function ptkp(string $value): PtkpStatus
    {
        $compact = strtoupper((string) preg_replace('/[^a-z0-9]/i', '', $value));

        return preg_match('/^(TK|K)([0-3])$/', $compact, $m) === 1
            ? PtkpStatus::from($m[1].'/'.$m[2])
            : throw new RuntimeException(__('":value" in :column is not a PTKP status (TK/0 … K/3).', ['value' => $value, 'column' => self::HEADINGS['tax_status']]));
    }

    /** A month by its number or its name, in either language, whole or short. */
    private function month(string $value): int
    {
        if (preg_match('/^\d{1,2}$/', $value) === 1 && (int) $value >= 1 && (int) $value <= 12) {
            return (int) $value;
        }
        $read = self::normal($value);
        foreach (['id', 'en'] as $locale) {
            foreach (Locales::using($locale, fn () => Format::months()) as $n => $name) {
                $name = self::normal((string) $name);
                if ($read === $name || (strlen($read) === 3 && str_starts_with($name, $read))) {
                    return (int) $n;
                }
            }
        }

        throw new RuntimeException(__('":value" in :column is not a month.', ['value' => $value, 'column' => self::HEADINGS['start_month_payment']]));
    }

    private function amount(string $value, string $column): int
    {
        try {
            $amount = Money::parse($value);
        } catch (InvalidArgumentException) {
            $amount = -1;
        }
        if ($amount < 0) {
            throw new RuntimeException(__('":value" in :column is not an amount.', ['value' => $value, 'column' => $column]));
        }

        return $amount;
    }

    /**
     * A bank by its name, its name without "Bank", the short name in its brackets (BCA) or its SWIFT
     * code. The bank list has no screen of its own (it is the seeded list), so one not on it is added
     * under the name written.
     */
    private function bank(string $value): int
    {
        $read = self::normal($value);
        $found = Bank::query()->get(['id', 'name', 'swift_code'])->filter(function (Bank $bank) use ($read): bool {
            $name = self::normal((string) $bank->name);
            $short = preg_match('/\(([^)]+)\)/', (string) $bank->name, $m) === 1 ? self::normal($m[1]) : null;
            $plain = self::normal((string) preg_replace('/\([^)]*\)/', '', (string) $bank->name));

            return in_array($read, array_filter([$name, $short, $plain, (string) preg_replace('/^bank /', '', $plain), self::normal((string) $bank->swift_code)]), true);
        });
        if ($found->count() > 1) {
            throw new RuntimeException(__('More than one :what reads ":name"; use its code or number.', ['what' => __('bank name'), 'name' => $value]));
        }

        return (int) ($found->first()?->id ?? Bank::query()->create(['name' => $this->fit('banks', 'name', $value, self::HEADINGS['bank'])])->id);
    }
}
