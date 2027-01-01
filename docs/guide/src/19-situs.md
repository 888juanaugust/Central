# 19. Situs publik

Situs publik adalah wajah perusahaan bagi siapa pun di internet: siapa perusahaan ini, apa yang
dijual, di mana cabangnya, bagaimana menjadi pelanggan, dan pintu masuk ke portal pembeli serta
panel staf. Situs terbuka, diindeks mesin pencari, dan tampil dengan nama dagang **Javaindo**.

Tiga hal berlaku di seluruh situs:

- **Tidak pernah menampilkan harga.** Harga ditetapkan per pelanggan dan hanya terlihat di portal
  setelah masuk. Kaki halaman setiap halaman menulis: "Khusus grosir. Harga ditetapkan per pelanggan
  dan tidak pernah ditampilkan untuk umum."
- **Dua bahasa.** Bahasa Indonesia lebih dulu, bahasa Inggris kedua. Tombol **EN** atau **ID** di
  kepala halaman mengganti bahasa, dan pilihan itu diingat selama satu tahun.
- **Dua halaman hukum selalu berbahasa Indonesia**, apa pun bahasa yang dipilih pengunjung.

## Halaman yang ada

| Halaman | Alamat | Isi |
|---|---|---|
| Beranda | `/` | Kardus pembuka dengan label pengiriman yang diisi calon pelanggan lalu dikirim lewat WhatsApp, promosi (bila ada), delapan kelompok suku cadang, siapa yang dilayani (toko sparepart dan distributor), tiga langkah menjadi pelanggan, fitur portal, galeri foto, tanya jawab |
| Tentang kami | `/tentang-kami` | Profil perusahaan, rincian perusahaan (nama legal, bentuk badan, NIB, tahun berdiri, kantor pusat, merek), delapan kelompok suku cadang beserta isinya, siapa yang dilayani, cara membuka akun |
| Mitra | `/mitra` | Pemasok, distributor dan mitra logistik, serta ajakan **Bekerja sama dengan kami** |
| Rencana pengembangan | `/rencana-pengembangan` | Apa yang sudah dibangun untuk pelanggan dan apa yang direncanakan; tautannya ada di kaki halaman |
| Kontak | `/kontak` | Telepon, WhatsApp, email, jam operasional, dan daftar cabang dengan alamat, telepon dan tautan peta |
| Kebijakan privasi | `/kebijakan-privasi` | Kebijakan privasi sesuai UU PDP 27/2022; selalu berbahasa Indonesia |
| Syarat penjualan | `/syarat-penjualan` | Syarat kredit, denda keterlambatan, retur, pengiriman dan pengaduan; selalu berbahasa Indonesia |
| Masuk | `/masuk` | Pilihan pintu: **Portal pelanggan** (**Masuk sebagai pelanggan**) atau **Panel staf** (**Masuk sebagai staf**) |

Tampilan situs adalah tumpukan kardus suku cadang: blok biru (kardus), lakban cokelat bertulis nama
dagang, serta kertas putih untuk label, alamat dan lembar buku tulis. Menu utama di kepala halaman
berisi **Tentang kami**, **Mitra** dan **Kontak**, ditambah tombol bahasa dan tombol **Masuk**; nama
dagang di kiri membawa pengunjung kembali ke beranda. Di ponsel, menu terlipat di bawah satu tombol. Situs juga menyediakan `robots.txt` (panel staf dan portal tidak
diindeks) dan `sitemap.xml` untuk mesin pencari.

Bagian lain yang tampil otomatis:

- **Label pengiriman** di kardus pembuka. Baris **Dari** memuat nama dagang saja; nama cabang
  tidak ditulis di label. Pengunjung mengisi
  **Kepada** (nama usaha), **Kota**, jenis usaha (toko atau distributor) dan **Isi** (kelompok suku cadang yang dibutuhkan),
  lalu klik **Kirim lewat WhatsApp**: WhatsApp terbuka dengan pesan yang sudah tersusun dari isian
  itu. Situs tidak menerima dan tidak menyimpan isian tersebut; isinya hanya berangkat di dalam
  pesan WhatsApp milik pengunjung. Tidak ada pilihan yang dicentang lebih dulu.
