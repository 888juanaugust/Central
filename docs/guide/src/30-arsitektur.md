# 30. Arsitektur

Bab ini menjelaskan bagaimana Central disusun: dari mana kerangkanya datang, di mana kode milik
Central sendiri tinggal, bagaimana modul dan layar didaftarkan, dan apa yang boleh serta tidak
boleh diubah. Bab ini ditujukan bagi pengembang yang mengambil alih sistem, tetapi juga bagi
pemilik yang ingin memahami mengapa sistem dibangun seperti ini.

## Dua lapisan: base dan lapisan klien

Central berdiri di atas **August ERP**, sebuah ERP standar dan modular untuk perusahaan dagang:
akuntansi, persediaan, pembelian, penjualan, kas dan bank, aset tetap, pajak dan laporan, lengkap
dengan shell workspace, registri modul, lapisan posting dan grup akses. Base ini **disalin sekali**
ke repositori Central, yaitu pada commit yang menambahkan `config/client.php`. Sejak itu base
tidak pernah di-merge lagi, dan repositori August ERP tidak pernah diubah dari sini. Isi
repositori sebelum commit tersebut adalah sistem lama Central, yang disimpan di riwayat Git hanya
sebagai rujukan.

Di atas base itu ada **lapisan klien**: semua yang ditambahkan Central tinggal di `app/Client`
dan didaftarkan di `config/client.php`. Prinsipnya sederhana: base tetap terbaca sebagai base,
dan Central hidup di lapisannya sendiri.

![Lapisan arsitektur Central: base August ERP dan lapisan klien](diagrams/arsitektur-lapisan.svg)

| Tempat | Isi |
|---|---|
| `config/client.php` | `modules` (modul Central), `screens` (enum kunci layar Central), `features` (modul opsional saat instalasi), `names` (nama untuk staf dan pelanggan), `staff` (aturan domain email), `theme` (warna dan logo panel) |
| `app/Client/Modules/` | Kelas modul yang mewarisi `App\Modules\BaseModule`: layar, alias morph, kaitan ke lapisan posting, seeder bawaan, perintah dan jadwal |
| `app/Client/Screens/` | `CentralScreen`, enum berbasis string yang mengimplementasikan `App\Domain\Access\ScreenKey`, nilainya diawali `client__` |
| `app/Client/Filament/Resources`, `app/Client/Filament/Pages` | Layar Central di panel staf; resource mewarisi `ErpResource` atau `MasterResource`, halaman mewarisi `ErpPage` |
| `app/Client/Portal/` | Panel portal pembeli: `PortalPanelProvider`, resource, halaman, widget, middleware dan logika domainnya |
| `app/Client/Site/`, `app/Client/routes/site.php` | Situs publik: controller, middleware bahasa dan kebijakan konten, salinan teks (`Copy`) |
| `app/Client/Domain/` | Logika bisnis Central: harga, reservasi stok, persetujuan pesanan, klaim, penagihan, gudang, operasi |
| `app/Client/Models/`, `app/Client/Seeders/` | Model dan seeder Central (grup akses, cabang, seri dokumen, jenis pelanggan, pengguna sistem) |
| `app/Client/database/migrations/` | Migrasi Central, dijalankan bersama migrasi base; diberi tanggal setelah migrasi base yang menjadi dasarnya |
| `app/Client/config/` | Konfigurasi Central yang digabung oleh service provider: `pricelist`, `claims`, `portal`, `site`, `orders`, `stock`, `ops` |
| `app/Client/lang/` | Tempat string Central yang menimpa string base (dimuat oleh `AppServiceProvider`) |
| `app/Client/ClientServiceProvider.php` | Boot paling akhir: binding yang mengganti layanan base, panel kedua, rute situs |
| `tests/Feature/Client/` | Pengujian milik Central |

### Service provider klien

`ClientServiceProvider` terdaftar paling akhir di `bootstrap/providers.php`, sehingga bisa
menimpa apa pun yang didaftarkan base. Yang dilakukannya:

- menggabungkan berkas konfigurasi di `app/Client/config/` ke kunci `pricelist`, `claims`,
  `portal`, `site`, `orders`, `stock` dan `ops`;
