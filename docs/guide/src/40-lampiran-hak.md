# Lampiran A. Matriks hak per peran

Matriks ini dibaca dari `App\Client\Seeders\CentralGroupSeeder::matrix()`, yaitu hak yang diberikan
kepada setiap grup peran ketika seeder membentuknya, atau ketika
`php artisan central:reshape-groups` menerapkannya ulang. Owner dapat mengubah hak di layar Akses Grup sesudahnya,
jadi instalasi yang berjalan bisa berbeda; layar Akses Grup selalu menjadi sumber kebenaran.
`php artisan central:reshape-groups --dry-run` menunjukkan grup mana yang sudah menyimpang dari
matriks ini.

## Cara membaca

| Kode | Hak yang diberikan | Dipakai untuk |
|---|---|---|
| ALL | Lihat, Buat, Ubah, Hapus, Cetak | Layar yang sepenuhnya milik peran itu |
| WORK | Lihat, Buat, Ubah, Cetak | Bekerja tanpa menghapus |
| READ | Lihat, Cetak | Membaca saja |
| FILE | Lihat, Buat, Cetak | Mengajukan klaim; hak Ubah adalah kunci verifikator dan tidak diberikan kepada pengaju |
| — | tidak ada | Layar tidak tampil di menu peran itu |

Kolom peran memakai nama bawaan grup; Owner boleh mengganti nama grup (misalnya Keuangan,
Pembelian, Gudang, Penjualan), kode membacanya lewat `role_key`. Tanda bintang (\*) menandai layar
milik Central.

> **Perhatian:** Pengguna dengan `access_type = administrator` lolos semua pemeriksaan hak, apa pun
> grupnya. Kolom Administrator di bawah adalah hak grup Administrator, yang memang diberi semua hak
> pada semua layar. Aturan dua kunci tetap berlaku bagi administrator: Owner pun tidak pernah
> memverifikasi klaim yang ia ajukan sendiri.

## Manager

Manager tidak punya kolom sendiri di tabel di bawah karena haknya seragam: **READ** (Lihat, Cetak)
pada setiap layar yang dibaca atau dikerjakan Sales dan Marketing, dan tidak ada hak lain di layar
mana pun. Layarnya: Pelanggan, Penawaran Penjualan, Pesanan Penjualan, Pengiriman Pesanan,
Pemenuhan Pesanan, Faktur Penjualan, Penerimaan Penjualan, Retur Penjualan, Tukar Faktur, Check In,
Penagihan, Klaim Pelunasan\*, Klaim Retur\*, Klaim Biaya\*, Pantauan Pengiriman\*, Tim
Pelanggan\*, Barang & Jasa, Barang per Gudang, Kategori Penjualan, Daftar Harga\*, Harga
Pelanggan\*, Jenis Pelanggan\*, Akun Pembeli\*, Poin Pelanggan\*, Analisis Produk\*, Penjualan Saya\*, Laporan
Penjualan\*, Target Penjualan, Komisi Penjual, Permintaan Otorisasi\*, Kalender dan Kontak. Hak
khusus: Lihat data kredit pelanggan. Manager tidak menyetujui pesanan (tidak punya Persetujuan
Pesanan) dan tidak melihat HPP.

## Perusahaan

| Layar | Administrator | Sales | Marketing | Purchasing | Warehouse | Finance |
|---|---|---|---|---|---|---|
| Proses Akhir Bulan | ALL | — | — | — | — | ALL |
| Kontak | ALL | READ | READ | — | — | READ |
| Kalender | ALL | READ | READ | — | — | READ |
| Gambar Situs\* | ALL | — | ALL | — | — | — |
| Tutup Buku Tahunan\* | ALL | — | — | — | — | READ |
| Permintaan Otorisasi\* | ALL | READ | READ | READ | — | READ |
| Cabang | ALL | — | — | — | — | READ |
| Pajak (kode pajak) | ALL | — | — | — | — | ALL |
| Syarat Pembayaran | ALL | — | — | — | — | ALL |
| Karyawan | ALL | — | — | — | — | ALL |
| Gaji/Tunjangan | ALL | — | — | — | — | ALL |

