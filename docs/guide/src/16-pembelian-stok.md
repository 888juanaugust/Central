# 16. Pembelian dan stok

Bab ini menjelaskan pekerjaan barang masuk dan barang yang disimpan: membeli dari pemasok,
menerima barang, membayar tagihan, mengembalikan barang ke pemasok, memindahkan stok antargudang,
menghitung stok, serta membaca umur stok, analisis produk, barang rusak dan stok minimum.

Pekerjaan ini dibagi di antara tiga peran:

- **Pembelian** (contoh: Agus Pratama) memegang stok, katalog, daftar harga dan rantai pembelian:
  pesanan pembelian, penerimaan barang, retur pembelian, pemasok dan harga pemasok. Pembelian juga
  menyetujui hasil hitung stok dan menghapusbukukan barang rusak.
- **Keuangan** (contoh: Rina Kartika) memegang sisi uangnya: faktur pembelian, uang muka pembelian
  dan pembayaran pembelian.
- **Gudang** (contoh: Joko Susilo, akun Gudang Jakarta) menghitung stok gudangnya sendiri pada
  Lembar Hitung.

| Layar | Grup menu | Dipakai oleh |
|---|---|---|
| Pesanan Pembelian | Pembelian | Pembelian |
| Penerimaan Barang | Pembelian | Pembelian (Keuangan hanya membaca) |
| Faktur Pembelian, Pembayaran Pembelian, Uang Muka Pembelian | Pembelian | Keuangan |
| Retur Pembelian | Pembelian | Pembelian |
| Pemindahan Barang | Persediaan | Pembelian |
| Lembar Hitung | Persediaan | Gudang (menghitung), Pembelian (menyetujui) |
| Umur Stok | Persediaan | Pembelian, Pemilik; Gudang untuk gudangnya sendiri |
| Barang Rusak | Persediaan | Pembelian (Keuangan hanya membaca) |
| Barang Stok Minimum | Persediaan | Pembelian |
| Analisis Produk | Laporan | Pembelian, Pemilik; Sales, Marketing dan Keuangan membaca |

Setiap dokumen di bab ini adalah dokumen biasa: dapat diubah dan dihapus sesuai hak akses,
dikunci oleh bulan yang sudah ditutup, dan dicatat di log aktivitas. Mutasi stok dan jurnalnya
tidak pernah diisi tangan; lapisan posting membentuknya ulang dari dokumen setiap kali dokumen
disimpan.

![Gambar: Alur dokumen dan posting yang dibentuk darinya](diagrams/alur-dokumen-posting.svg)

## UC 16.1 — Membuat pesanan pembelian

| | |
|---|---|
| **Aktor** | Pembelian |
| **Pemicu** | Stok barang menipis (misalnya terlihat di Barang Stok Minimum) atau ada kebutuhan dari cabang |
| **Prasyarat** | Pemasok sudah terdaftar di layar Pemasok; barang sudah terdaftar di Barang & Jasa |
| **Hasil** | Pesanan pembelian tercatat dan dapat dicetak untuk pemasok; belum ada stok atau jurnal yang bergerak |

### Langkah

1. Buka grup **Pembelian**, lalu **Pesanan Pembelian**.
2. Klik **Buat pesanan pembelian**.
3. Pilih **Pemasok** dan isi **Tanggal**. Nomor diambil dari **Penomoran**; nyalakan **Isi nomor
   manual** hanya bila nomor memang harus diketik sendiri.
4. Pada tab **Rincian barang**, isi setiap baris: **Barang**, **Kuantitas**, **Satuan**,
   **Harga satuan**, **Diskon %**, **Pajak** dan **Gudang** tujuan. Bila pesanan berasal dari
   permintaan barang, klik **Ambil dari permintaan**.
5. Pada tab **Info lainnya**, periksa **Syarat pembayaran**, **Cabang**, **Kena pajak**, **Harga
   termasuk pajak** dan **Tanggal kirim**.