- mendaftarkan panel portal pembeli (`PortalPanelProvider`);
- mengikat seam harga base `App\Domain\Sales\Contracts\Prices` ke `CentralPrices`, dan seam umur
  piutang `App\Domain\Sales\Contracts\AgingDate` ke `AcceptanceAging` (faktur menua sejak pesanannya
  disetujui);
- menyediakan pengirim WhatsApp untuk peringatan (`NullSender` selama penyedia belum dipilih);
- mendefinisikan kanal log keamanan (`storage/logs/security.log`, satu baris JSON per peristiwa
  masuk) dan berlangganan peristiwa autentikasi lewat `RecordsAuthEvents`;
- mendaftarkan rute situs publik setelah aplikasi selesai boot (lihat bagian situs publik di bawah).

> **Aturan:** Berkas base hanya diubah di tempat yang tidak terjangkau lapisan klien, dan
> perubahan itu disebutkan dalam spesifikasi sub-proyek yang bersangkutan. Tempat yang memang
> disediakan untuk itu: `config/auth.php` (guard kedua), `app/Filament/Modul.php` (grup baru),
> `App\Domain\Numbering\TransactionType` dan `PatternToken` (jenis dokumen baru, token cabang),
> `App\Domain\Printing\Printable` (dokumen cetak baru), dan `App\Domain\Pengaturan\PreferensiKey`
> (sakelar modul Central). Selebihnya ditimpa dari lapisan klien, tidak ditambal di tempat.

Setiap spesifikasi di `docs/superpowers/specs/` memuat bagian "Base edits" yang mencatat perubahan
base yang benar-benar dilakukan. Ringkasnya:

| Sub-proyek | Perubahan base yang tercatat |
|---|---|
| Cabang dan alur pesanan | Token cabang di `PatternToken`, `NumberPattern`, `NumberGenerator` dan pemanggilnya; kode dan koordinat di form Cabang |
| Daftar harga | Seam `Prices` dan `ListPrices` (baru), binding di `AppServiceProvider`, `SalesLinesTab` dan `SellingPriceGuard` membaca seam |
| Portal pembeli | Guard `customer`, provider dan broker kata sandi di `config/auth.php`; input tema portal di `vite.config.js` |
| Peran dan jam penerimaan | Seam `AgingDate` dan `InvoiceDateAging`; `CreditCheck`, laporan umur piutang dan kolom umur faktur membaca seam |
| Cetakan dan notifikasi | `PrintController` dan `PdfRenderer` memakai template layout; entri `invoice_exchange` di `Printable`; notifikasi basis data di `AdminPanelProvider`; `CalendarFeed::extend()` |
| Tim biru | `Auditor::log()` mendapat parameter `?int $userId` opsional |
| Halaman depan | `AdminPanelProvider::brandName()` membaca `config('client.names.staff')` lebih dulu |

Terjemahan Indonesia untuk string Central saat ini berada di `lang/id.json`, karena penjaga
terjemahan membaca berkas itu.

## Tiga permukaan, dua panel

Central melayani tiga jenis pengguna dari satu set pembukuan.

| Permukaan | Alamat | Autentikasi | Untuk siapa | Dibangun oleh |
|---|---|---|---|---|
| Panel staf | `/admin` | guard `web`, tabel `users` | staf, sesuai peran | `App\Providers\Filament\AdminPanelProvider` |
| Portal pembeli | `/portal` | guard `customer`, tabel `customer_users` | pelanggan yang diundang | `App\Client\Portal\PortalPanelProvider` |
| Situs publik | `/`, `/tentang-kami`, dan seterusnya | tanpa login | siapa saja, diindeks mesin pencari | `app/Client/routes/site.php` |

### Panel staf

Panel `admin` adalah panel bawaan. Ia menemukan resource dan halaman di `app/Filament` (base) dan
di `app/Client/Filament` (Central). Panel ini menyediakan faktor kedua lewat aplikasi
autentikator (TOTP, dengan kode pemulihan), notifikasi basis data yang ditanyakan setiap 60 detik (dibuka dari menu pengguna), dan rute cetak
`/admin/print/{alias}/{id}` yang hanya terbuka dari tautan bertanda tangan. Middleware persisten
`EndInactiveSessions` dan `SetLocale` berjalan di setiap permintaan, sedangkan `Authenticate`,
`EnforceAccessWindow` dan `RequirePasswordChange` menjaga halaman yang membutuhkan login.

