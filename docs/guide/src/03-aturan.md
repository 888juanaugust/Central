# 3. Aturan bisnis inti

Bab ini merangkum aturan yang dijaga Central di setiap layar. Sebagian besar aturan ini bukan
pilihan pengguna: sistem menolak pekerjaan yang melanggarnya dan menjelaskan alasannya.

## Aturan Bisnis di Preferensi

Aturan yang bisa diatur ada di **Preferensi**, tab **Aturan Bisnis**. Untuk Central nilainya:

| Aturan | Nilai Central | Artinya |
|---|---|---|
| Pesanan penjualan menunggu persetujuan sebelum dapat dikirim atau difakturkan | Menyala | Pesanan baru berstatus Menunggu persetujuan; tidak ada yang bisa dikirim atau difakturkan dari pesanan itu sebelum disetujui |
| Pemisahan tugas: yang menginput dokumen tidak pernah menyetujui atau memverifikasinya | Menyala | Penginput atau pengubah terakhir sebuah dokumen tidak bisa menyetujuinya; mematikannya tercatat di Log Aktifitas |
| Izinkan stok minus | Mati | Pengiriman atau penyesuaian yang membuat stok di bawah nol ditolak |
| Tandai pelanggan bila ada faktur belum dibayar lebih dari (hari) | 120 | Hari pemberitahuan piutang |
| Bekukan pelanggan bila ada faktur belum dibayar lebih dari (hari) | 150 | Batas pembekuan kredit |

## Persetujuan pesanan

- Pesanan disetujui oleh **kursi marketing pelanggan** atau oleh **Owner**. Sales tidak pernah
  menyetujui.
- Persetujuan dilakukan di layar **Persetujuan Pesanan**. Pesanan juga bisa ditolak dengan alasan.
- Dalam satu langkah, utuh atau tidak sama sekali, persetujuan:
  1. memastikan setiap baris punya harga yang berlaku;
  2. menjalankan pemeriksaan kredit;
  3. memesan stok di gudangnya;
  4. mencatat pada setiap baris dari mana harganya berasal dan versi daftar harga yang berlaku.
- Jika salah satu gagal, tidak ada yang tersimpan dan pesanan tetap menunggu persetujuan.
- Pesanan yang diubah setelah disetujui, sehingga nilainya, cabangnya atau barisnya berubah, kembali
  menunggu persetujuan dan stok yang dipesannya dilepas. Perubahan catatan saja tidak.

> **Aturan:** Dengan Pemisahan tugas menyala, kursi marketing yang menginput atau terakhir mengubah
> sebuah pesanan tidak bisa menyetujui pesanan itu sendiri. Owner yang menyetujuinya.

## Pemeriksaan kredit

Pemeriksaan kredit lengkap berjalan setiap kali pesanan disetujui, termasuk setiap bagian pesanan
yang dipecah.

| Pemeriksaan | Kapan menolak | Bisa dilewati? |
|---|---|---|
| Pembekuan perusahaan | Pelanggan punya faktur belum lunas yang umurnya lebih dari 150 hari | Tidak, oleh siapa pun |
| Batas umur pelanggan | Pelanggan punya faktur yang umurnya lebih dari batas di data pelanggan ("Blokir bila ada faktur berumur lebih dari") | Tidak |
| Batas nilai | Piutang ditambah pesanan terbuka ditambah pesanan ini melebihi batas kredit ("Blokir bila piutang dan pesanan terbuka melebihi") | Hanya oleh yang memegang hak Simpan dokumen yang melebihi batas kredit (Owner, Keuangan) |

Saat pembeli checkout di portal, hanya pembekuan yang langsung menolak. Batas nilai hanya memberi
peringatan, dan pesanan tetap diteruskan ke Persetujuan Pesanan, tempat pemeriksaan lengkap dan
kursi marketing yang memutuskan.

Contoh: Globex Distribution punya faktur berumur 160 hari. Persetujuan pesanan barunya ditolak
dengan pesan "Globex Distribution dibekukan: ada faktur yang belum dibayar selama 160 hari
(batasnya 150). Lunasi terlebih dahulu."

## Umur piutang dihitung sejak akseptasi

- **Akseptasi** adalah hari barang diterima pelanggan: tanggal surat jalan pengirimannya.
- Faktur yang dibuat dari surat jalan menua sejak tanggal surat jalan itu. Faktur yang membawa
  barangnya sendiri (langsung dari pesanan, atau tanpa pesanan) menua sejak tanggal faktur.
