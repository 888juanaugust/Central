# 18. Portal pembeli

Portal pembeli adalah tempat pelanggan memesan ulang barang, melihat harganya sendiri, memantau
sisa kredit, dan mengunduh faktur serta surat jalan. Alamatnya `/portal`. Portal bukan toko daring:
pelanggan Central adalah bengkel, toko sparepart dan distributor yang membeli ulang 15–20 SKU yang
sama, bukan pembeli eceran.

Di portal, pelanggan selalu melihat nama dagang **Javaindo**: di kepala menu, pada judul tab
peramban ("Javaindo · Portal Pelanggan"), pada email undangan dan email lain yang dikirim kepada
mereka. Nama **Central** hanya dipakai di panel staf. Nama legal perusahaan tetap tercetak pada
dokumen PDF.

Bab ini ditulis untuk dua pembaca: staf yang membuka akses portal (Marketing, Keuangan, Pemilik)
dan staf yang mendampingi pelanggan memakai portal. Contoh di bab ini memakai akun demo **Pembeli
Acme (demo)** (buyer@example.test) dari pelanggan Acme Trading.

Menu portal berisi:

| Baris menu | Isi |
|---|---|
| **Beranda** | Pesan ulang pesanan terakhir, faktur terbuka, pesanan terakhir |
| **Keranjang** | Barang yang akan dipesan, dengan harga hari ini dan ketersediaan |
| **Katalog** | Semua barang yang dijual, dengan harga pelanggan itu |
| **Pesanan** | Riwayat pesanan, status, surat jalan dan faktur |
| **Faktur** | Faktur terbuka dan lunas, dengan jatuh tempo dan saldo; **Ajukan klaim** atas barang yang rusak, kurang atau salah kirim |
| **Poin** | Saldo dan riwayat poin; hanya tampil selama poin aktif (UC 18.8) |
| **Klaim** | Klaim retur atas faktur pelanggan itu, dengan statusnya |

**Profil** (nama, telepon, email, bahasa dan kata sandi) dibuka dari menu avatar di kanan atas.

## Susunan halaman portal

Tampilan portal sama dengan panel staf (bab 10), tetapi lebih sederhana: tidak ada tab dan tidak ada
lonceng, dan setiap baris menu langsung membuka halamannya.

- **Menu di sisi kiri.** Di kepalanya ada logo dan nama **Javaindo**, lalu **Beranda**,
  **Keranjang**, **Katalog**, **Pesanan**, **Faktur** dan **Klaim**. Angka di baris **Keranjang**
  adalah banyaknya baris di keranjang. **Ciutkan menu** di bagian bawah menyisakan ikonnya saja, dan
  nama muncul saat kursor berada di atas ikon; klik lagi untuk membentangkannya. Peramban mengingat
  pilihan pembeli.
- **Jejak di kiri atas.** Ikon rumah, nama halaman, lalu nomor dokumen bila sebuah pesanan atau
  faktur sedang dibuka. Klik ikon rumah untuk kembali ke Beranda, atau nama halaman untuk kembali ke
  daftarnya.
- **Kotak Cari di bagian atas.** Mencari pesanan dan faktur menurut nomornya, dari halaman mana pun.
  Untuk mencari barang, pakai kotak **Cari** di atas tabel **Katalog**.
- **Nama pembeli dan perusahaannya**, di kanan atas, di samping avatar berisi inisialnya. Klik
  avatar untuk membuka **Profil**, memilih **Mode Terang**, **Mode Gelap** atau **Sesuai tema
  perangkat**, dan **Keluar**.
- **Tiga angka**, paling atas di setiap halaman: **Sisa kredit**, **Tagihan Anda** dan **Dipesan**.
  Judul dan isi halaman ada di bawahnya.

Di ponsel dan layar sempit (di bawah 1024 piksel) menu disembunyikan; buka dengan tombol bergaris
tiga di kiri atas. Jejak di sana hanya menampilkan bagian terakhirnya, dan di ponsel nama pembeli
tidak tampil, hanya avatarnya. Tabel yang lebar digeser ke samping di dalam kotaknya.

