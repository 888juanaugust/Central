# 32. Keamanan dan operasi

Satu VPS menyimpan seluruh pembukuan, sehingga satu VPS itulah yang diincar penyerang. Keamanan
Central berlapis: di dalam aplikasi (hak akses, pemisahan tugas, faktor kedua, kebijakan konten,
enkripsi data pribadi, jejak audit) dan di sekeliling server (SSH hanya dengan kunci, firewall,
CrowdSec, auditd, pemantauan). Bab ini menjelaskan keduanya, lalu perangkat operasi harian:
cadangan terenkripsi, pemeriksaan kesehatan, sapuan integritas buku, kesiapan peluncuran dan
pengawasan keamanan.

## Hak akses

### Grup, lima hak dan hak khusus

Akses diatur per **grup akses**. Setiap grup memegang lima hak per layar, yaitu Lihat, Buat, Ubah,
Hapus dan Cetak, ditambah **hak khusus** yang tidak terikat satu layar. Seorang pengguna menjadi
anggota satu atau beberapa grup, boleh membawa pemberian atau pencabutan per pengguna, dan dapat
dibatasi ke cabang dan gudang tertentu.

`App\Domain\Access\HakAkses` memutuskan setiap pertanyaan hak:

1. pengguna tidak aktif ditolak;
2. pengguna dengan `access_type = administrator` lolos semua;
3. untuk operator, pengecualian per pengguna pada (layar, hak) menang;
4. selain itu, cukup satu grupnya yang memberikan hak itu.

`Gate::before` di `AppServiceProvider` memetakan setiap ability Laravel atau Filament (`viewAny`,
`create`, `update`, `delete`, `print`) ke hak yang sesuai, berdasarkan layar pemilik model di
`MenuRegistry`. Dengan demikian kebijakan akses tidak ditulis ulang di setiap resource.

| Hak khusus (`HakKhusus`) | Nama di layar |
|---|---|
| `see_cost` | Lihat HPP dan margin barang |
| `change_selling_price` | Ubah harga jual pada dokumen |
| `see_credit_data` | Lihat data kredit pelanggan |
| `override_credit_limit` | Simpan dokumen yang melebihi batas kredit |
| `open_closed_period` | Buka kembali periode yang ditutup |
| `backdate_transactions` | Simpan transaksi bertanggal sebelum hari ini |
| `edit_others_transactions` | Ubah transaksi pengguna lain |
| `delete_posted_transactions` | Hapus transaksi yang sudah diposting |
| `approve_transactions` | Setujui transaksi |
| `export_data` | Ekspor daftar dan laporan |

Hak khusus benar-benar ditegakkan: tanpa "lihat data kredit", batas kredit pelanggan dan eksposur
di permintaan persetujuan disembunyikan; tanpa "ekspor", laporan tidak punya tombol Ekspor; data
biaya dan kredit tidak pernah sampai ke halaman tanpa haknya.

### Batas cabang, gudang dan jam akses

- **Cabang.** Pengguna yang dibatasi hanya melihat catatan cabangnya dan hanya membukukan ke
  cabangnya (`BranchLimit`).
- **Gudang.** Akun gudang terikat ke satu gudang oleh administrator di layar Akun Gudang
  (`WarehouseBinder`); satu gudang hanya punya satu akun aktif, dan mengaktifkan kembali akun lama
  di samping akun baru ditolak.
- **Jam akses.** `EnforceAccessWindow` menolak operator di luar jam yang diizinkan grupnya atau
  tab Restrictions di Preferensi; administrator selalu boleh bekerja.

### Peran Central

Peran Central adalah grup akses base yang diklaim dengan **kunci peran** yang stabil
(`access_groups.role_key`): `administrator`, `finance`, `purchasing`, `warehouse`, `marketing`,
`sales`, dan `portal` (identitas sistem portal, bukan orang). Kode membaca peran melalui
`App\Client\Access\CentralGroups` dengan kunci itu, tidak pernah dengan nama. Owner boleh mengganti
nama grup (misalnya Keuangan, Pembelian, Gudang, Penjualan); grup peran tidak bisa dihapus.

`CentralGroupSeeder` membentuk hak setiap grup sekali. Grup yang sudah memegang hak pada layar
Central (`client__…`) dianggap sudah dibentuk dan dibiarkan. `php artisan central:reshape-groups`
menerapkan ulang matriks dengan sengaja, dengan audit, dan `--dry-run` hanya menampilkan apa yang
akan berubah. Matriks lengkapnya ada di Lampiran A.