6. Bila ada ongkos lain (misalnya ongkos angkut), isi tab **Biaya lainnya**.
7. Simpan dokumen, lalu klik **Cetak** pada daftar untuk mengirim pesanan ke pemasok.

### Layar

![Gambar: Daftar Pesanan Pembelian dengan satu pesanan berstatus Sebagian](img/po-daftar.jpg)

Daftar memiliki tab status **Semua**, **Menunggu**, **Sebagian**, **Diproses** dan **Ditutup**.
Kolom **Persetujuan** menunjukkan apakah pesanan sudah disetujui. Pada contoh data, pesanan tiga
baris berstatus **Sebagian** karena baru 60 dari 100 bearing yang diterima.

### Aturan & penolakan

- Pesanan pembelian tidak memindahkan stok dan tidak membuat jurnal. Stok baru bertambah saat
  penerimaan barang dicatat.
- Diskon dan kode pajak diisi per baris. Dasar pengenaan pajak dan pajaknya dihitung dan disimpan
  pada setiap baris; total dokumen adalah jumlah baris.
- Status (**Menunggu**, **Sebagian**, **Diproses**, **Ditutup**) diturunkan dari kuantitas yang
  sudah diterima, bukan diubah tangan.
- Bila Pemilik membuat aturan di **Penyetuju Transaksi** untuk pesanan pembelian, pesanan menunggu
  persetujuan. Selama menunggu atau ditolak, pesanan tidak bisa diambil ke penerimaan, tidak bisa
  diproses dan tidak bisa dicetak. Tanpa aturan, pesanan langsung disetujui saat disimpan.
- Pesanan yang diubah jumlah, cabang atau barisnya meminta persetujuan lagi; perubahan catatan
  saja tidak.

## UC 16.2 — Mencatat penerimaan barang

| | |
|---|---|
| **Aktor** | Pembelian |
| **Pemicu** | Barang dari pemasok tiba di gudang |
| **Prasyarat** | Pesanan pembelian sudah disetujui |
| **Hasil** | Stok bertambah di gudang tujuan pada tanggal penerimaan; biaya rata-rata gudang itu diperbarui; jurnal persediaan dibentuk oleh lapisan posting |

### Langkah

1. Pada daftar **Pesanan Pembelian**, klik **Terima** di baris pesanan. Layar **Penerimaan
   Barang** terbuka dengan baris pesanan sudah terisi.
   Cara lain: buka **Penerimaan Barang**, klik **Buat penerimaan barang**, pilih **Diterima dari**,
   lalu klik **Ambil dari pesanan**.
2. Isi **No. surat jalan pemasok** sesuai dokumen yang dibawa sopir.
3. Sesuaikan **Kuantitas** setiap baris dengan barang yang benar-benar datang. Penerimaan
   sebagian diperbolehkan; sisanya tetap terbuka di pesanan.
4. Periksa **Gudang** pada setiap baris.
5. Simpan dokumen.

### Layar

![Gambar: Daftar Penerimaan Barang dengan tombol Buat penerimaan barang](img/penerimaan-barang.jpg)

Tombol pembuatan di layar ini bernama **Buat penerimaan barang**.

### Aturan & penolakan

- Baris yang diambil dari pesanan harus berasal dari jenis dokumen hulu yang benar, dengan barang
  dan satuan yang sama.
- Kuantitas disimpan dalam satuan yang diketik dan dalam satuan dasar (PCS atau SET). Buku stok
  selalu memakai satuan dasar.
- Setiap mutasi stok membawa tanggal dokumennya. Penerimaan yang diberi tanggal mundur atau
  diubah akan menghitung ulang biaya transaksi sesudahnya, tetapi tidak pernah sebelum bulan
  terbuka pertama.
- Penerimaan bertanggal di bulan yang sudah ditutup ditolak.
- Setiap penerimaan membuka satu "lapisan" umur stok bertanggal hari barang masuk (lihat
  UC 16.7).

## UC 16.3 — Mencatat faktur pembelian dan membayarnya