### Portal pembeli

Portal adalah panel Filament kedua dengan ID `portal`, path `portal`, guard `customer` dan broker
kata sandi `customer_users`. Resource-nya (katalog, pesanan, faktur), halaman (beranda, keranjang,
profil) dan widget (pesan ulang pesanan terakhir, faktur terbuka, pesanan terakhir) berada di
`app/Client/Portal/Filament`. Di atas setiap halaman, sebuah render hook menampilkan strip kredit:
sisa plafon, utang, nilai pesanan berjalan, dan spanduk umur piutang bila berlaku. Dokumen pembeli
(pesanan, surat jalan, faktur) diunduh sebagai PDF dari rute `/portal/document/{alias}/{id}` yang
juga wajib bertanda tangan. Portal menulis pesanan atas nama pengguna sistem "Portal" yang
di-seed, dengan login pembeli tercatat pada pesanan.

Portal dibangun dari token dan tipografi yang sama dengan panel staf, tetapi bukan workspace:
menu kiri, pita biru tua dan lembar halamannya digambar di atas tata letak bawaan Filament
(`resources/css/filament/portal/theme.css`), tanpa tab. Menunya datar dan hanya berisi halaman
milik pembeli.

### Situs publik

Rute situs ada di `app/Client/routes/site.php` dan semuanya memakai controller, bukan closure,
agar bisa di-cache di produksi.

| Rute | Halaman |
|---|---|
| `/` | Beranda |
| `/tentang-kami` | Tentang kami |
| `/mitra` | Mitra |
| `/rencana-pengembangan` | Rencana pengembangan |
| `/kontak` | Kontak, dengan semua cabang |
| `/kebijakan-privasi` | Kebijakan Privasi (selalu berbahasa Indonesia) |
| `/syarat-penjualan` | Syarat penjualan (selalu berbahasa Indonesia) |
| `/masuk` | Pilihan masuk: staf atau pembeli |
| `/bahasa/{code}` | Mengganti bahasa lewat cookie `bahasa` |
| `/robots.txt`, `/sitemap.xml` | Robots dan peta situs, sebagai rute |

Grup rute situs memakai middleware `web`, `SiteLocale` dan `SiteContentSecurityPolicy`. Situs
tidak pernah menampilkan harga.

> **Perhatian:** Base mengarahkan `/` ke `/admin` dengan `Route::redirect` di `routes/web.php`.
> `ClientServiceProvider` membuang rute itu sebelum menambahkan rute situs, karena matcher yang
> di-cache oleh `php artisan optimize` mengambil rute pertama yang cocok. Ketika rute sudah
> di-cache, provider tidak mendaftarkan ulang apa pun: cache sudah memuat rute situs. Akibatnya,
> setiap perubahan rute baru berlaku setelah cache rute dibangun ulang; `deploy/deploy.sh`
> menghapus `bootstrap/cache/routes-*.php` lalu menjalankan `php artisan optimize` di setiap rilis.

## Registri modul

Setiap modul adalah kelas yang mengimplementasikan `App\Modules\Module`. Kontraknya:

| Metode | Arti |
|---|---|
| `key()` | Kunci modul, misalnya `fixed-assets` atau `central-orders` |
| `feature()` | Preferensi Features yang menyalakan modul, atau `null` bila selalu menyala |
| `menuKeys()` | Daftar kunci layar yang dimiliki modul |
| `featureForKey()` | Preferensi khusus untuk satu layar, bila berbeda dari modulnya |
| `morphMap()` | Alias morph untuk kolom polimorfik (log audit, tabel posting) |
| `boot(ModuleContext)` | Penulis ledger, blocker, rantai pemenuhan, jenis persetujuan |
| `defaultSeeders()` | Seeder bawaan yang dijalankan saat instalasi dan `db:seed` |
| `commands()` | Perintah Artisan milik modul |
| `schedule(Schedule)` | Jadwal milik modul |

`ModuleRegistry` menggabungkan daftar di `config/modules.php` (modul base) dengan
`config/client.php` (modul Central) dan menjawab modul mana yang menyala. `AppServiceProvider`
lalu:

