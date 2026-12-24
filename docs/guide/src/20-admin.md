# 20. Owner dan administrasi

Bab ini untuk Pemilik (contoh: Hendra Wijaya), yang di sistem memakai grup **Administrator**, dan
untuk pengelola TI yang membantunya. Pemilik dapat melakukan semuanya, ditambah hal-hal yang hanya
boleh dilakukan Pemilik: mengatur pengguna dan grup akses, cabang, tim pelanggan, akun gudang,
preferensi dan aturan bisnis, membaca log aktivitas, memantau server, dan menyatakan kesiapan
peluncuran.

Satu hal yang tidak boleh dilakukan Pemilik: memverifikasi klaim yang ia ajukan sendiri. Dua kunci,
dua orang, termasuk Pemilik.

![Gambar: Peran dan hak akses di Central](diagrams/peran-akses.svg)

## Peran di Central

Setiap peran adalah satu grup akses. Program mengenali peran dari **kunci peran** grup, bukan dari
namanya, sehingga Pemilik boleh mengganti nama grup (misalnya menjadi Keuangan, Pembelian, Gudang
atau Penjualan) tanpa merusak apa pun.

| Peran | Kunci peran | Contoh orang | Pekerjaan utama |
|---|---|---|---|
| Administrator (Pemilik) | `administrator` | Hendra Wijaya | Semuanya, termasuk log aktivitas, cabang, staf, tim |
| Keuangan | `finance` | Rina Kartika | Penerimaan dan pembayaran, verifikasi klaim, piutang, pembukuan, tutup bulan, aset tetap, pajak |
| Marketing | `marketing` | Siti Rahayu | Menyetujui atau menolak pesanan pelanggannya, memantau utang mereka; membaca semua cabang |
| Sales | `sales` | Budi Santoso | Check-in, pesanan untuk pelanggannya, klaim pelunasan, retur dan biaya |
| Pembelian | `purchasing` | Agus Pratama | Stok, katalog, daftar harga, rantai pembelian, persetujuan hitung stok |
| Gudang | `warehouse` | Joko Susilo | Antrean pemenuhan gudangnya, daftar ambil, surat jalan, hitung stok |
| Portal | `portal` | (akun sistem) | Identitas yang dipakai portal saat membuat pesanan; bukan orang |

Grup **Accounting** bawaan tetap ada tetapi bukan peran Central.

> **Aturan:** Yang mencatat pembayaran tidak pernah mengubah nilai faktur. Yang dibayar dari penjualan
> tidak pernah menyetujui kreditnya. Yang menetapkan harga tidak menyetujui kredit dan tidak mencatat
> uang. Yang mengajukan klaim tidak pernah memverifikasinya. Setiap pengecualian tercatat dengan
> pelaku, nilai lama, nilai baru dan waktunya.

## UC 20.1 — Mengelola pengguna dan grup akses

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Karyawan baru masuk, pindah tugas, atau keluar; pembagian hak perlu diubah |
| **Prasyarat** | Masuk sebagai administrator |
| **Hasil** | Pengguna dapat masuk dengan hak sesuai grupnya, dibatasi pada cabang dan gudang yang ditetapkan |

### Langkah

Membuat atau mengubah pengguna:

1. Buka grup **Pengaturan**, lalu **Pengguna**, dan klik **Buat pengguna** (atau **Ubah** pada
   pengguna yang ada).
2. Pada bagian **Akun**, isi **Nama**, **Email** (alamat `@javaindo.org`, misalnya
   nama@javaindo.org), **Nomor ponsel** dan **Kata sandi** awal. Pilih **Jenis akses**:
   **Administrator** atau **Operator**. Pastikan **Aktif** menyala.
3. Pada tab **Grup akses**, centang grupnya di **Grup**.
4. Pada tab **Cabang**, centang cabang di **Boleh bekerja di cabang ini**, misalnya Jakarta (Pusat)
   PST atau Surabaya SBY.
5. Simpan.

Mengatur hak sebuah grup:

1. Buka **Pengaturan**, lalu **Akses Grup**. Daftar menampilkan **Nama grup**, jumlah **Pengguna**
   dan jumlah **Layar**.
2. Buka grupnya, atau klik **Buat grup** untuk grup baru.
3. Pada bagian umum, isi **Nama grup**, **Pembatasan akses** (**Ikuti batasan di Preferensi** atau
   **Dibatasi pada rentang waktu**, dengan jam **Dari** dan **Sampai**) dan **Catatan**.
4. Pada tab **Pengguna**, centang **Anggota** grup.
5. Pada tab **Hak akses layar**, centang lima hak untuk setiap layar: **Lihat**, **Buat**, **Ubah**,
   **Hapus** dan **Cetak**.
6. Pada tab **Hak akses khusus**, centang hak yang tidak terikat pada satu layar (lihat tabel di
   bawah).
7. Untuk memulai dari hak grup lain, klik **Salin hak akses dari…** dan pilih grupnya.
8. Simpan.

Membatasi gudang:

