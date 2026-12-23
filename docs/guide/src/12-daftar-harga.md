# 12. Daftar harga

Harga list Javaindo datang dari daftar harga supplier. Daftar itu diunggah, diperiksa sistem,
dibandingkan dengan daftar yang sedang berlaku, ditinjau orang, lalu diterbitkan sebagai **versi**
baru. Harga tidak pernah diubah di tempat: setiap terbitan adalah versi baru, dan berkas aslinya
disimpan selamanya.

![Alur daftar harga: unggah, proses, tinjau, terbitkan](diagrams/alur-daftar-harga.svg)

## Cara harga pesanan ditentukan

Semua harga jual dihitung oleh satu fungsi: di pesanan, faktur, penawaran, keranjang portal dan
katalog portal. Sistem mencoba langkah berikut berurutan dan memakai langkah pertama yang
menghasilkan harga. Setiap hasil membawa alasannya.

| Urutan | Sumber | Alasan yang dicatat |
|---|---|---|
| 1 | Aturan di **Harga Pelanggan** untuk pelanggan itu: aturan barang itu lebih dulu, lalu aturan semua barang | Harga pelanggan, atau Diskon pelanggan |
| 2 | Aturan **kategori penjualan** pelanggan untuk barang itu (Penyesuaian Harga/Diskon, atau harga jual per kategori penjualan di data barang) | Penyesuaian harga tingkat, atau Harga barang tingkat |
| 3 | **Diskon untuk semua barang (%)** di kategori penjualan pelanggan, dari harga list (atau diskon barang itu sendiri bila lebih besar) | Diskon tingkat |
| 4 | Harga barang di **versi daftar harga** yang berlaku pada tanggal dokumen | Harga list |
| 5 | Harga jual di data barang, bila barang tidak ada atau tidak aktif di daftar harga | Harga barang |
| – | Tidak ada langkah yang menghasilkan harga | Tidak ada harga berlaku |

- Semua harga disimpan per satuan dasar dan dikalikan rasio satuan di baris. Harga satu CTN berisi
  12 PCS adalah 12 kali harga satu PCS.
- Harga baris ditetapkan sistem saat baris disimpan. Hanya pemegang hak **Ubah harga jual pada
  dokumen** (Owner) yang boleh mengetik harga atau diskon lain.
- Saat pesanan disetujui, setiap baris dicatat alasannya dan versi daftar harga yang berlaku pada
  tanggal pesanan. Pesanan yang disetujui di bawah satu versi tetap dengan harganya setelah versi
  berikutnya terbit.
- Pesanan dengan baris tanpa harga tidak bisa disetujui. Pesannya: "… tidak punya harga berlaku pada
  …; publikasikan daftar harga atau tetapkan harga pelanggan dulu."

## UC 12.1 — Mengunggah daftar harga

| | |
|---|---|
| **Aktor** | Pembelian, Owner |
| **Pemicu** | Supplier mengirim daftar harga baru, atau HARGA di berkas ekspor perusahaan sudah diedit |
| **Prasyarat** | Berkas .xlsx atau .csv, paling besar 20 MB, dalam format perusahaan, buku kerja supplier, atau laporan stok per gudang dari sistem sebelumnya |
| **Hasil** | Unggahan tercatat, berkas aslinya disimpan bersama sidik jarinya, dan sistem memprosesnya di latar belakang sampai berstatus Siap ditinjau |

### Langkah

1. Buka kelompok **Persediaan**, ubin **Daftar Harga**. Daftar menampilkan setiap unggahan dengan
   **Berkas**, **Diunggah oleh**, **Diunggah**, **Status**, **Baris**, **Diblokir**, **Perbedaan**,
   **Rem** dan **Versi**.
2. Klik **Unggah daftar harga**.
3. Pada **Berkas daftar harga**, pilih berkasnya.
4. Pilih **Format**:
   - **Format perusahaan (hasil Ekspor)** untuk berkas yang berasal dari tombol ekspor (UC 12.3);
   - **Buku kerja mentah dari supplier** untuk berkas apa adanya dari supplier;
   - **Laporan stok per gudang (Kuantitas Barang per Gudang)** untuk laporan itu apa adanya dari
     sistem sebelumnya, misalnya untuk memasukkan seluruh katalog barang pertama kali.