1. memasang morph map gabungan dari **semua** modul, menyala maupun mati, agar baris ledger dan
   log milik modul yang dimatikan tetap terbaca;
2. memanggil `boot()` setiap modul dengan `ModuleContext` yang berisi layanan posting
   (`PostingService`), penjaga dokumen (`DocumentGuard`), layanan pemenuhan, registri menu dan
   mesin persetujuan;
3. mendaftarkan perintah semua modul (basis data mungkin belum ada ketika perintah boot);
4. menambahkan jadwal setiap modul dengan syarat modul itu sedang menyala.

`ErpResource` dan `ErpPage` menolak dan menyembunyikan layar milik modul yang mati.

### Modul base

| Kunci | Sakelar (Preferensi → Features) | Status di Central |
|---|---|---|
| `settings`, `company`, `general-ledger`, `cash-bank`, `sales`, `purchasing`, `inventory`, `reports` | selalu menyala | menyala |
| `approval` | Transaction approval | menyala |
| `budgets` | Budgets and targets | menyala |
| `fixed-assets` | Fixed assets | menyala |
| `tax` | Tax | menyala |
| `sales-extras` | Sales extras (check-in, komisi, target) | menyala (`config/client.php`) |
| `payroll` | Payroll entries and salary components | mati |
| `departments` | Departments | mati |
| `projects` | Projects | mati |

Status awal dipasang oleh `erp:install` dari opsi `--enable` dan `--disable`, atau dari
`config('client.features')` bila opsi itu tidak diberikan. Layar Cabang mengikuti preferensi
Multiple branches (menyala di Central, yang memiliki beberapa cabang) dan layar Mata Uang mengikuti
Multiple currencies (mati, Central memakai satu mata uang).

### Modul Central

Kesepuluh modul Central selalu menyala (tidak punya sakelar) dan terdaftar di
`config/client.php` dengan urutan berikut.

| Kelas | Kunci | Layar | Yang dipasang di `boot()` | Seeder, perintah |
|---|---|---|---|---|
| `OrdersModule` | `central-orders` | Tim Pelanggan, Persetujuan Pesanan, Pantauan Pengiriman | Jenis persetujuan `SeatApproval`; penulis ledger reservasi pada posting dan pemulihannya saat unpost; penolakan login di luar domain staf; larangan menghapus grup peran; tanda kalender | `BranchSeeder`, `DocumentSeriesSeeder`, `CentralGroupSeeder`, `PreferenceSeeder`; `central:reshape-groups`, `central:delivery-watch`, `central:import-staff`, `central:staff-domain` |
| `PriceListModule` | `central-price-list` | Daftar Harga, Harga Pelanggan | (tidak ada) | (tidak ada) |
| `CustomersModule` | `central-customers` | Jenis Pelanggan | Penyalinan syarat jenis pelanggan saat pelanggan disimpan, dengan audit; ulang tahun di kalender | `CustomerTypeSeeder`; `central:birthdays` |
| `ClaimsModule` | `central-claims` | Klaim Pelunasan, Klaim Biaya, Klaim Retur | (tidak ada) | (tidak ada) |
| `CollectionsModule` | `central-collections` | Penagihan | (tidak ada) | `central:debt-notices` |
| `WarehouseModule` | `central-warehouse` | Pemenuhan, Akun Gudang, Umur Stok, Analisis Produk, Lembar Hitung, Barang Rusak | Satu gudang satu akun aktif; lembar hitung di kalender | `PrintLayoutSeeder`, `SystemUserSeeder`, `ScrapWarehouseSeeder`; `central:opname-sheets`, `central:count-reminders` |
| `PortalModule` | `central-portal` | Akun Pembeli | (panel didaftarkan oleh service provider) | `PortalUserSeeder`; `central:prune-carts` |
| `SiteModule` | `central-site` | Situs web, Gambar Situs | (rute didaftarkan oleh service provider) | (tidak ada) |
| `OpsModule` | `central-ops` | Operasi, Kesiapan Peluncuran | (tidak ada) | `central:backup`, `central:backup-key`, `central:restore`, `central:health`, `central:integrity`, `central:security-watch`, `central:launch-check` |
| `BooksModule` | `central-books` | Tutup Buku Tahunan | Bulan di dalam tahun buku yang ditutup tidak bisa dibuka; akhir tahun di kalender | `central:books-reminder` |

