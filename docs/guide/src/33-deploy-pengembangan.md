# 33. Deploy dan pengembangan

Bab ini adalah panduan kerja bagi orang yang memasang, memperbarui dan mengembangkan Central.
Runbook resminya adalah `docs/DEPLOY.md` (server) dan `docs/BLUE-TEAM.md` (pertahanannya); kit di
`deploy/` mengerjakan bagian mekanisnya. Bila panduan ini dan berkas-berkas itu berbeda, berkas di
repositorilah yang benar.

## Tata letak server

Central berjalan di **satu VPS** di Jakarta, Ubuntu 24.04. Kode ada di `/srv/central` dan berjalan
sebagai pengguna `central`.

| Komponen | Peran | Berkas di kit |
|---|---|---|
| Caddy 2 | TLS (sertifikat diperoleh dan diperbarui sendiri), file statis, `php_fastcgi` ke PHP-FPM; `www.` dialihkan permanen ke domain tanpa `www`; situs `monitor.<domain>` untuk Grafana | `deploy/Caddyfile`, dipasang oleh `deploy/caddy.sh` |
| PHP-FPM 8.4 | Aplikasi Laravel, dengan ekstensi `pgsql`, `redis`, `mbstring`, `xml`, `zip`, `gd`, `intl`, `curl`, `bcmath` | dipasang oleh `provision.sh` |
| PostgreSQL 16 | Basis data `central` milik peran `central`, hanya mendengarkan di loopback | dipasang oleh `provision.sh` |
| Redis 7 | Antrean, cache, kunci scheduler dan penahan peringatan; `maxmemory 512mb`, `noeviction` (antrean gagal dengan jelas, bukan kehilangan job), hanya loopback | dipasang oleh `provision.sh` |
| Supervisor | Dua proses `queue:work redis` sebagai `central`, dimulai ulang oleh `queue:restart` di setiap deploy | `deploy/supervisor/central-worker.conf` |
| Cron `central` | `* * * * * cd /srv/central && php artisan schedule:run` | ditulis oleh `provision.sh` |
| Logrotate | Rotasi log aplikasi | `deploy/logrotate/central` |
| Node 22 | Hanya untuk build aset Vite | dipasang oleh `provision.sh` |
| Tumpukan pemantauan | Grafana, Loki, Prometheus, Alloy dan tiga exporter di Docker, hanya loopback | `deploy/monitoring/` |

Firewall (`ufw`) hanya membuka SSH, 80 dan 443 (di belakang Cloudflare, 80 dan 443 hanya untuk
Cloudflare). Antrean membawa batch pembiayaan ulang, email
faktur pajak dan undangan, pemberitahuan utang, serta cadangan yang diminta dari layar Operasi;
setiap job aman dijalankan dua kali.

## Instalasi pertama

Urutannya, masing-masing sekali, dan setiap langkah aman diulang:

1. **Siapkan server**, sebagai root: `bash deploy/provision.sh <domain>`. Skrip membuat pengguna
   `central`, firewall, paket, peran dan basis data PostgreSQL (kata sandinya ditanyakan dan
   disimpan untuk `.env`), konfigurasi Redis, Caddyfile, logrotate, worker supervisor dan baris
   cron. Ia berhenti sebelum hal yang tidak bisa diputuskannya.
2. **Klon repositori** sebagai `central` ke `/srv/central`.
3. **Build pertama**: `bash deploy/deploy.sh --first` menjalankan `composer install --no-dev`,
   `npm ci && npm run build`, menyalin `.env.example` ke `.env` dan membuat `APP_KEY`.
4. **Isi `.env`** (tabel di bawah).
5. **Pasang aplikasi**:

```bash
cd /srv/central
php artisan erp:install --no-interaction --company="<nama badan hukum>" --currency=IDR \
  --admin-email=<email-owner>          # tanpa --admin-password: kata sandi dibuat dan dicetak sekali
php artisan storage:link               # gambar situs publik
php artisan optimize && php artisan filament:optimize
sudo chown -R central:www-data storage bootstrap/cache && sudo chmod -R 775 storage bootstrap/cache
sudo systemctl reload caddy            # setelah record A domain mengarah ke <alamat-server>
```

6. **Aturan domain staf**: isi `STAFF_EMAIL_DOMAIN`, jalankan `php artisan config:cache`, lalu
   `php artisan central:staff-domain` untuk melihat login di luar domain dan `--apply` untuk
   menonaktifkannya. Buat dulu administrator Owner dengan alamat domain perusahaan.