Halaman masuk, halaman kata sandi dan **Profil** tidak memakai menu ini. Dari **Profil**, klik
**Kembali** untuk kembali ke portal.

## UC 18.1 — Mengundang pembeli ke portal

| | |
|---|---|
| **Aktor** | Marketing, Keuangan atau Pemilik; Sales hanya dapat melihat daftar |
| **Pemicu** | Pelanggan meminta akses portal untuk orang yang memesan di tempatnya |
| **Prasyarat** | Pelanggan aktif; orang itu memiliki alamat email yang belum dipakai akun portal lain |
| **Hasil** | Akun portal dibuat dan email undangan berisi tautan atur kata sandi terkirim |

### Langkah

1. Buka grup **Penjualan**, lalu **Akun Pembeli**.
2. Klik **Undang pembeli**.
3. Pilih **Pelanggan**, isi **Nama**, **Email** dan **Telepon**. Undangan untuk mengatur kata sandi
   dikirim ke alamat email ini.
4. Simpan. Pesan **Undangan terkirim** muncul, dan kolom **Diundang** pada daftar terisi.
   Cara lain: buka pelanggannya di **Pelanggan**, lalu klik **Undang pembeli** di atas formulir.
   **Nama**, **Email** dan **Telepon** terisi dari kontak pertama yang punya email (atau dari
   pelanggan itu sendiri), dan jendelanya menyebut siapa yang sudah ada di portal. Tombol ini
   hanya tampil untuk pelanggan aktif dan pemegang hak Buat di **Akun Pembeli**.
5. Bila pembeli belum menerima email atau tautannya kedaluwarsa, klik **Kirim undangan** di baris
   akunnya. Tautan baru dikirim dan tautan lama tidak berlaku lagi.
6. Untuk mengubah nama atau telepon, klik **Ubah**. Administrator juga dapat mengubah **Email**,
   alamat yang dipakai pembeli untuk masuk; setelah itu klik **Kirim undangan** atau **Atur kata
   sandi**. Untuk mencabut akses, matikan **Aktif**, lalu simpan. Untuk memulihkan akses, nyalakan
   lagi.
7. Bila email undangan tidak sampai ke pembeli, administrator dapat mengatur kata sandinya sendiri:
   klik **Atur kata sandi** di baris akunnya, ketik kata sandi baru (minimal 12 karakter) atau klik
   ikon **Sarankan kata sandi**, lalu klik ikon mata untuk melihatnya. Klik **Atur kata sandi**.
   Serahkan kata sandi itu kepada pembeli secara pribadi; pembeli dapat menggantinya di profilnya.
8. Untuk menghapus akun yang salah dibuat (alamat keliru, akun ganda), klik **Hapus** di baris
   akunnya, lalu konfirmasi.

### Layar

![Gambar: Akun Pembeli dengan kolom Diundang dan Masuk terakhir](img/akun-pembeli.jpg)

![Gambar: Undang pembeli dari formulir pelanggan](img/pelanggan-undang.jpg)

Kolom daftar: **Pelanggan**, **Nama**, **Email**, **Diundang**, **Masuk terakhir** (tertulis
"belum" bila belum pernah masuk) dan **Aktif**.

### Aturan & penolakan

- Portal hanya untuk pelanggan yang diundang. Tidak ada pendaftaran mandiri.
- Kata sandi awal akun dibuat acak dan tidak pernah ditampilkan kepada siapa pun. Pembeli memilih
  kata sandinya sendiri dari tautan undangan.
- **Atur kata sandi** hanya tampil untuk administrator. Kata sandi hanya terlihat saat diketik atau
  disarankan; setelah disimpan, tidak ada yang dapat melihatnya lagi, karena sistem menyimpannya
  teracak. Sesi pembeli di perangkat lain berakhir dan "ingat saya" tidak berlaku lagi.
- Email undangan dikirim atas nama **Javaindo**, di pengirim, judul, isi dan salam penutupnya.
- Tautan undangan berlaku **60 menit** dan hanya bisa dipakai sekali.
- Undangan ditolak bila pelanggan tidak aktif, email tidak valid, atau email sudah memiliki akun
  portal. Undangan juga tidak bisa dikirim ke akun yang dinonaktifkan; aktifkan dulu.
