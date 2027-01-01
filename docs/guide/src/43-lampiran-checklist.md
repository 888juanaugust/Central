# Lampiran D. Checklist peluncuran dan pembaruan

Checklist ini merangkum `App\Client\Domain\Ops\Launch\LaunchReadiness`, `docs/DEPLOY.md` dan
`docs/BLUE-TEAM.md`. Bagian pertama dan kedua tampil di layar **Kesiapan Peluncuran**
(Pengaturan) dan di `php artisan central:launch-check`, yang keluar dengan 0 hanya bila tidak ada
yang terbuka.

## A. Pemeriksaan otomatis

Sebelas pemeriksaan ini dihitung ulang setiap kali layar atau perintah dibaca. Pemeriksaan yang
tidak bisa berjalan (misalnya basis data atau Redis mati) dianggap gagal, tidak membuat layar error.

| No. | Pemeriksaan | Lulus bila | Cara memperbaiki |
|---|---|---|---|
| 1 | Lingkungan produksi | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` diawali `https://` | Ubah `.env`, lalu `php artisan config:cache` |
| 2 | Email dikonfigurasi | Mailer bukan `log`, `array` atau kosong | Isi `MAIL_*` dengan SMTP perusahaan |
| 3 | Identitas perusahaan | Nama, alamat dan NPWP terisi di Preferensi | Preferensi → Company dan Tax |
| 4 | Rincian kontak situs | Telepon, WhatsApp dan email situs bukan nilai contoh bawaan | Layar Situs web → Contact |
| 5 | Mitra di situs | Tidak ada mitra yang masih bernama contoh ("Partner Name …") | Layar Situs web → Partners |
| 6 | Daftar harga terbit | Sedikitnya satu versi daftar harga diterbitkan | Daftar Harga → unggah → tinjau → terbitkan |
| 7 | Kata sandi staf | Tidak ada akun aktif yang masuk dengan kata "password" | Pengguna → setel kata sandi, atau minta setiap orang meresetnya |
| 8 | Faktor kedua administrator | Sakelar faktor kedua administrator menyala | Preferensi → Restrictions |
| 9 | Cadangan di luar server | Ada run cadangan terverifikasi yang tersimpan di luar server | Isi `BACKUP_DISK` dan `BACKUP_ENCRYPTION_KEY`, lalu `php artisan central:backup` |
| 10 | Keutuhan buku | Sapuan integritas tanpa temuan | `php artisan central:integrity` |
| 11 | Faktur sungguhan | Sedikitnya satu faktur penjualan disetujui | Buat, setujui, kirim dan fakturkan satu pesanan dari awal sampai akhir |

## B. Pernyataan

Enam butir ini tidak bisa diperiksa mesin; seorang administrator menyatakannya di layar Kesiapan
Peluncuran dengan nama, tanggal dan bukti. Pernyataan hanya bisa dibuat administrator, diaudit,
dan dapat ditarik kembali dengan alasan.

| No. | Butir | Yang dinyatakan | Bukti yang dicatat |
|---|---|---|---|
| 1 | PSE Lingkup Privat terdaftar | Pendaftaran ke Komdigi melalui OSS (PB-UMKU) sebelum pelanggan memakai portal | Nomor PB-UMKU |
| 2 | KBLI mencakup grosir daring | Izin usaha memuat kode perdagangan besar suku cadang otomotif dan perdagangan melalui sistem | Kode KBLI |
| 3 | Halaman hukum ditinjau | Kebijakan Privasi dan syarat penjualan dibaca oleh orang yang bertanggung jawab atasnya | Siapa dan kapan |
| 4 | Nilai komersial ditetapkan | Denda keterlambatan, batas waktu klaim dan forum sengketa di layar Situs web sesuai yang diterapkan perusahaan | Nilai yang dipakai |
| 5 | Format faktur diperiksa | Faktur cetak memuat nama, NPWP, alamat dan rekening yang benar; ekspor Coretax terimpor tanpa galat | Nomor faktur contoh |
| 6 | Pemulihan dilatih | `central:restore --into=<basis data sementara>` dijalankan dari cadangan semalam dan angkanya diperiksa | Tanggal latihan |

## C. Sebelum peluncuran

Di luar dua daftar di atas, yang harus selesai sebelum pelanggan memakai sistem:

- [ ] `provision.sh` dan `harden.sh` diterapkan; `ssh central@<domain>` berhasil, `ssh root@<domain>`
      ditolak; firewall panel penyedia VPS hanya membuka 22 dari alamat admin, 80 dan 443.
- [ ] `.env` produksi lengkap (bab 33); `APP_KEY` dan `BACKUP_ENCRYPTION_KEY` tersimpan di dua
      tempat terpisah di luar server.
- [ ] Record A untuk `@` dan `www` mengarah ke `<alamat-server>`; Caddy sudah mendapat sertifikat.
- [ ] `STAFF_EMAIL_DOMAIN` diisi; `php artisan central:staff-domain` tidak menampilkan login di
      luar domain (atau `--apply` sudah dijalankan).
- [ ] Login staf dibuat (`central:import-staff`), grup peran sesuai Lampiran A, setiap akun gudang
      diikat ke gudangnya, dan tim pelanggan ditetapkan.