7. **Login staf massal**: tulis CSV di server dengan header `email,role,name,branches`
   (`password` opsional sebagai kolom kelima), lalu jalankan
   `php artisan central:import-staff staf.csv --dry-run`, kemudian tanpa `--dry-run`. Serahkan
   kata sandi secara pribadi dan hapus CSV-nya.
8. **Faktor kedua**: setelah administrator memilih kata sandi, nyalakan Preferensi → Restrictions
   → Administrator masuk dengan faktor kedua.
9. **Pengerasan**: taruh kunci publik Anda di `/home/central/.ssh/authorized_keys`, masuk sebagai
   `central` dengan kunci itu, lalu jalankan `sudo bash deploy/harden.sh <domain> <monitor-user>` dan
   masuk dari jendela kedua ketika diminta (bab 32). Setelah itu pasang tumpukan pemantauan
   (`docs/BLUE-TEAM.md`, bagian 3).
10. **Kesiapan**: `php artisan central:launch-check`, ulangi sampai keluar dengan 0.

### Pengaturan .env di produksi

Hanya nama kuncinya yang dicatat di sini; nilainya tidak pernah ditulis di dokumen.

| Kunci | Nilai | Alasan |
|---|---|---|
| `APP_ENV` | `production` | `erp:install --fresh` ditolak; kata sandi diperiksa terhadap daftar kebocoran |
| `APP_DEBUG` | `false` | Halaman debug memperlihatkan kode dan pengaturan |
| `APP_URL` | `https://<domain>` | Tautan cetak bertanda tangan dan tautan di email |
| `APP_KEY` | dibuat sekali | Mengenkripsi data pribadi dan rahasia faktor kedua; simpan salinan di luar server |
| `SESSION_SECURE_COOKIE` | `true` | Cookie sesi hanya lewat HTTPS |
| `TRUSTED_PROXIES` | alamat loopback | Caddy di server yang sama; salah isi membuat tautan bertanda tangan gagal. Tetap sama di belakang Cloudflare |
| `DB_*` | basis data dan peran `central` | |
| `QUEUE_CONNECTION`, `CACHE_STORE` | `redis` | Kunci scheduler, antrean dan penahan peringatan |
| `MAIL_*` | SMTP perusahaan | Undangan, faktur pajak, pemberitahuan umur piutang, peringatan |
| `LOG_CHANNEL` | `daily` | 14 hari log aplikasi |
| `BACKUP_DISK` | `s3` | Bucket cadangan |
| `BACKUP_ENCRYPTION_KEY` | dari `central:backup-key` | Simpan juga di luar server |
| `AWS_*` | kunci bucket; `AWS_ENDPOINT` untuk penyedia non-AWS | |
| `OPS_ALERT_EMAIL` | alamat tambahan, opsional | Penerima peringatan selain administrator |
| `WHATSAPP_PROVIDER`, `WHATSAPP_TOKEN`, `WHATSAPP_ALERT_TO` | kosong sampai penyedia dipilih | Salinan WhatsApp peringatan |
| `STAFF_EMAIL_DOMAIN` | `javaindo.org` | Hanya alamat domain ini yang boleh punya login staf aktif |
| `STAFF_NAME`, `CUSTOMER_NAME` | `Central`, `Javaindo` | Nama yang dilihat staf dan pelanggan |

> **Perhatian:** Cadangan tanpa `APP_KEY` tidak bisa dibaca kembali secara utuh. Simpan `APP_KEY`
> dan `BACKUP_ENCRYPTION_KEY` di dua tempat terpisah di luar server, terpisah pula dari cadangan.

### Opsi erp:install

| Opsi | Arti |
|---|---|
| `--company`, `--address`, `--tax-id`, `--phone`, `--email` | Identitas perusahaan |
| `--currency=IDR` | Mata uang dasar |
| `--fiscal-year-start=1` | Bulan awal tahun buku |
| `--locale=id` | Bahasa layar perusahaan (setiap pengguna boleh memilih sendiri) |
| `--admin-name`, `--admin-email`, `--admin-password` | Administrator pertama |
| `--enable=*`, `--disable=*` | Modul opsional; tanpa opsi ini dipakai `config('client.features')` |
| `--demo`, `--no-demo` | Dengan atau tanpa perusahaan demo |
| `--fresh` | Drop semua tabel lebih dulu; **ditolak di produksi** |
| `--force` | Menjalankan ulang di atas basis data yang sudah terpasang |