1. Buka **Persediaan**, lalu **Gudang**, dan buka gudangnya.
2. Pada tab **Pengguna**, matikan **Tersedia untuk semua pengguna**, lalu centang pengguna yang
   boleh memakai gudang itu.

| Hak akses khusus | Bawaan di Central |
|---|---|
| **Lihat HPP dan margin barang** | Pembelian, Administrator |
| **Ubah harga jual pada dokumen** | Administrator |
| **Lihat data kredit pelanggan** | Sales, Marketing, Keuangan, Administrator |
| **Simpan dokumen yang melebihi batas kredit** | Keuangan, Administrator |
| **Buka kembali periode yang ditutup** | Administrator |
| **Simpan transaksi bertanggal sebelum hari ini** | Administrator |
| Mengubah transaksi pengguna lain | Administrator |
| **Hapus transaksi yang sudah diposting** | Administrator |
| **Setujui transaksi** | Marketing, Pembelian, Administrator |
| **Ekspor daftar dan laporan** | Keuangan, Administrator |

### Layar

![Gambar: Layar Pengguna dengan daftar staf dan status 2FA](img/pengguna.jpg)

![Gambar: Akses Grup dengan tab Hak akses layar dan Hak akses khusus](img/grup-akses.jpg)

### Aturan & penolakan

- Pengguna tidak pernah dihapus, hanya dinonaktifkan dengan **Nonaktifkan** dan dipulihkan dengan
  **Aktifkan kembali**. Namanya tetap tercatat pada semua yang pernah ia input, setujui atau ubah.
  Pengguna yang dinonaktifkan saat sedang masuk dikeluarkan pada klik berikutnya.
- Menonaktifkan ditolak untuk diri sendiri, untuk administrator aktif terakhir, dan untuk orang yang
  masih dibutuhkan sebuah persetujuan (penyetuju bernama pada aturan, satu-satunya anggota aktif grup
  penyetuju, atau orang yang ditunggu dokumen). Ganti dulu orang itu pada aturan persetujuan.
- Grup peran Central tidak bisa dihapus. Grup itu boleh diganti nama atau dikosongkan.
- Pengguna yang dibatasi cabang hanya melihat data cabangnya (dan data tanpa cabang), hanya mencatat
  ke cabangnya, dan menjalankan laporan untuk satu cabangnya.
- Sales harus terdaftar di cabang pelanggannya; Marketing harus boleh melihat semua cabang.
- Perubahan hak, hak khusus dan keanggotaan dicatat di log aktivitas, dan pengawasan keamanan
  memberi tahu para administrator setiap kali hak berubah atau seseorang dijadikan administrator.

Untuk menerapkan ulang matriks hak Central pada grup peran (misalnya setelah pembaruan sistem),
pengelola TI menjalankan di server:

```
php artisan central:reshape-groups --dry-run
php artisan central:reshape-groups
```

Perintah pertama hanya menampilkan grup yang akan berubah. Perintah kedua menerapkannya; setiap grup
yang berubah dicatat di log aktivitas dengan hak sebelum dan sesudahnya. Hak yang ditambahkan tangan
pada grup peran akan tertimpa, jadi periksa hasil `--dry-run` lebih dulu.

## UC 20.2 — Mengimpor staf dan menegakkan domain email

| | |
|---|---|
| **Aktor** | Pemilik bersama pengelola TI, di server |
| **Pemicu** | Peluncuran awal dengan banyak staf sekaligus; staf lama masih memakai alamat di luar domain perusahaan |
| **Prasyarat** | Akses ke server; akun administrator Pemilik sudah memakai alamat `@javaindo.org` |
| **Hasil** | Login staf dibuat dari satu berkas CSV; hanya alamat `@javaindo.org` yang bisa memegang login staf aktif |

Langkah-langkah di bawah dikerjakan di baris perintah server, di folder aplikasi.

### Langkah

Menegakkan domain email:

1. Pastikan akun administrator Pemilik sudah memakai alamat `@javaindo.org`.
2. Isi `STAFF_EMAIL_DOMAIN=javaindo.org` di berkas `.env`, lalu jalankan
   `php artisan config:cache`.
3. Jalankan `php artisan central:staff-domain`. Perintah ini menampilkan login aktif di luar domain
   (email, nama, jenis akses) tanpa mengubah apa pun.
4. Bila daftar sudah benar, jalankan `php artisan central:staff-domain --apply` untuk menonaktifkan
   login-login itu. Setiap login yang dinonaktifkan tercatat di log aktivitas.

Mengimpor staf:

1. Tulis berkas CSV di server dengan baris judul `email,role,name,branches`. Contoh (alamat dan
   nama hanya ilustrasi):

   ```
   email,role,name,branches
   nama1@javaindo.org,finance,Nama Staf Satu,PST
   nama2@javaindo.org,sales,Nama Staf Dua,SBY
   nama3@javaindo.org,marketing,Nama Staf Tiga,
   nama4@javaindo.org,warehouse,Nama Staf Empat,PST
   ```

2. Jalankan uji coba: `php artisan central:import-staff staf.csv --dry-run`. Sistem memeriksa
   berkas dan menampilkan login yang akan dibuat, tanpa menulis apa pun.