| | |
|---|---|
| **Aktor** | Keuangan |
| **Pemicu** | Tagihan pemasok diterima; tanggal jatuh tempo mendekat |
| **Prasyarat** | Penerimaan barang sudah dicatat oleh Pembelian |
| **Hasil** | Utang usaha kepada pemasok tercatat; setelah dibayar, faktur berstatus **Lunas** melalui alokasi pembayaran |

### Langkah

Mencatat faktur:

1. Pada daftar **Penerimaan Barang**, klik **Faktur** di baris penerimaan. Cara lain: buka
   **Faktur Pembelian**, buat dokumen baru, pilih **Pemasok**, lalu klik **Ambil dari
   penerimaan**.
2. Isi **No. faktur pemasok**, **No. faktur pajak (pemasok)** dan **Jatuh tempo** pada tab
   **Info lainnya**.
3. Bila ada ongkos angkut atau biaya lain yang menjadi bagian harga barang, isi tab **Biaya
   lainnya** dan centang **Masuk ke biaya barang**. Biaya itu dibagi ke nilai persediaan.
4. Bila pernah membayar uang muka ke pemasok, potong uang muka itu pada tab **Uang muka**.
5. Simpan dokumen.

Membayar faktur:

1. Pada daftar **Faktur Pembelian**, klik **Bayar**. Layar **Pembayaran Pembelian** terbuka.
2. Periksa **Dibayar kepada**, pilih **Bank** dan **Metode pembayaran**, isi **Tanggal
   pembayaran**.
3. Pada tab faktur, isi kolom **Bayar** untuk setiap faktur, atau klik **Ambil semua dokumen
   terbuka**.
4. Bila membayar dengan giro, isi **No. cek / giro** dan **Tanggal cek**.
5. Simpan dokumen.

### Aturan & penolakan

- Faktur pembelian, uang muka pembelian dan pembayaran pembelian adalah pekerjaan Keuangan.
  Grup Pembelian tidak melihat layar-layar ini.
- Faktur yang dibuat langsung tanpa penerimaan ikut menggerakkan stok.
- Harga beli terakhir barang mengikuti faktur pembelian terakhirnya (sesudah diskon, per satuan
  dasar). Bila faktur itu dihapus, harga kembali ke faktur sebelumnya.
- Faktur hanya menjadi **Lunas** bila alokasi pembayaran mencapai totalnya. Tidak ada tombol untuk
  menandai lunas.
- Giro keluar tetap tercatat di akun giro sampai dicatat **Giro cair** atau **Giro tolak**
  (lihat bab Keuangan). Giro yang ditolak membuka kembali faktur yang dilunasinya.
- Dengan aturan **Pemisahan tugas** menyala, orang yang menginput atau terakhir mengubah dokumen
  tidak menyetujuinya.

## UC 16.4 — Mengembalikan barang ke pemasok

| | |
|---|---|
| **Aktor** | Pembelian |
| **Pemicu** | Barang dari pemasok cacat atau salah kirim, atau barang rusak di Gudang Rusak akan dikembalikan |
| **Prasyarat** | Penerimaan barang atau faktur pembelian asal sudah tercatat (kecuali retur tanpa faktur) |
| **Hasil** | Stok keluar dari gudang; pengurang utang kepada pemasok dibuat otomatis |

### Langkah

1. Buka **Pembelian**, lalu **Retur Pembelian**, dan buat dokumen baru.
2. Pilih **Pemasok**.
3. Pilih **Retur dari**: **Faktur**, **Penerimaan**, **Tanpa faktur** atau **Uang muka**.
4. Untuk retur dari faktur atau penerimaan, pilih **Dokumen** asalnya.
5. Isi baris barang yang dikembalikan, dengan **Kuantitas**, **Satuan** dan **Gudang** asal
   barang.
6. Simpan dokumen. Kolom **Kredit terpakai** pada daftar menunjukkan berapa dari retur itu sudah
   dipakai untuk mengurangi pembayaran.

### Aturan & penolakan