- Setelah dibuat, pelanggan akun tidak bisa diubah; untuk memindahkan pembeli ke pelanggan lain,
  hapus akunnya dan undang lagi. Email hanya dapat diubah oleh administrator, dan alamat yang sudah
  dipakai akun lain ditolak. Tautan undangan lama tidak berlaku lagi setelah email diubah.
- Akun yang pernah memesan atau mengajukan klaim di portal tidak dapat dihapus, agar dokumennya
  tetap mencatat siapa yang membuatnya; nonaktifkan akun itu. **Hapus** tampil bagi pemegang hak
  Hapus di **Akun Pembeli**.
- Staf yang dibatasi cabang hanya melihat dan mengundang pembeli dari pelanggan di cabangnya.
- Pembeli yang akunnya atau pelanggannya dinonaktifkan saat sedang masuk akan dikeluarkan pada
  klik berikutnya, dengan pesan "Akses portal Anda dinonaktifkan."
- Setiap pembukaan akses, undangan, pencabutan, perubahan email, penghapusan, reset dan pengaturan
  kata sandi tercatat di log aktivitas, tanpa kata sandinya.

### Siapa diberi tahu

Pembeli menerima email "Akun portal Anda di Javaindo" dalam bahasa perusahaan, berisi tautan untuk
mengatur kata sandi.

## UC 18.2 — Masuk ke portal dan memakai Beranda

| | |
|---|---|
| **Aktor** | Pembeli |
| **Pemicu** | Pembeli ingin memesan ulang atau memeriksa tagihan |
| **Prasyarat** | Akun portal aktif dan kata sandi sudah diatur dari tautan undangan |
| **Hasil** | Pembeli melihat Beranda; pesanan ulang dapat diajukan langsung dari sana |

### Langkah

1. Buka `/portal`, atau klik **Masuk sebagai pelanggan** dari halaman **Masuk** di situs publik.
2. Isi **Alamat email** dan **Kata sandi**, lalu klik **Masuk**. Bila lupa kata sandi, klik **Lupa
   kata sandi?** dan ikuti email yang dikirim.
3. Beranda terbuka. Baca tiga angka paling atas: **Sisa kredit** (tertulis "tanpa batas" bila
   pelanggan tidak memakai batas kredit), **Tagihan Anda** dan **Dipesan**.
4. Pada kartu **Pesan ulang pesanan terakhir Anda**, periksa barang dari pesanan terakhir pelanggan,
   termasuk pesanan yang dibuat oleh sales. Ubah **Kuantitas** bila perlu. Kuantitas nol menghapus
   baris itu.
5. Klik **Pesan ulang**. Pesan "Pesanan … diajukan" muncul: pesanan menunggu persetujuan marketing.
6. Gulir ke **Faktur terbuka** untuk melihat faktur yang belum lunas, dengan tanggal, jatuh tempo,
   hari, total dan saldo. Klik **Buka faktur** untuk melihat rinciannya, atau **PDF** untuk
   mengunduhnya.
7. Gulir ke **Pesanan terakhir** untuk melihat pesanan terbaru dan statusnya; klik **Buka pesanan**
   untuk melihat rinciannya.

### Layar

![Gambar: Halaman masuk portal](img/portal-login.jpg)

![Gambar: Beranda portal dengan kartu Pesan ulang pesanan terakhir Anda](img/portal-beranda.jpg)

### Aturan & penolakan

- Harga pesanan ulang ditetapkan saat pesanan diajukan, dari aturan harga pelanggan pada hari itu,
  bukan dari harga pesanan lama.
- Pesanan ulang melewati pemeriksaan yang sama dengan checkout (UC 18.4).
- Bila ada faktur yang umurnya melewati hari pemberitahuan (120 hari), spanduk di atas tiga angka
  menyebut nomor faktur, umurnya dan tanggal mulai pesanan baru dikunci. Bila sudah lewat 150 hari,
  spanduk menyatakan akun terkunci untuk pesanan baru sampai faktur itu dilunasi.
