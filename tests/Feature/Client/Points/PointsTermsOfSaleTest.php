<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Points\PointSettings;
use App\Models\User;
use Tests\TestCase;

/** The terms of sale on the public site: customer points show there once the Owner has switched them on or planned the day, in the numbers of the settings. */
class PointsTermsOfSaleTest extends TestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 09:00');
        $this->owner = $this->actingAsAdmin();
    }

    public function test_nothing_shows_before_points_are_switched_on(): void
    {
        $this->get('/syarat-penjualan')->assertOk()->assertSee('16. Hubungi kami')->assertDontSee('Poin pelanggan');

        $this->points(['enabled' => false]);
        $this->get('/syarat-penjualan')->assertOk()->assertSee('16. Hubungi kami')->assertDontSee('Poin pelanggan');
    }

    public function test_the_section_says_what_the_settings_say(): void
    {
        $this->points(['return_percent' => 150, 'months' => 18]);

        $this->get('/syarat-penjualan')->assertOk()
            ->assertSeeInOrder(['14. Pengaduan', '15. Hukum yang berlaku', '16. Poin pelanggan', '17. Hubungi kami'])
            ->assertSee('Sejak 10 Januari 2027: 1 poin diberikan untuk setiap Rp 100.000 nilai barang, 1 poin mengurangi Rp 1.000 dari jumlah yang dibayar, poin berlaku 18 bulan sejak hari didapat, dan pengembalian barang dalam keadaan baik mengambil kembali 150% dari poin yang didapat dari barang itu.')
            ->assertSee('pada faktur bertanggal 10 Januari 2027 atau sesudahnya')
            ->assertSee('bagian faktur yang dibayar dengan poin, dipotong saat pelunasan, atau dihapuskan')
            ->assertSee('Faktur yang lunas selama poin tidak aktif juga tidak menghasilkan poin.');
    }

    /** Section 13 goes by the day an order is confirmed; points go by the days of the documents, as InvoicePoints and OrderPoints read the settings. */
    public function test_the_section_names_the_day_each_rule_goes_by(): void
    {
        $this->points([]);

        $this->get('/syarat-penjualan')->assertOk()->assertSee('13. Perubahan syarat')
            ->assertSee('Atas poin tidak berlaku versi syarat pada saat pesanan dikonfirmasi (bagian 13), melainkan ketentuan pada tanggal faktur untuk jumlah poin yang didapat, pada hari faktur itu lunas untuk masa berlakunya, pada hari poin ditukar untuk nilainya, dan pada tanggal pengembalian barang untuk poin yang diambil kembali.')
            ->assertSee('Perubahan berlaku sejak tanggal mulainya dan tidak mengubah masa berlaku poin yang didapat sebelum tanggal itu.')
            ->assertDontSee('ketentuan poin mengikuti bagian 13');
    }

    public function test_a_planned_change_is_announced_with_its_day(): void
    {
        $this->points(['starts_on' => '2027-02-01', 'return_percent' => 0]);
        $this->get('/syarat-penjualan')->assertOk()
            ->assertSee('Mulai 1 Februari 2027: 1 poin diberikan untuk setiap Rp 100.000')
            ->assertSee('dan pengembalian barang tidak mengurangi poin yang sudah didapat.')
            ->assertSee('pada faktur bertanggal 1 Februari 2027 atau sesudahnya')
            ->assertDontSee('Sejak ');

        $this->travelTo('2027-02-05 09:00');
        $this->points(['starts_on' => '2027-06-01', 'enabled' => false]);
        $this->get('/syarat-penjualan')->assertOk()
            ->assertSee('Sejak 1 Februari 2027: 1 poin')
            ->assertSee('Mulai 1 Juni 2027, poin tidak lagi diberikan dan tidak dapat ditukar.');

        $this->travelTo('2027-06-01 09:00');
        app()->forgetInstance(PointSettings::class);
        $this->get('/syarat-penjualan')->assertOk()->assertSee('16. Hubungi kami')->assertDontSee('Poin pelanggan');
    }

    /** @param  array<string, mixed>  $terms */
    private function points(array $terms): void
    {
        app(PointSettings::class)->save($terms + ['starts_on' => '2027-01-10', 'enabled' => true, 'purchase_per_point' => 100_000, 'value_per_point' => 1_000, 'return_percent' => 100, 'months' => 12], $this->owner);
        app()->forgetInstance(PointSettings::class);
    }
}