Jadwal setiap modul tercantum di Lampiran B.

## Kunci layar

Setiap layar punya **kunci** yang stabil. Kunci ini adalah kunci hak akses di matriks grup, kunci
nama layar di berkas bahasa, dan dasar slug URL-nya. Karena tersimpan di tabel hak akses, nilai
kunci **tidak pernah diubah** setelah dipakai.

- `App\Domain\Access\MenuKey` adalah enum layar base. Nilainya berbentuk `grup__nama`, misalnya
  `customer__sales-order` untuk Pesanan Penjualan.
- `App\Client\Screens\CentralScreen` adalah enum layar Central. Semua nilainya diawali
  `client__`, misalnya `client__order-approvals`. Enum ini didaftarkan di `config/client.php`
  bagian `screens`.

Keduanya mengimplementasikan `ScreenKey` dan menjawab `modul()` (grup menu tempat layar berada),
`sort()` (urutan di menu), `kind()` (jenis layar), `label()` (nama), `isReplicated()` dan
`slug()`. Tujuh layar base tercatat dengan `isReplicated() = false`: layanan vendor dari menu
standar yang sengaja tidak direproduksi (toko add-on, program pembiayaan, tiga layanan perbankan
dan pembayaran elektronik, tautan e-commerce, dan analisis AI). Layar seperti itu tidak punya hak
akses dan tidak tampil.

### Sepuluh grup menu

Grup menu adalah enum `App\Filament\Modul`, dengan urutan tetap:

| Urutan | Kunci | Nama Indonesia |
|---|---|---|
| 1 | `company` | Perusahaan |
| 2 | `general-ledger` | Buku Besar |
| 3 | `cash-bank` | Kas & Bank |
| 4 | `sales` | Penjualan |
| 5 | `purchasing` | Pembelian |
| 6 | `inventory` | Persediaan |
| 7 | `fixed-assets` | Aset Tetap |
| 8 | `tax` | Pajak |
| 9 | `reports` | Laporan |
| 10 | `settings` | Pengaturan |

Sebuah modul boleh memiliki layar di beberapa grup. `WarehouseModule`, misalnya, memiliki
Analisis Produk di grup Laporan dan layar lainnya di grup Persediaan. Daftar lengkap layar per
grup ada di Lampiran C.

### Jenis layar

`ScreenKind` menentukan pengelompokan ubin di layar sebuah modul. Kelompoknya berurutan `Work`,
`Setup`, lalu `Tool`, masing-masing di bawah judulnya. Warna ikon ubin tidak menandai jenis: setiap
layar punya warnanya sendiri, sama bagi semua pengguna (`App\Filament\Shell\Hue`).

| Jenis | Arti | Contoh |
|---|---|---|
| `Setup` | Master dan pengaturan | Pelanggan, Barang & Jasa, Tim Pelanggan |
| `Work` | Transaksi dan proses | Pesanan Penjualan, Persetujuan Pesanan, Lembar Hitung |
| `Tool` | Pertanyaan, alat dan laporan | Barang per Gudang, Umur Stok, Operasi |

## Shell workspace

Halaman beranda panel staf adalah `App\Filament\Pages\Workspace`. Sidebar Filament dimatikan
(`->navigation(false)`); sebagai gantinya:

- **menu modul** di kiri menyebut nama setiap grup menu yang berisi layar bagi pengguna, dengan
  Pengaturan di kaki menu. Menu bisa diciutkan menjadi ikon (diingat per peramban) dan menjadi laci
  di bawah 1024 piksel;
- **bilah atas** di atas pita biru tua memuat jejak (Dashboard, modul, layar), pencarian, lonceng
  persetujuan, nama pengguna dan menu pengguna;
- di bawahnya, satu lembar berisi **deretan tab**, dan setiap layar dibuka sebagai **tab hidup** di
  bingkainya sendiri (iframe);
- **layar sebuah modul** tampil di lembar itu, di atas bingkai yang tetap terpasang, sehingga isian di
  tab tidak hilang. Ubinnya dibangun oleh `App\Filament\Shell\Menu`: satu untuk setiap layar yang
  terdaftar, modulnya menyala, dan boleh dilihat pengguna.

### Dashboard