- Umur faktur dihitung sejak barangnya diterima (tanggal surat jalan).
- Bahasa portal mengikuti pilihan pembeli di **Profil** (Bahasa Indonesia atau Inggris); bila belum
  dipilih, mengikuti bahasa perusahaan.

## UC 18.3 — Melihat katalog dengan harga sendiri

| | |
|---|---|
| **Aktor** | Pembeli |
| **Pemicu** | Pembeli mencari barang atau ingin menambah barang di luar pesanan terakhir |
| **Prasyarat** | Pembeli sudah masuk |
| **Hasil** | Barang yang dipilih masuk ke keranjang |

### Langkah

1. Buka **Katalog** di menu kiri.
2. Di kotak **Cari** di atas tabel, cari dengan nama, kode barang, nomor part atau mobil. Klik ikon
   corong di sampingnya untuk menyaring dengan **Merek** dan **Kategori**.
3. Baca kolom **Kode barang**, **Merek**, **Nama barang**, **Kategori**, **Mobil**, **Nomor part**,
   **Satuan**, **Per dus**, **Harga Anda** dan **Stok**.
4. Klik **Tambah ke keranjang** di ujung kanan baris barang. Pilih **Satuan** (satuan dasar atau
   satuan lain barang itu, misalnya dus) dan isi **Kuantitas**, lalu simpan.

### Layar

![Gambar: Katalog dengan Harga Anda dan lencana Stok](img/portal-katalog.jpg)

### Aturan & penolakan

- **Harga Anda** adalah harga pelanggan itu sendiri dari aturan harganya, per satuan dasar,
  dengan diskon bila ada. Bila belum ada harga untuk barang itu, kolom berisi **Tanya kami**.
- Kolom **Stok** hanya berupa lencana, tidak pernah angka: **Tersedia**, **Terbatas** atau **Tanya
  kami**. Lencana membaca stok bebas di semua gudang perusahaan, karena barang dikirim dari gudang
  mana pun yang memegangnya. Stok di gudang barang rusak tidak pernah dihitung.
- **Per dus** berasal dari daftar harga yang berlaku.
- Barang yang tidak aktif tidak tampil di katalog.

## UC 18.4 — Mengisi keranjang dan mengajukan pesanan

| | |
|---|---|
| **Aktor** | Pembeli |
| **Pemicu** | Pembeli siap memesan barang di keranjang |
| **Prasyarat** | Keranjang berisi paling tidak satu barang; akun tidak terkunci |
| **Hasil** | Pesanan penjualan berstatus **Menunggu persetujuan** dibuat dan masuk ke layar **Persetujuan Pesanan** di panel staf |

### Langkah

1. Buka **Keranjang** di menu kiri. Angka di baris menunya menunjukkan jumlah baris di keranjang.
2. Periksa setiap baris: **Kode barang**, **Nama barang**, **Kuantitas**, **Satuan**, **Harga
   Anda**, **Nilai** dan **Stok**. Ubah **Kuantitas** langsung di tabel; klik **Hapus** untuk
   membuang baris.
3. Baca ringkasan di bawah tabel: **Subtotal**, **PPN**, **Total** dan **Sisa kredit**.
4. Klik **Ajukan pesanan** di kanan judul halaman. Jendela konfirmasi menyebut total dan menjelaskan
   bahwa pesanan menunggu persetujuan marketing serta harga ditetapkan saat diajukan.
5. Isi **Nomor PO Anda** dan **Catatan untuk kami** bila perlu.
6. Centang **Saya memesan dengan syarat kredit yang disepakati dengan perusahaan.**, lalu
   konfirmasi.
7. Pesan "Pesanan … diajukan" muncul dan Beranda terbuka. Keranjang kosong kembali.

Untuk membatalkan isi keranjang sebelum memesan, klik **Kosongkan keranjang** di sebelahnya.

### Layar

![Gambar: Keranjang berisi tiga baris dengan ringkasan Subtotal, PPN dan Total](img/portal-keranjang.jpg)

