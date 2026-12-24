# 1. Tentang Central

Central adalah sistem perusahaan Javaindo, sebuah CV (commanditaire vennootschap) yang berdagang
suku cadang otomotif secara grosir. Semua pekerjaan harian dikerjakan di satu sistem dengan satu
pembukuan: menerima pesanan, menyetujui kredit, menyiapkan barang di gudang, mengirim, menagih,
mencatat uang masuk, sampai menutup buku.

## Usaha yang dilayani

Javaindo menjual secara kredit kepada pelaku usaha: bengkel, toko sparepart dan distributor.
Javaindo tidak menjual kepada konsumen eceran. Pelanggan biasanya membeli ulang 15 sampai 20 SKU
yang sama; mereka mengisi ulang stok, bukan berbelanja.

| Yang dijual | Isi |
|---|---|
| Merek | YUHOLI, OSBORN, ASTRO, STAVO, STAVIX, SERVO, BDAX |
| Kategori | HYDRAULIC PART, SUSPENSION PART, ELECTRIC PART, BEARING PART |
| Jenis pelanggan | Bengkel, Toko Sparepart, Distributor |

## Tiga permukaan, satu pembukuan

Central punya tiga "pintu". Ketiganya membaca dan menulis data yang sama.

| Permukaan | Alamat | Untuk siapa | Isinya |
|---|---|---|---|
| Panel admin | `/admin` | Staf, sesuai perannya | Ruang kerja dengan semua layar: pesanan, gudang, keuangan, laporan, pengaturan |
| Portal pembeli | `/portal` | Pelanggan yang diundang | Pesan ulang pesanan terakhir, kredit yang tersedia, katalog dengan harga pelanggan itu sendiri, riwayat pesanan, faktur terbuka |
| Situs publik | `/` | Siapa saja | Profil perusahaan dalam bahasa Indonesia dan Inggris, kontak setiap cabang, Kebijakan Privasi, Syarat Penjualan |

Pesanan yang dibuat pembeli di portal masuk ke panel sebagai pesanan yang menunggu persetujuan.
Faktur yang dibuat Keuangan langsung terlihat oleh pembeli di portal. Situs publik tidak pernah
menampilkan harga.

## Dua nama

- Staf melihat sistem ini sebagai **Central**: nama panel, judul tab dan email untuk staf.
- Pelanggan melihat nama dagang **Javaindo** di mana pun mereka melihat: situs publik, portal
  pembeli dan email yang dikirim kepada mereka. Nama pendek ini diatur Owner di layar
  **Situs web**.
- Nama resmi perusahaan, yang diisi di **Preferensi**, tetap tercetak di kop dokumen, di halaman
  legal dan di halaman tentang kami.

## Satu pembukuan, beberapa cabang

- Hanya ada satu buku besar, satu stok, satu harga pokok rata-rata per barang per gudang, dan
  satu daftar pemasok.
- Cabang adalah penanda pada dokumen dan baris jurnal, bukan pembukuan terpisah. Contoh data di
  buku ini memakai dua cabang: Jakarta (pusat, kode PST) dengan Gudang Jakarta, dan Surabaya
  (kode SBY) dengan Gudang Surabaya.
- Kode cabang ikut di nomor dokumen dan setiap cabang menghitung nomornya sendiri setiap bulan,
  misalnya `SO-PST-2611-0001` untuk pesanan penjualan dan `INV-PST-2611-0001` untuk faktur.
- Piutang dan umur piutang seorang pelanggan dihitung lintas cabang; total per cabang tetap bisa
  dilihat terpisah di laporan.
- Mata uangnya satu: Rupiah.

## Dasar sistem

Central dibangun di atas **August ERP**, sebuah ERP standar untuk perusahaan dagang: akuntansi,
persediaan, pembelian, penjualan, kas dan bank, aset tetap, pajak dan laporan. Central
menambahkan lapisannya sendiri untuk cara kerja Javaindo, misalnya persetujuan pesanan oleh tim
pelanggan, daftar harga berversi, klaim dua kunci, penagihan, pemenuhan gudang, portal pembeli
dan situs publik. Bagi Anda sebagai pengguna, keduanya tampil sebagai satu panel.

## Kelompok layar