![Peran dan aksesnya](diagrams/peran-akses.svg)

## Pemisahan tugas dan dua kunci

Aturan bisnis **Segregation of Duties** (menyala; mematikannya diaudit dan dilaporkan oleh
pengawasan keamanan) memastikan bahwa siapa pun yang memasukkan atau terakhir mengubah sebuah
dokumen tidak pernah menyetujui atau menolaknya, tidak mencatat pencairan gironya, dan tidak
merekonsiliasi baris banknya.

Central menambahkan **aturan keras** di atasnya:

- Yang mencatat pembayaran tidak pernah mengubah nilai faktur.
- Yang dibayar dari penjualan (Sales) tidak pernah menyetujui kreditnya.
- Yang menetapkan harga tidak menyetujui kredit dan tidak mencatat uang.
- **Dua kunci, dua orang**: yang mengajukan klaim (pelunasan, retur, biaya) tidak pernah
  memverifikasinya, termasuk Owner. `App\Client\Domain\Claims\TwoKeys` menegakkannya: verifikator
  harus memegang hak Ubah pada layar klaim, klaim harus masih berstatus diajukan, dan verifikator
  bukan pengajunya. Penolakan wajib disertai catatan.
- Persetujuan pesanan hanya oleh kursi marketing pelanggan atau administrator (`SeatApproval`).

Setiap pengecualian tercatat dengan pelaku, nilai lama, nilai baru dan waktu.

## Login staf

### Aturan domain email

Dengan `STAFF_EMAIL_DOMAIN` terisi (di produksi `javaindo.org`), hanya alamat di domain itu yang
boleh memegang login staf yang aktif. `App\Client\Access\StaffDomain::refuses()` dipasang pada
event `User::saving` oleh `OrdersModule`: layar Pengguna dan setiap impor menolak alamat lain. Dua
akun layanan dikecualikan karena tidak pernah masuk dan kata sandinya tidak dipegang siapa pun:
akun Portal (`portal.actor_email`) dan akun System untuk lembar hitung (`stock.system_email`).

`php artisan central:staff-domain` menampilkan login aktif di luar domain; dengan `--apply`
login itu dinonaktifkan, diaudit. Administrator aktif terakhir selalu dipertahankan, jadi buat dulu
administrator Owner dengan alamat domain perusahaan.

### Kata sandi

- Minimal 12 karakter; di produksi juga ditolak bila ditemukan di daftar kebocoran publik.
- `central:import-staff` membuat login massal dari CSV dengan kata sandi sementara yang dicetak
  sekali dan wajib diganti saat masuk pertama (`RequirePasswordChange` menahan pengguna di halaman
  profil sampai diganti). Bila CSV memuat kolom `password` (12 karakter atau lebih), kata sandi itu
  dipakai apa adanya, tidak dicetak, dan tidak perlu diganti.
- Pemeriksaan kesiapan peluncuran menolak akun aktif yang masih memakai kata "password".
- Filament menolak setelah lima kali gagal per menit; CrowdSec memblokir alamat setelah sepuluh
  kegagalan dalam sepuluh menit. Di belakang Cloudflare, halaman masuk lebih dulu memastikan
  bahwa pembukanya manusia, dan pengunjung web diblokir di Cloudflare (bab 33).

### Faktor kedua untuk administrator

Panel staf menyediakan autentikasi aplikasi (TOTP) dengan kode pemulihan. Di Preferensi →
Restrictions, sakelar **Administrator masuk dengan faktor kedua** membuat setiap administrator
tanpa aplikasi autentikator hanya melihat halaman profilnya sampai ia memasangnya. Rahasia TOTP dan
kode pemulihan disimpan terenkripsi dengan kunci aplikasi.

### Sesi dan penonaktifan

- Sesi disimpan di basis data (`SESSION_DRIVER=database`), kedaluwarsa setelah 120 menit tanpa
  aktivitas (`SESSION_LIFETIME`), dan di produksi cookie hanya lewat HTTPS
  (`SESSION_SECURE_COOKIE=true`).
- Pengguna tidak pernah dihapus, hanya dinonaktifkan, agar namanya tetap tercatat pada semua yang
  ia buat. Penonaktifan langsung menghentikan login: `EndInactiveSessions` mengeluarkan pengguna
  yang dinonaktifkan pada klik berikutnya. Portal punya padanannya, `EndInactiveBuyerSessions`.