Installer menjalankan migrasi, seeder sistem, mencatat perusahaan, mata uang dasar dan modul,
membuat administrator pertama, dan menjalankan seeder bawaan modul yang menyala, termasuk seeder
Central: cabang (`PST`), seri dokumen bercabang, grup peran, preferensi kredit (persetujuan
pesanan menyala, pemberitahuan 120 hari, pembekuan 150 hari), jenis pelanggan, layout cetak,
pengguna System dan Portal, serta gudang barang rusak.

## Pembaruan

### Lewat cabang production

Mendorong ke cabang `production` adalah tindakan promosi. `.github/workflows/deploy.yml` lalu:

1. menjalankan seluruh suite (`laravel.yml` dipanggil sebagai `workflow_call`);
2. bila hijau, masuk ke server lewat SSH dan menjalankan
   `cd /srv/central && git pull --ff-only && bash deploy/deploy.sh`.

Deploy berjalan satu per satu dan tidak pernah dibatalkan di tengah jalan. Rahasia repositori yang
dibutuhkan: `DEPLOY_HOST`, `DEPLOY_USER` (`central`), `DEPLOY_SSH_KEY` (kunci yang dibuat khusus
untuk pipeline ini, bagian publiknya di `authorized_keys` milik `central`) dan
`DEPLOY_KNOWN_HOSTS` (hasil `ssh-keyscan -H`, agar pipeline menolak host lain). Lindungi environment
`production` dengan reviewer wajib agar ada orang di antara tes hijau dan server.
`workflow_dispatch` men-deploy ulang cabang apa adanya, untuk hari ketika deploy mati setengah jalan.

Server menarik kode dengan `git pull`, jadi ia membutuhkan akses baca ke repositori. Gunakan kunci
deploy yang hanya bisa membaca; `docs/BLUE-TEAM.md` memasukkan kunci deploy ke daftar rahasia yang
dirotasi setelah insiden.

### Dengan tangan

Sebagai `central`:

```bash
cd /srv/central && bash deploy/deploy.sh
```

Yang dikerjakan `deploy.sh`, berurutan:

1. menolak mulai bila ruang kosong di bawah 1 GB;
2. memasang halaman pemeliharaan (`php artisan down --render="errors::503"`);
3. `git pull --ff-only`, `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`;
4. memastikan `public/build/manifest.json` ada (build Vite paling sering mati diam-diam karena
   kehabisan memori);
5. `php artisan migrate --force` (migrasi hanya menambah);
6. menautkan ulang `public/storage`;
7. menghapus `bootstrap/cache/config.php`, `events.php` dan `routes-*.php`, lalu
   `php artisan optimize && php artisan filament:optimize`;
8. `php artisan queue:restart` agar worker memuat kode baru;
9. menurunkan halaman pemeliharaan dan mencetak `central:launch-check` (informatif saja).

Bila gagal, skrip berakhir di salah satu dari dua keadaan jujur: kode lama melayani lagi, atau
halaman pemeliharaan tetap terpasang di atas kode yang tidak bisa melayani, disertai langkah
perbaikannya.

> **Perhatian:** Rute situs publik ikut di-cache oleh `php artisan optimize`. Karena
> `ClientServiceProvider` tidak mendaftarkan ulang rute ketika cache sudah ada, perubahan rute
> baru berlaku setelah cache dibangun ulang. Jangan menjalankan `route:cache` setengah jalan atau
> membiarkan cache lama; jalankan `deploy.sh`, yang menghapus cache rute lebih dulu.

### Cloudflare di depan situs

Paket Free Cloudflare menahan banjir lalu lintas sebelum sampai ke server dan memastikan bahwa
pembuka halaman masuk adalah manusia. Runbook lengkapnya `docs/DEPLOY.md`, bagian 11; urutannya:

1. **Server**: `sudo bash deploy/caddy.sh <domain>`. Caddy lalu mengenali alamat asli pengunjung
   yang datang lewat Cloudflare.
2. **Kebijakan privasi**: layar Situs web, tab **Hukum**, nyalakan **Cloudflare di depan situs**,
   naikkan versi dan tanggalnya, dan beri tahu pelanggan lewat email.
3. **DNS tanpa proxy**: tambahkan domain di Cloudflare, cocokkan semua record (terutama email: MX,
   SPF, DKIM, DMARC), pilih **DNS only** untuk semuanya, lalu ganti nameserver di registrar.