Hanya Administrator: Mata Uang, Departemen, Proyek, Ekspedisi, FOB,
Transaksi Berulang, Transaksi Favorit, Log Aktifitas, dan Situs web\*.

## Buku Besar

| Layar | Administrator | Sales | Marketing | Purchasing | Warehouse | Finance |
|---|---|---|---|---|---|---|
| Akun Perkiraan | ALL | — | — | — | — | ALL |
| Pencatatan Beban | ALL | — | — | — | — | ALL |
| Pencatatan Gaji | ALL | — | — | — | — | ALL |
| Jurnal Umum | ALL | — | — | — | — | ALL |
| Monitor Anggaran, Transfer Anggaran, Anggaran | ALL | — | — | — | — | ALL |
| Histori Akun | ALL | — | — | — | — | ALL |
| Log Aktifitas Jurnal | ALL | — | — | — | — | ALL |

## Kas & Bank

| Layar | Administrator | Sales | Marketing | Purchasing | Warehouse | Finance |
|---|---|---|---|---|---|---|
| Klaim Biaya\* | ALL | FILE | — | — | — | ALL |
| Pembayaran | ALL | — | — | — | — | ALL |
| Penerimaan | ALL | — | — | — | — | ALL |
| Transfer Bank | ALL | — | — | — | — | ALL |
| Rekening Koran | ALL | — | — | — | — | ALL |
| Histori Bank | ALL | — | — | — | — | ALL |
| Rekonsiliasi Bank | ALL | — | — | — | — | ALL |

## Penjualan

| Layar | Administrator | Sales | Marketing | Purchasing | Warehouse | Finance |
|---|---|---|---|---|---|---|
| Persetujuan Pesanan\* | ALL | — | WORK | — | — | — |
| Pantauan Pengiriman\* | ALL | — | WORK | — | — | READ |
| Klaim Pelunasan\* | ALL | FILE | FILE | — | — | ALL |
| Penagihan\* | ALL | WORK | WORK | — | — | ALL |
| Klaim Retur\* | ALL | FILE | FILE | WORK | — | — |
| Penjualan Saya\* | ALL | READ | READ | — | — | — |
| Poin Pelanggan\* | ALL | READ | READ | — | — | READ |
| Penawaran Penjualan | ALL | WORK | WORK | — | — | READ |
| Pesanan Penjualan | ALL | WORK | ALL | READ | — | READ |
| Pengiriman Pesanan | ALL | READ | READ | WORK | WORK | READ |
| Uang Muka Penjualan | ALL | — | — | — | — | ALL |
| Faktur Penjualan | ALL | READ | READ | — | — | ALL |
| Penerimaan Penjualan | ALL | READ | READ | — | — | ALL |
| Retur Penjualan | ALL | READ | READ | WORK | — | READ |
| Tukar Faktur | ALL | — | — | — | — | ALL |
| Kategori Penjualan | ALL | READ | READ | — | — | READ |
| Pelanggan | ALL | WORK | WORK | — | — | WORK |
| Komisi Penjual | ALL | READ | READ | — | — | ALL |
| Target Penjualan | ALL | READ | READ | — | — | ALL |
| Check In | ALL | WORK | WORK | — | — | — |
| Harga Pelanggan\* | ALL | READ | READ | ALL | — | READ |
| Jenis Pelanggan\* | ALL | READ | READ | — | — | ALL |
| Tim Pelanggan\* | ALL | — | — | — | — | READ |
| Akun Pembeli\* | ALL | READ | ALL | — | — | READ |
| Penyesuaian Harga/Diskon | ALL | — | — | — | — | READ |

Hanya Administrator: Kategori Pelanggan. Penugasan tim pelanggan
dilakukan hanya oleh Owner melalui `TeamAssigner`, dengan audit.

Beberapa hal yang terbaca dari tabel:

- Marketing memegang ALL pada Pesanan Penjualan karena ia boleh menghapus pesanan draf; Sales
  hanya WORK.
- Persetujuan pesanan dilakukan di Persetujuan Pesanan oleh kursi marketing pelanggan; Sales tidak
  punya layar itu.
- Poin Pelanggan tampil bagi peran lain hanya selama poin aktif. Pengaturan dan koreksinya hanya milik
  Administrator, apa pun hak pada layar itu. Menukar poin memakai hak Ubah pada Pesanan Penjualan.
- Hak Ubah pada Klaim Pelunasan dan Klaim Biaya ada pada Finance, pada Klaim Retur ada pada
  Purchasing: merekalah verifikatornya.

## Pembelian

| Layar | Administrator | Sales | Marketing | Purchasing | Warehouse | Finance |
|---|---|---|---|---|---|---|
| Pesanan Pembelian | ALL | — | — | ALL | — | READ |
| Penerimaan Barang | ALL | — | — | ALL | — | READ |
| Uang Muka Pembelian | ALL | — | — | — | — | ALL |
| Faktur Pembelian | ALL | — | — | — | — | ALL |
| Pembayaran Pembelian | ALL | — | — | — | — | ALL |
| Retur Pembelian | ALL | — | — | ALL | — | READ |
| Klaim Pemasok | ALL | — | — | ALL | — | — |
| Harga Pemasok | ALL | — | — | ALL | — | — |
| Kategori Pemasok | ALL | — | — | ALL | — | READ |
| Pemasok | ALL | — | — | ALL | — | READ |
| Perintah Pembayaran | ALL | — | — | — | — | ALL |
| Transfer Pemasok | ALL | — | — | ALL | — | — |

Rantai pembelian (pesanan, penerimaan, retur, pemasok, harga pemasok) milik Purchasing; uangnya
(faktur pembelian, pembayaran, uang muka, perintah pembayaran) milik Finance.

## Persediaan

| Layar | Administrator | Sales | Marketing | Purchasing | Warehouse | Finance |
|---|---|---|---|---|---|---|
| Pemenuhan\* | ALL | — | — | ALL | WORK | — |
| Lembar Hitung\* | ALL | — | — | ALL | WORK | — |
| Barang Rusak\* | ALL | — | — | ALL | — | READ |
| Permintaan Barang | ALL | — | — | ALL | — | READ |
| Pemindahan Barang | ALL | — | — | ALL | — | READ |
| Penyesuaian Persediaan | ALL | — | — | ALL | — | READ |
| Perintah Stok Opname | ALL | — | — | ALL | — | READ |
| Hasil Stok Opname | ALL | — | — | ALL | — | READ |
| Barang & Jasa | ALL | READ | READ | ALL | — | READ |
| Gudang | ALL | — | — | ALL | — | READ |
| Satuan Barang | ALL | — | — | ALL | — | READ |
| Kategori Barang | ALL | — | — | ALL | — | READ |
| Merek Barang | ALL | — | — | ALL | — | READ |
| Pemenuhan Pesanan | ALL | — | READ | ALL | — | READ |
| Barang per Gudang | ALL | READ | READ | ALL | READ | READ |
| Barang Stok Minimum | ALL | — | — | ALL | — | READ |
| Daftar Harga\* | ALL | READ | READ | ALL | — | READ |
| Umur Stok\* | ALL | — | — | ALL | READ | — |

Hanya Administrator: Akun Gudang\* (pengikatan akun gudang ke satu gudang).

Finance membaca seluruh layar persediaan untuk pembukuan dan pemeriksaan stok; pekerjaan stok tetap
milik Purchasing, dan HPP tetap tersembunyi tanpa hak khusus "Lihat HPP dan margin barang".

Akun Warehouse yang terikat hanya melihat gudangnya sendiri di Pemenuhan, Lembar Hitung, Barang per
Gudang dan Umur Stok; Purchasing dan Owner memilih gudang.

## Aset Tetap, Pajak dan Laporan