- **Jatuh tempo** adalah syarat pembayaran yang dihitung dari hari akseptasi. Syarat bawaan adalah
  Net 30, jadi jatuh tempo 30 hari setelah akseptasi kecuali pelanggan atau jenisnya punya syarat
  lain. Net 60 dan Net 90 juga tersedia. Tidak ada syarat yang lebih panjang: pemberitahuan datang
  di hari ke-120 dan pembekuan sesudah hari ke-150, jadi syarat 120–150 hari akan membekukan
  pelanggan sebelum fakturnya jatuh tempo.
- Pemberitahuan, pembekuan, daftar Penagihan, laporan umur piutang dan kolom umur di daftar faktur
  semuanya menghitung dari hari akseptasi.
- Tidak ada status yang disimpan: semuanya dihitung dari tanggal setiap kali dibutuhkan.

![Garis waktu kredit sejak akseptasi](diagrams/garis-waktu-kredit.svg)

| Hari sejak akseptasi | Yang terjadi |
|---|---|
| 0 | Pesanan disetujui; stok dipesan |
| 30 | Jatuh tempo faktur dengan syarat Net 30. Pantauan Pengiriman melaporkan pesanan yang barangnya belum semua keluar |
| 120 | Email pemberitahuan dikirim sekali per faktur ke pelanggan dan timnya: sisa tagihan, umur faktur dan tanggal akun akan dibekukan. Portal menampilkan spanduk peringatan |
| 151 | Pembekuan: tidak ada pesanan baru yang disetujui dan checkout di portal ditolak |
| Saat lunas | Pembekuan langsung terangkat begitu faktur yang tua itu lunas |

## Stok dipesan saat disetujui, keluar saat dikirim

- Stok **dipesan** (direservasi) saat pesanan disetujui, di gudang setiap baris. Stok yang dipesan
  tidak lagi tersedia untuk pesanan lain.
- Persetujuan ditolak bila stok bebas tidak cukup. Pesannya menyebut barang, gudang, jumlah yang
  tersedia dan kekurangannya.
- Stok **keluar** saat Gudang mengirim. Pengiriman memakai reservasi pesanan itu. Pengiriman dari
  gudang lain melepaskan reservasinya.
- Barang yang dipesan untuk pesanan lain tidak pernah bisa keluar.
- Reservasi tidak pernah kedaluwarsa. Ia dilepas hanya bila barang dikirim, pesanan ditolak, atau
  perubahan pesanan membuka kembali persetujuannya.
- Tiga puluh hari setelah pesanan disetujui, sistem melaporkan sekali pesanan yang barangnya belum semua
  keluar kepada semua administrator dan kursi marketing pelanggan, lewat notifikasi di panel dan email.
  Administrator yang memutuskan: menolak atau mengubah pesanan. Tidak ada yang dilepas otomatis.

## Pesanan dipecah antar gudang

Bila barang satu pesanan tersebar di beberapa gudang, pesanan dipecah menjadi satu bagian per gudang
pengirim.

1. Urutan gudang: gudang baris itu (atau gudang bawaan pelanggan), lalu gudang lain di cabang
   pelanggan, lalu gudang lain mulai dari yang paling banyak menyimpan barang pesanan itu.
2. Pesanan induk menyimpan bagian gudang pertama. Setiap gudang lain mendapat pesanan saudara yang
   bernomor di cabang gudang itu, misalnya `SO-SBY-2611-0001`, dan terhubung ke induknya.
3. Semua bagian disetujui, diperiksa kreditnya dan dipesan stoknya dalam satu langkah. Bila satu
   gagal, tidak ada yang disetujui.
4. Bila gudang rumah pelanggan tidak menyimpan apa pun dari pesanan itu, tidak ada bagian kosong
   untuk gudang rumah: pesanan induk pindah ke gudang pertama yang mengirim dan dinomori ulang di
   cabang gudang itu.

Tombol setuju biasa menolak pesanan yang barangnya tersebar. Pecahan selalu dilakukan dari
**Persetujuan Pesanan**, yang menampilkan rencana pecahan sebelum Anda mengonfirmasi. Gudang
barang rusak tidak pernah dipakai untuk mengirim.

## Harga adalah satu fungsi

Setiap harga jual, di pesanan, faktur, penawaran, keranjang portal maupun katalog portal, dihitung
oleh satu fungsi yang sama dengan urutan berikut. Langkah pertama yang menghasilkan harga dipakai.

1. **Harga pelanggan**: aturan khusus pelanggan di layar Harga Pelanggan. Aturan untuk barang itu
   lebih dulu daripada aturan untuk semua barang.
2. **Aturan tingkat harga untuk barang itu**: penyesuaian harga atau harga barang untuk kategori
   penjualan pelanggan.
3. **Diskon menyeluruh tingkat harga**: diskon untuk semua barang di kategori penjualan pelanggan,
   dihitung dari harga list.