- Retur yang mengacu ke penerimaan atau faktur otomatis membuat pengurang utang ke pemasok.
- Barang rusak dari Gudang Rusak dikembalikan lewat layar ini juga: tombol **Kembalikan ke
  pemasok** di layar Barang Rusak membuka Retur Pembelian baru yang diisi tangan (UC 16.9).

## UC 16.5 — Memindahkan barang antargudang

| | |
|---|---|
| **Aktor** | Pembelian |
| **Pemicu** | Stok perlu dipindah ke gudang atau cabang lain, misalnya dari Gudang Jakarta (PST) ke gudang Surabaya (SBY) |
| **Prasyarat** | Kedua gudang aktif; stok di gudang asal cukup (aturan **Izinkan stok minus** mati) |
| **Hasil** | Barang keluar dari gudang asal, singgah di gudang sistem "In Transit", lalu masuk ke gudang tujuan saat diterima |

### Langkah

Mengirim:

1. Buka **Persediaan**, lalu **Pemindahan Barang**, dan buat dokumen baru.
2. **Proses** terisi **Kirim barang**. Pilih **Dari gudang** dan **Ke gudang**, isi **Tanggal**
   dan **Cabang**.
3. Isi **Rincian barang**: barang, kuantitas dan satuan.
4. Simpan dokumen.

Menerima di gudang tujuan:

1. Pada daftar **Pemindahan Barang**, klik **Terima** di baris pengiriman.
2. Isi **Tanggal penerimaan**.
3. Pada **Kuantitas diterima**, kolom **Masih dalam perjalanan** menunjukkan sisa yang belum
   diterima. Isi **Terima sekarang** sesuai barang yang datang. Penerimaan sebagian diperbolehkan.
4. Simpan. Pesan **Diterima sebagai** dengan nomor dokumen penerimaan muncul, dan **Status
   pengiriman** di daftar ikut berubah.

### Layar

![Gambar: Barang per Gudang untuk memeriksa stok setiap gudang](img/stok-gudang.jpg)

### Aturan & penolakan

- Stok dan biaya rata-rata dihitung per gudang. Dalam satu set buku, semua gudang memakai satu
  daftar barang dan satu buku besar.
- Pemindahan barang tidak membawa departemen atau proyek.
- Untuk umur stok, barang dianggap masuk ke gudang tujuan pada tanggal diterima, bukan tanggal
  dikirim. Barang yang masih di "In Transit" tidak masuk perhitungan umur stok.
- Dengan **Izinkan stok minus** mati, pengiriman yang membuat stok gudang asal di bawah nol
  ditolak.

## UC 16.6 — Menghitung stok lewat Lembar Hitung

| | |
|---|---|
| **Aktor** | Gudang (menghitung), Pembelian (menyetujui); sistem membuat lembarnya |
| **Pemicu** | Jadwal: setiap Senin–Sabtu pukul 17.30 WIB (lembar harian); tanggal 1 Januari dan 1 Juli (lembar semester) |
| **Prasyarat** | Gudang aktif; untuk lembar harian, ada barang yang keluar dari gudang itu hari itu |
| **Hasil** | Selisih antara hitungan dan jumlah sistem diposting sebagai **Penyesuaian Persediaan** |

Ada dua jenis lembar:

| Jenis | Kapan dibuat | Isi |
|---|---|---|
| **Harian** | Setiap Senin–Sabtu pukul 17.30 WIB | Hanya barang (SKU) yang keluar dari gudang itu pada hari itu, paling banyak 200 SKU. Bila tidak ada yang keluar, tidak ada lembar. |
| **Semester** | Tanggal 1 Januari dan 1 Juli | Semua SKU yang pernah ada di gudang itu. Pada hari itu lembar semester menggantikan lembar harian. |

Setiap lembar terdiri dari dua dokumen base: **Perintah Stok Opname** dan **Hasil Stok Opname**.
Lembar dibuat atas nama pengguna sistem **System**, dengan jumlah sistem setiap barang dipotret
saat lembar dibuat.

### Langkah