3. Bila hasilnya benar, jalankan `php artisan central:import-staff staf.csv`.
4. Sistem menampilkan tabel email, nama, peran, cabang dan **kata sandi sementara** setiap login baru.
   Kata sandi sementara hanya ditampilkan sekali ini.
5. Serahkan setiap kata sandi sementara secara pribadi kepada pemiliknya. Setiap orang wajib
   menggantinya saat pertama kali masuk.
6. **Hapus berkas CSV** dari server.

Isi kolom berkas:

- `email`: alamat login; harus email yang valid, dan di domain perusahaan bila aturan domain
  berlaku.
- `role`: `finance`, `marketing`, `sales`, `purchasing`, `warehouse`, atau kosong.
- `name`: nama tampilan; bila kosong, dibentuk dari bagian depan email.
- `branches`: kode cabang. Beberapa cabang ditulis berurutan dengan pemisah garis tegak, misalnya
  `PST|SBY`. Kosong berarti cabang bawaan. Marketing selalu mendapat semua cabang aktif.
- `password` (kolom kelima, opsional): kata sandi yang dipakai apa adanya, paling sedikit 12
  karakter. Kata sandi dari berkas tidak pernah ditampilkan atau dicatat, dan tidak diminta diganti
  saat masuk pertama.

Opsi perintah:

- `--dry-run`: periksa berkas dan tampilkan hasilnya tanpa menulis apa pun.
- `--update-existing`: untuk login yang sudah ada, atur kata sandinya (dan perannya, bila diisi)
  dari kolom `password`.

### Aturan & penolakan

- Administrator tidak dibuat lewat impor, melainkan di layar **Pengguna**.
- Login yang sudah ada dibiarkan apa adanya, kecuali dengan `--update-existing` dan kolom `password`
  yang terisi.
- Baris dilewati dengan peringatan bila emailnya tidak valid, perannya tidak dikenal, kata sandinya
  kurang dari 12 karakter, atau kode cabangnya tidak ada.
- Setelah aturan domain berlaku, layar **Pengguna** dan setiap impor menolak login aktif di luar
  domain dengan pesan "Hanya alamat @javaindo.org yang dapat masuk ke ERP." Akun sistem Portal dan
  System dikecualikan karena tidak pernah dipakai masuk.
- `central:staff-domain --apply` tidak menonaktifkan administrator aktif terakhir; buat dulu
  administrator `@javaindo.org` milik Pemilik.
- Setiap login yang dibuat atau diubah lewat impor tercatat di log aktivitas.

> **Perhatian:** Berkas CSV dan kata sandi sementara adalah rahasia. Jangan mengirimnya lewat
> obrolan grup atau email bersama, jangan menyalinnya ke dokumen, dan hapus berkas CSV segera
> setelah impor selesai.

## UC 20.3 — Menetapkan tim pelanggan

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Pelanggan baru, atau pembagian kerja sales dan marketing berubah |
| **Prasyarat** | Ada pengguna aktif di grup Sales dan grup Marketing |
| **Hasil** | Pelanggan memiliki satu kursi sales dan satu kursi marketing |

Tim pelanggan menentukan siapa yang menangani pelanggan. Kursi marketing menyetujui atau menolak
pesanan pelanggan itu; kursi sales membuat pesanan dan mengajukan klaim untuknya. Keduanya menerima
pemberitahuan utang dan pengingat ulang tahun kontak pelanggan.

### Langkah

1. Buka grup **Penjualan**, lalu **Tim Pelanggan**.
2. Saring dengan **Kursi sales**, **Kursi marketing**, atau **Tim lengkap** untuk menemukan pelanggan
   yang timnya belum lengkap. Kursi kosong tertulis "belum ditetapkan".
3. Klik **Tetapkan tim** pada pelanggan.
4. Pilih **Kursi sales** (anggota grup Sales yang bekerja di cabang pelanggan) dan **Kursi marketing**
   (anggota grup Marketing; marketing melihat semua cabang).
5. Simpan. Pesan "Tim … tersimpan" muncul.

### Layar

![Gambar: Tim Pelanggan dengan Budi Santoso di kursi sales dan Siti Rahayu di kursi marketing](img/tim.jpg)

### Aturan & penolakan

- Hanya administrator yang menetapkan tim.
- Penetapan ditolak bila sales bukan anggota grup Sales, sales tidak boleh bekerja di cabang
  pelanggan, marketing bukan anggota grup Marketing, marketing tidak boleh melihat semua cabang,
  atau pengguna tidak aktif.
- Setiap penetapan tercatat di log aktivitas.
- Pelanggan yang belum punya kursi marketing mengikuti aturan persetujuan bawaan.

## UC 20.4 — Mengikat akun gudang

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Gudang baru dibuka, atau petugas gudang berganti |
| **Prasyarat** | Petugas memiliki login aktif di grup Gudang |
| **Hasil** | Akun terikat ke satu gudang saja dan ditempatkan di cabang gudang itu |

Prinsipnya: **satu gudang, satu akun aktif**. Akun gudang hanya melihat gudangnya sendiri:
antrean pemenuhan, daftar ambil, surat jalan, lembar hitung, stok dan umur stoknya.

