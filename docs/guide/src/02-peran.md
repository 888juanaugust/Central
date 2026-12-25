# 2. Peran dan tanggung jawab

Setiap orang di Central bekerja dalam satu peran. Peran menentukan layar apa yang tampil di
ruang kerja Anda, tombol apa yang bisa Anda tekan, dan data apa yang boleh Anda lihat. Bab ini
menjelaskan kedelapan peran, tim pelanggan, dan aturan "dua kunci" yang menjaga uang dan barang.

## Cara hak akses bekerja

- Hak akses disimpan di **grup akses** (layar **Akses Grup**). Setiap grup memegang lima hak per
  layar: **Lihat**, **Buat**, **Ubah**, **Hapus** dan **Cetak**.
- Di samping itu ada **hak khusus**, misalnya Lihat HPP dan margin barang, Lihat data kredit
  pelanggan, atau Setujui transaksi.
- Seorang pengguna menjadi anggota satu grup atau lebih, bisa diberi atau dicabut hak tertentu
  secara pribadi, dan dibatasi pada cabang dan gudang yang ditugaskan kepadanya.
- Peran Central adalah grup akses yang ditandai dengan kunci peran yang tetap. Owner boleh mengganti
  nama grup (misalnya Finance menjadi Keuangan, Purchasing menjadi Pembelian, Warehouse menjadi
  Gudang, Marketing menjadi Penjualan), tetapi grup peran tidak bisa dihapus. Aturan tim dan klaim
  tetap mengenali grup itu dari kuncinya, bukan dari namanya.

![Peran dan hak akses di Central](diagrams/peran-akses.svg)

## Delapan peran

| Peran | Boleh | Tidak boleh |
|---|---|---|
| **Sales** | Check In; membuat dan mengubah penawaran dan pesanan; mengelola data pelanggan; melihat harga (Daftar Harga, Harga Pelanggan, Jenis Pelanggan); mengajukan Klaim Pelunasan, Klaim Retur dan Klaim Biaya untuk pelanggannya sendiri; mengejar piutang pelanggannya di Penagihan; membaca piutang dan komisinya sendiri di Penjualan Saya; melihat Analisis Produk dan grafik penjualan pelanggannya sendiri di Laporan Penjualan | Menyetujui pesanan atau kredit; mencatat pembayaran; melihat HPP; memverifikasi klaim apa pun; menghapus pesanan |
| **Marketing** | Melihat semua cabang; semua pekerjaan Sales; menyetujui atau menolak pesanan pelanggan yang kursi marketingnya ia pegang (Persetujuan Pesanan); memantau utang pelanggan (Pantauan Pengiriman, Penjualan Saya); mengajukan Klaim Pelunasan dan Klaim Retur untuk pelanggannya sendiri; menghapus pesanan yang belum jadi; membuat dan mencetak Faktur Penjualan dan Tanda Terima Faktur; mengelola Akun Pembeli dan Gambar Situs | Mengatur harga; mencatat pembayaran; melihat HPP |
| **Manager** | Kepala penjualan di cabang yang ditugaskan kepadanya: membaca semua pelanggan, penawaran, pesanan, faktur, penerimaan, retur, klaim dan Penagihan milik setiap Sales di cabang itu; melihat kinerja tiap penjual di Penjualan Saya (piutang, umur piutang, faktur dan komisi, dengan pilihan penjual), grafik **Per penjual** di Laporan Penjualan, Target Penjualan, Komisi Penjual dan Check In; membaca data kredit pelanggan | Mengubah apa pun: membuat atau menyetujui pesanan, mengajukan atau memverifikasi klaim, mengatur harga, mencatat pembayaran; melihat HPP; cabang yang tidak ditugaskan kepadanya |
| **Pembelian** | Barang & Jasa dan seluruh layar persediaan; Daftar Harga dan Harga Pelanggan; Pemenuhan; Umur Stok dan Analisis Produk termasuk HPP; menyetujui Lembar Hitung; menghapusbukukan Barang Rusak; rantai pembelian (Pesanan Pembelian, Penerimaan Barang, Retur Pembelian, Klaim Pemasok, Harga Pemasok, Pemasok); memverifikasi Klaim Retur | Melihat data kredit pelanggan; Faktur Pembelian dan Pembayaran Pembelian (milik Keuangan); menyetujui pesanan penjualan |
| **Gudang** | Terikat pada satu gudang. Antrean Pemenuhan gudangnya: daftar siapkan dan tombol Kirim; mencetak surat jalan; menghitung Lembar Hitung; melihat Barang per Gudang dan Umur Stok gudangnya | Apa pun di luar gudangnya; HPP; data kredit; katalog; pesanan |
| **Keuangan** | Mencatat penerimaan dan pembayaran (Kas & Bank, Penerimaan Penjualan); memverifikasi Klaim Pelunasan dan Klaim Biaya; mengelola kredit dan piutang (Penagihan, Jenis Pelanggan); Faktur Penjualan dan Tukar Faktur; Faktur Pembelian dan Pembayaran Pembelian; Buku Besar, Proses Akhir Bulan, Aset Tetap, Pajak, semua laporan; komisi dan target penjualan; Syarat Pembayaran dan kode pajak; Karyawan dan penggajian (Gaji/Tunjangan, Pencatatan Gaji, SPT PPh Ps.21, Bukti Potong PPh Ps.21); membaca layar persediaan, Penawaran, Retur Pembelian, Kategori Pemasok, Kategori Penjualan, Penyesuaian Harga/Diskon, Daftar Harga, Harga Pelanggan, Akun Pembeli dan Cabang | Mengubah harga; membuat retur penjualan (nota kredit); membuka kembali periode yang sudah ditutup; menyetujui pesanan |
| **Owner (Administrator)** | Semuanya, termasuk Log Aktifitas, Cabang, Pengguna, Tim Pelanggan, Akun Gudang, Situs web, Operasi, Tutup Buku Tahunan, dan membuka kembali bulan yang ditutup | Memverifikasi klaim yang ia ajukan sendiri |
| **Pelanggan** | Portal pembeli saja, dengan akun pembeli undangan dari Akun Pembeli: pesan ulang, katalog dengan harganya sendiri, pesanan dan fakturnya sendiri, klaim retur atas fakturnya dalam batas hari klaim | Panel staf |