- **Delapan kelompok suku cadang** tampil sebagai lembar buku tulis yang digantung berjajar, masing-
  masing dengan gambar, nama dan daftar isinya. Jajaran itu bergeser satu lembar setiap tiga detik
  dan berhenti selama penunjuk berada di atasnya; lembar-lembarnya tertiup saat jajaran bergeser,
  seperti kertas yang ditempel di bagian atasnya: berayun pada selotipnya, ujung bawahnya terangkat,
  lalu diam kembali. Tombol panah di tepi kiri dan tepi kanan layar menggesernya,
  dan tombol **Jeda** di bawahnya menghentikannya. Tempo kredit tidak ditampilkan di beranda karena
  disepakati per pelanggan; syarat penjualan menyebutkannya lengkap.
- **Bulan depan, pesan kardus yang sama tanpa menelepon** memperkenalkan portal: pesan ulang, sisa
  kredit, katalog dengan harga sendiri, riwayat pesanan dengan dokumennya, dan faktur terbuka. Gambar
  kartu **Ulangi pesanan terakhir** di sana hanya berisi barang dan kuantitas, tanpa nilai uang.
- **Pertanyaan yang sering diajukan** (tanya jawab) tampil di beranda. Jawaban pertama terbuka.
- **Tombol WhatsApp** mengambang di setiap halaman; di beranda tombol itu menepi sejak halaman
  dibuka dan selama label pengiriman terlihat, karena label punya tombol yang sama. Bila nomor WhatsApp kosong, tombol
  mengambang hilang dan label hanya menawarkan **Hubungi kami** (halaman Kontak).
- **Pemberitahuan cookie** muncul sekali dengan judul **Hanya cookie teknis**: situs hanya memasang
  sesi, perlindungan formulir dan pilihan bahasa, tanpa pelacakan dan tanpa iklan. Di ponsel kecil
  pemberitahuan itu ringkas (judul, **Tanpa pelacakan dan tanpa iklan.**, tautan **Kebijakan privasi**
  dan tombolnya) supaya tidak menutupi label. Setelah pengunjung klik **Mengerti**, pemberitahuan
  tidak muncul lagi di browser itu.

![Gambar: Beranda situs publik dengan label pengiriman dan lembar kelompok suku cadang](img/situs-beranda.jpg)

> **Aturan:** Tidak ada pendaftaran mandiri. Calon pelanggan menghubungi perusahaan lewat WhatsApp,
> telepon atau email; akun portal dibuka oleh staf (lihat bab Portal pembeli).

## UC 19.1 — Mengubah isi situs

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Kontak, profil, mitra, rencana, tanya jawab atau nilai di halaman hukum berubah |
| **Prasyarat** | Masuk sebagai administrator |
| **Hasil** | Situs langsung menampilkan nilai baru; setiap perubahan tercatat di log aktivitas dengan nilai sebelum dan sesudah |

Layar **Situs web** (grup **Perusahaan**) memiliki enam tab. Hampir setiap teks diisi dua kali:
sekali dalam Bahasa Indonesia dan sekali dalam bahasa Inggris, berdampingan.

| Tab | Isian |
|---|---|
| **Kontak** | **Telepon**, **WhatsApp**, **Email**, **Kota kantor pusat**, **Jam operasional** |
| **Tentang** | **Nama singkat** (nama yang dilihat pelanggan; mula-mula Javaindo), **Slogan**, **Ringkasan**, **Profil** (satu paragraf per baris kosong) |
| **Mitra** | Daftar mitra: **Nama**, **Negara**, **Sejak**, **Bidang**, keterangan |
| **Rencana pengembangan** | Daftar rencana: **Judul**, **Status** (**Selesai**, **Sedang berjalan**, **Direncanakan**), keterangan |
| **Tanya jawab** | Daftar **Pertanyaan** dan **Jawaban** |
| **Hukum** | **Identitas** (**Bentuk badan**, **NIB**, **Berdiri**); **Kebijakan privasi** (**Berlaku sejak**, **Versi**, **Email privasi**, **Pembetulan dalam (jam)**, **Pemberitahuan kebocoran dalam (jam)**, **Lokasi server**, **Cloudflare di depan situs**); **Syarat penjualan** (**Berlaku sejak**, **Versi**, **Denda keterlambatan (% per bulan)**, **Klaim dalam (hari kerja)**, **Forum sengketa**) |

### Langkah