- [ ] Cabang punya kode, gudang per cabang ada, termasuk Gudang Rusak per cabang.
- [ ] Tumpukan pemantauan terpasang (`deploy/monitoring/install.sh`) dan uji contact point Grafana
      sampai ke email pemilik.
- [ ] Pemeriksaan uptime eksternal memantau `https://<domain>/up` dan sertifikatnya.
- [ ] `php artisan central:health` sehat dan `php artisan central:launch-check` keluar dengan 0.

## D. Kepatuhan: PSE dan halaman hukum

- **PSE Lingkup Privat.** Daftarkan sistem ke Komdigi melalui OSS (PB-UMKU) sebelum pelanggan
  memakai portal. Pendaftarannya gratis. Catat nomornya sebagai pernyataan nomor 1.
- **Kebijakan Privasi** (`/kebijakan-privasi`, UU PDP 27/2022) dan **Syarat Penjualan**
  (`/syarat-penjualan`: termin kredit, keterlambatan pembayaran, retur, pengiriman) tampil di situs
  publik dan selalu berbahasa Indonesia, apa pun bahasa pengunjung.
- Nilai yang dikutip halaman hukum (denda, batas klaim, forum sengketa) diatur Owner di layar
  Situs web; setiap perubahan diaudit.
- Perjanjian tertulis tentang data pribadi dengan penyedia hosting, penyedia email dan, bila situs
  melewatinya, Cloudflare
  (`docs/PRIVACY.md`, bagian "Who else handles it").

> **Perhatian:** Pernyataan di Kesiapan Peluncuran adalah catatan, bukan nasihat hukum. Konfirmasi
> kewajiban PSE, KBLI dan isi halaman hukum dengan penasihat hukum perusahaan.

## E. Setiap pembaruan

Sebelum mendorong ke `production`:

- [ ] `php artisan test` hijau di PostgreSQL.
- [ ] `vendor/bin/pint --test` bersih.
- [ ] `php artisan erp:standard` dijalankan bila ada layar yang berubah, hasilnya ikut di commit.
- [ ] String baru dibungkus `__()` dan terjemahannya ada di `lang/id.json`.
- [ ] Migrasi hanya menambah; tidak ada migrasi lama yang disunting.
- [ ] Pesan commit menyebut perubahan produk, tanpa nama alat atau model.
- [ ] `composer audit` dan `npm audit` bersih (CI menjalankan keduanya).

Deploy: dorong ke `production` (CI menjalankan suite, lalu `deploy.sh` lewat SSH), atau dengan
tangan sebagai `central`: `cd /srv/central && bash deploy/deploy.sh`.

## F. Setelah setiap deploy

- [ ] `curl -sI https://<domain>/admin/login` menampilkan `content-security-policy`,
      `strict-transport-security` dan `x-frame-options`.
- [ ] `curl -sI https://<domain>/` menampilkan dua header `content-security-policy` (kebijakan
      situs yang lebih ketat).
- [ ] Sebuah dokumen cetak terbuka (tautan bertanda tangan; gagal bila `TRUSTED_PROXIES` salah).
- [ ] `php artisan central:health` sehat.
- [ ] `php artisan queue:monitor redis:default` menunjukkan antrean kosong.
- [ ] Keluaran `central:launch-check` di akhir `deploy.sh` dibaca; butir yang terbuka ditindaklanjuti.

## G. Latihan pemulihan

Sebelum peluncuran dan setiap kuartal sesudahnya:

```bash
sudo -u postgres createdb --owner=central central_restore
php artisan central:restore --into=central_restore --force      # cadangan terverifikasi terbaru
psql -U central central_restore -c 'select count(*) from sales_invoices'
sudo -u postgres dropdb central_restore
```

Lalu:

- [ ] Bandingkan angka hasil pemulihan dengan sistem hidup (jumlah faktur, saldo kas, nilai
      persediaan).
- [ ] Nyatakan "Pemulihan dilatih" di Kesiapan Peluncuran dengan tanggalnya.
- [ ] Pastikan basis data latihan sudah di-drop.

> **Perhatian:** Basis data hidup hanya dipulihkan dengan `--force` tanpa `--into`, dan harus
> kosong atau sudah di-drop lebih dulu, karena ledger menolak `TRUNCATE`. Setelah pemulihan hidup,
> jalankan `php artisan optimize:clear` dan periksa angka sebelum orang lain diizinkan masuk.

## H. Rutinitas berkala

| Kapan | Butir |
|---|---|
| Setiap hari (otomatis) | Sapuan integritas 01.30, cadangan 02.15, kesehatan setiap jam, pengawasan keamanan setiap 10 menit, pengiriman log 03.00 |
| Setiap bulan | Reboot kernel yang tertunda; `cscli hub update` dan tinjau blokir; tag image pemantauan; uji contact point Grafana; sepuluh login staf terakhir; `ausearch -k central-env`; satu arsip log per malam di bucket |
| Setiap kuartal | Latihan pemulihan (bagian G); rotasi kata sandi basis data pemantauan dan admin Grafana; allowlist port; `authorized_keys` dan sudoers; grup akses dan administrator di Central; jejak auditd `sudoers`, `identity`, `sshd` |
| Setiap tahun | Tutup Buku Tahunan setelah semua bulan ditutup, penyusutan diposting, dua lembar hitung semester disetujui dan sapuan integritas bersih; salin cadangan bulanan keluar dari retensi bucket untuk simpanan sepuluh tahun |