5. Di bagian **Pemberlakuan**, isi **Berlaku mulai** (bawaan hari ini). Centang **Berkas ini
   mengganti seluruh daftar** hanya bila berkas itu memuat seluruh barang yang masih dijual. Tulis
   **Catatan** bila perlu.
6. Klik **Buat**. Sistem menampilkan "Berkas diterima" dan membuka halaman unggahan itu.
7. Tunggu status berubah dari **Diunggah** dan **Diproses** menjadi **Siap ditinjau**. Muat ulang
   halaman bila perlu.
8. Bila status **Gagal**, pesan kesalahannya tampil di bagian atas halaman. Perbaiki berkasnya lalu
   unggah lagi, atau klik **Proses ulang** bila masalahnya sudah diatasi.

### Layar

![Gambar: Layar Daftar Harga dengan unggahan dan versinya](img/daftar-harga.jpg)

### Cara buku kerja supplier dibaca

Buku kerja supplier sering berantakan. Sistem membacanya dengan aturan berikut:

- Semua sheet dibaca. Setiap baris dipotong menjadi 24 kolom pertama.
- Baris judul kolom dikenali di mana pun letaknya, walaupun berulang atau salah label: baris dengan
  tiga sel atau lebih yang berisi kata seperti KODE, MERK, HARGA atau QTY/CTN dilewati.
- Baris yang hanya berisi satu sel teks adalah judul:
  - judul spanduk seperti "PRICE LIST" atau "HARGA SEWAKTU-WAKTU" diabaikan;
  - judul yang memuat nama kategori (HYDRAULIC PART, SUSPENSION PART, ELECTRIC PART, BEARING PART)
    menjadi kategori baris-baris di bawahnya;
  - judul lain menjadi tipe produk baris-baris di bawahnya, ditulis apa adanya. Kategori baru
    menghapus tipe produk sebelumnya.
- Kolom dibaca menurut posisinya, bukan judulnya: A MOBIL, B PART NUMBER, C DESCRIPTION, D QTY/CTN,
  E KODE, F HARGA, G MERK. Nomor part tambahan di kolom H diabaikan.
- Satuan dasar selalu PCS. Sistem tidak pernah menebak SET; bila QTY/CTN berupa teks, catatannya
  menyarankan Anda memeriksa satuan dasarnya.
- Nama sheet tidak pernah dipakai sebagai merek.
- HARGA boleh memakai titik atau koma sebagai pemisah ribuan, dengan atau tanpa "Rp".

### Cara laporan stok per gudang dibaca

Laporan **Kuantitas Barang per Gudang** dari sistem sebelumnya dibaca sebagai daftar harga:

- Baris spanduk di atas (nama perusahaan, judul, tanggal, cabang) dilewati sampai baris judul yang
  memuat **Kode Barang** dan **Nama Barang**. Baris di bawahnya (**Kuantitas**, **Def. Hrg. Jual
  Sa**) menunjukkan kolom harga jual setiap gudang.
- **Kategori Barang** hanya tertulis di baris pertama setiap kelompok dan menjadi **merek** semua
  baris di bawahnya sampai kelompok berikutnya.
- **Kode Barang** dipakai utuh sebagai kode barang, termasuk tanda *, spasi dan garis miring.
  **Nama Barang** menjadi nama barang.
- Harga jual adalah harga yang bukan nol di kolom **Def. Hrg. Jual** gudang mana pun. Barang tanpa
  harga di semua gudang, atau dengan harga berbeda antar-gudang, diblokir.
- **Kuantitas tidak dibaca.** Stok masuk bersama biayanya lewat penyesuaian stok, bukan dari daftar
  harga.
- Kategori barang, nomor part dan isi karton tidak ada di laporan: karton dibawa dari versi yang
  berlaku, dan barang baru dibuat dengan satuan PCS tanpa kategori. Lengkapi di formulir barang.
- Laporan sekitar sepuluh ribu barang diproses beberapa menit; menerbitkannya memerlukan sekitar
  satu menit.
- Laporan yang sama juga bisa diimpor di **Barang & Jasa → Impor** (UC 11.8): barang baru mendapat
  harga jualnya sendiri, tanpa versi daftar harga, peninjauan perbedaan atau rem pengaman. Pilih
  Daftar Harga bila harga itu harus menjadi daftar harga yang berlaku.

Berkas format perusahaan dibaca dari sheet pertama saja. Baris judulnya harus persis 12 kolom dalam
urutan yang benar (lihat UC 12.3). AKTIF berisi Y atau N; kosong dibaca Y.