1. Buka grup **Perusahaan**, lalu **Situs web**.
2. Pilih tab yang akan diubah.
3. Ubah isian. Untuk daftar (mitra, rencana, tanya jawab), tambah, hapus atau geser urutan baris.
4. Untuk jawaban tanya jawab, tulis `:credit_days` atau `:claim_days` bila jawaban menyebut tempo
   kredit atau batas hari klaim. Situs mengisinya dengan hari syarat pembayaran bawaan dan hari klaim
   di syarat penjualan, sehingga angkanya tidak pernah berbeda dari halaman syarat.
5. Klik **Simpan situs**. Pesan **Situs disimpan** muncul.
6. Buka situs publik dan periksa halaman yang diubah dalam kedua bahasa.

### Layar

![Gambar: Layar Situs web dengan tab Kontak, Tentang, Mitra, Rencana pengembangan, Tanya jawab dan Hukum](img/website.jpg)

### Aturan & penolakan

- Layar ini hanya untuk administrator.
- Nilai yang dikembalikan sama persis dengan bawaan konfigurasi tidak disimpan; situs membaca nilai
  bawaan lagi.
- Teks dua bahasa disimpan per bahasa. Bahasa yang tidak diubah, atau dikosongkan, tidak disimpan
  dan terus mengikuti teks bawaan situs, termasuk bila teks bawaan itu berubah kelak.
- Nama legal perusahaan tidak diatur di sini, melainkan di **Preferensi**. Nama legal tampil di
  halaman Tentang kami, di kedua halaman hukum dan pada dokumen cetak.
- Judul beranda, delapan kelompok suku cadang beserta isinya, dan daftar merek bukan bagian dari
  layar ini; ketiganya diatur di konfigurasi situs oleh pengelola sistem.
- Nilai di tab **Hukum** dikutip oleh halaman hukum. Ubah nilai komersial (denda, batas klaim, forum
  sengketa) hanya setelah disetujui pihak yang bertanggung jawab; butir **Nilai komersial
  ditetapkan** di Kesiapan Peluncuran meminta pernyataan untuk ini.

> **Perhatian:** Menyebut perusahaan sebagai mitra di depan umum adalah klaim hubungan nyata. Nama
> mitra contoh bawaan harus diganti atau dihapus sebelum peluncuran; Kesiapan Peluncuran menandainya
> sampai diganti.

## UC 19.2 — Memasang gambar promosi dan foto

| | |
|---|---|
| **Aktor** | Pemilik, Marketing |
| **Pemicu** | Ada promosi baru, atau foto barang dan gudang yang ingin ditampilkan |
| **Prasyarat** | Gambar berformat JPG, PNG atau WebP, paling besar 2 MB |
| **Hasil** | Gambar tampil di beranda selama aktif dan dalam rentang tanggalnya |

Ada dua jenis gambar:

- **Promosi**: satu poster pada lembar yang digantung di bagian **Promosi** beranda, di atas
  kelompok suku cadang, dengan judul, teks, tautan dan tanggal berakhirnya tertulis di bawah
  gambar. Ukuran paling pas adalah posting Instagram 1080 × 1350 px (4:5); gambar ditampilkan
  utuh dan tidak dipotong. Bila tidak ada promosi aktif, bagian itu tidak tampil; kelompok suku
  cadang selalu tampil.
- **Foto**: masuk ke galeri **Dalam gambar** sebagai cetakan foto berbingkai putih dengan
  keterangannya.

### Langkah

1. Buka grup **Perusahaan**, lalu **Gambar Situs**, dan buat gambar baru.
2. Pilih **Jenis**: **Promosi** atau **Foto**.
3. Unggah **Gambar**. Penyunting gambar tersedia untuk memotong atau memutar sebelum disimpan.
4. Isi **Judul (Bahasa Indonesia)** dan **Judul (Inggris)**.
5. Untuk promosi, isi **Teks (Bahasa Indonesia)**, **Teks (Inggris)** dan **Tautan** (path di situs
   ini seperti `/kontak`, atau alamat http/https lengkap).
6. Isi **Pesanan** (angka urutan tampil), **Tampil sejak** dan **Tampil sampai** bila perlu, dan
   pastikan **Aktif** menyala.
7. Simpan. Untuk mengubah atau menghapus, pakai **Ubah** atau **Hapus** di daftar.

### Aturan & penolakan

