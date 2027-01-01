# 21. Poin pelanggan

Poin pelanggan bekerja seperti mil penerbangan. Pelanggan mendapat poin ketika fakturnya lunas tepat
waktu, lalu menukar poin itu dengan potongan atas pesanan berikutnya. Poin melekat pada pelanggan,
bukan pada perusahaan: satu saldo berlaku di semua perusahaan. Poin tidak dapat ditukar dengan uang
atau barang.

Selama poin belum diaktifkan, tidak ada yang melihatnya: tidak di panel staf, di portal, di cetakan,
maupun di situs publik. Hanya Pemilik yang melihat layar **Poin Pelanggan**, karena di sanalah poin
diaktifkan.

| Siapa | Yang dikerjakan |
|---|---|
| Pemilik | Mengaktifkan poin, menetapkan nilainya, mengoreksi saldo pelanggan |
| Sales | Menukar poin pada pesanan pelanggannya selama pesanan menunggu persetujuan |
| Marketing | Melihat poin pada pesanan yang diputuskannya; persetujuan mengunci poin itu |
| Keuangan | Mencatat pembayaran seperti biasa; poin dihitung sendiri oleh sistem |
| Pembelian | Menetapkan barang retur baik atau rusak; poin mengikuti keputusan itu |
| Pembeli | Melihat saldo dan menukar poin di portal (UC 18.8) |

## Bagaimana poin dihitung

Contoh di bab ini memakai 1 poin untuk setiap belanja Rp 100.000 dan 1 poin senilai Rp 1.000. Angka
yang berlaku ada di layar **Poin Pelanggan**.

- **Didapat.** Acme Trading melunasi faktur barang senilai Rp 2.550.000 sebelum PPN paling lambat pada
  jatuh temponya, lalu mendapat 25 poin. Terlambat satu hari berarti tidak ada poin. Giro dihitung pada
  hari dananya cair, bukan pada hari giro diserahkan.
- **Yang dihitung** adalah nilai barang setelah diskon dan sebelum PPN. Ongkos kirim, jasa, dan bagian
  faktur yang dibayar dengan poin, potongan di penerimaan atau penghapusan piutang tidak menghasilkan
  poin.
- **Ditukar.** Poin membayar faktur pesanan itu. Harga, diskon, PPN dan faktur pajak tidak berubah, dan
  komisi dihitung dari jumlah penuh.
- **Berakhir.** Poin yang lebih dulu berakhir dipakai lebih dulu. Poin yang kembali dari pesanan berlaku
  paling sedikit 30 hari sejak hari kembalinya.
- **Retur.** Dua hal terjadi, terpisah satu sama lain. Barang yang kembali dalam keadaan baik membawa
  pergi poin yang dulu didapat dari barang itu, sebesar persentase di pengaturan; barang rusak tidak.
  Poin yang dulu membayar barang itu kembali sebagai poin, untuk barang baik maupun rusak, dan hanya
  sisanya yang menjadi kredit rupiah.

Contoh retur: faktur Rp 1.665.000 dibayar dengan 340 poin dan sisanya dengan uang. Barang senilai
Rp 333.000 kembali. Pelanggan menerima 68 poin dan kredit Rp 265.000.

> **Perhatian:** Saldo bisa menjadi negatif bila barang diretur setelah poinnya dipakai. Pelanggan tidak
> ditagih untuk itu; poin berikutnya menutupnya.

## UC 21.1 — Mengaktifkan poin dan mengubah pengaturannya

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Perusahaan mulai memberi poin, atau nilainya berubah |
| **Prasyarat** | Nilai sudah diputuskan; teks poin di Syarat Penjualan sudah dibaca |
| **Hasil** | Pengaturan baru berlaku mulai tanggalnya, untuk semua perusahaan |

### Langkah

1. Buka **Penjualan → Poin Pelanggan**, lalu klik **Ubah pengaturan**.
2. Nyalakan **Poin pelanggan aktif**.
3. Isi **Belanja untuk satu poin** dan **Satu poin senilai**. Keduanya wajib sebelum poin bisa aktif.
4. Periksa **Poin diambil saat retur** (100% mengambil tepat poin barang itu, 0% tidak mengambil
   apa-apa) dan **Poin berlaku** (bawaan 12 bulan).
5. Isi **Berlaku mulai**: hari ini atau sesudahnya. Formulir menyebut berapa poin yang belum dipakai,
   nilainya sekarang dan nilainya nanti, serta perubahan terencana yang ikut tergantikan.
6. Klik **Simpan pengaturan**.

### Aturan & penolakan

- Setiap dokumen memakai pengaturan pada tanggalnya sendiri. Pengaturan lama tetap tersimpan di riwayat
  pengaturan.
- Faktur bertanggal sebelum hari poin pertama kali aktif tidak pernah menghasilkan poin.
- Nilai satu poin yang baru berlaku untuk semua poin yang belum dipakai, tetapi tidak untuk poin yang
  sudah ada di pesanan.
- Bila poin dimatikan, saldo tetap disimpan dan masa berlakunya terus berjalan, tetapi tidak ada poin
  yang didapat atau ditukar. Poin yang sudah ada di pesanan tetap membayar fakturnya.
