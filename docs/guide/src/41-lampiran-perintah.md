# Lampiran B. Perintah dan jadwal

Semua perintah dijalankan dari `/srv/central` sebagai pengguna `central`, dengan
`php artisan <perintah>`. Daftar ini dibaca dari signature perintah di `app/Client/Console` dan
`app/Console/Commands`, dan dari metode `schedule()` setiap modul. `php artisan list` dan
`php artisan schedule:list` menampilkan keadaan yang sebenarnya di server.

Setiap perintah bekerja di satu perusahaan: `--in-company=<nama singkat>`, bawaannya perusahaan
utama. Jadwal menjalankan tugas setiap modul sekali per perusahaan aktif; tugas server sendiri
(heartbeat, `central:health`, `central:backup`) sekali saja, di perusahaan utama.

## Perintah Central

### Operasi

| Perintah | Fungsi | Opsi | Kode keluar |
|---|---|---|---|
| `central:backup` | Dump basis data, enkripsi dump dan berkas di `storage/app/private`, simpan ke `BACKUP_DISK`, baca kembali dan dekripsi untuk verifikasi, lalu pangkas (14 harian, 12 bulanan, tidak pernah yang terbaru) | `--note=` catatan pada run ini; `--no-prune` jangan memangkas | 0 berhasil, 1 gagal |
| `central:adopt-companies` | Sekali, saat pembaruan ke beberapa perusahaan: basis data satu perusahaan menjadi perusahaan pertama (Javaindo) dalam skemanya sendiri, setelah cadangan | `--slug=` nama singkat (bawaan `javaindo`); `--name=`; `--if-needed` diam bila tidak ada yang perlu dipindah; `--without-backup` | 0 berhasil, 1 gagal |
| `central:create-company` | Membuat perusahaan baru dengan pembukuan sendiri, seperti layar Perusahaan | `slug`; `--name=`; `--tax-id=`; `--fiscal-year-start=`; `--enable=*`; `--disable=*` | 0 berhasil, 1 gagal |
| `central:share-customers` | Menyamakan pelanggan dan syarat di belakangnya dengan perusahaan utama; menolak perusahaan yang punya pelanggan sendiri | `--from=`; `--into=*` | 0 berhasil, 1 bila ada yang ditolak |
| `central:each-company` | Menjalankan satu perintah di setiap perusahaan aktif secara bergantian | `"perintah dan opsinya"` | 0 bila semua berhasil |
| `central:backup-key` | Mencetak `BACKUP_ENCRYPTION_KEY` baru | (tidak ada) | 0 |
| `central:restore` | Memulihkan basis data dari cadangan terenkripsi | `--run=` baris `backup_runs` yang dipakai (bawaan: terverifikasi terbaru); `--into=` pulihkan ke basis data ini, bukan basis data hidup (buat dulu dengan `createdb`), untuk latihan; `--files` ikut membongkar berkas arsip ke `storage/app/private`; `--force` tanpa konfirmasi, wajib untuk basis data hidup | 0 berhasil |
| `central:health` | Memeriksa PostgreSQL, Redis, antrean, job gagal, heartbeat scheduler, umur cadangan dan disk | `--alert` kirim email ke administrator saat ada yang kritis, sekali per insiden | 0 sehat, 1 peringatan, 2 kritis |
| `central:integrity` | Membandingkan jurnal, cache stok, cache pelunasan dan reservasi dengan ledgernya; tidak memperbaiki apa pun | `--notify` kirim email ke administrator bila ada temuan | 0 bersih, 1 ada temuan |
| `central:security-watch` | Membaca Log Aktivitas untuk tanda serangan atau penyalahgunaan | `--alert` kirim temuan yang belum dilaporkan dalam masa penahan; `--since=` menit ke belakang (bawaan dari konfigurasi, 20) | 0 tanpa temuan, 1 ada temuan |
| `central:launch-check` | Menampilkan apa yang masih menghalangi peluncuran (sebelas pemeriksaan otomatis, enam pernyataan) | (tidak ada) | 0 bila tidak ada yang terbuka, 1 bila masih ada |

### Staf dan peran