| Layar | Administrator | Sales | Marketing | Purchasing | Warehouse | Finance |
|---|---|---|---|---|---|---|
| Semua layar Aset Tetap (7 layar) | ALL | — | — | — | — | ALL |
| e-Faktur CTAS | ALL | — | — | — | — | ALL |
| Email Faktur Pajak | ALL | — | — | — | — | ALL |
| e-Faktur Legacy | ALL | — | — | — | — | ALL |
| Analisis Produk\* | ALL | READ | READ | ALL | — | READ |
| Laporan Penjualan\* | ALL | READ | READ | READ | — | READ |
| Daftar Laporan | ALL | — | — | — | — | ALL |
| SPT PPN / PPNBM | ALL | — | — | — | — | ALL |
| SPT PPh Ps.21, Bukti Potong PPh Ps.21 | ALL | — | — | — | — | ALL |

Biaya dan margin di Analisis Produk tetap membutuhkan hak khusus "Lihat HPP dan margin barang", dan
ekspor Excel membutuhkan "Ekspor daftar dan laporan".

## Pengaturan

Semua layar Pengaturan hanya untuk Administrator: Preferensi, Akses Grup, Pengguna, Penomoran,
Desain Cetakan, Penyetuju Transaksi, Operasi\* dan Kesiapan Peluncuran\*.

## Hak khusus per peran

| Hak khusus | Administrator | Sales | Marketing | Purchasing | Warehouse | Finance |
|---|---|---|---|---|---|---|
| Lihat HPP dan margin barang | ya | — | — | ya | — | — |
| Ubah harga jual pada dokumen | ya | — | — | — | — | — |
| Lihat data kredit pelanggan | ya | ya | ya | — | — | ya |
| Simpan dokumen yang melebihi batas kredit | ya | — | — | — | — | ya |
| Buka kembali periode yang ditutup | ya | — | — | — | — | — |
| Simpan transaksi bertanggal sebelum hari ini | ya | — | — | — | — | — |
| Ubah transaksi pengguna lain | ya | — | — | — | — | — |
| Hapus transaksi yang sudah diposting | ya | — | — | — | — | — |
| Setujui transaksi | ya | — | ya | ya | — | — |
| Ekspor daftar dan laporan | ya | — | — | — | — | ya |

Purchasing memegang "Setujui transaksi" untuk menyetujui hitungan stok, pemindahan dan pembelian,
tidak pernah penjualan. Marketing memegangnya untuk persetujuan pesanan pelanggannya sendiri;
`SeatApproval` tetap memeriksa bahwa penyetuju adalah kursi marketing pelanggan itu atau
administrator. Sales tidak pernah menyetujui, Finance tidak menyetujui kredit dan tidak mengubah
harga, dan Purchasing tidak melihat data kredit.

## Grup lain dan batasan di luar matriks

| Grup atau batasan | Isi |
|---|---|
| Portal | Grup identitas sistem portal (`role_key = portal`), satu anggota: pengguna Portal yang tidak pernah masuk. Haknya dibentuk `PortalUserSeeder`: Pesanan Penjualan (Lihat, Buat, Cetak), Pengiriman Pesanan dan Faktur Penjualan (Lihat, Cetak), Pelanggan dan Barang & Jasa (Lihat); tanpa hak khusus; semua cabang |
| Accounting | Grup base yang tetap seperti di-seed base; bukan peran Central |
| Pembeli | Login `customer_users` di guard `customer`; hanya portal, hanya dokumennya sendiri; mengajukan klaim retur atas fakturnya (tercatat atas nama pengguna Portal, dengan pembelinya); diundang dari Akun Pembeli |
| Cabang | Sales berada di cabang pelanggannya; Marketing global (membaca semua cabang; `central:import-staff` selalu memberinya semua cabang) |
| Gudang | Satu akun Warehouse aktif per gudang, diikat di Akun Gudang |
| Pengecualian per pengguna | Pemberian atau pencabutan pada (layar, hak) untuk satu pengguna menang atas hak grupnya |