- Bagian **Poin pelanggan** di halaman **Syarat Penjualan** situs publik muncul sendiri begitu poin aktif
  atau tanggalnya direncanakan, dengan angka dari pengaturan ini. Naikkan **Versi** syarat penjualan di
  **Situs web** pada hari yang sama.
- Setiap perubahan tercatat di log aktivitas dengan nilai lama dan nilai baru.

## UC 21.2 — Melihat poin pelanggan

| | |
|---|---|
| **Aktor** | Pemilik, Keuangan, Manager, Marketing, Sales |
| **Pemicu** | Pelanggan bertanya berapa poinnya, atau Anda ingin tahu poin yang akan berakhir |
| **Prasyarat** | Poin sudah aktif; Anda boleh membuka pelanggan itu |
| **Hasil** | Saldo, nilai dan riwayat poin terlihat |

### Langkah

1. Buka **Penjualan → Poin Pelanggan**. Daftarnya memuat saldo setiap pelanggan, nilainya, dan poin yang
   segera berakhir. Jumlah di atas daftar adalah nilai semua poin yang belum dipakai, yaitu potongan
   yang masih menjadi hak pelanggan.
2. Untuk riwayatnya, buka pelanggan itu dan pilih tab **Poin**. Setiap baris menyebut tanggal,
   keterangan, perusahaan, dokumen dan jumlah poinnya.

### Aturan & penolakan

- Sales dan Marketing hanya melihat pelanggannya sendiri. Pembelian dan Gudang tidak melihat poin.
- Dokumen dari perusahaan lain tampil dengan nomornya saja. Nomor itu menjadi tautan hanya bagi orang
  yang boleh membukanya.

## UC 21.3 — Menukar poin pada pesanan

| | |
|---|---|
| **Aktor** | Sales yang boleh mengubah pesanan itu, atau Pemilik |
| **Pemicu** | Pelanggan meminta poinnya dipakai, sedangkan ia tidak memakai portal atau pesanannya ada di perusahaan lain |
| **Prasyarat** | Pesanan sudah disimpan dan menunggu persetujuan; pelanggan punya poin |
| **Hasil** | Poin keluar dari saldo dan tercatat di pesanan, dengan nama yang menukarnya |

### Langkah

1. Buka **Penjualan → Pesanan Penjualan**, lalu buka pesanannya. Kotak **Poin pelanggan** ada di halaman
   pesanan setelah pesanan disimpan.
2. Isi **Poin yang ditukar**. Potongan dan **Sisa yang harus dibayar** dihitung saat Anda mengetik.
3. Klik **Tukar poin**. Untuk membatalkannya selama pesanan masih menunggu, isi 0 dan klik lagi.

### Aturan & penolakan

- Paling banyak sebesar saldo pelanggan dan total pesanan.
- Yang menukar poin tidak menyetujui pesanan itu, sama seperti perubahan pesanan lainnya. Pemilik tetap
  boleh menyetujui pesanan yang sesudah itu diubah lagi oleh Sales.
- Setelah pesanan disetujui, poinnya tidak bisa diubah. Pesanan yang diubah sesudah disetujui menunggu
  persetujuan lagi, dan poinnya boleh diubah selama menunggu.
- Poin kembali seluruhnya bila pesanan ditolak atau dihapus, dan sebagian bila pesanan dikurangi atau
  fakturnya tidak memerlukan semua poin itu.
- Pesanan yang dipecah per gudang membagi poinnya menurut nilai setiap bagian.

## UC 21.4 — Menyetujui pesanan yang memakai poin

Marketing tidak perlu langkah tambahan. Di **Persetujuan Pesanan**, poin dan **Sisa yang harus dibayar**
tampil di bawah total pesanan. Pemeriksaan kredit tetap memakai total penuh sampai fakturnya terbit.
Menyetujui pesanan mengunci poinnya; menolak pesanan mengembalikan semuanya.

Ketika faktur terbit, poin langsung membayarnya. Halaman faktur, cetakan pesanan dan cetakan faktur
menunjukkan poin dan sisa yang harus dibayar. Cetakan retur menunjukkan **Poin dikembalikan** dan
**Sisa sebagai kredit**. Di pembukuan, nilai poin masuk ke akun 4310 **Diskon Poin Pelanggan**.

> **Aturan:** Poin tidak menggantikan penerimaan. Keuangan hanya mencatat uang yang benar-benar masuk,
> sebesar sisa yang harus dibayar.

## UC 21.5 — Mengoreksi poin

| | |
|---|---|
| **Aktor** | Pemilik |
| **Pemicu** | Saldo pelanggan perlu diperbaiki, atau Pemilik memberi poin |
| **Prasyarat** | Pengaturan poin sudah pernah disimpan |
| **Hasil** | Poin bertambah atau berkurang, dengan alasan di riwayat dan log aktivitas |

### Langkah

1. Buka pelanggannya, tab **Poin**, lalu klik **Koreksi poin**.
2. Pilih **Tambah poin** atau **Kurangi poin**, isi jumlah dan **Alasan**.
3. Klik **Simpan koreksi**.

### Aturan & penolakan

- Koreksi tidak bisa mengambil lebih banyak daripada saldo.
- Dokumen yang salah tidak perlu dikoreksi di sini. Perbaiki faktur, penerimaan atau returnya; poinnya
  dihitung ulang sendiri.
- Pelanggan melihat koreksi itu di portal, tanpa alasan dan tanpa nama yang melakukannya.