1. Sistem membuat lembar untuk setiap gudang aktif sesuai jadwal di atas.
2. Petugas gudang (misalnya Joko Susilo) membuka **Persediaan**, lalu **Lembar Hitung**. Filter
   **Status** terisi **Terbuka**, sehingga hanya lembar yang belum selesai yang tampil. Akun gudang
   hanya melihat lembar gudangnya sendiri.
3. Klik **Hitung** pada lembar. Untuk setiap baris, isi **Dihitung (satuan dasar)** dengan jumlah
   fisik di rak, dalam satuan dasar (PCS atau SET).
4. Simpan. Pesan "… sudah dihitung" muncul, dan kolom **Dihitung** menampilkan tanggal serta nama
   penghitung.
5. Petugas Pembelian (misalnya Agus Pratama) membuka **Lembar Hitung**. Tombol **Setujui** muncul
   pada lembar yang sudah dihitung.
6. Klik **Setujui** dan konfirmasi. Sistem menjelaskan bahwa selisih antara hitungan dan jumlah
   sistem diposting sebagai penyesuaian persediaan. Hasilnya **Disetujui; selisih … diposting**
   atau **Disetujui; tidak ada selisih**.
7. Bila perlu melihat dokumen lengkapnya, Pembelian dapat membuka **Hasil Stok Opname** lewat
   tombol **Buka lembar hitung** di baris lembar.

### Layar

![Gambar: Lembar Hitung dilihat dari akun gudang, dengan filter Status Terbuka](img/lembar-hitung.jpg)

Kolom daftar: **Nomor**, **Jenis** (**Harian** atau **Semester**), **Gudang**, **Tanggal**,
**Barang** (jumlah baris), **Dihitung** dan **Status** (**Terbuka** atau **Disetujui**).

### Aturan & penolakan

- Satu lembar per gudang, per jenis, per hari. Menjalankan pembuatan lembar dua kali tidak
  membuat lembar ganda.
- Lembar yang sudah disetujui tidak bisa dihitung lagi.
- Selisih diposting pada tanggal lembar. Bila bulan itu sudah ditutup, persetujuan ditolak dan
  tidak tercatat; lembar dapat disetujui lagi setelah masalahnya dibereskan.
- Hitungan manual (di luar jadwal) tetap dibuat di layar **Perintah Stok Opname** dan **Hasil Stok
  Opname**.
- Kedua lembar semester dalam satu tahun harus disetujui sebelum tahun buku dapat ditutup (lihat
  bab Keuangan).

> **Perhatian:** Penyesuaian dari lembar hitung memakai tanggal lembar. Menyimpan transaksi
> bertanggal sebelum hari ini memerlukan hak khusus **Simpan transaksi bertanggal sebelum hari
> ini**, yang tidak dimiliki grup Pembelian secara bawaan. Setujui lembar pada hari yang sama
> dengan tanggalnya. Bila terlambat, persetujuan ditolak dengan pesan tentang hak transaksi
> tanggal mundur, dan lembar perlu disetujui oleh pengguna yang memiliki hak tersebut, misalnya
> Pemilik.

> **Perhatian:** Sistem tidak menghalangi petugas Pembelian yang ikut menghitung untuk juga
> menyetujui lembar yang sama, karena lembar dibuat atas nama System. Biarkan gudang yang
> menghitung dan Pembelian yang menyetujui, agar ada dua orang yang berbeda.

### Siapa diberi tahu

- Setiap pagi pukul 08.00 WIB, lembar bertanggal sebelum hari ini yang belum dihitung dikirim
  sebagai notifikasi di panel dan email kepada akun gudang yang bersangkutan dan anggota grup
  Pembelian.
- Pada saat yang sama, lembar yang sudah dihitung tetapi belum disetujui dikirim kepada anggota
  grup Pembelian.
- Lembar yang masih terbuka tampil di **Kalender** sebagai **Lembar hitung jatuh tempo** bagi
  siapa pun yang boleh membuka Lembar Hitung.

## UC 16.7 — Membaca umur stok