### Langkah

1. Buka grup **Persediaan**, lalu **Akun Gudang**. Daftar menampilkan **Gudang**, **Cabang**,
   **Akun** (tertulis "tidak ada" bila kosong) dan **Status** gudang.
2. Klik **Ikat akun** pada gudang, misalnya Gudang Jakarta.
3. Pilih **Akun gudang** (anggota aktif grup Gudang, misalnya Joko Susilo), lalu simpan.

Serah terima ke petugas baru:

1. Nonaktifkan akun petugas lama di layar **Pengguna**, atau klik **Lepas** pada gudangnya.
2. Ikat akun petugas baru ke gudang itu.

### Layar

![Gambar: Akun Gudang dengan akun yang terikat ke setiap gudang](img/akun-gudang.jpg)

### Aturan & penolakan

- Hanya administrator yang mengikat dan melepas akun gudang.
- Mengikat ditolak bila gudang masih dipegang akun aktif lain: "… dipegang …: satu gudang, satu
  akun. Nonaktifkan akun lama dulu."
- Mengaktifkan kembali akun lama di samping akun baru juga ditolak.
- Mengikat memindahkan akun ke cabang gudang itu dan melepaskannya dari gudang lain.
- Setiap pengikatan dan pelepasan tercatat di log aktivitas.

## UC 20.5 — Mengatur preferensi dan aturan bisnis

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Kebijakan perusahaan berubah, atau persiapan peluncuran |
| **Prasyarat** | Masuk sebagai administrator |
| **Hasil** | Aturan baru berlaku untuk semua dokumen berikutnya; setiap perubahan tercatat dengan nilai lama dan baru |

**Preferensi** (grup **Pengaturan**) adalah satu-satunya tempat setiap saklar sistem. Tabnya:
**Perusahaan**, **Fitur**, **Pajak**, **Penjualan**, **Pembelian**, **Pembatasan**, **Akun Bawaan**,
**Lainnya** dan **Aturan Bisnis**.

| Aturan pada tab Aturan Bisnis | Nilai Central | Artinya |
|---|---|---|
| **Pesanan penjualan menunggu persetujuan sebelum dapat dikirim atau difakturkan** | Menyala | Setiap pesanan disetujui marketing pelanggan atau Pemilik; persetujuan menetapkan harga, menjalankan pemeriksaan kredit dan memesankan stok |
| **Pemisahan tugas: yang menginput dokumen tidak pernah menyetujui atau memverifikasinya** | Menyala | Yang menginput atau terakhir mengubah dokumen tidak menyetujui, tidak mencatat pencairan giro, dan tidak mencocokkan baris bank dokumen itu |
| **Izinkan stok minus** | Mati | Pengiriman atau penyesuaian yang membuat stok di bawah nol ditolak |
| **Tandai pelanggan bila ada faktur belum dibayar lebih dari (hari)** | 120 | Pemberitahuan utang dikirim kepada pelanggan dan timnya; spanduk muncul di portal |
| **Bekukan pelanggan bila ada faktur belum dibayar lebih dari (hari)** | 150 | Tidak ada pesanan baru yang disetujui atau diajukan dari portal sampai faktur itu lunas |

### Langkah

1. Buka **Pengaturan**, lalu **Preferensi**.
2. Pilih tab **Aturan Bisnis**.
3. Ubah saklar atau angka hari.
4. Klik **Simpan preferensi**.

Pengaturan lain yang penting sebelum peluncuran:

- Tab **Perusahaan** dan **Pajak**: nama legal, alamat dan NPWP yang tercetak pada setiap dokumen.
- Tab **Pembatasan**: nyalakan **Administrator masuk dengan faktor kedua**. Setiap administrator
  lalu memasang aplikasi autentikator di profilnya sebelum layar lain terbuka.
- Tab **Lainnya**: bahasa perusahaan, format angka dan tanggal, serta kelompok umur piutang.

### Layar

![Gambar: Preferensi dengan tab Aturan Bisnis](img/preferensi.jpg)

### Aturan & penolakan

- Umur faktur untuk pemberitahuan dan pembekuan dihitung sejak pesanannya disetujui. Hari
  pemberitahuan dan pembekuan sama untuk semua jenis pelanggan.
- Pembekuan berlaku tegas **setelah** 150 hari dan langsung terangkat saat faktur yang menua itu
  lunas. Tidak ada status beku yang disimpan; semuanya dihitung.
- Mematikan **Pemisahan tugas** dicatat di log aktivitas dan memicu peringatan pengawasan keamanan
  kepada para administrator.
- Setiap perubahan preferensi tercatat dengan nilai lama dan nilai baru.

## UC 20.6 — Memakai notifikasi, kalender dan ulang tahun pelanggan

| | |
|---|---|
| **Aktor** | Setiap staf yang menerima pengingat (notifikasi); Pemilik, Keuangan, Marketing dan Sales (Kalender) |
| **Pemicu** | Pengingat terjadwal; perencanaan minggu atau bulan |
| **Prasyarat** | Untuk ulang tahun: tanggal lahir kontak sudah diisi pada data pelanggan |
| **Hasil** | Staf tahu apa yang harus dikerjakan hari ini dan apa yang akan jatuh tempo |

