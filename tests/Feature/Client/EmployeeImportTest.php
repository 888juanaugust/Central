<?php

namespace Tests\Feature\Client;

use App\Client\Domain\Imports\EmployeeImport;
use App\Domain\Imports\MasterImporter;
use App\Domain\Imports\SpreadsheetReader;
use App\Domain\Shared\Enums\PtkpStatus;
use App\Domain\Shared\Enums\WorkStatus;
use App\Filament\Resources\Company\Employees\Pages\ListEmployees;
use App\Models\Company\Bank;
use App\Models\Company\Employee;
use Database\Seeders\Defaults\BankSeeder;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** The employee import reads the employee list in the previous system's layout, and only adds. */
class EmployeeImportTest extends TestCase
{
    use OrderFlow;

    private const HEADINGS = ['No.', 'Nama Lengkap', 'Sapaan', 'Posisi Jabatan', 'Email', 'Handphone', 'No. Telp. Bisnis', 'No. Telp. Rumah',
        'No. WhatsApp', 'Kewarganegaraan', 'ID Karyawan', 'Tgl Masuk', 'No. KTP', 'Cabang', 'Departemen', 'Penjual', 'Catatan', 'Jalan', 'Kota',
        'K.Pos', 'Provinsi', 'Negara', 'Dikenakan PPh 21', 'No. NPWP', 'Status Pekerja', 'Dikenakan PTKP', 'Status PTKP', 'Bulan Mulai Gajian',
        'Tahun Mulai Gajian', 'Penghasilan Sebelumnya', 'PPh Sebelumnya', 'Nama Bank', 'Rekening Gaji', 'Atas Nama'];

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->seed(BankSeeder::class);
        $this->actingAs($this->owner);
        $this->file = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    /** @param  list<array<string, string>>  $rows  heading → cell, the rest blank */
    private function import(array $rows): array
    {
        $out = fopen($this->file, 'w');
        fputcsv($out, self::HEADINGS, ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn (string $heading) => $row[$heading] ?? '', self::HEADINGS), ',', '"', '\\');
        }
        fclose($out);

        return app(MasterImporter::class)->import('employees', $this->file);
    }

    public function test_the_template_is_the_employee_list_in_the_previous_systems_layout(): void
    {
        $import = app(EmployeeImport::class);
        $this->assertSame(self::HEADINGS, $import->header());
        $this->assertSame($import->columns(), MasterImporter::columns('employees'));
        $this->assertCount(count(self::HEADINGS), $import->example());
        $this->assertSame($import->hint(), MasterImporter::hint('employees'));

        $workbook = MasterImporter::workbook('employees');
        $rows = SpreadsheetReader::rows($workbook);
        @unlink($workbook);
        $this->assertSame(self::HEADINGS, $rows[0]);
        $this->assertSame('BUDI SANTOSO', $rows[1][1]);

        $seen = [];
        foreach (EmployeeImport::aliases() as $column => $headings) {
            foreach ([$column, ...$headings] as $heading) {
                $this->assertSame($column, $import->column($heading), "\"{$heading}\" reads as {$column}");
                $normal = trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($heading)));
                $this->assertSame($column, $seen[$normal] ??= $column, "\"{$heading}\" is read as one column only");
            }
        }

        // The example imports as it stands.
        $this->assertSame(['created' => 1, 'duplicates' => [], 'errors' => []], app(MasterImporter::class)->import('employees', $workbook = MasterImporter::workbook('employees')));
        @unlink($workbook);
        $this->assertSame('Mr', Employee::query()->where('name', 'BUDI SANTOSO')->value('salutation'));
    }

    public function test_a_row_brings_every_field_and_the_personal_numbers_are_stored_encrypted(): void
    {
        $result = $this->import([[
            'No.' => '1', 'Nama Lengkap' => 'SITI RAHAYU', 'Sapaan' => 'Ibu', 'Posisi Jabatan' => 'Admin Gudang', 'Email' => 'siti@example.test',
            'Handphone' => '0812-1111', 'No. Telp. Bisnis' => '031-555', 'No. Telp. Rumah' => '031-777', 'No. WhatsApp' => '0812-1111',
            'Kewarganegaraan' => 'Indonesia', 'ID Karyawan' => 'KRY-07', 'Tgl Masuk' => '02/03/2021', 'No. KTP' => '3578000000000001',
            'Cabang' => 'SBY', 'Departemen' => 'GUDANG', 'Penjual' => 'Tidak', 'Catatan' => 'Shift pagi', 'Jalan' => 'JL. CONTOH 2',
            'Kota' => 'SURABAYA', 'K.Pos' => '60241', 'Provinsi' => 'JAWA TIMUR', 'Negara' => 'INDONESIA', 'Dikenakan PPh 21' => 'Ya',
            'No. NPWP' => '01.234.567.8-901.000', 'Status Pekerja' => 'Pegawai Tetap', 'Dikenakan PTKP' => 'Ya', 'Status PTKP' => 'K1',
            'Bulan Mulai Gajian' => 'Maret', 'Tahun Mulai Gajian' => '2021', 'Penghasilan Sebelumnya' => '12.500.000', 'PPh Sebelumnya' => '125.000',
            'Nama Bank' => 'BCA', 'Rekening Gaji' => '1234567890', 'Atas Nama' => 'SITI RAHAYU',
        ]]);

        $this->assertSame(['created' => 1, 'duplicates' => [], 'errors' => []], $result);
        $siti = Employee::query()->where('number', 'KRY-07')->sole();
        $this->assertSame(
            ['SITI RAHAYU', 'Mrs', 'Admin Gudang', 'siti@example.test', '0812-1111', '031-555', '031-777', '0812-1111', 'Indonesia', 'Shift pagi'],
            [$siti->name, $siti->salutation, $siti->position, $siti->email, $siti->mobile_phone, $siti->work_phone, $siti->home_phone, $siti->whatsapp, $siti->nationality, $siti->notes],
        );
        $this->assertSame(['2021-03-02', $this->surabaya->id, false, true], [$siti->join_date->toDateString(), $siti->branch_id, $siti->is_salesman, $siti->is_active]);
        $this->assertSame(['JL. CONTOH 2', 'SURABAYA', '60241', 'JAWA TIMUR', 'INDONESIA'], [$siti->street, $siti->city, $siti->zip_code, $siti->province, $siti->country]);
        $this->assertTrue($siti->withhold_income_tax);
        $this->assertSame([WorkStatus::Permanent, PtkpStatus::from('K/1'), 3, 2021], [$siti->work_status, $siti->tax_status, (int) $siti->start_month_payment, (int) $siti->start_year_payment]);
        $this->assertSame([12_500_000, 125_000], [$siti->previous_income, $siti->previous_tax]);
        $this->assertSame(Bank::query()->where('name', 'Bank Central Asia (BCA)')->value('id'), $siti->bank_id);
        $this->assertSame(['3578000000000001', '01.234.567.8-901.000', '1234567890', 'SITI RAHAYU'], [$siti->nik_no, $siti->npwp_no, $siti->bank_account, $siti->bank_account_name]);

        $raw = DB::table('employees')->where('id', $siti->id)->first(['nik_no', 'npwp_no', 'bank_account']);
        foreach (['nik_no' => '3578000000000001', 'npwp_no' => '01.234.567.8-901.000', 'bank_account' => '1234567890'] as $column => $plain) {
            $this->assertStringNotContainsString($plain, (string) $raw->{$column}, "{$column} is encrypted at rest");
        }
    }

    public function test_an_import_only_adds_and_lists_a_row_already_on_file(): void
    {
        $this->assertSame(1, $this->import([['Nama Lengkap' => 'Rudi Hartono', 'ID Karyawan' => 'KRY-01', 'Posisi Jabatan' => 'Sopir']])['created']);
        $rudi = Employee::query()->where('number', 'KRY-01')->sole();
        $before = $rudi->getAttributes();

        $result = $this->import([
            ['Nama Lengkap' => 'Rudi Hartono Baru', 'ID Karyawan' => 'kry-01', 'Posisi Jabatan' => 'Kepala Gudang'],
            ['Nama Lengkap' => 'Ani Lestari', 'ID Karyawan' => 'KRY-02'],
            ['Nama Lengkap' => 'Ani Lagi', 'ID Karyawan' => 'KRY-02'],
            ['Nama Lengkap' => 'rudi hartono'],
            ['Nama Lengkap' => 'Dewi Anggraini', 'Dikenakan PTKP' => 'Tidak', 'Status PTKP' => 'TK/0', 'Nama Bank' => 'Bank Jatim'],
            ['Nama Lengkap' => 'Eko Prasetyo', 'Nama Bank' => 'bank jatim'],
        ]);

        $this->assertSame(3, $result['created']);
        $this->assertSame([], $result['errors']);
        $this->assertSame([
            'Row 2 (Rudi Hartono Baru): Already on file as KRY-01 Rudi Hartono; not imported.',
            'Row 4 (Ani Lagi): KRY-02 appears earlier in this file, at row 3; not imported.',
            'Row 5 (rudi hartono): Already on file as KRY-01 Rudi Hartono; not imported.',
        ], $result['duplicates']);
        $this->assertSame($before, $rudi->fresh()->getAttributes(), 'the employee on file stays as it was');

        $dewi = Employee::query()->where('name', 'Dewi Anggraini')->sole();
        $this->assertNotSame('', (string) $dewi->number, 'numbered from the series');
        $this->assertNull($dewi->tax_status, '"Dikenakan PTKP: Tidak" counts no allowance');
        $jatim = Bank::query()->where('name', 'Bank Jatim')->sole();
        $this->assertSame([$jatim->id, $jatim->id], [$dewi->bank_id, Employee::query()->where('name', 'Eko Prasetyo')->value('bank_id')], 'a bank not on the list is added once');
    }

    public function test_a_bad_cell_is_reported_with_its_row_and_nothing_of_that_row_is_kept(): void
    {
        $result = $this->import([
            ['Nama Lengkap' => 'Good Row', 'ID Karyawan' => 'E-1', 'Cabang' => 'Kantor Pusat'],
            ['Nama Lengkap' => '', 'ID Karyawan' => 'E-2'],
            ['Nama Lengkap' => 'Bad Salutation', 'Sapaan' => 'Dokter'],
            ['Nama Lengkap' => 'Bad Date', 'Tgl Masuk' => '31/02/2021'],
            ['Nama Lengkap' => 'Bad Ptkp', 'Status PTKP' => 'K/5'],
            ['Nama Lengkap' => 'Bad Month', 'Bulan Mulai Gajian' => '13'],
            ['Nama Lengkap' => 'Bad Year', 'Tahun Mulai Gajian' => '21'],
            ['Nama Lengkap' => 'Bad Amount', 'Penghasilan Sebelumnya' => '-5'],
            ['Nama Lengkap' => 'Long KTP', 'No. KTP' => str_repeat('9', 31)],
            ['Nama Lengkap' => 'Bad Status', 'Status Pekerja' => 'Magang'],
            ['Nama Lengkap' => 'Bad Email', 'Email' => 'not-an-email'],
        ]);

        $this->assertSame(1, $result['created']);
        $expected = [
            '"Nama Lengkap" is required',
            '"Dokter" in Sapaan is not a salutation',
            '"31/02/2021" in Tgl Masuk is not a date',
            '"K/5" in Status PTKP is not a PTKP status',
            '"13" in Bulan Mulai Gajian is not a month',
            '"21" in Tahun Mulai Gajian is not a year',
            '"-5" in Penghasilan Sebelumnya is not an amount',
            'No. KTP holds at most 30 characters',
            '"Magang" in Status Pekerja is not an employment status',
            '"not-an-email" in Email is not an email address',
        ];
        $this->assertCount(count($expected), $result['errors']);
        foreach ($expected as $i => $text) {
            $this->assertStringContainsString($text, $result['errors'][$i]);
        }
        $this->assertSame(['Good Row'], Employee::query()->pluck('name')->all());
        $this->assertSame($this->jakarta->id, Employee::query()->value('branch_id'), 'Kantor Pusat is the head office');
    }

    public function test_the_employees_screen_imports_and_its_notices_stay_until_closed(): void
    {
        Storage::fake('local');
        $this->import([]);
        $csv = implode(',', self::HEADINGS)."\n".',Rina Wijaya,,,,,,,,,KRY-09'."\n".',Rina Wijaya,,,,,,,,,KRY-09'."\n";

        Livewire::test(ListEmployees::class)
            ->assertActionVisible('template')
            ->callAction('import', data: ['file' => UploadedFile::fake()->createWithContent('karyawan.csv', $csv)]);

        $this->assertSame(1, Employee::query()->where('number', 'KRY-09')->count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'), 'the file is read once and not kept');

        // Every notice the import sent, each closed only by a click.
        app(NotificationMailbox::class)->flush();
        $inbox = new Notifications;
        $inbox->mount();
        $inbox->pullNotifications();
        $notices = $inbox->notifications->values();
        $this->assertSame(['1 added', '1 already on file, not imported'], $notices->map(fn (Notification $n) => $n->getTitle())->all());
        $this->assertStringContainsString('Row 3 (Rina Wijaya): KRY-09 appears earlier in this file, at row 2', (string) $notices[1]->getBody());
        $this->assertSame(['persistent', 'persistent'], $notices->map(fn (Notification $n) => $n->getDuration())->all());
        $this->assertSame('persistent', Notification::make()->getDuration(), 'every notification stays until closed');
    }
}