| | |
|---|---|
| **Aktor** | Pembelian, Pemilik; Gudang untuk gudangnya sendiri |
| **Pemicu** | Peninjauan rutin stok lama, rencana promosi atau rencana pembelian |
| **Prasyarat** | Tidak ada |
| **Hasil** | Daftar barang per gudang dengan tanggal masuk tertua, umurnya, sebaran per kelompok umur dan nilainya |

Umur stok dibaca langsung dari buku stok, tidak disimpan. Caranya:

- Setiap barang masuk membuka satu lapisan bertanggal hari barang itu masuk ke gudang.
- Setiap barang keluar mengambil dari lapisan paling tua lebih dulu (FIFO).
- Yang tersisa adalah stok di tangan, masing-masing dengan tanggal masuknya.

FIFO di sini hanya untuk kuantitas dan umur. Nilai persediaan di buku tetap memakai metode rata-rata
bergerak.

| Kejadian | Tanggal lapisan |
|---|---|
| Penerimaan barang dari pemasok | Tanggal penerimaan |
| Pemindahan antargudang | Tanggal diterima di gudang tujuan |
| Retur dari pelanggan | Tanggal retur |
| Stok awal | Tanggal stok awal |
| Penyesuaian nilai saja (kuantitas nol) | Tidak membuka lapisan |

### Langkah

1. Buka **Persediaan**, lalu **Umur Stok**.
2. Saring dengan **Gudang**, **Kategori**, **Merek** dan **Umur**. Akun gudang hanya bisa memilih
   gudangnya sendiri.
3. Baca kolom **Kode barang**, **Nama barang**, **Gudang**, **Stok tersedia**, **Tertua sejak**,
   **Umur (hari)** dan **Kelompok umur**. Daftar diurutkan dari stok paling tua.
4. Untuk melihat sebaran per kelompok, tampilkan kolom **0–30 hari**, **31–90 hari**, **91–180
   hari**, **181–365 hari** dan **lebih dari 365 hari** dari pengaturan kolom tabel.
5. Klik **Ekspor ke Excel** bila perlu menyimpan atau mengolah daftar.

### Layar

![Gambar: Umur Stok dengan kelompok umur per barang dan gudang](img/umur-stok.jpg)

### Aturan & penolakan

- Kolom **Nilai** (stok di tangan dikali biaya rata-rata) hanya tampil bagi pengguna dengan hak
  khusus **Lihat HPP dan margin barang**.
- Tombol **Ekspor ke Excel** hanya tampil bagi pengguna dengan hak khusus **Ekspor daftar dan
  laporan**.
- Gudang sistem "In Transit" dilewati.

## UC 16.8 — Membaca analisis produk

| | |
|---|---|
| **Aktor** | Pembelian, Pemilik; Sales, Marketing dan Keuangan dapat membaca |
| **Pemicu** | Menentukan barang yang perlu dibeli lagi, dipromosikan atau dihentikan |
| **Prasyarat** | Tidak ada |
| **Hasil** | Satu dari enam tampilan analisis, dengan grafik batang sepuluh teratas |

### Langkah

1. Buka **Laporan**, lalu **Analisis Produk**.
2. Pilih tampilan pada isian **Lihat**.
3. Atur penyaring yang berlaku untuk tampilan itu: **Dari** dan **Sampai** (periode),
   **Diurutkan menurut**, **Diam selama**, serta **Cabang**, **Gudang**, **Kategori** dan **Merek**.
4. Baca tabel dan grafik sepuluh teratas.
5. Klik **Ekspor ke Excel** bila perlu.

| Tampilan | Isi |
|---|---|
| **Paling laku** | Barang terjual dalam periode, diurutkan menurut **Kuantitas**, **Nilai bersih** atau jumlah **Pelanggan**; dengan jumlah faktur, dan bagi yang berhak juga harga perolehan dan marjinnya |
| **Paling jarang keluar** | Barang dengan stok tetapi tanpa pengiriman selama 30, 90, 180 atau 365 hari (**Diam selama**); dengan **Terakhir keluar** dan **Diam (hari)** |
| **Belum pernah terjual** | Barang dengan stok yang belum pernah terjual |
| **Stok tertua** | Barang per gudang dengan **Tertua sejak** dan **Umur (hari)** |
| **Paling sering diretur** | Jumlah retur, kuantitas diretur dibanding terjual, **Tingkat retur (%)** dan nilai yang dikreditkan |
| **Perputaran** | Unit terjual dibanding stok di tangan: **Kali putar** dan **Bulan persediaan** |