**Notifikasi**, dibuka dari menu avatar di kanan atas, menampilkan pengingat untuk pengguna itu dan
diperbarui setiap menit. (Lonceng di bagian atas panel hanya untuk dokumen yang menunggu
persetujuan Anda.) Setiap pengingat dikirim juga lewat email dalam bahasa perusahaan.

| Pengingat | Waktu (WIB) | Penerima |
|---|---|---|
| Pantauan pengiriman: pesanan yang sudah 30 hari sejak disetujui | Setiap pagi 06.30 | Para administrator dan marketing pelanggan |
| Ulang tahun kontak pelanggan, tiga hari sebelum dan pada harinya | Setiap pagi 07.00 | Tim pelanggan (sales dan marketing) dan para administrator |
| Bulan yang belum ditutup lebih dari sepuluh hari | Setiap pagi 07.30 | Keuangan dan para administrator |
| Lembar hitung yang belum dihitung atau belum disetujui | Setiap pagi 08.00 | Akun gudang yang bersangkutan dan Pembelian |

### Langkah

Notifikasi:

1. Klik avatar Anda di kanan atas, lalu **Notifikasi**.
2. Klik **Lihat** pada notifikasi untuk langsung membuka layar yang dimaksud.

Kalender:

1. Buka **Perusahaan**, lalu **Kalender**.
2. Pilih tampilan **Bulan**, **Minggu** atau **Agenda** (30 hari ke depan). Klik **Hari ini** untuk
   kembali ke hari ini.
3. Baca isinya: faktur jatuh tempo, tagihan pemasok yang harus dibayar, giro masuk dan keluar,
   transaksi berulang, akhir bulan, catatan, ditambah dari Central: **Lembar hitung jatuh tempo**,
   **Ulang tahun**, **Pengiriman lewat 30 hari** (pesanan yang belum terkirim semua 30 hari setelah
   disetujui) dan **Akhir tahun** fiskal.
4. Klik **Buat catatan** untuk menambah catatan sendiri.

Ulang tahun kontak pelanggan:

1. Buka **Penjualan**, lalu **Pelanggan**, dan buka pelanggannya.
2. Pada tab **Kontak**, isi kolom **Ulang tahun** untuk orang yang bersangkutan.
3. Simpan.

### Layar

![Gambar: Kalender dengan tampilan bulan dan legenda jenis acara](img/kalender.jpg)

### Aturan & penolakan

- Setiap orang hanya melihat jenis acara yang boleh ia buka. Ulang tahun tampil bagi yang boleh
  membuka Pelanggan, dalam cabangnya; lembar hitung bagi yang boleh membuka Lembar Hitung; akhir tahun
  bagi yang boleh membuka Proses Akhir Bulan.
- Tanggal lahir adalah data pribadi menurut UU PDP. Tanggal itu ikut diekspor bersama data pribadi
  pelanggan lainnya dan **tidak pernah** dikirim ke pelanggan.
- Pengingat ulang tahun dikirim sekali per kontak, per tahun, untuk setiap tenggat (tiga hari
  sebelum dan pada harinya).

## UC 20.7 — Membaca log aktivitas

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Pertanyaan "siapa mengubah ini, kapan?", pemeriksaan rutin, atau kejadian mencurigakan |
| **Prasyarat** | Masuk sebagai administrator |
| **Hasil** | Pemilik melihat siapa melakukan apa, kapan, dari alamat mana, dengan rinciannya |

### Langkah

1. Buka **Perusahaan**, lalu **Log Aktifitas**.
2. Saring dengan tanggal transaksi, waktu pencatatan, **Jenis transaksi**, **Pengguna** atau
   **Aksi**.
3. Baca kolom **Tanggal transaksi**, **Referensi**, **Aksi**, **Jenis transaksi**, **Waktu**,
   **Pengguna**, **Email** dan **Alamat IP**.
4. Klik **Lihat** pada baris untuk membuka **Rincian**: nilai sebelum dan sesudah, atau keterangan
   lain dari peristiwa itu.

### Layar

![Gambar: Log Aktifitas dengan penyaring jenis transaksi, pengguna dan aksi](img/log-aktivitas.jpg)

### Aturan & penolakan

- Log aktivitas hanya bertambah. Tidak ada baris yang bisa diubah atau dihapus, termasuk oleh
  administrator.
- Setiap percobaan masuk, berhasil maupun gagal, di panel staf dan di portal, tercatat sebagai baris.
- Log mencatat bahwa isian rahasia berubah (misalnya rahasia faktor kedua), tetapi tidak pernah
  nilainya. Kata sandi tidak pernah dicatat.
- Perubahan jurnal dapat dibaca terpisah di **Log Aktifitas Jurnal** (grup Buku Besar).

## UC 20.8 — Memantau Operasi