| Perintah | Fungsi | Opsi |
|---|---|---|
| `central:staff-domain` | Menampilkan login staf aktif di luar `STAFF_EMAIL_DOMAIN`; akun layanan Portal dan System dikecualikan; administrator aktif terakhir selalu dipertahankan | `--apply` nonaktifkan login di luar domain, diaudit |
| `central:import-staff {file}` | Membuat login staf dari CSV dengan header `email,role,name,branches[,password]` | `--update-existing` setel kata sandi (dan peran) login yang sudah ada dari berkas; `--dry-run` periksa berkas dan tampilkan apa yang akan dibuat tanpa menulis |
| `central:reshape-groups` | Menerapkan ulang hak peran Central ke grupnya, dengan audit; menggabungkan grup Inventory lama ke Purchasing | `--dry-run` tampilkan apa yang berubah tanpa mengubah |
| `central:salespeople` | Menghubungkan setiap login Sales ke penjualnya (karyawan bertanda penjual; dibuat bila belum ada) dan mengisi penjual pelanggan yang masih kosong dari kursi sales-nya, dengan audit; aman dijalankan berulang | (tidak ada) |

Ketentuan CSV `central:import-staff`:

| Kolom | Isi |
|---|---|
| `email` | Alamat di domain staf bila `STAFF_EMAIL_DOMAIN` diisi |
| `role` | `finance`, `marketing`, `sales`, `purchasing`, `warehouse`, atau kosong |
| `name` | Nama tampilan |
| `branches` | Kode cabang dipisah `\|`; kosong berarti cabang bawaan; Marketing selalu mendapat semua cabang |
| `password` | Opsional, 12 karakter atau lebih; dipakai apa adanya, tidak pernah dicetak atau dicatat, dan tidak perlu diganti |

Tanpa kolom `password`, setiap login mendapat kata sandi sementara yang dicetak sekali dan wajib
diganti saat masuk pertama. Login yang sudah ada dibiarkan, kecuali dengan `--update-existing`.
Administrator dibuat di layar Pengguna, tidak lewat perintah ini. Hapus CSV setelah dipakai.

### Pengingat dan pekerjaan terjadwal

| Perintah | Fungsi | Opsi |
|---|---|---|
| `central:debt-notices` | Mengirim pemberitahuan umur piutang untuk setiap faktur belum lunas yang lebih tua dari hari pemberitahuan (120), sekali per faktur, ke pelanggan dan kursi timnya | (tidak ada) |
| `central:delivery-watch` | Memberi tahu administrator dan kursi marketing apakah barang pesanan yang diterima 30 hari lalu sudah keluar | (tidak ada) |
| `central:birthdays` | Mengingatkan tim dan administrator tentang ulang tahun kontak pelanggan, tiga hari sebelumnya dan pada harinya | (tidak ada) |
| `central:books-reminder` | Mengingatkan Finance dan administrator untuk menutup bulan yang sudah lewat lebih dari sepuluh hari | `--days=10` hari setelah akhir bulan sebelum pengingat |
| `central:opname-sheets` | Menyusun lembar hitung: pergerakan keluar hari itu per gudang, atau hitung penuh semester | `--date=` hari yang disusun (bawaan hari ini); `--semester` susun lembar semester penuh |
| `central:count-reminders` | Mengingatkan gudang tentang lembar yang belum dihitung dan Purchasing tentang hitungan yang menunggu persetujuan | (tidak ada) |
| `central:prune-carts` | Menghapus keranjang pembeli yang tidak disentuh selama masa retensi (90 hari) | (tidak ada) |

## Perintah base (erp)

| Perintah | Fungsi | Argumen dan opsi |
|---|---|---|
| `erp:install` | Memasang ERP untuk perusahaan: migrasi, seed, preferensi, modul, administrator | `--company`, `--address`, `--tax-id`, `--phone`, `--email`, `--currency=IDR`, `--fiscal-year-start=1`, `--locale=`, `--admin-name`, `--admin-email`, `--admin-password`, `--enable=*`, `--disable=*`, `--demo`, `--no-demo`, `--fresh` (ditolak di produksi), `--force` |
| `erp:standard` | Membangkitkan ulang `docs/standard` dari resource dan halaman Filament | `--check` keluar dengan 1 bila `docs/standard` berbeda dari kode |
| `erp:recurring` | Membuat dokumen setiap transaksi berulang yang jatuh tempo | `{on?}` tanggal (YYYY-MM-DD); bawaan hari ini |
| `erp:depreciate` | Memposting penyusutan bulanan setiap aset tetap yang dipakai, sampai bulan yang diberikan | `{until?}` bulan (YYYY-MM); bawaan bulan berjalan |
| `erp:post-opening-balances` | Memposting saldo awal pelanggan dan pemasok yang belum punya posting, pada tanggal mulai data | (tidak ada) |

## Perintah Laravel yang sering dipakai