- Penonaktifan ditolak untuk diri sendiri, untuk administrator aktif terakhir, dan untuk orang yang
  masih dibutuhkan sebuah persetujuan.

## Kebijakan konten dan header keamanan

`App\Http\Middleware\SecurityHeaders` menambahkan header berikut ke setiap respons:

| Header | Nilai dan maksud |
|---|---|
| `Content-Security-Policy` | Semua dari situs sendiri: tidak ada skrip, gaya, huruf atau bingkai dari tempat lain; `frame-ancestors 'self'` (workspace membingkai tabnya sendiri); `object-src 'none'`; `base-uri` dan `form-action` hanya ke situs ini |
| `X-Frame-Options` | `SAMEORIGIN` |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | kamera, mikrofon, lokasi dan pembayaran dimatikan |
| `Strict-Transport-Security` | satu tahun, termasuk subdomain, hanya pada permintaan HTTPS |

Panel tetap mengizinkan `'unsafe-inline'` dan `'unsafe-eval'` untuk skrip karena skrip inline
panel dan ekspresi Alpine membutuhkannya; pertahanan utamanya adalah escaping keluaran.

Situs publik mendapat **kebijakan kedua yang lebih ketat** (`SiteContentSecurityPolicy`): tanpa
skrip atau gaya inline, tanpa apa pun dari origin lain, `frame-ancestors 'none'`, dan tanpa
Livewire. Kedua kebijakan berlaku bersamaan, sehingga situs berjalan di bawah yang lebih ketat.

Langkah lain:

- Halaman cetak panel dan dokumen PDF portal hanya terbuka dari **tautan bertanda tangan**.
- Field unggahan hanya menerima berkas yang diunggah lewat field itu (jalur berkas yang diketik
  ditolak) dan paling besar 20 MB.
- Caddy tidak menambahkan header apa pun yang bisa bertentangan; aplikasi yang mengirimnya.

## Data pribadi

`docs/PRIVACY.md` adalah acuan lengkapnya, di bawah UU 27/2022 tentang Pelindungan Data Pribadi.
Ringkasnya:

- **Enkripsi kolom.** NIK, NPWP dan nomor rekening karyawan, nomor rekening pemasok, serta rahasia
  dan kode pemulihan faktor kedua memakai cast `encrypted` dengan kunci aplikasi. Field pribadi baru
  dengan sifat serupa mendapat cast yang sama dan masuk ekspor di `App\Domain\Privacy\PersonalData`.
- **Log aktivitas** tidak pernah menyimpan nilai field terenkripsi atau tersembunyi, hanya fakta
  bahwa field itu berubah. Kata sandi dan token remember tidak dicatat.
- **Ekspor data pribadi** (hak "Ekspor daftar dan laporan") dari layar pelanggan, pemasok atau
  karyawan menghasilkan JSON berisi catatan, kontak, alamat, rekening, dokumen terkait dan riwayat
  perubahannya. Data kredit tidak disertakan bagi yang tidak berhak melihatnya. Setiap ekspor
  tercatat.
- **Retensi.** Buku, dokumen, berkas pajak dan log aktivitas disimpan sepuluh tahun setelah akhir
  tahun pajak. Pelanggan yang memiliki dokumen tidak dihapus, tetapi dianonimkan bila diminta.
- **Kunci aplikasi** (`APP_KEY`) mengenkripsi data pribadi. Simpan salinannya di luar server,
  terpisah dari cadangan dan dari kunci cadangan. Untuk menggantinya, letakkan kunci lama di
  `APP_PREVIOUS_KEYS`.
- **Kebocoran.** Isolasi (`php artisan down`), cabut akses, ganti kunci bila server atau cadangan
  bocor, beri tahu orang yang terdampak dan otoritas secara tertulis dalam 3 × 24 jam, dan simpan
  catatannya.

## Jejak masuk dan log keamanan

Setiap upaya masuk pada kedua guard (staf dan pembeli) dicatat oleh `RecordsAuthEvents`: sebuah
baris Log Aktivitas (`login_failed` dengan email yang dicoba, `login_succeeded` dengan
penggunanya) dan satu baris JSON di `storage/logs/security.log` (rotasi harian, 30 hari). Log JSON
ini dibaca CrowdSec dan dikirim keluar server setiap malam.

## Operasi

### Cadangan terenkripsi