Tab pertama yang tersemat adalah `App\Filament\Pages\Dashboard`:

- pencarian layar dan data. `App\Filament\Shell\ScreenSearch` membungkus pencarian global Filament,
  sehingga kotak di bilah atas memberi hasil yang sama;
- pintasan per peran, dari `config/client.php` (`shell.shortcuts`);
- angka perusahaan (`CompanyPulse`);
- kolom **Menunggu Anda**. Base mendaftarkan persetujuan ke `WaitingRegistry`; modul Central
  mendaftarkan otorisasi, klaim untuk diverifikasi, pesanan yang perlu disiapkan, dan blok faktur
  lewat jatuh tempo (`app/Client/Shell`). Setiap bagian memakai ulang kueri layarnya, dan Dashboard
  tidak menulis apa pun.

Layar tidak perlu kode khusus untuk hidup di tab. `resources/js/shell/bridge.js` menyembunyikan
krom panel di dalam bingkai, membuka tautan ke layar lain sebagai tab baru, dan melaporkan judul
tab. Halaman yang dibuka langsung (bukan dari workspace) akan dibuka kembali di dalam workspace,
kecuali pengguna masih harus mengganti kata sandi atau memasang faktor kedua.

Tab form berdiri di sisi kiri sebagai ikon. Nama tab base punya ikonnya di
`App\Filament\Support\SideTabIcons`; tab milik Central menetapkan `->icon()` sendiri, dan
`ShellMenuTest` gagal bila ada tab tanpa ikon. Satu-satunya animasi JavaScript adalah GSAP Flip
pada strip tab (`resources/js/workspace-motion.js`, dibundel oleh Vite). `npm run smoke:shell`
menguji shell di Chromium.

Panel juga punya **notifikasi** (basis data, dibuka dari menu pengguna): pengingat modul seperti pantauan pengiriman,
lembar hitung yang jatuh tempo, ulang tahun dan bulan yang harus ditutup masuk ke sana dan ke
email. Modul dapat menambahkan jenis peristiwanya sendiri ke Kalender lewat `CalendarFeed::extend()`.

## Bahasa

Produk berbicara bahasa Inggris dan Indonesia.

- **Bahasa perusahaan** diatur di Preferensi → Other → Language (`erp:install --locale=id`).
  Setiap pengguna boleh memilih bahasanya sendiri di profil; `SetLocale` menerapkannya ke aplikasi
  dan Carbon di setiap permintaan panel.
- Apa pun yang dikirim ke pelanggan (email faktur pajak dan PDF-nya, pemberitahuan umur piutang)
  memakai bahasa perusahaan melalui `Locales::using()`.
- **Kunci terjemahan adalah teks Inggris.** Tidak ada `lang/en.json`; `lang/id.json` berisi
  terjemahan Indonesia. Kunci berkelompok ada di `lang/{en,id}/{menu,fields,status}.php`.
- Setiap teks UI melewati `__()`, dan setiap field, kolom, entri dan filter mendapat
  `->label(__('…'))` eksplisit, karena label bawaan Filament dibuat dari nama kolom dan tidak
  diterjemahkan.
- Angka dan tanggal mengikuti konvensi Indonesia melalui `App\Domain\Shared\Format`:
  `Rp 18.450.000`, `17 Okt 2026` di tabel, `17/10/2026` di input. Pemisah dan urutan tanggal
  adalah preferensi tersendiri.
- Identifier kode berbahasa Inggris. Istilah Indonesia tanpa padanan sehari-hari (`giro`,
  `faktur pajak`, `NPWP`, `NITKU`, `surat jalan`, `cabang`, `gudang`, `dus`, `karton`) dibiarkan.
- Teks situs publik disimpan sebagai pasangan `['id' => …, 'en' => …]`; sebuah pengujian
  menggagalkan build bila salah satu sisi kosong. Dua halaman hukum tetap berbahasa Indonesia apa
  pun pilihan pengunjung.

Penjaga bahasa ada di pengujian: `TranslationGuardTest` menolak teks literal yang belum dibungkus
`__()`, dan `IndonesianTranslationTest` menolak kunci tanpa terjemahan Indonesia, field tanpa
label, serta teks Inggris di layar yang dirender dalam bahasa Indonesia. Alat bantunya dibahas di
bab 33.