### Layar

![Gambar: Analisis Produk dengan tampilan Paling laku](img/analitik-produk.jpg)

### Aturan & penolakan

- Harga perolehan, marjin dan nilai stok hanya tampil bagi pengguna dengan hak khusus **Lihat HPP
  dan margin barang**. Sales, Marketing dan Keuangan tidak memilikinya secara bawaan.
- Ekspor ke Excel memerlukan hak khusus **Ekspor daftar dan laporan**. Grup Pembelian tidak
  memilikinya secara bawaan; Keuangan dan Pemilik memilikinya.

## UC 16.9 — Menangani barang rusak

| | |
|---|---|
| **Aktor** | Sales (mengajukan klaim retur), Pembelian (memverifikasi dan menghapusbukukan); Keuangan membaca |
| **Pemicu** | Pelanggan mengembalikan barang yang rusak |
| **Prasyarat** | Cabang pelanggan memiliki gudang barang rusak (Gudang Rusak) |
| **Hasil** | Barang rusak tersimpan terpisah di Gudang Rusak; pelanggan tetap dikreditkan penuh; penghapusan buku memposting penyesuaian persediaan ke akun kerugian |

Setiap cabang memiliki satu gudang barang rusak, dibuat saat instalasi dengan nama "Gudang Rusak"
diikuti kode cabangnya, misalnya **Gudang Rusak PST**. Di layar Gudang, gudang ini ditandai dengan
**Gunakan sebagai gudang barang rusak**.

### Langkah

1. Sales (misalnya Budi Santoso) mengajukan **Klaim Retur**. Pada setiap baris, isian
   **Ketentuan** berisi kondisi barang: **Baik** atau **Rusak**. Ini usulan pengaju.
2. Pembelian membuka klaim dan klik **Verifikasi dan posting retur**. Pada **Kondisi setiap
   baris**, Pembelian memutuskan kondisi akhir setiap baris.
3. Baris berkondisi **Rusak** masuk ke gudang barang rusak cabang itu; baris **Baik** masuk ke
   gudang biasa. Pelanggan dikreditkan penuh untuk keduanya.
4. Pembelian membuka **Persediaan**, lalu **Barang Rusak**. Daftar menampilkan **Kode barang**,
   **Nama barang**, **Gudang**, **Stok tersedia**, **Umur (hari)**, **Dari retur** dan, bagi yang
   berhak melihat HPP, **Nilai**.
5. Untuk barang yang tidak bisa dipakai lagi, klik **Hapus buku**. Isi **Jumlah (satuan dasar)**,
   **Tanggal**, **Akun kerugian** dan **Catatan**, lalu simpan. Pesan **Dihapusbukukan** dengan
   nomor penyesuaian muncul.
6. Untuk barang yang akan dikembalikan ke pemasok, klik **Kembalikan ke pemasok**. Layar Retur
   Pembelian baru terbuka dan diisi tangan (UC 16.4).

### Layar

![Gambar: Barang Rusak dengan 2 unit YH-1001 di Gudang Rusak PST dari retur yang sudah diverifikasi](img/barang-rusak.jpg)

### Aturan & penolakan

- Pengaju klaim tidak pernah memverifikasi klaimnya sendiri, termasuk Pemilik.
- Verifikasi ditolak bila cabang tidak memiliki gudang barang rusak.
- Stok di gudang barang rusak tidak pernah dihitung tersedia untuk portal pembeli, reservasi
  pesanan atau pemecahan pesanan, dan layar Pemenuhan tidak pernah mengirim dari gudang ini.