4. **Pengaturan di Cloudflare**: SSL/TLS **Full (strict)**; Email Address Obfuscation, Bot Fight
   Mode dan pemasangan otomatis Web Analytics dimatikan; satu aturan **Managed Challenge** untuk
   halaman masuk dan atur ulang kata sandi.
5. **Proxy dinyalakan** untuk `@`, `www` dan `monitor`, lalu `sudo bash deploy/cloudflare.sh check`
   sampai tidak ada baris `NO`. Bila bermasalah, kembalikan ke **DNS only**.
6. **Pintu belakang ditutup** setelah beberapa hari: `sudo bash deploy/cloudflare.sh close`.
   Untuk membukanya lagi: `sudo bash deploy/cloudflare.sh open`, selalu **sebelum** proxy dimatikan.

> **Perhatian:** Setelah proxy menyala, SSH dan workflow deploy memakai alamat server, bukan domain.
> Cloudflare hanya meneruskan lalu lintas web.

### Setelah deploy dan bila ada masalah

Daftar periksa setelah deploy ada di Lampiran D. Untuk masalah umum (`docs/DEPLOY.md`, bagian 9):

| Gejala | Tindakan |
|---|---|
| Redis mati | `systemctl restart redis-server`; worker tersambung kembali |
| Scheduler diam (heartbeat hilang) | Periksa `crontab -l -u central`; jalankan `php artisan schedule:run` untuk melihat galatnya; setelah pulih, jalankan `central:backup` dan `central:integrity` sekali dengan tangan |
| Cadangan gagal | Galat pada baris run menyebut langkahnya: `pg_dump`, disk, kunci, atau baca-kembali; tidak ada yang dipangkas selama gagal |
| Job gagal | `php artisan queue:failed`, lalu `queue:retry <id>` setelah penyebabnya diperbaiki |
| Selisih integritas | `php artisan central:integrity` menyebut baris dan selisihnya; cari dokumen penyebabnya, posting ulang dokumen itu |
| Setiap halaman 500 setelah deploy (manifest Vite hilang) | `NODE_OPTIONS=--max-old-space-size=1024 npm run build`, lalu `php artisan optimize && php artisan up` |
| "Target class [config] does not exist" | Cache konfigurasi terpotong: hapus `bootstrap/cache/config.php`, jalankan `php artisan optimize` |
| Stack trace di halaman publik | `APP_ENV` atau `APP_DEBUG` salah; perbaiki `.env`, `php artisan config:cache` |
| Terkunci oleh CrowdSec | Dari alamat lain atau konsol penyedia VPS: `sudo cscli decisions delete --ip <alamat-anda>`; masukkan alamat ke `ADMIN_IP` dan jalankan `harden.sh` lagi |
| Terkunci dari SSH setelah `harden.sh` | Lewat konsol penyedia VPS (atau mode daruratnya), keluarkan `00-central.conf` dari `/etc/ssh/sshd_config.d/`, kembalikan `/root/sshd-backup/50-cloud-init.conf` ke sana, lalu `systemctl restart ssh`; setelah kuncinya diperbaiki, `sudo bash deploy/ssh-lock.sh <domain>` mengunci lagi |
| Skrip berhenti di `apt-get update` | Salah satu sumber paket tidak menjawab atau berubah; baris terakhir menyebut namanya. Betulkan di `/etc/apt/sources.list.d/`, lalu jalankan skrip itu lagi |

## Pengembangan

### Lingkungan kerja

- PHP 8.3 atau lebih baru secara lokal (8.4 di CI dan produksi), Composer, Node 22.
- **PostgreSQL 16**, dengan peran `central` serta basis data `central` dan `central_test`
  (`phpunit.xml` menunjuk ke `central_test`). Redis untuk antrean dan cache.
- Sesi cloud Claude Code menyiapkan semuanya lewat `.claude/hooks/session-start.sh`: menyalakan
  PostgreSQL dan Redis, memasang dependensi, dan menjalankan `erp:install --demo` pada sesi pertama.
- Perusahaan demo hanya diisi bila diminta, dan tidak pernah memuat data sungguhan. Login demo
  untuk contoh: `owner@example.test`, `keuangan@example.test`, `marketing@example.test`,
  `sales@example.test`, `pembelian@example.test`, `gudang@example.test`, dan pembeli
  `buyer@example.test`.

> **Aturan:** PostgreSQL saja, tidak pernah SQLite, bahkan di pengujian. Skema bergantung pada row
> lock, indeks unik parsial, jsonb dan trigger append-only.