| Perintah | Fungsi |
|---|---|
| `php artisan central:backup-key` | Mencetak `BACKUP_ENCRYPTION_KEY` baru (32 byte acak, base64) |
| `php artisan central:backup` | Membuat, mengenkripsi, menyimpan, memverifikasi dan memangkas cadangan |
| `php artisan central:restore` | Memulihkan basis data dari cadangan terenkripsi |

`central:backup` menjalankan `pg_dump`, mengenkripsi dump dan berkas yang disimpan di
`storage/app/private` (berkas daftar harga, berkas pajak) dengan secretstream libsodium, menulis
keduanya ke `BACKUP_DISK`, lalu **membaca kembali dan mendekripsi** setiap artefak sebelum mencatat
run sebagai terverifikasi. Setelah itu ia memangkas: 14 salinan harian dan salinan pertama setiap
bulan selama 12 bulan, tidak pernah yang terbaru. Run yang gagal tercatat sebagai baris gagal,
tampil di layar Operasi dan membuat pemeriksaan kesehatan kritis; tidak ada yang dipangkas selama
run gagal.

- Disk-nya adalah disk `s3` di `config/filesystems.php`: bucket apa pun yang kompatibel S3 dengan
  kunci `AWS_*` di `.env` (`AWS_ENDPOINT` untuk penyedia selain AWS). Disk lokal bukan cadangan
  bagi mesin tempatnya berada, dan pemeriksaan kesehatan mengatakannya.
- Kunci cadangan disimpan di `.env` **dan** di tempat kedua di luar server. Tanpa kunci itu
  cadangan tidak terbaca; menggantinya membuat cadangan sebelumnya tidak terbaca.
- Buku dan catatan pajak disimpan sepuluh tahun: salin cadangan bulanan keluar dari retensi bucket,
  atau atur retensi bucket sesuai kebutuhan itu.

`central:restore --into=<basis data cadangan>` adalah latihan pemulihan ke basis data sementara.
Basis data hidup hanya dipulihkan dengan `--force` tanpa `--into`, dan harus kosong atau sudah
di-drop lebih dulu karena ledger menolak `TRUNCATE`. Latihan pemulihan dilakukan sebelum peluncuran
dan setiap kuartal (langkahnya di Lampiran D).

### Kesehatan dan peringatan

`php artisan central:health` memeriksa tujuh hal yang bisa gagal diam-diam di satu VPS dan keluar
dengan kode 0 (sehat), 1 (peringatan) atau 2 (kritis). Ambang ada di `app/Client/config/ops.php`.

| Pemeriksaan | Peringatan | Kritis |
|---|---|---|
| PostgreSQL | kueri kosong lebih dari 250 ms | tidak terjangkau |
| Redis (cache dan antrean) | | tulis dan baca gagal |
| Antrean | lebih dari 50 job | lebih dari 200 job |
| Job gagal | 1 atau lebih | 10 atau lebih |
| Heartbeat scheduler (ditulis setiap menit) | lebih dari 5 menit | lebih dari 15 menit |
| Umur cadangan luar server terakhir | lebih dari 26 jam | lebih dari 50 jam |
| Disk | sisa di bawah 20 % | sisa di bawah 10 % |

Dengan `--alert` (dijadwalkan setiap jam), perintah ini mengirim email ke setiap administrator
aktif ditambah `OPS_ALERT_EMAIL`, **sekali per insiden kritis**, ditahan enam jam dan dipersenjatai
ulang saat pulih. Peringatan dikirim oleh satu dispatcher: email sekarang, dan WhatsApp ke
`WHATSAPP_ALERT_TO` begitu `WHATSAPP_PROVIDER` menyebut penyedia. Sampai saat itu salinan WhatsApp
hanya ditulis ke log debug.

### Sapuan integritas buku

`php artisan central:integrity` membaca ledger terhadap cache yang diturunkan darinya:

| Pemeriksaan | Isi |
|---|---|
| Jurnal | Setiap entri jurnal aktif seimbang, dan neraca saldo baris aktif seimbang |
| Stok | Setiap baris `item_costs` sama dengan pemutaran ulang pergerakan aktif, dan setiap pasangan barang dan gudang yang punya pergerakan punya barisnya |
| Pelunasan | `paid_amount` dan `payment_status` setiap dokumen yang bisa dilunasi sama dengan alokasi aktifnya |
| Reservasi | Tidak ada pegangan di bawah nol, tidak ada pembalikan yang diterapkan dua kali, tidak ada yang dipegang melebihi stok di tangan |