4. **Harga list**: harga barang di versi daftar harga yang berlaku pada tanggal dokumen.
5. **Harga barang**: harga jual di data barang, bila barang tidak ada di daftar harga.

Barang yang tidak mendapat harga dari langkah mana pun disebut tanpa harga, dan pesanannya tidak
bisa disetujui.

- Harga baris ditetapkan sistem saat baris disimpan. Hanya pemegang hak Ubah harga jual pada
  dokumen (Owner) yang boleh mengetik harga lain.
- Saat disetujui, setiap baris pesanan dicatat alasannya (misalnya harga pelanggan atau harga list)
  dan versi daftar harga yang berlaku. Riwayat tidak pernah membaca ulang daftar harga yang sedang
  berlaku, jadi pesanan yang disetujui di bawah satu versi tetap dengan harganya setelah versi
  berikutnya terbit.

## Versi daftar harga dan rem pengaman

- Harga list tidak pernah diubah di tempat. Setiap unggahan yang diterbitkan menjadi **versi** baru;
  versi lama tetap tersimpan.
- Berkas asli setiap unggahan disimpan selamanya.
- SKU yang tidak ada di berkas tetap dengan harganya. Hanya bila kotak "Berkas ini mengganti seluruh
  daftar" dicentang, SKU itu dinonaktifkan.
- **Rem pengaman**: bila lebih dari 20 % harga yang sebanding berubah, atau ada satu harga yang
  bergerak lebih dari 50 %, penerbitan butuh konfirmasi kedua yang diketik.

Rinciannya ada di bab 12.

## Dokumen boleh diubah, dengan jejak

- Dokumen (pesanan, pengiriman, faktur, penerimaan, jurnal, dan lainnya) boleh diubah dan dihapus,
  dengan syarat:
  - Anda punya hak Ubah atau Hapus di layarnya;
  - tanggal lama dan tanggal baru dokumen tidak berada di bulan yang sudah ditutup;
  - tidak ada pengunci: sudah direkonsiliasi, sudah menerima pembayaran, atau sudah dipakai dokumen
    berikutnya.
- Setiap perubahan dan penghapusan tercatat di **Log Aktifitas** dengan isi sebelum dan sesudahnya.
  Catatan itu tidak bisa diubah atau dihapus.
- Bulan ditutup di **Proses Akhir Bulan**. Hanya Owner yang membuka kembali bulan yang ditutup.
- Tahun buku dikunci di **Tutup Buku Tahunan** oleh Owner. Bulan di dalam tahun yang terkunci
  tidak bisa dibuka kembali sebelum tahunnya dibuka lagi dengan alasan.
- Jurnal, mutasi stok dan alokasi pembayaran tidak pernah diketik tangan. Semuanya diturunkan dari
  dokumen oleh sistem, dan dihitung ulang setiap kali dokumennya berubah.

## Lunas hanya lewat pelunasan

- Faktur menjadi **Lunas** hanya ketika pembayaran yang dialokasikan kepadanya mencapai totalnya.
  Tidak ada tombol untuk menandai lunas.
- Tidak ada payment gateway. Keuangan mencatat setiap transfer, setoran tunai atau giro yang sudah
  cair sebagai penerimaan.
- Klaim pelunasan dari tim pelanggan baru menggerakkan uang setelah Keuangan memverifikasinya;
  saat itu sistem membuat penerimaan atas nama Keuangan.
- Giro yang ditolak bank membuka kembali faktur yang dilunasinya.

## Dua kunci

![Dua kunci: yang mengajukan tidak pernah memverifikasi](diagrams/dua-kunci.svg)

Uang dan barang bergerak dengan dua kunci: satu orang mengajukan klaim, orang lain memverifikasi,
dan dokumen yang menggerakkan uang atau barang dibuat atas nama pemverifikasi.

| Klaim | Diajukan oleh | Diverifikasi oleh | Hasil verifikasi |
|---|---|---|---|
| Klaim Pelunasan | Kursi sales atau marketing pelanggan, atau Owner | Keuangan | Penerimaan penjualan yang melunasi faktur |
| Klaim Biaya | Anggota grup Sales | Keuangan | Pembayaran kas pada akun biaya yang dipilih Keuangan |
| Klaim Retur | Kursi sales atau marketing pelanggan, atau Owner | Pembelian | Retur penjualan; stok masuk dan pelanggan mendapat kredit |

> **Aturan:** Yang mengajukan klaim tidak pernah memverifikasinya, Owner juga. Penolakan klaim
> wajib disertai catatan.

## Tidak ada harga di situs publik

Situs publik tidak pernah menampilkan harga, termasuk di gambar promo. Harga hanya terlihat oleh
staf yang berhak dan oleh pembeli di portal, masing-masing harga miliknya sendiri.