### Aturan & penolakan

- Keranjang menyimpan barang, satuan dan kuantitas saja, tanpa harga. Harga di keranjang adalah
  perkiraan hari ini; harga final dihitung ulang di server saat pesanan diajukan.
- Kuantitas dalam satuan dasar selalu dihitung dari barang dan satuannya, tidak pernah diambil dari
  isian browser.
- Pengajuan ditolak bila:
  - ada faktur yang umurnya lebih dari hari pembekuan (150 hari): "Pesanan baru terkunci: ada faktur
    berumur lebih dari 150 hari. Lunasi dulu, lalu pesan lagi.";
  - ada barang tanpa harga: "… belum punya harga; tanya kami sebelum memesan.";
  - keranjang kosong, barang tidak lagi dijual, pelanggan tidak aktif, atau login dinonaktifkan.
- Bila total melebihi sisa kredit, keranjang memberi peringatan, tetapi pesanan tetap boleh diajukan.
  Marketing yang memutuskan saat persetujuan, ketika pemeriksaan kredit dijalankan.
- Pesanan dibuat atas nama pengguna sistem **Portal**, dengan login pembeli tercatat pada pesanan.
  Nomornya mengikuti cabang pelanggan, dan gudangnya adalah gudang utama pelanggan. Bila barang
  tersebar di beberapa gudang, Marketing dapat memecah pesanan saat persetujuan.
- Mengklik dua kali tidak membuat dua pesanan.
- Keranjang yang tidak disentuh selama 90 hari dihapus otomatis.

> **Perhatian:** Catatan kecil di bawah ringkasan keranjang menyebut nama gudang utama pelanggan
> sebagai sumber stok, padahal lencana **Stok** membaca semua gudang perusahaan. Jelaskan kepada
> pembeli bahwa lencana **Tersedia** bisa berarti barang ada di gudang cabang lain.

### Siapa diberi tahu

Tidak ada notifikasi otomatis saat pembeli mengajukan pesanan. Pesanan muncul di daftar kerja
**Persetujuan Pesanan** milik marketing pelanggan dan Pemilik. Pembeli mengikuti statusnya di
**Pesanan**.

## UC 18.5 — Melihat riwayat pesanan, surat jalan dan faktur

| | |
|---|---|
| **Aktor** | Pembeli |
| **Pemicu** | Pembeli ingin tahu posisi pesanan atau membutuhkan dokumen |
| **Prasyarat** | Ada pesanan atas nama pelanggan pembeli |
| **Hasil** | Pembeli melihat status pesanan dan mengunduh PDF pesanan, surat jalan dan faktur |

### Langkah

1. Buka **Pesanan** di menu kiri. Daftar menampilkan **No. Pesanan**, **Tanggal**, **PO Anda**,
   **Status** dan **Total**; saring dengan **Status** bila perlu.
2. Klik **Buka pesanan** untuk melihat satu pesanan: baris barang, total, status, dan alasan bila
   ditolak.
3. Pada bagian **Pengiriman**, klik **PDF surat jalan** untuk setiap pengiriman. Pada bagian
   **Faktur**, klik **PDF faktur**.
4. Klik **PDF pesanan** untuk mengunduh pesanan itu sendiri (hanya untuk pesanan yang disetujui).
5. Untuk memesan barang yang sama lagi, klik **Pesan ulang** di daftar atau di halaman pesanan.

| Status | Artinya |
|---|---|
| **Menunggu persetujuan** | Pesanan menunggu keputusan marketing atau Pemilik |
| **Ditolak** | Pesanan ditolak; alasannya tampil di halaman pesanan |
| **Disetujui, sedang disiapkan** | Pesanan disetujui, stok sudah dipesankan, barang belum dikirim |
| **Dikirim sebagian** | Sebagian barang sudah dikirim |
| **Terkirim** | Semua barang sudah dikirim |
| **Ditutup** | Pesanan ditutup |

### Layar

![Gambar: Daftar Pesanan di portal dengan status setiap pesanan](img/portal-pesanan.jpg)

### Aturan & penolakan