Ia tidak memperbaiki apa pun. Dijadwalkan pukul 01.30 dengan `--notify`, sebelum cadangan, agar
cadangan malam itu memuat buku yang sudah diperiksa; email dikirim selama selisih masih ada.

> **Aturan:** Ketika sapuan menemukan selisih, cari dokumen penyebabnya lewat Log Aktivitas dan
> posting-nya sebelum menyentuh angka apa pun. Cache dibangun ulang dengan memposting ulang
> dokumen, tidak pernah dengan tangan.

### Kesiapan peluncuran

Layar **Kesiapan Peluncuran** (Pengaturan) dan `php artisan central:launch-check` menampilkan apa
yang masih menghalangi sistem untuk dipakai sungguhan: sebelas pemeriksaan otomatis yang dihitung
ulang setiap kali dibaca, dan enam butir yang dinyatakan seorang administrator dengan nama, tanggal
dan buktinya. Perintah keluar dengan 0 hanya bila tidak ada yang terbuka; `deploy.sh` mencetaknya
setelah setiap rilis. Daftar lengkapnya ada di Lampiran D.

### Pengawasan keamanan

`php artisan central:security-watch` membaca Log Aktivitas untuk tanda serangan atau penyalahgunaan.
Dijadwalkan setiap sepuluh menit dengan jendela dua puluh menit; tumpang tindihnya diserap oleh
penahan per temuan (satu laporan per enam jam untuk subjek yang sama).

| Temuan | Ambang (`ops.security`) | Tingkat |
|---|---|---|
| Tebakan kata sandi dari satu alamat | 10 kegagalan dalam jendela | kritis |
| Tebakan kata sandi terhadap satu akun | 5 kegagalan dalam jendela | peringatan |
| Administrator masuk dari alamat yang belum terlihat | 90 hari | peringatan |
| Hak atau keanggotaan grup berubah | setiap kejadian | peringatan |
| Pengguna menjadi administrator | setiap kejadian | kritis |
| Segregation of Duties dimatikan | setiap kejadian | kritis |
| Daftar harga diterbitkan melewati rem pengaman | setiap kejadian | peringatan |
| Nilai, tanggal atau pelanggan penerimaan yang sudah diposting berubah | setiap kejadian | kritis |
| Penerimaan atau faktur dihapus di luar jam kerja | di luar 07.00 sampai 19.00 | peringatan |

Kartu Keamanan di layar **Operasi** menampilkan temuan hari terakhir dengan aturan yang sama,
kegagalan masuk hari itu per guard, dan sepuluh login staf terakhir beserta alamatnya. Layar yang
sama menampilkan tujuh pemeriksaan kesehatan, status cadangan (belum pernah, gagal, basi, lokal,
atau baik) dengan sepuluh run terakhir, dan temuan integritas; cadangan juga bisa diminta dari sana.

## Pertahanan server (tim biru)

`docs/BLUE-TEAM.md` adalah runbook pertahanan server. Kerangkanya:

![Topologi server Central](diagrams/topologi-server.svg)

### Pengerasan dengan harden.sh

`sudo bash deploy/harden.sh <domain> <monitor-user>` dijalankan setelah `provision.sh`, **dari sesi
sebagai pengguna `central` yang dibuka dengan kunci SSH Anda sendiri**:

| Lapisan | Isi |
|---|---|
| sshd | `deploy/sshd/00-central.conf`: hanya kunci, root dilarang, hanya pengguna `central`, tiga percobaan, tanpa forwarding, sesi menganggur diputus |
| Pembaruan | `unattended-upgrades` untuk pembaruan keamanan harian, tanpa reboot otomatis |
| auditd | `deploy/auditd/central.rules` mengawasi `.env` (kunci `central-env`), `/etc/ssh` (`sshd`), sudoers (`sudoers`), berkas identitas (`identity`), Caddy, CrowdSec, Docker, auditd dan kit `deploy/` |
| CrowdSec | Agen dan bouncer firewall, dengan skenario sshd, Caddy dan skenario Central yang membaca log keamanan; blokir empat jam di firewall, semua port; di belakang Cloudflare blokir itu hanya menahan penebak SSH, dan alamat Cloudflare sendiri tidak pernah diblokir |
| Docker | Port terpublikasi hanya di loopback; dipakai untuk tumpukan pemantauan. Docker bawaan penyedia VPS dan pengaturannya dipertahankan |
| Caddy | Dipasang dan diperbarui oleh `deploy/caddy.sh` dari repositori resminya; situs `monitor.<domain>` di belakang basic auth Caddy, lalu login Grafana |