| | |
|---|---|
| **Aktor** | Pemilik, dibantu pengelola TI |
| **Pemicu** | Peringatan email dari sistem, atau pemeriksaan rutin bulanan |
| **Prasyarat** | Masuk sebagai administrator |
| **Hasil** | Pemilik tahu keadaan server sekarang: kesehatan, cadangan, keutuhan buku dan keamanan |

Layar **Operasi** (grup **Pengaturan**) hanya untuk administrator. Isinya empat bagian:

| Bagian | Isi |
|---|---|
| **Kesehatan** | Tujuh pemeriksaan, masing-masing **Sehat**, **Waspada** atau **Gawat**: PostgreSQL, **Cache dan antrean (Redis)**, **Antrean kerja**, **Job gagal**, **Penjadwal**, **Cadangan** dan **Ruang disk** |
| **Cadangan** | Keadaan cadangan (belum pernah, gagal, usang, masih di server ini, atau aman di luar server) dan sepuluh cadangan terakhir |
| **Keutuhan buku** | Setiap angka tersimpan (stok, biaya rata-rata, nilai terbayar, reservasi) dibandingkan dengan bukunya; selisih tampil sebagai **Temuan** |
| **Pengawasan keamanan** | Temuan keamanan sehari terakhir, **Login gagal, sehari terakhir** per panel staf dan portal, dan **Login staf terakhir** dengan alamatnya |

### Langkah

1. Buka **Pengaturan**, lalu **Operasi**.
2. Baca bagian **Kesehatan**. Semua pemeriksaan diukur saat layar dibuka; klik **Periksa lagi** untuk
   mengukur ulang.
3. Baca bagian **Cadangan**. Untuk membuat cadangan segera, klik **Jalankan cadangan sekarang**; pesan
   **Cadangan diantrekan** muncul dan barisnya tampil setelah selesai.
4. Baca bagian **Keutuhan buku**. Bila ada temuan, cari dokumen di balik selisihnya; layar ini tidak
   memperbaiki apa pun.
5. Baca bagian **Pengawasan keamanan**. Pastikan setiap alamat di **Login staf terakhir** adalah
   alamat yang Anda kenal.

### Layar

![Gambar: Operasi dengan kartu Kesehatan, Cadangan, Keutuhan buku dan Pengawasan keamanan](img/operasi.jpg)

### Aturan & penolakan

- Cadangan dibuat setiap malam pukul 02.15 WIB: basis data dan berkas dienkripsi, disimpan di lokasi
  yang dikonfigurasi, dibaca ulang untuk diverifikasi, lalu dipangkas menjadi 14 cadangan harian dan
  12 bulanan. Cadangan terbaru tidak pernah dihapus.
- Pemeriksaan keutuhan buku berjalan setiap malam pukul 01.30 WIB dan hanya melapor.
- Pemulihan dilakukan pengelola TI di server: latihan pemulihan selalu ke basis data percobaan, dan
  basis data utama hanya dipulihkan dengan perintah yang dikonfirmasi tegas.

### Siapa diberi tahu

- Setiap jam, pemeriksaan kesehatan mengirim email kepada semua administrator aktif (dan alamat
  tambahan bila dikonfigurasi) untuk setiap kejadian **Gawat**, paling banyak sekali per enam jam,
  dan aktif lagi setelah server pulih.
- Setiap malam, temuan keutuhan buku dikirim lewat email selama selisih masih ada.
- Setiap sepuluh menit, pengawasan keamanan melaporkan temuan baru lewat email (dan WhatsApp bila
  penyedianya sudah dikonfigurasi), sekali per enam jam untuk subjek yang sama. Temuannya antara lain:
  tebakan kata sandi dari satu alamat atau ke satu akun, administrator masuk dari alamat yang belum
  pernah terlihat dalam 90 hari, hak atau keanggotaan berubah, Pemisahan tugas dimatikan, daftar harga
  terbit melewati rem pengaman, penerimaan penjualan yang nilai, tanggal atau pelanggannya diubah, dan
  faktur atau penerimaan yang dihapus di luar jam kerja.

## UC 20.9 — Memeriksa Kesiapan Peluncuran

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Persiapan sebelum pelanggan memakai sistem, dan pemeriksaan setelah setiap rilis |
| **Prasyarat** | Masuk sebagai administrator |
| **Hasil** | Semua butir hijau: sistem siap dipakai pelanggan |

Layar **Kesiapan Peluncuran** (grup **Pengaturan**) memuat dua kelompok butir. Jumlah butir yang
belum selesai tampil di bagian atas layar.

**Diperiksa sistem** (dihitung ulang setiap kali layar dibuka; tidak bisa dicentang tangan):