Panel dibagi menjadi sepuluh kelompok, yang di menu disebut modul. Setiap modul tampil dengan
namanya di menu di sisi kiri ruang kerja; memilihnya menampilkan layar-layarnya sebagai ubin (lihat
bab 10). Anda hanya melihat layar yang boleh Anda buka.

| Kelompok | Layar utama |
|---|---|
| Pengaturan | Preferensi, Akses Grup, Pengguna, Penomoran, Desain Cetakan, Penyetuju Transaksi, Operasi, Kesiapan Peluncuran |
| Perusahaan | Cabang, Syarat Pembayaran, Ekspedisi, Karyawan, Kontak, Kalender, Log Aktifitas, Proses Akhir Bulan, Tutup Buku Tahunan, Situs web, Gambar Situs |
| Buku Besar | Akun Perkiraan, Jurnal Umum, Pencatatan Beban, Histori Akun, Anggaran |
| Kas & Bank | Pembayaran, Penerimaan, Transfer Bank, Rekening Koran, Rekonsiliasi Bank, Histori Bank, Klaim Biaya |
| Penjualan | Penawaran Penjualan, Pesanan Penjualan, Persetujuan Pesanan, Pantauan Pengiriman, Pengiriman Pesanan, Faktur Penjualan, Penerimaan Penjualan, Retur Penjualan, Tukar Faktur, Pelanggan, Jenis Pelanggan, Tim Pelanggan, Harga Pelanggan, Klaim Pelunasan, Klaim Retur, Penagihan, Akun Pembeli, Check In, Komisi Penjual, Target Penjualan |
| Pembelian | Pesanan Pembelian, Penerimaan Barang, Faktur Pembelian, Pembayaran Pembelian, Retur Pembelian, Pemasok, Harga Pemasok |
| Persediaan | Barang & Jasa, Gudang, Satuan Barang, Daftar Harga, Pemenuhan, Lembar Hitung, Barang Rusak, Umur Stok, Akun Gudang, Pemindahan Barang, Penyesuaian Persediaan, Perintah Stok Opname, Barang per Gudang, Barang Stok Minimum |
| Aset Tetap | Aset Tetap, Kategori Aset, Perubahan Aset Tetap, Disposisi Aset Tetap, Pindah Aset |
| Pajak | e-Faktur CTAS (berkas XML faktur pajak untuk diimpor ke Coretax), Email Faktur Pajak |
| Laporan | Daftar Laporan (antara lain neraca, buku besar dan umur piutang), SPT PPN / PPNBM, Analisis Produk, Laporan Penjualan |

Modul tambahan penjualan (Check In, Komisi Penjual, Target Penjualan), aset tetap, pajak,
persetujuan transaksi, anggaran dan penggajian menyala. Departemen dan proyek tidak dipakai.

## Yang ditambahkan Central

| Bagian | Layar | Gunanya |
|---|---|---|
| Pesanan | Persetujuan Pesanan, Pantauan Pengiriman, Tim Pelanggan | Pesanan disetujui oleh kursi marketing pelanggan atau Owner; stok dipesan saat disetujui; pesanan yang barangnya tersebar dipecah per gudang; pesanan yang barangnya belum keluar 30 hari dilaporkan |
| Daftar harga | Daftar Harga, Harga Pelanggan | Harga list terbit sebagai versi lewat unggah, tinjau dan terbitkan; harga khusus per pelanggan |
| Pelanggan | Jenis Pelanggan | Syarat dagang per jenis pelanggan; pengingat ulang tahun kontak pelanggan |
| Klaim | Klaim Pelunasan, Klaim Biaya, Klaim Retur | Uang dan barang bergerak dengan dua kunci: satu orang mengajukan, orang lain memverifikasi |
| Penagihan | Penagihan | Daftar faktur yang perlu dikejar, catatan kontak dan janji bayar, email pemberitahuan pada hari ke-120 |
| Gudang | Akun Gudang, Pemenuhan, Lembar Hitung, Barang Rusak, Umur Stok, Analisis Produk | Satu akun per gudang, antrean kirim per gudang, hitung stok berkala, barang retur rusak terpisah dari stok jual |
| Portal | Akun Pembeli | Undangan dan akses pembeli ke portal |
| Situs | Situs web, Gambar Situs | Isi situs publik dan gambar promosinya |
| Operasi | Operasi, Kesiapan Peluncuran | Cadangan data, kesehatan server, pemeriksaan keutuhan buku, daftar periksa sebelum peluncuran |
| Pembukuan | Tutup Buku Tahunan | Penguncian tahun buku dan pengingat tutup bulan |