## Desain

Sistem visual adalah `docs/design/DESIGN.md`. Tokennya diterapkan di
`resources/css/filament/admin/theme.css` (portal: `resources/css/filament/portal/theme.css`),
dan pengaturan panel di `AdminPanelProvider`.

- Komponen memakai token (`--ae-canvas`, `--ae-surface`, `--ae-ink`, `--ae-accent` dan
  seterusnya), tidak pernah kode warna mentah.
- Huruf **Geist** di-host sendiri: paket npm `@fontsource-variable/geist` dan
  `@fontsource-variable/geist-mono`, dimuat dengan `LocalFontProvider`. Tidak ada huruf atau aset
  yang dimuat dari pihak ketiga.
- Tema terang adalah bawaan; setiap pengguna memilih Light, Dark atau System di menu pengguna.
  Token gelap ada di bawah `.dark`. Cetakan selalu putih.
- Gerak memakai skala token di `theme.css` dan menghormati `prefers-reduced-motion`.
- Warna panel dapat ditimpa lewat `config/client.php` bagian `theme.colors`; logo perusahaan dan
  pasangan gelapnya adalah `theme.logo` dan `theme.logo_dark` (berkas di bawah `public/`).

> **Aturan:** Pekerjaan UI memakai skill desain di `.claude/skills/`, tetapi `CLAUDE.md` menang
> atas skill mana pun: token dari DESIGN.md, hanya Geist, tidak ada yang dimuat dari pihak ketiga,
> kedua tema diperiksa, setiap string melalui `__()`, dan kebijakan keamanan konten dipatuhi.
> GSAP hanya ditambahkan bila CSS tidak mampu, dan hanya sebagai dependensi npm yang dibundel Vite.

## Dua nama, satu sistem

| Siapa | Melihat nama | Sumber |
|---|---|---|
| Staf (panel, tab, email untuk staf) | **Central** | `config('client.names.staff')`, env `STAFF_NAME` |
| Pelanggan (situs publik, portal, email untuk pelanggan) | **Javaindo** | `Copy::shortName()`: nama pendek di layar Situs web, jika kosong `config('client.names.customer')`, env `CUSTOMER_NAME` |
| Dokumen cetak, halaman hukum, halaman tentang kami | nama badan hukum | Preferensi (identitas perusahaan) |

`AdminPanelProvider::brandName()` membaca nama staf lebih dulu, lalu nama perusahaan di
Preferensi, lalu nama aplikasi. Menu portal menampilkan `Copy::shortName()`; judul
tab perambannya menambahkan kata "Portal Pelanggan".

## Apa yang diubah, di mana

| Kebutuhan | Tempatnya |
|---|---|
| Layar baru untuk Central | Kasus baru di `CentralScreen` (dengan `modul()`, `sort()`, `kind()`, `label()`), resource atau page di `app/Client/Filament`, dimiliki oleh modul Central |
| Perilaku baru pada dokumen base | Kaitan di `boot()` modul Central melalui `ModuleContext` (penulis ledger, blocker, jenis persetujuan), atau event model |
| Mengganti layanan base | Binding di `ClientServiceProvider::register()` |
| Tabel baru | Migrasi di `app/Client/database/migrations/`, bertanggal setelah migrasi base yang menjadi dasarnya |
| Data awal | Seeder di `app/Client/Seeders/`, dikembalikan oleh `defaultSeeders()` modulnya |
| Teks UI | `__('Teks Inggris')` dan terjemahannya di `lang/id.json` |
| Pengaturan khusus Central | `config/client.php` atau `app/Client/config/*.php` |
| Jenis dokumen bernomor, dokumen cetak, sakelar modul, guard | Berkas base yang disebut di atas, dicatat dalam spesifikasi |

> **Aturan:** Sebelum menulis kode baru, periksa daftar "Reuse before port" di `CLAUDE.md`. Base
> sudah memiliki grup akses dan pemisahan tugas, cek kredit, giro, uang muka, rantai penjualan dan
> pembelian, stok opname dan transfer, aset tetap, ekspor Coretax, rekonsiliasi bank, periode,
> katalog laporan, cetak PDF dan impor master. Central mengonfigurasi semuanya, bukan membangun
> ulang.