| Butir | Yang diperiksa |
|---|---|
| **Lingkungan produksi** | Mode produksi, mode debug mati, alamat aplikasi https |
| **Email dikonfigurasi** | Pengirim email sungguhan, bukan log |
| **Identitas perusahaan** | Nama, alamat dan NPWP terisi di Preferensi |
| **Rincian kontak situs** | Telepon, WhatsApp dan email situs bukan nilai contoh |
| **Mitra di situs** | Tidak ada mitra yang masih bernama contoh |
| **Daftar harga terbit** | Paling tidak satu versi daftar harga sudah diterbitkan |
| **Kata sandi staf** | Tidak ada akun aktif yang memakai kata sandi lemah bawaan |
| **Faktor kedua administrator** | Administrator wajib masuk dengan aplikasi autentikator |
| **Cadangan di luar server** | Ada cadangan terverifikasi yang tersimpan di luar server |
| **Keutuhan buku** | Tidak ada selisih antara angka tersimpan dan bukunya |
| **Faktur sungguhan** | Satu pesanan sudah berjalan sampai faktur yang disetujui |

**Dinyatakan orang** (sistem tidak bisa memeriksanya; yang dicatat adalah nama, tanggal dan bukti):

| Butir | Bukti yang ditulis |
|---|---|
| **PSE Lingkup Privat terdaftar** | Nomor PB-UMKU dari pendaftaran di Komdigi lewat OSS |
| **KBLI mencakup grosir daring** | Kode KBLI di izin usaha |
| **Halaman hukum ditinjau** | Siapa yang membaca kebijakan privasi dan syarat penjualan, dan kapan |
| **Nilai komersial ditetapkan** | Denda, batas klaim dan forum sengketa di layar Situs web memang yang berlaku |
| **Format faktur diperiksa** | Faktur cetak memuat nama, NPWP, alamat dan rekening yang benar; ekspor Coretax terimpor tanpa galat |
| **Pemulihan dilatih** | Tanggal latihan pemulihan dari cadangan semalam ke basis data percobaan, dan angka yang dicocokkan |

### Langkah

1. Buka **Pengaturan**, lalu **Kesiapan Peluncuran**.
2. Untuk butir **Diperiksa sistem** yang merah, baca keterangan dan petunjuk perbaikannya, bereskan
   penyebabnya, lalu buka layar lagi.
3. Untuk butir **Dinyatakan orang**, klik **Nyatakan**, isi **Bukti atau rujukan**, lalu simpan.
   Butir tampil dengan nama Anda, tanggal dan bukti yang ditulis.
4. Bila pernyataan ternyata keliru, klik **Tarik**, isi **Alasan**, lalu simpan.
5. Ulangi sampai layar menulis "Tidak ada yang tersisa."

### Layar

![Gambar: Kesiapan Peluncuran dengan butir Diperiksa sistem dan Dinyatakan orang](img/kesiapan-luncur.jpg)

### Aturan & penolakan

- Hanya administrator yang menyatakan dan menarik pernyataan. Setiap pernyataan dan penarikan
  tercatat di log aktivitas.
- Butir yang diperiksa sistem dapat kembali merah kapan saja bila keadaannya berubah, misalnya
  cadangan berhenti berjalan.
- Daftar yang sama tersedia di server dengan `php artisan central:launch-check`, yang selesai dengan
  kode 0 hanya bila tidak ada butir tersisa. Skrip rilis menampilkannya setelah setiap rilis.
- Latihan pemulihan diulang setiap triwulan dan dinyatakan lagi di layar ini.

## UC 20.10 — Memutuskan Permintaan Otorisasi

| | |
|---|---|
| **Aktor** | Owner (memutuskan); Sales, Marketing, Pembelian dan Keuangan (meminta dan melihat permintaannya sendiri) |
| **Pemicu** | Notifikasi **… meminta penghapusan …** atau **… meminta perubahan …**, atau faktur yang menunggu Owner |
| **Prasyarat** | Hak Lihat pada **Permintaan Otorisasi** (kelompok Perusahaan) |
| **Hasil** | Faktur dihapus atau data kunci diubah hanya dengan persetujuan Owner, dan setiap keputusan tercatat |

Tiga hal menunggu Owner bila dilakukan orang lain:

| Yang diminta | Dari mana | Bila disetujui |
|---|---|---|
| Menghapus faktur penjualan | Tombol **Minta Owner menghapus** di halaman faktur, dengan alasan | Faktur dihapus beserta jurnalnya, lewat pemeriksaan yang sama dengan penghapusan biasa |
| Mengubah data kunci pelanggan | Formulir pelanggan: isian kunci ditahan saat disimpan | Nilai baru ditulis ke pelanggan |
| Mengubah data kunci barang | Formulir barang: isian kunci dan rasio satuan ditahan saat disimpan | Nilai baru ditulis ke barang |

Faktur yang direvisi dan faktur di bawah modal tidak lewat permintaan: faktur itu sendiri menunggu
persetujuan Owner, dan tampil di tabel **Faktur penjualan yang menunggu Owner** di atas layar ini.

### Langkah (Owner)

1. Buka **Perusahaan**, lalu **Permintaan Otorisasi**.
2. Tabel atas memuat faktur yang menunggu Owner dengan **Alasan** (**Di bawah modal** atau
   **Direvisi**). Klik **Buka faktur**, periksa, lalu setujui di halaman faktur.
3. Tabel bawah memuat permintaan, bawaan saringan **Menunggu Owner**. Kolom **Rincian** menulis
   setiap isian **dari** nilai lama **menjadi** nilai baru, lalu **Alasan** dari peminta.