Contoh pengguna di buku ini: Hendra Wijaya (Owner), Rina Kartika (Keuangan), Siti Rahayu
(Marketing), Budi Santoso (Sales), Agus Pratama (Pembelian) dan Joko Susilo (Gudang, terikat pada
Gudang Jakarta).

> **Aturan:** Seorang Sales bekerja di cabang yang ditugaskan kepadanya. Klaim dan daftar
> Penagihan yang ia lihat hanya milik pelanggan yang ia pegang kursi sales-nya. Marketing selalu
> melihat semua cabang. Manager membaca semua Sales di cabang yang ditugaskan Owner kepadanya di
> layar Pengguna; Manager yang memegang semua cabang membaca semua Sales.

> **Aturan:** Akun Gudang terikat pada tepat satu gudang, dan satu gudang hanya punya satu akun
> gudang yang aktif. Saat serah terima, akun lama dinonaktifkan dulu sebelum akun baru diikat di
> layar **Akun Gudang** (khusus administrator).

## Hak khusus

| Hak khusus | Dipegang oleh |
|---|---|
| Lihat data kredit pelanggan | Sales, Marketing, Keuangan, Owner |
| Setujui transaksi | Marketing, Pembelian (hitungan stok, pemindahan, pembelian; bukan penjualan), Owner |
| Simpan dokumen yang melebihi batas kredit | Keuangan, Owner |
| Lihat HPP dan margin barang | Pembelian, Owner |
| Ekspor daftar dan laporan | Keuangan, Owner |
| Ubah harga jual pada dokumen | Owner |
| Buka kembali periode yang ditutup | Owner |

Tanpa Lihat data kredit pelanggan, batas kredit dan tanda piutang lama disembunyikan. Tanpa Lihat
HPP dan margin barang, harga beli, HPP dan margin disembunyikan. Tanpa Ubah harga jual pada
dokumen, harga di pesanan dan faktur selalu mengikuti harga yang berlaku dan tidak bisa diketik
manual.

## Tim pelanggan

Setiap pelanggan dipegang satu **tim**: satu kursi sales dan satu kursi marketing.

- Tim hanya ditetapkan oleh Owner di layar **Tim Pelanggan**, dan setiap perubahan tercatat
  dengan nilai sebelum dan sesudahnya.
- Kursi sales harus diisi anggota grup Sales yang bekerja di cabang pelanggan itu.
- Kursi marketing harus diisi anggota grup Marketing yang melihat semua cabang.
- Kursi marketing menyetujui pesanan pelanggan itu. Owner selalu boleh menyetujui.
- Tim menerima email pemberitahuan piutang pada hari ke-120 dan pengingat ulang tahun kontak
  pelanggan. Kursi marketing juga menerima laporan pesanan yang barangnya belum keluar setelah 30
  hari.
- Pelanggan yang belum punya kursi marketing mengikuti aturan persetujuan bawaan sistem. Karena
  itu, pastikan setiap pelanggan aktif punya tim lengkap.

## Aturan keras

Aturan berikut berlaku untuk semua orang, Owner juga.

1. **Dua kunci, dua orang.** Yang mengajukan klaim (pelunasan, retur, biaya) tidak pernah
   memverifikasinya. Sistem menolak dengan pesan "Yang mengajukan klaim tidak pernah
   memverifikasinya: dua kunci, dua orang."
2. **Pemisahan tugas.** Selama aturan Pemisahan tugas menyala, orang yang menginput atau terakhir
   mengubah sebuah dokumen tidak bisa menyetujuinya. Mematikan aturan ini tercatat di Log Aktifitas.
3. **Yang dibayar dari penjualan tidak menyetujui kreditnya.** Sales tidak memegang hak menyetujui;
   persetujuan ada di kursi marketing atau Owner.
4. **Yang mengatur harga tidak menyetujui kredit dan tidak mencatat uang.** Harga diatur Pembelian
   (dan Owner); persetujuan pesanan di tangan marketing; uang dicatat Keuangan.
5. **Yang mencatat pembayaran tidak mengubah nilai faktur.** Faktur yang sudah menerima pembayaran
   terkunci dari perubahan sampai pembayarannya dibatalkan.
6. **Setiap pengecualian tercatat** dengan pelaku, nilai lama, nilai baru dan waktunya.

Penjelasan dua kunci dengan diagram ada di bab 3.