- Penghapusan buku adalah penyesuaian persediaan negatif ke akun kerugian. Akun bawaannya
  **6600 Damaged Goods Loss**, dibuat otomatis di bagan akun bila belum ada. Jumlah yang
  dihapusbukukan tidak boleh melebihi stok di gudang itu.

## UC 16.10 — Menjaga stok minimum

| | |
|---|---|
| **Aktor** | Pembelian |
| **Pemicu** | Peninjauan rutin sebelum memesan ke pemasok |
| **Prasyarat** | Stok minimum sudah diisi pada barang (untuk semua gudang atau per gudang) di Barang & Jasa |
| **Hasil** | Pesanan pembelian atau permintaan barang dibuat untuk barang yang stoknya di bawah minimum |

### Langkah

1. Buka **Persediaan**, lalu **Barang Stok Minimum**.
2. Saring dengan **Pemasok**, **Gudang** atau **Nama atau kode barang**.
3. Baca kolom **Tersedia**, **Dipesan** (yang masih akan datang dari pesanan pembelian yang
   disetujui), **Diminta** (yang masih diminta di permintaan barang yang disetujui), **Minimum**
   dan **Perlu dipesan**.
4. Pilih barang yang akan dipesan, lalu klik **Pesanan** untuk membuka pesanan pembelian berisi
   barang-barang itu, atau **Ajukan permintaan** untuk membuka permintaan barang.

### Aturan & penolakan

- Barang tampil bila stoknya sama dengan atau di bawah minimum: minimum gudang bila diisi pada
  barang, selain itu minimum keseluruhan barang.
- Bila barang yang dipilih memiliki pemasok utama yang sama, pesanan pembelian langsung memakai
  pemasok itu.

## UC 16.11 — Membaca laporan pembelian

| | |
|---|---|
| **Aktor** | Keuangan, Owner |
| **Pemicu** | Memeriksa uang muka pemasok, menindaklanjuti pesanan yang belum datang, atau rekap dokumen pembelian |
| **Prasyarat** | Hak Lihat pada **Daftar Laporan** |
| **Hasil** | Setiap pesanan pembelian terbaca dari pesan sampai bayar, dan sisa uang muka terlihat |

### Langkah

1. Buka **Laporan → Daftar Laporan**. Di kelompok Pembelian pilih:
   - **Uang Muka Pembelian dan Pemakaiannya**: setiap uang muka ke pemasok dengan **Jumlah**,
     **Dibayar**, **Terpakai** oleh faktur pembelian, **Sisa**, dan **Dipakai di** faktur mana.
   - **Riwayat Pesanan Pembelian**: setiap pesanan dengan **Dipesan**, **Diterima** dan **% Diterima**,
     **Nilai pesanan**, **Difakturkan**, **Dibayar**, **Masih terutang**, nomor **Faktur** dan
     **Status**. Faktur dihitung untuk pesanan bila barisnya ditarik dari pesanan itu atau dari
     penerimaan barang pesanan itu. Uang muka yang dipakai faktur dihitung sebagai dibayar.
   - **Pesanan Pembelian Terbuka per Barang**: per barang, **Dipesan**, **Diterima**, **Belum datang**
     beserta **Nilai**-nya, jumlah **Pesanan**, dan **Pesanan tertua**.
   - **Dokumen Pembelian**: pilih **Dokumen** (pesanan pembelian, penerimaan barang, faktur pembelian
     atau retur pembelian). Satu baris per dokumen dengan **DPP**, **PPN**, **Total** dan **Status**;
     nyalakan **Per baris** untuk melihat setiap barang dengan kuantitas, satuan dan harganya.
2. Pilih periode, dan bila perlu **Cabang** dan **Pemasok**.

![Gambar: Riwayat Pesanan Pembelian](img/laporan-riwayat-po.jpg)

> **Aturan** — Nilai sebuah baris adalah jumlahnya setelah bagian diskon dokumen, ditambah pajaknya
> bila harga belum termasuk pajak. Laporan hanya membaca dokumen; tidak ada yang disimpan.