4. Klik **Setujui** (catatan boleh diisi) atau **Tolak** (alasan wajib).
5. Peminta menerima notifikasi berisi keputusan dan catatannya.

![Gambar: Layar Permintaan Otorisasi](img/otorisasi.jpg)

### Langkah (peminta)

1. Simpan perubahan seperti biasa, atau klik **Minta Owner menghapus** di faktur.
2. Pantau di **Permintaan Otorisasi**: Anda hanya melihat permintaan Anda sendiri.
3. Selama masih menunggu, permintaan dapat ditarik dengan **Tarik**.

### Aturan & penolakan

- Hanya Owner yang memutuskan, dan tidak pernah permintaan yang ia ajukan sendiri: **Anda yang
  meminta; administrator lain yang memutuskan.**
- Penghapusan yang disetujui tetap tunduk pada kunci periode, pemblokir dan pelunasan. Bila ditolak
  sistem, misalnya faktur sudah menerima pembayaran, Owner melihat alasannya dan permintaan tetap
  menunggu.
- Perubahan hanya ditulis bila datanya masih sama dengan saat diminta. Bila sudah berubah,
  permintaan menjadi **Sudah berubah**: **… sudah berubah sejak diminta; ajukan lagi.**
- Perubahan oleh Owner sendiri langsung tersimpan tanpa permintaan.
- Nilai yang diminta, termasuk NPWP, disimpan terenkripsi; Log Aktivitas hanya mencatat nama isiannya.


## UC 20.11 — Mengelola perusahaan dan stafnya

| | |
|---|---|
| **Aktor** | Owner (administrator) |
| **Pemicu** | Perusahaan baru mulai memakai Central, atau seorang staf mulai atau berhenti bekerja di sebuah perusahaan |
| **Prasyarat** | Akun administrator. Layar ini hanya untuk administrator, apa pun hak grupnya |
| **Hasil** | Perusahaan punya pembukuan sendiri, dan hanya staf yang ditugaskan bisa membukanya |

Setiap perusahaan punya pembukuan sendiri: barang, stok, dokumen, jurnal, preferensi dan berkasnya.
Pelanggan sama di semua perusahaan (UC 11.1), dan kreditnya dihitung gabungan (UC 15.3). Akun staf
hanya satu untuk semua perusahaan. Situs publik dan portal pembeli selalu milik
perusahaan utama (Javaindo).

### Langkah

1. Buka **Perusahaan**, lalu **Perusahaan**. Tabel memuat setiap perusahaan dengan jumlah stafnya;
   perusahaan utama bertanda "Perusahaan utama: situs publik dan portal pembeli".
2. Untuk menambah perusahaan, klik **Perusahaan baru**. Isi **Nama**, **Nama singkat** (huruf kecil
   dan angka, tidak dapat diubah setelah dibuat), **NPWP**, bulan awal tahun buku, dan centang
   **Modul opsional** yang dipakai. Klik **Buat**. Perusahaan disiapkan seperti pemasangan pertama:
   mata uang dasar, data bawaan dan grup akses Central; prosesnya memerlukan sedikit waktu.
   Perusahaan baru langsung memuat setiap pelanggan perusahaan utama beserta kategori, jenis,
   kategori harga dan diskon, serta syarat pembayarannya.
3. Untuk mengubah perusahaan, klik **Ubah**. Di tab **Perusahaan**, ubah nama, logo, atau
   **Aktif untuk bekerja** (perusahaan utama selalu aktif).
4. Di tab **Staf**, centang akun yang boleh masuk ke perusahaan itu, lalu klik **Simpan**.
   Administrator selalu masuk ke setiap perusahaan.
5. Grup akses, cabang dan gudang staf diatur per perusahaan: buka perusahaan itu (menu profil,
   **Ganti perusahaan**), lalu layar **Pengguna** (UC 20.1). Akun yang dibuat di layar Pengguna
   langsung ditugaskan ke perusahaan yang sedang dibuka.

### Aturan & penolakan

- Setiap penugasan dan pencabutan tercatat di log aktivitas perusahaan yang bersangkutan. Akun yang
  dicabut tetap bernama di riwayatnya.
- Akun yang dicabut dari sebuah perusahaan kehilangan perannya di sana: grup akses, kursi gudang,
  serta hak tambahan dan pencabutan hak miliknya dihapus (tercatat di log), sehingga lonceng dan
  email perusahaan itu tidak lagi sampai kepadanya. Bila ditugaskan lagi, atur grupnya dari awal.
- Akun yang belum memilih perusahaan hanya bisa membuka halaman **Pilih perusahaan** dan keluar.
- Tautan cetak hanya mencetak di perusahaan tempat tautan itu dibuat. Setelah pindah perusahaan,
  tab cetak yang lama menampilkan pesan untuk pindah kembali, bukan dokumen perusahaan lain.
- Perusahaan yang dinonaktifkan tidak ditawarkan di halaman **Pilih perusahaan**; pembukuannya tetap.
- Nama singkat yang sudah dipakai atau tidak sesuai aturan ditolak.