- **Jangan mencantumkan harga atau angka rupiah di gambar.** Situs tidak pernah menampilkan harga,
  dan pemeriksaan otomatis tidak bisa membaca isi gambar.
- Gambar tampil hanya bila **Aktif** menyala dan hari ini berada di antara **Tampil sejak** dan
  **Tampil sampai**. Tanggal yang kosong berarti tanpa batas.
- **Tampil sampai** tidak boleh lebih awal dari **Tampil sejak**.
- Tautan selain path di situs ini atau alamat http/https ditolak.
- Nama berkas yang tersimpan ditentukan oleh sistem dari isi berkas, bukan dari nama berkas asli.

> **Perhatian:** Isian urutan tampil bernama **Pesanan** di layar. Isian ini tidak ada hubungannya
> dengan pesanan penjualan; angka yang lebih kecil tampil lebih dulu.

## UC 19.3 — Memperbarui kontak dan cabang

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Nomor telepon, WhatsApp, email, jam operasional atau alamat cabang berubah; cabang baru dibuka |
| **Prasyarat** | Masuk sebagai administrator |
| **Hasil** | Halaman Kontak, tombol WhatsApp dan data terstruktur untuk mesin pencari memakai data baru |

Halaman **Kontak** mengambil data dari dua tempat:

| Bagian | Sumber |
|---|---|
| **Rincian kontak** (telepon, WhatsApp, email, jam operasional) | Layar **Situs web**, tab **Kontak** |
| **Cabang kami** (alamat, telepon, tautan peta; nama cabang tidak ditampilkan) | Layar **Cabang**, untuk setiap cabang yang **Aktif** |

### Langkah

Kontak perusahaan:

1. Buka **Perusahaan**, lalu **Situs web**, tab **Kontak**.
2. Ubah **Telepon**, **WhatsApp**, **Email**, **Kota kantor pusat** atau **Jam operasional** (kedua
   bahasa).
3. Klik **Simpan situs**.

Cabang:

1. Buka **Perusahaan**, lalu **Cabang**, dan buka cabang yang akan diubah, misalnya Jakarta (Pusat)
   berkode PST atau Surabaya berkode SBY.
2. Pada tab umum, perbarui **Nomor telepon** dan **Alamat**. **Nama** cabang hanya dipakai di
   dalam sistem dan tidak tampil di situs.
3. Isi **Latitude** dan **Longitude** agar tautan **Peta** muncul di halaman Kontak.
4. Nyalakan atau matikan **Aktif**. Hanya cabang aktif yang tampil di halaman Kontak.
5. Simpan, lalu periksa halaman Kontak.

### Layar

![Gambar: Halaman Kontak dengan rincian kontak pada label kertas, ajakan membuka akun grosir dan tombol WhatsApp](img/situs-kontak.jpg)

### Aturan & penolakan

- Bila **WhatsApp** dikosongkan, tombol WhatsApp hilang dari semua halaman. Selama nomor itu terisi,
  kebijakan privasi menyebut obrolan WhatsApp sebagai jalur data ke luar negeri.
- **Cloudflare di depan situs** mati sampai Owner menyalakannya, sebelum situs melewati Cloudflare
  (bab 33). Kebijakan privasi lalu menyebut Cloudflare sebagai prosesor, lalu lintas yang dapat
  melewati pusat data di luar Indonesia, dan cookie pemeriksaannya di halaman masuk. Naikkan
  **Versi** dan **Berlaku sejak** sekaligus, dan beri tahu pelanggan lewat email.
- Nilai kontak bawaan instalasi adalah contoh. Kesiapan Peluncuran menandai butir **Rincian kontak
  situs** sampai nilai contoh diganti.
- Nama cabang tidak tampil di halaman mana pun, juga tidak di bagian bawah halaman dan tidak di data
  untuk mesin pencari. Cabang tampil di halaman Kontak lewat alamat, nomor telepon dan tautan petanya;
  cabang tanpa ketiganya tidak tampil, dan bila tidak ada cabang yang memilikinya, bagian **Cabang
  kami** tidak tampil.
- Situs tidak mencari cabang terdekat dari lokasi pengunjung. Cabang setiap pelanggan ditetapkan oleh
  admin, dan barang dikirim dari gudang mana pun yang memegangnya.
- Kode cabang dipakai dalam nomor dokumen. Ubah kode cabang hanya setelah berkonsultasi dengan
  pengelola sistem.