### Pengujian

```bash
php artisan test                         # seluruh suite, di PostgreSQL
php artisan test tests/Feature/Client    # pengujian Central saja
vendor/bin/pint --test                   # gaya kode
php artisan erp:standard                 # regenerasi docs/standard bila layar berubah
```

Pengujian Central ada di `tests/Feature/Client` (persetujuan kursi, pemecahan pesanan, reservasi
stok, resolusi dan snapshot harga, impor daftar harga, klaim dua kunci, pemberitahuan utang,
pantauan pengiriman, tutup buku tahunan, domain staf, matriks hak, operasi, portal, situs, dan
lainnya). Sejumlah pengujian base menjaga aturan seluruh repositori:

| Pengujian | Menggagalkan build bila |
|---|---|
| `StandardDocsTest` | `docs/standard` berbeda dari yang akan ditulis `erp:standard` |
| `TranslationGuardTest` | Ada teks literal UI yang belum dibungkus `__()` |
| `IndonesianTranslationTest` | Ada kunci tanpa terjemahan Indonesia, field tanpa label, atau teks Inggris di layar berbahasa Indonesia |
| `ScreenRouteTest` | Sebuah layar tidak punya pemilik atau tidak bisa dijangkau |
| `ModuleToggleTest` | Sakelar modul tidak menyembunyikan dan menolak layarnya |
| `ShellMenuTest` | Tab form Central tanpa ikon, atau menu workspace tidak sesuai |
| `FootprintTest` | Aturan jejak dilanggar (lihat di bawah), atau pesan commit menyebut alat atau model penulisnya |
| `SecurityHeadersTest` | Header keamanan hilang |

Pengujian wajib untuk area yang kesalahannya memakan uang: posting (keseimbangan jurnal, stok,
alokasi), resolusi harga, cek kredit, reservasi stok, pelunasan, pajak per baris, pembiayaan
ulang, kunci periode dan blocker, hak akses, serta sakelar modul.

### Standar fungsional

`docs/standard/` berisi satu halaman per grup menu dan satu bagian per layar, **dibangkitkan dari
kode** oleh `php artisan erp:standard`, dengan catatan tulisan tangan di `docs/standard/_notes/`.
Perubahan layar adalah perubahan standar: regenerasi halaman di commit yang sama.
`php artisan erp:standard --check` keluar dengan 1 bila halaman berbeda dari kode.

### Alat bahasa

Setelah menambah string:

```bash
node tools/i18n/wrap-literals.mjs        # membungkus literal yang lupa diberi __()
node tools/i18n/extract-strings.mjs id   # menambahkan kunci baru ke lang/id.json, kosong
```

Lalu isi terjemahan Indonesianya di `lang/id.json`. Tombol memakai kata kerja ("Simpan pesanan",
"Catat pembayaran"), tidak pernah "Submit".

### Buku panduan ini

Panduan dibangun dari `docs/guide/src/` dengan `npm run guide` (`tools/guide/build.mjs`).
Tangkapan layarnya diambil oleh `npm run guide:shots` (`tools/guide/capture.mjs`) dari aplikasi
yang berjalan, masuk sebagai pengguna demo setiap peran, dalam bahasa Indonesia dan tema terang:

```bash
php artisan db:seed --class="App\Client\Seeders\Demo\GuideScenarioSeeder"
php artisan serve --port 8000 &
npm run guide:shots
```

Gambar ditulis ke `docs/guide/img/`. Arahkan skrip hanya ke basis data pengembangan yang berisi
perusahaan demo, agar setiap nama di tangkapan layar adalah rekaan.

### Spesifikasi dan peta jalan

`docs/ROADMAP.md` mencatat sub-proyek yang membawa fitur sistem lama ke base. Setiap sub-proyek
mendapat **spesifikasi** di `docs/superpowers/specs/` dan rencana implementasi **sebelum** kode
ditulis, dan mendarat di lapisan klien kecuali di berkas base yang disebut `CLAUDE.md`.