| Perintah | Kapan |
|---|---|
| `php artisan down`, `php artisan up` | Memasang dan menurunkan halaman pemeliharaan |
| `php artisan optimize`, `php artisan filament:optimize` | Membangun cache konfigurasi, rute, event dan komponen setelah perubahan |
| `php artisan config:cache` | Setelah mengubah `.env` |
| `php artisan optimize:clear` | Setelah pemulihan basis data, sebelum memeriksa angka |
| `php artisan queue:restart` | Worker memuat kode baru |
| `php artisan queue:failed`, `php artisan queue:retry <id>` | Melihat dan mengulang job gagal setelah penyebabnya diperbaiki |
| `php artisan queue:monitor redis:default` | Memastikan antrean kosong |
| `php artisan storage:link` | Menautkan `public/storage` untuk gambar situs |
| `php artisan migrate --force` | Menjalankan migrasi baru (dikerjakan `deploy.sh`) |

## Jadwal

Cron pengguna `central` menjalankan `php artisan schedule:run` setiap menit. Setiap entri berjalan
satu per satu (`withoutOverlapping`) dan di satu server (`onOneServer`, kunci di Redis), dan hanya
selama modul pemiliknya menyala. Waktu dalam zona waktu aplikasi, `Asia/Jakarta` (bawaan
`APP_TIMEZONE`).

| Waktu | Ekspresi cron | Perintah | Modul |
|---|---|---|---|
| Setiap menit | `* * * * *` | `ops-heartbeat` (heartbeat yang dibaca pemeriksaan scheduler) | `central-ops` |
| Setiap 10 menit | `*/10 * * * *` | `central:security-watch --alert` | `central-ops` |
| Setiap jam | `0 * * * *` | `central:health --alert` | `central-ops` |
| 00.30 setiap hari | `30 0 * * *` | `central:debt-notices` | `central-collections` |
| 01.00 setiap hari | `0 1 * * *` | `central:prune-carts` | `central-portal` |
| 01.30 setiap hari | `30 1 * * *` | `central:integrity --notify` (sebelum cadangan) | `central-ops` |
| 02.15 setiap hari | `15 2 * * *` | `central:backup` | `central-ops` |
| 06.00 setiap hari | `0 6 * * *` | `erp:recurring` | `company` |
| 06.30 setiap hari | `30 6 * * *` | `central:delivery-watch` | `central-orders` |
| 06.40 setiap hari | `40 6 * * *` | `central:salespeople` | `central-salespeople` |
| 07.00 setiap hari | `0 7 * * *` | `central:birthdays` (sekali, di perusahaan utama) | `central-customers` |
| 07.30 setiap hari | `30 7 * * *` | `central:books-reminder` | `central-books` |
| 08.00 setiap hari | `0 8 * * *` | `central:count-reminders` | `central-warehouse` |
| 17.30 Senin sampai Sabtu | `30 17 * * 1-6` | `central:opname-sheets` (jam dari `stock.daily_sheet_at`) | `central-warehouse` |
| Hari terakhir bulan, 23.30 | hari terakhir, `30 23` | `erp:depreciate` | `fixed-assets` |

Catatan:

- `central:opname-sheets` menyusun lembar hitung penuh semester bila tanggal run adalah tanggal 1
  di bulan semester (`stock.semester_months`, Januari dan Juli), atau bila diberi `--semester`.
  Karena jadwalnya Senin sampai Sabtu, tanggal 1 yang jatuh pada hari Minggu tidak dijalankan oleh
  scheduler; jalankan dengan tangan pada hari kerja berikutnya dengan `--date` dan `--semester`.
- `central:backup` tidak berjalan di latar belakang, agar kode keluar dari cadangan yang gagal
  sampai ke scheduler.
- `central:integrity` dijadwalkan sebelum `central:backup`, agar cadangan malam itu memuat buku
  yang sudah diperiksa.
- Bila scheduler diam (heartbeat hilang), tidak ada pekerjaan malam yang berjalan; setelah pulih,
  jalankan `central:backup` dan `central:integrity` sekali dengan tangan.

### Cron root dari tumpukan pemantauan

Dipasang oleh `deploy/monitoring/install.sh` di `/etc/cron.d/central-monitoring`, berjalan sebagai
root dari salinan yang dimiliki root:

| Waktu | Perintah | Fungsi |
|---|---|---|
| Setiap 5 menit | `central-collect <domain>` | Mengukur port yang mendengarkan di luar allowlist dan masa berlaku sertifikat untuk Prometheus |
| 03.00 setiap hari | `central-ship-logs` | Mengirim log kemarin (Caddy, log keamanan, jurnal SSH dan CrowdSec, jejak audit) ke bucket dengan kunci tulis-saja |