`ADMIN_IP=<alamat Anda> sudo -E bash deploy/harden.sh …` menjaga alamat Anda dari daftar CrowdSec.

Langkah SSH dikerjakan `deploy/ssh-lock.sh` dan tidak bisa mengunci Anda di luar. Ia hanya mulai bila
dijalankan dengan `sudo` oleh `central` dan pengguna itu punya kunci yang berlaku terus serta boleh
membuka sesi penuh. Setelah mengunci, ia menunggu: buka jendela **baru** dan masuk dengan
`ssh central@<domain>`. Bila tidak ada yang masuk dalam lima menit, atau skrip terputus, SSH
dikembalikan seperti semula. Pada akhirnya `ssh root@<domain>` harus ditolak. Firewall di panel penyedia VPS menjadi kunci kedua:
port 22 dari alamat Anda, 80 dan 443 dari mana saja, selebihnya tertutup.

### Tumpukan pemantauan

`deploy/monitoring/` memasang tujuh layanan di server yang sama, semuanya di jaringan host dan
loopback: Grafana, Loki, Prometheus, Alloy, node exporter, postgres exporter dan redis exporter.
Grafana dijangkau hanya lewat Caddy di `monitor.<domain>`. Empat belas aturan peringatan
diprovisi di `deploy/monitoring/grafana/provisioning/alerting/rules.yaml` dan dikirim ke email
pemilik (`ALERT_EMAIL`):

| Kelompok | Aturan |
|---|---|
| Akses ke server | Login SSH diterima; `sudo` dipakai; berkas penentu akses berubah; port mendengarkan di luar allowlist |
| Serangan ke aplikasi | Lonjakan blokir CrowdSec; login panel gagal; galat server |
| Sumber daya | CPU sibuk setengah jam; lonjakan lalu lintas keluar; disk di atas 80 %; sertifikat kedaluwarsa dalam dua minggu |
| Aplikasi | Antrean menumpuk; job gagal; tidak ada cadangan luar server terverifikasi dalam 26 jam | Cron root menjalankan
pengumpul port tak terduga dan masa berlaku sertifikat setiap lima menit, serta pengiriman log
kemarin ke bucket pukul 03.00 dengan kunci yang bisa menulis tetapi tidak bisa menghapus.

> **Perhatian:** Server tidak bisa melaporkan bahwa dirinya mati. Satu pemeriksaan HTTPS eksternal
> (layanan uptime pilihan Anda yang mengawasi `https://<domain>/up` dan sertifikatnya) adalah
> satu-satunya peringatan yang selamat bila server dimatikan. Pasang secara manual; kit tidak bisa
> melakukannya.

### Rutinitas dan insiden

| Kapan | Apa |
|---|---|
| Setiap bulan | Reboot kernel yang tertunda pada jam sepi; perbarui hub CrowdSec dan tinjau blokir; perbarui Caddy (`sudo bash deploy/caddy.sh <domain>`) dan, di belakang Cloudflare, jalankan `sudo bash deploy/cloudflare.sh check`; periksa tag image pemantauan; uji contact point Grafana; tinjau sepuluh login staf terakhir; `ausearch -k central-env` (hanya deploy yang membaca `.env`); pastikan satu arsip log per malam di bucket |
| Setiap kuartal | Latihan pemulihan (dinyatakan di Kesiapan Peluncuran); rotasi kata sandi basis data pemantauan dan admin Grafana; bandingkan allowlist port dengan `ss -tlnup`; tinjau `authorized_keys` dan sudoers; tinjau grup akses dan administrator di Central; periksa jejak auditd |
| Hari ada masalah | Isolasi dulu (firewall panel dan `sudo systemctl stop caddy`), `php artisan down` dan hentikan worker; kirim bukti keluar server sekarang; baca jejak; bila server dimasuki, **bangun ulang** dari cadangan, jangan dibersihkan; bila hanya aplikasi yang disalahgunakan, reset kata sandi, akhiri sesinya, dan balikkan tindakannya lewat dokumen, tidak pernah lewat ledger; rotasi semua rahasia yang mungkin terbaca |

Membangun ulang di VPS baru mengikuti langkah yang sama dengan instalasi pertama, dengan rahasia
**baru** tetapi `APP_KEY` dan `BACKUP_ENCRYPTION_KEY` **lama** (keduanya dibutuhkan untuk membaca
cadangan), lalu `php artisan central:restore --force`. Domain diarahkan ke server baru paling akhir.