- Pembeli hanya melihat pesanan dan faktur milik pelanggannya sendiri. Membuka nomor pesanan
  pelanggan lain menghasilkan halaman tidak ditemukan.
- PDF hanya tersedia untuk dokumen yang sudah disetujui. Tautan PDF ditandatangani dan berlaku 30
  menit; bila kedaluwarsa, buka lagi halaman pesanan atau faktur untuk tautan baru.
- Surat jalan adalah cetakan pengiriman dan tidak mencantumkan harga.

## UC 18.6 — Memeriksa faktur terbuka

| | |
|---|---|
| **Aktor** | Pembeli |
| **Pemicu** | Pembeli menyiapkan pembayaran atau mencocokkan tagihan |
| **Prasyarat** | Ada faktur atas nama pelanggan pembeli |
| **Hasil** | Pembeli tahu faktur mana yang terbuka, kapan jatuh tempo dan berapa saldonya |

### Langkah

1. Buka **Faktur** di menu kiri. Penyaring **Terbuka** terisi **Hanya yang terbuka**; ubah ke
   **Semua** atau **Hanya yang lunas** bila perlu.
2. Baca kolom **Faktur**, **Tanggal**, **Jatuh tempo**, **Status**, **Total**, **Dibayar** dan
   **Saldo**. Daftar diurutkan menurut jatuh tempo.
3. Klik **Buka faktur** untuk melihat rincian faktur: baris barang, subtotal, PPN, uang muka yang
   dipotong, pembayaran dan saldo.
4. Klik **PDF** atau **PDF faktur** untuk mengunduh faktur.

### Layar

![Gambar: Daftar Faktur di portal dengan penyaring Hanya yang terbuka](img/portal-faktur.jpg)

### Aturan & penolakan

- Kolom **Status** menyebut **Lunas**, "Lewat … hari" untuk faktur yang lewat jatuh tempo, atau
  "jatuh tempo … hari lagi".
- Faktur menjadi lunas hanya ketika Keuangan mencatat pembayaran yang dialokasikan ke faktur itu.
  Portal tidak menerima pembayaran; tidak ada payment gateway. Pembeli membayar dengan transfer,
  tunai atau giro, lalu Keuangan mencatatnya.
- Jatuh tempo dihitung dari hari barang diterima (tanggal surat jalan) ditambah syarat pembayaran
  pelanggan.

## UC 18.7 — Mengajukan klaim retur dari portal

| | |
|---|---|
| **Aktor** | Pembeli. Yang diberi tahu: kursi sales dan marketing pelanggan. Pemverifikasi: Pembelian |
| **Pemicu** | Barang yang diterima rusak, kurang, atau salah kirim |
| **Prasyarat** | Faktur pelanggan pembeli sudah disetujui; hari ini masih dalam batas hari klaim (3 hari kerja, Senin–Sabtu, sejak barang diterima); masih ada baris yang boleh kembali |
| **Hasil** | Klaim retur **Menunggu verifikasi** dengan foto barang, atas nama akun Portal dengan pembeli tercatat; tim pelanggan mendapat notifikasi |

### Langkah

1. Buka **Faktur**, klik **Buka faktur** di baris faktur barang itu.
2. Klik **Ajukan klaim** di kanan nomor faktur. Tombol hanya tampil selama klaim atas faktur itu
   masih dibuka. Jendela menyebut tanggal klaim ditutup.
3. Pilih **Masalahnya**: **Rusak**, **Kurang kirim** atau **Salah kirim**.
4. Di **Barang**, isi **Jumlah diklaim** pada baris yang bermasalah; biarkan kosong baris yang tidak.
   **Di faktur** menunjukkan jumlah yang difakturkan.
5. Isi **Catatan** bila perlu, lalu unggah satu sampai lima **Foto barang**. Nomor surat jalan yang
   terlihat di foto membantu pemeriksaan.
6. Klik **Kirim klaim**. Portal menampilkan **Klaim #… terkirim**.
7. Buka **Klaim** untuk mengikuti statusnya: **Menunggu verifikasi**, **Terverifikasi** (barang
   diterima kembali dan pelanggan mendapat kredit) atau **Ditolak** dengan catatannya.