### Aturan & penolakan

- Berkas lebih dari 20 MB ditolak saat diunggah.
- Berkas Excel 97-2003 berstatus Gagal: "Ini berkas Excel 97-2003 (.xls); simpan dulu sebagai .xlsx
  lalu unggah berkas itu."
- Berkas format perusahaan dengan baris judul yang berbeda berstatus Gagal: "Header tidak sesuai
  format baku. Diharapkan: KODE | MERK | KATEGORI | …"
- Berkas yang tidak bisa dibuka: "File tidak dapat dibaca."
- Berkas yang diunggah sebagai laporan stok tanpa baris **Kode Barang**/**Nama Barang** berstatus
  Gagal: "Ini bukan laporan stok: tidak ada baris yang memuat Kode Barang dan Nama Barang."
- **Proses ulang** menghapus hasil pemrosesan sebelumnya dan membaca berkasnya lagi dari awal; tidak
  ada baris yang terhitung dua kali.

## UC 12.2 — Meninjau perbedaan dan menerbitkan versi

| | |
|---|---|
| **Aktor** | Pembelian, Owner (Sales dan Marketing hanya melihat) |
| **Pemicu** | Sebuah unggahan berstatus Siap ditinjau |
| **Prasyarat** | Anda memegang hak Ubah di layar Daftar Harga |
| **Hasil** | Versi baru terbit dalam satu langkah, atau unggahan dibuang. Barang yang disebut berkas dibuat atau diperbarui; versi sebelumnya digantikan |

### Langkah

1. Di daftar **Daftar Harga**, klik **Tinjau** pada unggahan.
2. Baca ringkasan di atas: **Status**, **Format**, **Baris** (berapa diblokir dan beranotasi),
   **Diunggah**, **Berlaku mulai** (dengan tanda pengganti penuh bila dicentang), **Versi** dan
   **Sidik jari berkas**.
3. Di bagian **Dibanding daftar yang berlaku**, periksa lima angka:
   - **SKU baru**: KODE yang belum ada di daftar yang berlaku;
   - **Harga berubah**: harga lama dan baru berbeda;
   - **Tidak berubah**;
   - **Tidak ada di berkas**: SKU di daftar yang berlaku yang tidak disebut berkas;
   - **Error**: baris yang diblokir.
   Di bawahnya sistem menyebut berapa persen harga yang sebanding berubah.
4. Bila kotak merah **Rem pengaman** tampil, baca alasannya. Rem aktif bila lebih dari 20 % harga
   yang sebanding berubah, atau ada satu harga yang bergerak lebih dari 50 %.
5. Buka **Perubahan terbesar**: sampai 25 KODE dengan harga **Lama**, **Baru** dan **Perubahan**
   dalam persen. Cocokkan yang mencurigakan dengan supplier.
6. Buka **Baris diblokir** (Sheet · baris, KODE, Masalah). Baris ini tidak pernah diterbitkan.
   Perbaiki berkasnya dan unggah lagi, atau terbitkan tanpa baris itu.
7. Buka **Baris beranotasi**. Baris ini diterbitkan apa adanya dan catatannya ikut ke barang.
   Buka juga **… barang sudah ada di Barang** (sampai 200 KODE dengan nama di berkas dan harganya):
   versi baru memakai harga dari berkas, tetapi nama, merek, kategori, nomor part dan karton barang
   itu tetap seperti di **Barang**.
8. Putuskan:
   - Klik **Publikasikan sebagai versi berikutnya**. Periksa **Berlaku mulai**. Bila rem aktif, isi
     **Konfirmasi kedua**: tulis apa yang Anda periksa dan dengan siapa. Klik **Kirim**. Sistem
     menampilkan "Versi harga #… dipublikasikan".
   - Atau klik **Buang** dan konfirmasi. Unggahan berstatus **Dibuang**; berkasnya tetap disimpan.

### Layar

![Gambar: Tinjauan unggahan: perbedaan, perubahan terbesar dan baris diblokir](img/daftar-harga-impor.jpg)

### Masalah yang memblokir baris

| Masalah | Arti |
|---|---|
| KODE kosong | Baris tanpa kode barang |
| KODE berisi lebih dari satu SKU | Satu sel memuat beberapa kode dipisah garis miring; pisahkan manual |
| KODE muncul lebih dari sekali | Kode yang sama sudah muncul di baris sebelumnya |
| MERK kosong | Merek tidak diisi; nama sheet tidak pernah dipakai sebagai merek |
| Kategori tidak terdeteksi | Tidak ada baris judul kategori di atasnya (di format perusahaan: KATEGORI kosong) |
| QTY/CTN berisi lebih dari satu nilai | Misalnya dua angka dipisah garis miring atau tanda hubung; pilih salah satu |
| QTY/CTN tidak masuk akal | Lebih dari 1000; biasanya sel itu berisi ukuran, bukan isi karton |
| HARGA bukan angka | Sel harga berisi teks |
| HARGA tidak masuk akal | Harga nol atau tidak wajar |

### Catatan yang tidak memblokir

| Catatan | Yang dilakukan sistem |
|---|---|
| Format KODE tidak standar | Diterbitkan; periksa kodenya |
| Merk di luar daftar | Diterbitkan; merek baru dibuat bila belum ada |
| Kategori di luar daftar | Diterbitkan; kategori baru dibuat bila belum ada |
| QTY/CTN kosong | Dipakai 1 |
| QTY/CTN bukan angka | Dipakai 1; periksa apakah satuan dasarnya SET |
| SATUAN_DASAR tidak dikenal | Dipakai PCS |

### Aturan & penolakan

- Hanya unggahan berstatus Siap ditinjau yang bisa diterbitkan. Unggahan berstatus Diunggah, Siap
  ditinjau atau Gagal bisa dibuang; yang sudah terbit tidak.
- Rem pengaman tanpa konfirmasi kedua ditolak: "Perubahan besar butuh konfirmasi kedua: …".
  Konfirmasi itu dicatat bersama angkanya.
- Daftar harga hanya menambah barang. Barang yang disebut berkas dibuat bila belum ada (diberi
  nomor sesuai KODE, nama sesuai DESCRIPTION, merek, kategori, nomor part, mobil, tipe produk dan
  satuan karton dari berkas). Barang yang sudah ada mendapat harga dari berkas di versi baru, tetapi
  datanya tidak diubah: nama, merek, kategori, nomor part, mobil, tipe produk, karton dan status
  aktifnya tetap. Mengubahnya dilakukan di formulir barang.
- Barang yang tidak disebut berkas tetap dengan harganya di versi baru. Hanya bila **Berkas ini
  mengganti seluruh daftar** dicentang, barang itu dinonaktifkan.
- Versi yang berlaku pada suatu tanggal adalah versi terbit terakhir yang **Berlaku mulai**-nya pada
  atau sebelum tanggal itu. Versi bertanggal maju belum dipakai untuk pesanan hari ini.
- Versi tidak pernah diedit. Untuk mengoreksi harga, unggah berkas yang benar dan terbitkan versi
  berikutnya.

> **Aturan:** Penerbitan terjadi dalam satu langkah utuh: versi baru, barang, harga per barang,
> penggantian versi lama dan salinan harga di data barang. Bila satu bagian gagal, tidak ada yang
> berubah.

### Siapa diberi tahu

- Setiap penerbitan dan pembuangan tercatat di **Log Aktifitas**, termasuk jumlah barang dari berkas
  dan yang diteruskan, alasan rem dan konfirmasi keduanya.
- Administrator menerima email peringatan keamanan bila sebuah daftar harga diterbitkan melewati rem
  pengaman.

## UC 12.3 — Mengekspor daftar harga

| | |
|---|---|
| **Aktor** | Siapa pun yang boleh membuka layar Daftar Harga: Pembelian, Owner, Marketing, Sales |
| **Pemicu** | Anda perlu salinan daftar yang berlaku, misalnya untuk mengedit HARGA lalu mengunggahnya lagi |
| **Prasyarat** | Sudah ada versi yang terbit |
| **Hasil** | Berkas .xlsx berisi versi itu dalam 12 kolom format perusahaan |

### Langkah

1. Buka **Daftar Harga**.
2. Klik **Ekspor daftar berlaku**. Tombol itu menyebut nomor versi dan tanggal berlakunya. Berkas
   bernama "harga-v", nomor versi, lalu tanggal unduh (misalnya `harga-v3-20261201.xlsx`) terunduh.
3. Untuk versi tertentu, buka unggahan yang menghasilkannya lalu klik **Ekspor versi #…**.
4. Untuk mengubah harga: edit kolom HARGA di Excel, simpan sebagai .xlsx, lalu unggah dengan format
   **Format perusahaan (hasil Ekspor)** (UC 12.1).

### Kolom berkas

Format ekspor adalah format impor. Urutan dan nama kolomnya harus tetap.

| Kolom | Isi |
|---|---|
| KODE | Kode barang; kunci daftar harga |
| MERK | Merek, misalnya YUHOLI |
| KATEGORI | Kategori, misalnya BEARING PART |
| TIPE_PRODUK | Tipe produk |
| MOBIL | Kendaraan, misalnya Avanza |
| PART_NUMBER | Nomor part |
| DESCRIPTION | Nama barang |
| QTY_PER_CTN | Isi satu karton dalam satuan dasar |
| SATUAN_DASAR | PCS atau SET |
| HARGA | Harga per satuan dasar, rupiah bulat |
| AKTIF | Y atau N |
| CATATAN | Catatan barang |

### Aturan & penolakan

- Tanpa versi yang terbit, tombolnya mati dan bertuliskan "Belum ada daftar berlaku".
- Teks ditulis sebagai teks, tidak pernah sebagai rumus.
- Jangan mengubah nama atau urutan kolom; berkas dengan baris judul lain gagal saat diunggah.
- Jangan mengubah KODE. KODE yang berubah dibaca sebagai SKU baru, sedangkan kode lamanya dihitung
  "Tidak ada di berkas".

## UC 12.4 — Mengatur harga khusus pelanggan

| | |
|---|---|
| **Aktor** | Pembelian, Owner (Sales dan Marketing hanya melihat) |
| **Pemicu** | Javaindo menyepakati harga atau diskon khusus dengan seorang pelanggan |
| **Prasyarat** | Pelanggan dan barangnya aktif |
| **Hasil** | Aturan harga pelanggan berlaku pada rentang tanggalnya untuk pesanan, faktur dan portal pelanggan itu |

### Langkah

1. Buka kelompok **Penjualan**, ubin **Harga Pelanggan**. Daftar menampilkan Pelanggan, Barang,
   Dari qty, Harga, Diskon (%), Berlaku mulai, Berlaku sampai, Alasan dan Aktif. Saring dengan
   **Pelanggan** atau **Aktif**.
2. Klik **Buat harga pelanggan**.
3. Pilih **Pelanggan**, misalnya Northwind Workshop.
4. Pilih **Barang**, misalnya ST-4001 Bearing roda depan Avanza. Kosongkan (**Semua barang**) untuk
   kesepakatan yang berlaku bagi semua barang.
5. Isi **Dari kuantitas (satuan dasar)**. Bawaannya 1. Isi angka lebih besar untuk harga grosir yang
   baru berlaku mulai jumlah tertentu.
6. Isi **Harga per satuan dasar**, atau **Diskon (%)**. Isi salah satu saja.
7. Isi **Berlaku mulai** dan **Berlaku sampai** bila kesepakatannya berjangka. Kosong berarti tanpa
   batas.
8. Isi **Alasan** (wajib), misalnya nomor atau isi kesepakatan, pastikan **Aktif** menyala, lalu
   simpan.

### Layar

![Gambar: Layar Harga Pelanggan](img/harga-pelanggan.jpg)

### Aturan & penolakan

- Satu aturan berisi harga atau diskon, bukan keduanya dan bukan tidak keduanya.
- **Berlaku sampai** tidak boleh sebelum **Berlaku mulai**.
- Aturan untuk satu barang selalu dipakai lebih dulu daripada aturan semua barang. Di antara aturan
  yang sejenis, dipakai aturan dengan **Dari kuantitas** tertinggi yang tercapai oleh jumlah di
  baris; bila sama, aturan terbaru.
- Aturan diskon dihitung dari harga list versi yang berlaku (atau dari harga barang bila barang tidak
  ada di daftar harga).
- Aturan dipakai bila aktif dan tanggal dokumen berada di rentang tanggalnya.
- Harga pelanggan selalu mengalahkan aturan kategori penjualan dan diskon jenis pelanggan.
- Setiap perubahan aturan tercatat di Log Aktifitas. Pesanan yang sudah disetujui tidak berubah.

> **Perhatian:** Yang mengatur harga tidak menyetujui kredit dan tidak mencatat uang. Karena itu
> Harga Pelanggan diatur Pembelian dan Owner, bukan Sales, Marketing atau Keuangan.