| No. | Sub-proyek | Spesifikasi |
|---|---|---|
| 0 | Bootstrap: base disalin, lapisan klien, CI | (peta jalan) |
| 1 | Cabang dan alur pesanan | `2026-10-09-branches-and-order-flow-design.md` |
| 2 | Daftar harga | `2026-10-10-price-list-design.md` |
| 3 | Tim, klaim, utang | `2026-10-11-teams-claims-and-debt-design.md` |
| 4 | Portal pembeli | `2026-10-12-buyer-portal-design.md` |
| 5 | Situs publik | `2026-10-13-public-site-design.md` |
| 6 | Operasi dan deploy | `2026-10-14-operations-and-deployment-design.md` |
| 7 | Peran, jenis pelanggan, jam penerimaan | `2026-10-15-roles-types-and-acceptance-clock-design.md` |
| 8 | Cetakan, pantauan pengiriman, notifikasi | `2026-10-16-prints-watch-and-notifications-design.md` |
| 9 | Intelijen stok, hitung, barang rusak | `2026-10-17-stock-intelligence-counts-and-damaged-goods-design.md` |
| 10 | Buku, ulang tahun, tepi | `2026-10-18-books-birthdays-and-edges-design.md` |
| 11 | Tim biru | `2026-10-23-blue-team-design.md` |
| 12 | Halaman depan | `2026-11-04-landing-page-design.md` |

Yang **tidak** dibangun di v1: integrasi payment gateway, API ongkos kirim, API Coretax, aplikasi
seluler, notifikasi real-time, multi-mata uang, ulasan produk, mesin rekomendasi, mesin promo atau
voucher, dan harga di situs publik.

### Menambah modul atau layar

1. Kelas modul di `app/Client/Modules/` yang mewarisi `BaseModule`, didaftarkan di
   `config/client.php`.
2. Kasus baru di `CentralScreen` dengan `modul()`, `sort()`, `kind()` dan `label()`. Nilai
   `client__…` tidak pernah diubah setelah dipakai.
3. Resource atau page di `app/Client/Filament` yang mewarisi `ErpResource` atau `ErpPage`,
   mengembalikan kuncinya dari `menuKey()`, dengan tab form ber-`->icon()` dan setiap field
   ber-`->label(__('…'))`.
4. Seeder di `app/Client/Seeders/`, dikembalikan oleh `defaultSeeders()`; hak grup peran di
   `CentralGroupSeeder` bila layar perlu dibuka untuk peran tertentu.
5. Migrasi di `app/Client/database/migrations/`, bertanggal setelah migrasi base yang menjadi
   dasarnya. Migrasi hanya menambah; migrasi yang sudah dirilis tidak pernah disunting.
6. Catatan perilaku di `docs/standard/_notes/`, lalu `php artisan erp:standard`.
7. Terjemahan, pengujian, Pint, dan suite hijau sebelum commit.

### Aturan commit dan aturan jejak

> **Aturan:** Pesan commit menyebut apa yang berubah bagi produk, tidak pernah alat atau model yang
> menulisnya. `FootprintTest` memeriksa riwayat sejak base masuk.

> **Aturan:** Ada produk komersial yang dulu dipelajari ketika standar base disusun. Nama produk itu
> tidak pernah ditulis di mana pun: kode, identifier, dokumen, pesan commit, UI, maupun deskripsi
> repositori. `FootprintTest` mencarinya di seluruh working tree dan riwayat sejak base masuk.
> Panduan ini pun sengaja tidak menyebutnya.

### Integrasi berkelanjutan

`.github/workflows/laravel.yml` berjalan di setiap push dan pull request:

| Job | Isi |
|---|---|
| Tests (PHP 8.4) | Layanan PostgreSQL 16, checkout dengan riwayat penuh (untuk `FootprintTest`), `composer install`, build aset, migrasi, `php artisan test` |
| Lint | `vendor/bin/pint --test`, `composer audit`, `npm audit --audit-level=moderate`, `bash -n` dan `shellcheck` pada skrip deploy, validasi `docker compose` tumpukan pemantauan |

### Pekerjaan antarmuka

Sebelum membangun atau mengubah apa pun yang dilihat orang (halaman situs, layar panel, cetakan,
CSS atau gerak), pastikan skill desain di `.claude/skills/` termuat dan pakai yang sesuai:
`impeccable`, `make-interfaces-feel-better`, `transitions-dev`, `transitions-polish` dan skill
`gsap-*`. `CLAUDE.md` tetap menang: token dari DESIGN.md, hanya Geist, tidak ada aset pihak
ketiga, kedua tema diperiksa, setiap string lewat `__()`, dan kebijakan konten dipatuhi.
`npm run smoke`, `npm run smoke:shell` dan `npm run smoke:portal` menguji UI di Chromium; yang
terakhir menjalankan portal pembeli dan memerlukan pembeli yang punya keranjang dan pesanan, yaitu
perusahaan demo panduan ini.