## Alur pesanan sekilas

![Alur pesanan dari pesanan sampai lunas](diagrams/alur-pesanan.svg)

1. Sales membuat pesanan di **Pesanan Penjualan**, atau pembeli mengirim keranjangnya dari
   portal. Pesanan berstatus Menunggu persetujuan.
2. Kursi marketing pelanggan, atau Owner, menyetujuinya di **Persetujuan Pesanan**. Dalam satu
   langkah sistem memeriksa harga, memeriksa kredit dan memesan stok. Pesanan juga bisa ditolak
   dengan alasan.
3. Gudang menyiapkan dan mengirim barang dari **Pemenuhan**. Pengirimannya tercatat di
   **Pengiriman Pesanan** dan dicetak sebagai surat jalan (nomor `SJ-`).
4. Keuangan membuat **Faktur Penjualan**. Umur piutangnya dihitung sejak barangnya diterima (tanggal surat jalan).
5. Keuangan mencatat uang yang masuk di **Penerimaan Penjualan**, atau memverifikasi klaim
   pelunasan yang diajukan tim pelanggan. Faktur menjadi Lunas ketika pembayaran yang dialokasikan
   mencapai totalnya.

Tidak ada yang kedaluwarsa dengan sendirinya. Tiga puluh hari setelah pesanan disetujui, sistem
melaporkan pesanan yang barangnya belum semua keluar, lalu administrator memutuskan apakah pesanan
itu ditolak atau diubah. Rinciannya ada di bab 3.

## Siapa yang bisa masuk

- **Staf** masuk ke panel dengan akun yang dibuat administrator di layar **Pengguna**. Setelah
  pengelola server mengaktifkan domain email staf (`STAFF_EMAIL_DOMAIN`, yaitu javaindo.org di
  produksi), hanya alamat seperti nama@javaindo.org yang boleh memegang akun aktif. Sistem menolak
  menyimpan akun aktif dengan alamat lain, dan akun lama di luar domain dinonaktifkan oleh
  administrator. Akun yang nonaktif tidak bisa masuk.
- **Pelanggan** masuk ke portal dengan akun pembeli yang diundang dari layar **Akun Pembeli**.
  Akun pembeli terpisah dari akun staf dan tidak pernah bisa membuka panel staf.
- Dua akun layanan, **Portal** dan **System**, dipakai sistem sendiri: Portal mencatat pesanan
  yang dikirim pembeli, System menyusun lembar hitung otomatis. Tidak ada orang yang memegang kata
  sandinya.

> **Perhatian:** Satu akun untuk satu orang. Jangan berbagi akun. Semua yang Anda kerjakan
> tercatat atas nama Anda di Log Aktifitas.

## Yang tidak ada di Central

Hal berikut sengaja tidak dibuat pada versi pertama: integrasi payment gateway, tarif kirim
otomatis, koneksi langsung ke Coretax, aplikasi ponsel, notifikasi real-time, banyak mata uang,
ulasan produk, rekomendasi produk, mesin promo atau voucher, dan harga di situs publik. Pembayaran
pelanggan selalu berupa transfer, tunai atau giro, yang dicatat oleh Keuangan.

## Cara membaca buku ini

- **Bagian I** (bab 1 sampai 4) menjelaskan gambaran sistem: peran, aturan bisnis dan istilah.
- **Bagian II** berisi use case: satu pekerjaan per bagian, dengan aktor, pemicu, prasyarat,
  hasil, langkah-langkah, gambar layar dan hal-hal yang ditolak sistem.
- Kotak **Aturan** berisi aturan yang dijaga sistem. Kotak **Perhatian** berisi hal yang perlu
  Anda waspadai.
- Nama layar, tombol dan kolom ditulis persis seperti tampilan panel dalam bahasa Indonesia.
  Semua nama orang, pelanggan dan barang dalam contoh adalah data contoh.