Contoh: Pembeli Acme (demo) menerima dua dus regulator AS-3001 dengan satu unit retak. Sehari
setelah surat jalan, ia membuka fakturnya, memilih **Rusak**, mengisi 1 pada baris AS-3001,
melampirkan dua foto, dan mengirim klaim. Budi Santoso (sales) dan Siti Rahayu (marketing) mendapat
notifikasi; Agus Pratama (Pembelian) memeriksa barangnya dan memverifikasi klaim di **Klaim Retur**.

### Layar

![Gambar: Jendela Ajukan klaim pada faktur di portal](img/portal-klaim-form.jpg)

![Gambar: Daftar Klaim di portal dengan status setiap klaim](img/portal-klaim.jpg)

### Aturan & penolakan

- Batas klaim mengikuti syarat penjualan: 3 hari kerja (Senin–Sabtu) sejak barang diterima. Setelah
  itu tombol **Ajukan klaim** hilang, dan pengajuan ditolak: **Klaim atas … sudah ditutup pada …;
  silakan hubungi sales Anda.**
- Foto wajib, satu sampai lima, berupa gambar: **Lampirkan satu sampai 5 foto barang.**
- Jumlah dibatasi: yang difakturkan, dikurangi yang sudah diretur, dikurangi klaim lain yang masih
  menunggu: **…: hanya … lagi yang bisa kembali dari ….** Minimal satu baris diisi.
- Pembeli hanya mengajukan atas faktur pelanggannya sendiri. Daftar **Klaim** juga hanya memuat klaim
  pelanggan itu, termasuk klaim yang diajukan sales dari panel staf.
- Baris dengan masalah **Rusak** diusulkan berkondisi rusak; Pembelian menetapkan kondisi akhirnya
  saat verifikasi (UC 14.3).
- Klaim bukan retur. Stok dan piutang baru berubah ketika Pembelian memverifikasinya.

### Siapa diberi tahu

Kursi sales dan marketing pelanggan mendapat notifikasi di panel. Notifikasi untuk yang berhak
membuka **Klaim Retur** (kursi sales) membawa tautan ke klaim itu.

## UC 18.8 — Melihat poin dan menukarnya

| | |
|---|---|
| **Aktor** | Pembeli |
| **Pemicu** | Pembeli ingin tahu poinnya, atau ingin potongan atas pesanan yang baru diajukan |
| **Prasyarat** | Poin aktif (bab 21); untuk menukar: pesanan masih **Menunggu persetujuan** |
| **Hasil** | Poin keluar dari saldo dan mengurangi yang dibayar untuk pesanan itu |

### Langkah

1. Baca saldonya di Beranda, pada baris **Poin Anda**, atau buka **Poin** di menu kiri. Halaman **Poin**
   memuat saldo, nilainya, poin yang berakhir berikutnya, riwayat, dan **Cara kerja poin**.
2. Ajukan pesanan seperti biasa. Bila ada poin yang bisa ditukar, pesan "Pesanan … diajukan" memuat
   tombol **Tukar poin** yang membuka pesanan itu. Pesanan yang masih menunggu juga bisa dibuka dari
   **Pesanan**.
3. Di kotak **Poin Anda**, isi **Poin yang ditukar**. Potongan dan **Sisa yang harus dibayar** tampil saat
   angka diketik.
4. Klik **Tukar poin**. Untuk mengubah atau membatalkannya, isi angka lain atau 0, lalu klik lagi.

### Aturan & penolakan

- Poin ditukar setelah pesanan diajukan dan sebelum disetujui, bukan di keranjang.
- Paling banyak sebesar saldo dan total pesanan.
- Poin kembali bila pesanan ditolak. Setelah disetujui, poinnya tidak bisa diubah.
- Faktur di portal menunjukkan poin yang membayarnya dan sisa tagihannya.
- Portal hanya memuat pesanan perusahaan utama. Untuk pesanan di perusahaan lain, sales menukarkan poin
  atas permintaan pembeli (UC 21.3).
