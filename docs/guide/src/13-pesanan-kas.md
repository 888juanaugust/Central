# 13. Pesanan sampai kas

Bab ini mengikuti satu pesanan dari saat pelanggan memesan sampai uangnya masuk ke kas atau bank.
Setiap tahap dikerjakan oleh peran yang berbeda: Sales atau pembeli di portal mencatat pesanan,
Marketing atau Owner menyetujuinya, Gudang mengirim barang, Marketing atau Keuangan membuat faktur, dan Keuangan
mencatat pembayaran. Sistem menjaga agar tidak ada tahap yang dilompati.

![Alur pesanan dari draf sampai lunas](diagrams/alur-pesanan.svg)

Alur statusnya:

**draf → menunggu persetujuan → disetujui → dikirim → difakturkan → lunas**

| Tahap | Artinya | Di mana Anda melihatnya |
|---|---|---|
| Draf | Pesanan yang sedang disusun: formulir yang belum disimpan, atau isi **Keranjang** di portal | Formulir pesanan, keranjang portal |
| Menunggu persetujuan | Pesanan tersimpan dan menunggu keputusan | Kolom **Persetujuan** di **Pesanan Penjualan**, layar **Persetujuan Pesanan** |
| Disetujui | Harga distempel, kredit diperiksa, stok dicadangkan di gudang | Kolom **Persetujuan** bernilai **Disetujui**; pesanan muncul di **Pemenuhan** |
| Dikirim | Gudang membuat pengiriman (surat jalan, nomor SJ-); stok keluar | Kolom **Status** pesanan: **Sebagian** atau **Diproses** |
| Difakturkan | Keuangan membuat **Faktur Penjualan** dari pengiriman atau pesanan | **Faktur Penjualan** |
| Lunas | Penerimaan pembayaran dialokasikan sampai menutup total faktur | Status faktur **Lunas** |

Dari **menunggu persetujuan**, pesanan bisa juga **ditolak** dengan alasan tertulis. Sistem tidak
menyimpan status "draf" tersendiri: begitu Anda menekan **Buat**, aturan Persetujuan Pesanan
Penjualan (aktif untuk Central) langsung menjadikannya **Menunggu persetujuan**.

> **Aturan** — Tidak ada yang kedaluwarsa. Stok yang dicadangkan saat persetujuan tetap ditahan
> sampai barang dikirim, pesanan ditolak, atau pesanan diubah sehingga harus disetujui ulang. Tiga
> puluh hari setelah persetujuan, Pantauan Pengiriman melaporkan pesanan yang barangnya belum
> semua keluar (UC 13.8), dan admin yang memutuskan.

## Dokumen dan posting

Anda selalu bekerja pada dokumen: pesanan, pengiriman, faktur, penerimaan. Jurnal, pergerakan stok
dan alokasi pembayaran tidak pernah Anda sunting langsung; sistem membangkitkannya dari dokumen setiap
kali dokumen disimpan. Setiap perubahan dan penghapusan dokumen tercatat di **Log Aktifitas** beserta
isi sebelum dan sesudahnya.

![Alur dari dokumen ke posting](diagrams/alur-dokumen-posting.svg)

Nomor dokumen penjualan membawa kode cabang dan dihitung per cabang setiap bulan, misalnya
`SO-PST-2611-0001` (pesanan cabang Jakarta, November 2026), `SJ-SBY-2611-0003` (surat jalan cabang
Surabaya), `INV-PST-2611-0001` (faktur). Penerimaan dan pembayaran kas/bank memakai seri voucher
`CB-` yang juga membawa kode cabang.

## UC 13.1 — Membuat pesanan penjualan

| | |
|---|---|
| **Aktor** | Sales (untuk pelanggan timnya), Marketing, Owner; atau pembeli lewat portal |
| **Pemicu** | Pelanggan memesan barang: lewat telepon, WhatsApp, kunjungan, atau portal |
| **Prasyarat** | Pelanggan aktif; barang punya harga yang berlaku (daftar harga terbit atau harga pelanggan); Anda punya hak Buat pada **Pesanan Penjualan** |
| **Hasil** | Pesanan tersimpan dengan status **Menunggu persetujuan** dan muncul di **Persetujuan Pesanan** |

### Langkah

Di panel staf:

1. Buka **Penjualan → Pesanan Penjualan**, lalu klik **Buat pesanan penjualan**.
2. Pilih pelanggan di **Dipesan oleh**. **Syarat pembayaran**, harga termasuk pajak, **Alamat**
   kirim, **Catatan** dan diskon terisi dari data pelanggan. Bila Anda berhak melihat data kredit
   dan pelanggan punya faktur lewat 120 hari, muncul petunjuk merah **Lewat jatuh tempo: ada faktur
   yang berumur lebih dari 120 hari**.
3. Periksa **Tanggal**. Harga dihitung menurut tanggal ini.
4. Di tab **Rincian barang**, tambahkan baris: **Barang**, **Kuantitas** dan **Satuan**.
   **Harga satuan**, **Disk %** dan **Pajak** terisi otomatis. Periksa **Gudang** dan **Penjual**.
   Bila pesanan berasal dari penawaran, klik **Ambil dari penawaran**.
   Bila kuantitas melebihi stok bebas di gudang baris itu (stok di tangan dikurangi yang sudah
   ditahan pesanan lain yang disetujui), di bawah nilai baris muncul **Stok bebas 4 PCS di Gudang
   Jakarta** atau **Tidak ada stok bebas di …**, ditambah **… di gudang lain** bila gudang lain masih
   punya. Ini hanya petunjuk: pesanan tetap bisa disimpan, dan stok baru ditahan saat disetujui.
   Bila baris mendapat diskon, di bawah nilainya tertulis asalnya dengan huruf abu-abu, misalnya
   **Diskon 10% · tingkat Distributor**, **Diskon 5% · aturan harga pelanggan, mulai 12 PCS**
   (diskon itu baru muncul setelah kuantitas mencapai 12) atau **Diskon 15% · diskon barang itu
   sendiri**. Diskon yang diketik sendiri tidak diberi keterangan.
5. Di tab **Info lainnya**, isi **Nomor PO** pelanggan, tanggal kirim, **Ekspedisi** dan **FOB**
   bila perlu.
6. Klik **Buat**.

![Gambar: Formulir pesanan penjualan dengan baris barang](img/pesanan-form.jpg)

Di portal pembeli:

1. Pembeli membuka **Katalog**, memilih barang, lalu **Tambah ke keranjang** dengan satuan dan
   kuantitasnya. Cara tercepat: di **Beranda**, kotak **Pesan ulang pesanan terakhir Anda**
   menampilkan pesanan terakhir; kuantitas bisa diubah (nol menghapus baris), lalu **Pesan ulang**.
2. Di **Keranjang**, pembeli melihat **Harga Anda**, ketersediaan stok (**Tersedia**,
   **Terbatas**, atau **Tanya kami**) dan totalnya.
3. Pembeli klik **Ajukan pesanan**, mengisi **Nomor PO Anda** dan **Catatan untuk kami**, mencentang
   **Saya memesan dengan syarat kredit yang disepakati dengan perusahaan.**, lalu mengonfirmasi.
4. Pesanan dibuat atas nama pengguna sistem Portal dengan login pembeli tercatat di dalamnya,
   bernomor di cabang pelanggan, dari gudang bawaan pelanggan, dikirim ke alamat pengiriman
   pelanggan. Pembeli melihat **Pesanan SO-… diajukan — Pesanan menunggu persetujuan marketing Anda.**

![Gambar: Keranjang di portal pembeli dengan sisa kredit di atasnya](img/portal-keranjang.jpg)

### Harga dan satuan

Harga setiap baris dihitung di server oleh satu fungsi harga, dengan urutan:

1. Aturan pelanggan sendiri di **Harga Pelanggan** (harga atau diskon, per barang atau semua barang,
   mulai kuantitas tertentu, dalam rentang tanggal).
2. Aturan tingkat harga pelanggan untuk barang itu (penyesuaian harga kategori penjualannya).
3. Diskon umum tingkat harga tersebut.
4. Harga di daftar harga versi yang berlaku pada tanggal dokumen.
5. Harga barang di data master.

Barang yang tidak terhargai oleh satu pun sumber disebut tanpa harga; pesanan yang memuatnya tidak
dapat disetujui.

Setiap barang punya satuan dasar, **PCS** atau **SET**. Barang yang dijual per karton punya satuan
**CTN** dengan rasio isi per karton. Baris pesanan menyimpan satuan dan kuantitas yang Anda ketik
serta kuantitas dalam satuan dasar; stok selalu dihitung dalam satuan dasar. Misalnya 2 CTN
ST-4001 Bearing roda depan Avanza dengan isi 10 per karton tercatat sebagai 20 PCS.

> **Tips** — Barang dengan harga grosir mengambil jenjang kuantitas tertinggi yang dicapai baris, dan
> dihitung ulang setiap kali kuantitas atau satuan berubah. Barang lain dihitung ulang setiap kali
> satuannya berubah (harga mengikuti satuan, misalnya karton = isi × harga PCS), dan setiap kali
> kuantitasnya berubah bila pelanggan punya aturan harga yang mulai dari suatu kuantitas. Tanpa
> aturan seperti itu, mengubah kuantitas tidak mengubah harga baris. Barang dengan kuantitas jual
> minimum tidak bisa dijual di bawahnya.

### Aturan & penolakan

- Tanpa hak khusus **Ubah harga jual pada dokumen**, kolom **Harga satuan** hanya bisa dibaca. Server
  tetap memeriksa harga, diskon, syarat pajak dan biaya lain, apa pun yang dikirim peramban; baris
  dengan harga lain dari yang berlaku ditolak.
- Kuantitas dalam satuan dasar selalu dihitung dari barangnya, tidak pernah diambil dari isian.
- Portal menolak checkout bila akun pelanggan beku (faktur lewat 150 hari): **Pesanan baru terkunci:
  ada faktur berumur lebih dari 150 hari. Lunasi dulu, lalu pesan lagi.**
- Portal menolak baris tanpa harga: **… belum punya harga; tanya kami sebelum memesan.** Keranjang
  kosong juga ditolak.
- Batas kredit berdasarkan nilai tidak menghentikan checkout portal. Keranjang hanya memperingatkan
  **Pesanan ini melebihi sisa kredit Anda; marketing Anda yang memutuskan.** Keputusannya ada pada
  persetujuan (UC 13.2).
- Pesanan yang masih menunggu persetujuan atau ditolak tidak dapat dikirim, difakturkan, maupun
  dicetak.
- Mengubah nilai, cabang atau baris pesanan yang sudah disetujui membuatnya menunggu persetujuan lagi,
  dan cadangan stoknya dilepas. Mengubah catatan saja tidak.

### Siapa diberi tahu

Sistem tidak mengirim pemberitahuan untuk pesanan baru. Marketing memantau layar **Persetujuan
Pesanan**; tab **Menunggu persetujuan** di **Pesanan Penjualan** menampilkan jumlahnya.

## UC 13.2 — Menyetujui atau menolak pesanan

| | |
|---|---|
| **Aktor** | Marketing yang memegang kursi marketing pelanggan, atau Owner |
| **Pemicu** | Pesanan berstatus **Menunggu persetujuan** |
| **Prasyarat** | Anda punya hak khusus **Setujui transaksi**; Anda bukan orang yang memasukkan atau terakhir mengubah pesanan itu |
| **Hasil** | Pesanan **Disetujui**: harga distempel, kredit lolos, stok dicadangkan, dan jam umur piutang mulai berjalan. Atau pesanan dipecah per gudang, atau **Ditolak** dengan alasan |

### Layar

**Penjualan → Persetujuan Pesanan** memuat pesanan yang menunggu dan boleh Anda lihat, dengan kolom:

| Kolom | Isi |
|---|---|
| **Pelanggan** | Nama pelanggan; keterangan **belum ada kursi marketing** bila timnya belum lengkap |
| **No. Pesanan**, **Tanggal**, **Cabang**, **Total** | Data pesanan |
| **Sisa kredit** | Batas kredit dikurangi piutang terbuka dan pesanan terbuka; merah bila lebih kecil dari total pesanan. Hanya tampil bagi pemegang hak **Lihat data kredit pelanggan** |
| **Stok** | **satu gudang** (hijau), **2 gudang** dan seterusnya (kuning: pesanan akan dipecah), atau **kurang** (merah) |

![Gambar: Layar Persetujuan Pesanan dengan kolom sisa kredit dan stok](img/persetujuan-pesanan.jpg)

### Langkah

1. Buka **Penjualan → Persetujuan Pesanan**.
2. Periksa **Sisa kredit** dan **Stok**. **Setujui** dan **Tolak** berada di awal baris, sebelum
   nama pelanggan, sehingga tetap terlihat di jendela sempit. Bila ingin membaca pesanan lengkap,
   klik ikon panah keluar kotak di sebelah **Tolak** (petunjuknya berbunyi **Buka pesanan**).
3. Klik **Setujui**. Jendela **Setujui SO-…** menampilkan rencananya: satu kotak per gudang dengan
   barang dan kuantitasnya. Kotak pertama bertanda **tetap di pesanan ini**, kotak lainnya **menjadi
   pesanan sendiri**. Kekurangan yang tidak tertutup gudang mana pun tampil di kotak merah **Kurang
   di semua gudang**. Di bawahnya tertulis sisa kredit pelanggan.
4. Konfirmasi dengan **Setujui** (satu gudang) atau **Pecah dan setujui** (beberapa gudang).
5. Sistem menampilkan **SO-… disetujui**, atau **SO-… disetujui sebagai 2 pesanan: …** bila dipecah.

Untuk menolak: klik **Tolak**, isi **Alasan**, lalu konfirmasi. Alasannya tersimpan di pesanan.

![Gambar: Daftar Pesanan Penjualan dengan kolom Persetujuan dan Status](img/pesanan-daftar.jpg)

### Yang terjadi saat Anda menyetujui

Dalam satu transaksi, semuanya atau tidak sama sekali:

1. Sistem memeriksa bahwa Anda kursi marketing pelanggan atau Owner.
2. Setiap baris harus punya harga yang berlaku.
3. Pemeriksaan kredit berjalan: pembekuan 150 hari, batas umur kredit pelanggan bila diaktifkan,
   dan batas nilai kredit (piutang terbuka + pesanan terbuka + pesanan ini).
4. Setiap baris distempel dengan alasan harganya dan versi daftar harga yang berlaku. Riwayat pesanan
   tidak akan berubah ketika daftar harga berganti.
5. Stok setiap baris dicadangkan di gudangnya. Cadangan hanya diambil dari stok bebas: stok di
   tangan dikurangi yang sudah ditahan pesanan lain.
6. Tanggal persetujuan menjadi **tanggal penerimaan** pesanan. Umur piutang faktur yang dibuat dari
   pesanan ini dihitung dari tanggal ini (lihat Bab 15).

### Pemecahan pesanan per gudang

Bila barang tersebar, sistem menyusun rencana dengan urutan gudang:

1. Gudang bawaan pelanggan (gudang rumah).
2. Gudang lain di cabang pelanggan, menurut nama.
3. Gudang lain, mulai dari yang paling banyak memegang barang pesanan ini.

Setiap baris dialokasikan berurutan dan boleh terbagi. Pesanan induk menyimpan bagian gudang
pertama; setiap gudang lain mendapat pesanan saudara bernomor di cabang gudang itu, dengan catatan
**Pecahan dari SO-…**, tertaut ke induknya. Contoh: pesanan Acme Trading `SO-PST-2611-0004` yang
sebagian barangnya hanya ada di Gudang Surabaya menjadi `SO-PST-2611-0004` (Gudang Jakarta) dan
`SO-SBY-2611-0001` (Gudang Surabaya). Setiap potongan disetujui, diperiksa kreditnya secara
kumulatif, dan dicadangkan bersama. Bila satu potongan gagal, tidak ada yang berubah.

Bila gudang rumah tidak memegang apa pun, pesanan tidak dipecah melainkan dipindahkan ke gudang
pertama yang bisa mengirim, dan dinomori ulang di cabang gudang itu.

> **Perhatian** — Tombol **Setujui** biasa di daftar **Pesanan Penjualan** menolak pesanan yang
> barangnya tersebar: **Barang SO-… tersebar di beberapa gudang. Setujui dari Persetujuan Pesanan, di
> sana pemecahannya ditampilkan dulu.** Gunakan layar Persetujuan Pesanan.

### Aturan & penolakan

- Hanya kursi marketing pelanggan atau Owner yang menyetujui: **Hanya kursi marketing … atau
  administrator yang menyetujui pesanan ini.** Sales tidak pernah menyetujui. Pelanggan yang belum
  punya kursi marketing mengikuti aturan **Penyetuju Transaksi** dan hak **Setujui transaksi**.
- Penjualan di bawah modal: baris yang harga bersihnya per satuan dasar (setelah diskon, sebelum
  pajak) di bawah HPP rata-rata gudangnya menampilkan **Di bawah modal** di bawah nilainya; angka
  HPP hanya tampil bagi pemegang hak lihat HPP. Pesanan seperti itu hanya disetujui Owner
  (**… dijual di bawah modal; hanya Owner yang menyetujui penjualan di bawah modal.**), dan
  **Persetujuan Pesanan** menandainya. Faktur dengan baris di bawah modal yang harganya tidak
  berasal dari pesanan yang sudah disetujui menunggu persetujuan Owner dan belum bisa dicetak.
- Pemisahan tugas: **Pemisahan tugas: orang yang memasukkan atau terakhir mengubah dokumen tidak dapat
  menyetujuinya.** Ini berlaku juga bagi Owner.
- Pelanggan beku: **… dibekukan: ada faktur yang belum dibayar selama … hari (batasnya 150). Lunasi
  terlebih dahulu.** Tidak ada hak yang melewati pembekuan.
- Batas umur kredit pelanggan: **… memiliki faktur yang belum dibayar selama … hari, melewati batas …
  hari.**
- Batas nilai kredit terlampaui: ditolak kecuali penyetuju memegang hak khusus **Simpan dokumen yang
  melebihi batas kredit** (Marketing tidak memegangnya).
- Baris tanpa harga: **… tidak punya harga berlaku pada …; publikasikan daftar harga atau tetapkan
  harga pelanggan dulu.**
- Stok kurang: **Tidak ada gudang yang bisa menutup … di SO-….** atau **Stok bebas … di … tidak cukup:
  tersedia …, kurang …. Sisanya dipegang pesanan lain.** Selesaikan kekurangannya (pembelian,
  pemindahan barang, atau ubah pesanan) lalu setujui lagi.
- Hanya pesanan yang **Menunggu persetujuan** yang bisa ditolak, dan penolakan wajib beralasan.
  Pesanan yang ditolak tidak menahan stok apa pun.

### Siapa diberi tahu

Tidak ada pemberitahuan otomatis. Pembeli melihat status pesanannya di menu **Pesanan** portal.

## UC 13.3 — Memenuhi pesanan di gudang

| | |
|---|---|
| **Aktor** | Gudang (akun yang terikat ke satu gudang); Pembelian atau Owner yang memilih gudang |
| **Pemicu** | Pesanan disetujui dan barangnya ditahan di gudang |
| **Prasyarat** | Akun gudang sudah diikat ke gudangnya oleh Owner di **Akun Gudang**; untuk **Kirim**, hak Ubah pada **Pemenuhan** |
| **Hasil** | **Pengiriman Pesanan** bernomor SJ- dibuat atas nama Anda, stok keluar, cadangan pesanan dikonsumsi |

### Layar

**Persediaan → Pemenuhan** adalah antrean gudang: pesanan disetujui yang barangnya ditahan di gudang
ini. Subjudul menyebut gudangnya, misalnya **Gudang: Gudang Jakarta**. Kolomnya **No. Pesanan**,
**Pelanggan**, **Tanggal**, **Cabang** dan **Ditahan di sini** (barang × kuantitas). Akun gudang
seperti Joko Susilo hanya melihat Gudang Jakarta dan tidak punya filter. Pembelian dan Owner memilih
gudang di filter **Gudang**.

![Gambar: Layar Pemenuhan dengan filter gudang](img/pemenuhan.jpg)

### Langkah

1. Buka **Persediaan → Pemenuhan**. Pembelian atau Owner: pilih gudang di filter **Gudang**.
2. Klik **Daftar siapkan** pada pesanan. Jendela **Daftar siapkan SO-…** memuat pelanggan, tanggal,
   gudang dan alamat kirim, lalu tabel **Barang**, **Nomor part** dan **Siapkan** (kuantitas dalam
   satuan dasar). Siapkan barangnya, lalu **Tutup**.
3. Klik **Kirim**. Jendela **Kirim SO-… dari Gudang Jakarta** terbuka dengan **Tanggal pengiriman**
   (bawaan hari ini) dan satu baris per barang yang ditahan: **Barang**, **Ditahan**, dan **Kirim
   (satuan dasar)** yang terisi seluruh kuantitas yang ditahan.
4. Ubah **Kirim (satuan dasar)** bila yang keluar hanya sebagian. Nol melewati baris itu.
5. Buka bagian **Pengiriman** dan isi yang akan dicetak di surat jalan dan surat pengantar:
   **Ekspedisi** (bawaan dari pesanan), **Catatan**, **Mobil**, **Nomor polisi**, jumlah **Koli**,
   **Kresek**, **Ikat** dan **Palet**, serta **Keterangan barang** (dicetak di surat pengantar; bila
   kosong, baris barang yang dicetak).
6. Konfirmasi. Sistem menampilkan **Pengiriman SJ-… dibuat** dan membuka pengiriman itu.

![Gambar: Antrean Pemenuhan yang dilihat akun gudang](img/pemenuhan-gudang.jpg)

### Aturan & penolakan

- Tidak pernah lebih dari yang ditahan: **…: Gudang Jakarta menahan … untuk pesanan ini, bukan ….**
- Gudang yang tidak menahan apa pun untuk pesanan itu: **… tidak menahan apa pun untuk SO-….**
- Minimal satu baris berisi kuantitas: **Isi kuantitas pada paling tidak satu baris.**
- Barang yang ditahan untuk pesanan lain tidak boleh keluar: **Pesanan lain memegang … di …; barang
  tidak bisa keluar untuk pengiriman ini.**
- Gudang Rusak tidak pernah muncul di Pemenuhan dan tidak pernah menjadi sumber pengiriman.
- Satu gudang, satu akun aktif. Akun gudang hanya melihat gudangnya sendiri.
- Pengiriman sebagian meninggalkan sisa cadangan; status pesanan menjadi **Sebagian** dan pesanan tetap
  di antrean sampai semuanya keluar.
- Pengiriman yang dihapus atau dibatalkan postingnya mengembalikan cadangannya. Pengiriman dari gudang
  lain melepas cadangan di gudang semula.

> **Tips** — **Pemenuhan** (Persediaan) adalah antrean kirim Central. Jangan tertukar dengan
> **Pemenuhan Pesanan**, laporan bawaan tentang barang yang dipesan tetapi belum dikirim dan
> kebutuhan pembelian.

> **Tips** — Tombol **Kirim** di daftar **Pesanan Penjualan** membuka formulir **Pengiriman Pesanan**
> yang terisi dari pesanan. Cara itu juga mengonsumsi cadangan, tetapi tidak menyediakan isian
> mobil, nomor polisi dan jumlah koli. Untuk gudang, gunakan Pemenuhan.

## UC 13.4 — Mencetak Surat Jalan dan Surat Pengantar

| | |
|---|---|
| **Aktor** | Gudang, Pembelian, Owner (hak Cetak pada **Pengiriman Pesanan**) |
| **Pemicu** | Barang siap berangkat |
| **Prasyarat** | Pengiriman sudah tersimpan dan disetujui |
| **Hasil** | Surat jalan tiga rangkap atau surat pengantar tercetak; pengiriman bertanda **Sudah dicetak** dan cetakannya tercatat di Log Aktifitas |

### Langkah

1. Buka **Penjualan → Pengiriman Pesanan** dan cari nomor SJ-.
2. Klik **Cetak** pada barisnya. Halaman cetak terbuka di tab baru.
3. Klik **Cetak** di bilah atas halaman, lalu cetak dari peramban.
4. Minta tanda tangan di setiap rangkap sesuai kolomnya.

### Isi Surat Jalan

Surat Jalan adalah tata letak bawaan pengiriman, di kertas A4, **tiga rangkap** berlabel
**Pelanggan**, **Ekspedisi** dan **Arsip**.

| Bagian | Isi |
|---|---|
| Kepala | Nama, alamat dan telepon perusahaan; **Kepada**: pelanggan dan alamat kirim |
| Kotak judul | Judul, **Tanggal**, **Nomor**, dan **Catatan** berisi nama ekspedisi serta catatan pengiriman |
| Baris | **Kode barang** · **Kts** · **Satuan** · **Nama barang** (nomor part dalam kurung) |
| Tanda tangan | **Collect By**, **Check / Packing By**, **TTD Kepala Gudang**, masing-masing dengan **Tgl.** (dan **Jam**) |
| Kaki | **dicetak oleh**: nama pengguna, tanggal dan jam cetak |

Surat jalan **tidak pernah memuat harga**.

![Gambar: Cetakan Surat Jalan tanpa harga](img/cetak-surat-jalan.jpg)

### Isi Surat Pengantar

Surat Pengantar adalah slip A5 melintang, satu rangkap: logo dan nama perusahaan, **Telp**, **No.**,
**Tanggal**, **Tuan / Toko** dan **Alamat**, kalimat **Bersama ini kendaraan … No. … kami ada kirim
barang-barang tersebut dibawah ini** (diisi dari **Mobil** dan **Nomor polisi**), kotak **Banyaknya**
dengan jumlah **Koli**, **Kresek**, **Ikat** dan **Palet**, kotak **Nama barang** (keterangan barang,
atau sampai empat baris barang), serta tanda tangan **Penerima** dan **Hormat kami**.

![Gambar: Cetakan Surat Pengantar dengan jumlah koli dan nomor polisi](img/cetak-surat-pengantar.jpg)

> **Perhatian** — Tombol **Cetak** selalu memakai tata letak bawaan pengiriman untuk Anda, yaitu
> Surat Jalan. Panel belum menyediakan pilihan tata letak pada tombol itu. Untuk mencetak Surat
> Pengantar, administrator menjadikan tata letak **Surat Pengantar** bawaan di **Pengaturan → Desain
> Cetakan** (**Bawaan untuk dokumen ini**), lalu mengembalikannya ke Surat Jalan setelah selesai.

### Aturan & penolakan

- Dokumen yang belum disetujui tidak bisa dicetak.
- Mencetak butuh hak Lihat dan Cetak pada layar dokumennya, dan dokumen harus berada di cabang Anda.
- Tautan halaman cetak ditandatangani dan berlaku 30 menit. Buka lagi dari tombol **Cetak** bila
  sudah kedaluwarsa.

## UC 13.5 — Membuat faktur penjualan

| | |
|---|---|
| **Aktor** | Marketing (praktik kantor), Keuangan, Owner |
| **Pemicu** | Barang sudah dikirim, atau pesanan disetujui dan akan ditagih langsung |
| **Prasyarat** | Pengiriman atau pesanan sudah disetujui dan belum seluruhnya difakturkan; hak Buat pada **Faktur Penjualan** |
| **Hasil** | Faktur INV- tersimpan dan diposting (piutang, pendapatan, PPN keluaran, HPP); tanggal penerimaan dan jatuh tempo terisi; umur piutang berjalan |

### Langkah

1. Pilih salah satu jalan:
   - **Penjualan → Pengiriman Pesanan**, klik **Faktur** pada baris surat jalan;
   - **Penjualan → Pesanan Penjualan**, klik **Faktur** pada pesanan yang disetujui;
   - **Penjualan → Faktur Penjualan → Buat faktur penjualan**, pilih **Pelanggan**, lalu **Ambil dari
     pengiriman** atau **Ambil dari pesanan**.
2. Periksa baris. Barang dan satuan baris yang diambil dari dokumen lain terkunci; harganya mengikuti
   dokumen sumber. Setiap baris membawa kode **Pajak**-nya sendiri.
3. Di tab **Info lainnya**, periksa **Syarat pembayaran** dan **Nomor PO**. Biarkan **Jatuh tempo**
   kosong agar dihitung dari syarat pembayaran (**Kosong: dari syarat pembayaran.**). **Nomor seri
   faktur pajak (NSFP)** dibiarkan kosong; nomor itu diisi setelah pelaporan.
4. Bila ada uang muka, kurangkan di tab **Uang muka**.
5. Klik **Buat**.

![Gambar: Daftar Pengiriman Pesanan dengan tombol Faktur dan Cetak](img/surat-jalan-daftar.jpg)

### Tanggal penerimaan dan jatuh tempo

Di Central, faktur menua sejak **tanggal penerimaan**: hari pesanan di belakangnya disetujui oleh
kursi marketing atau Owner. Tanggal ini distempel di faktur, diambil dari persetujuan paling awal di
antara pesanan yang barisnya ditagih, baik langsung maupun lewat pengiriman. Faktur tanpa pesanan di
belakangnya menua sejak tanggalnya sendiri.

**Jatuh tempo** adalah syarat pembayaran yang dihitung dari tanggal penerimaan. Contoh: pesanan
Northwind Workshop disetujui 1 Oktober, dikirim 10 Oktober, difakturkan 12 Oktober, syarat 30 hari.
Jatuh temponya 31 Oktober, bukan 11 November.

### Pajak per baris dan faktur pajak

Setiap baris faktur menyimpan kode pajak, DPP dan PPN-nya sendiri; total faktur adalah jumlah
baris-barisnya. PPN 12 % dengan DPP 11/12 adalah satu kode pajak, bukan angka tetap di program.
Faktur pajak dibuat dari faktur lewat ekspor Coretax di modul Pajak (**e-Faktur CTAS**). Nomor seri
yang dikembalikan kantor pajak ditempel ke faktur (NSFP), dan **Email Faktur Pajak** mengirim PDF-nya
ke pelanggan. Lihat bab Pajak.

### Mencetak faktur

Klik **Cetak** pada baris di **Faktur Penjualan**. Faktur tercetak dengan tata letak bawaan: kop
perusahaan, penagihan dan alamat kirim, syarat, jatuh tempo, nomor PO, baris barang dengan harga,
diskon dan PPN, lalu subtotal, PPN, uang muka dan total.

![Gambar: Cetakan faktur penjualan](img/cetak-faktur.jpg)

### Aturan & penolakan

- **Ambil dari pesanan** hanya menawarkan pesanan yang disetujui; dokumen yang menunggu persetujuan
  tidak bisa menjadi sumber: **… belum disetujui; belum ada yang dapat dibuat darinya.**
- Baris yang diambil harus berasal dari jenis dokumen sumbernya dengan barang dan satuan yang sama.
- Tanggal di periode yang sudah ditutup ditolak, baik tanggal lama maupun tanggal baru.
- Faktur yang sudah menerima pembayaran tidak bisa diubah sampai pembayarannya dibatalkan. Faktur
  yang sudah ber-NSFP terkunci sampai nomor serinya dihapus di layar e-Faktur.
- **Faktur yang direvisi menunggu Owner.** Bila faktur diubah setelah simpan pertamanya oleh siapa
  pun selain Owner, dan perubahannya menyentuh tanggal, cabang, pelanggan, nilai atau baris, faktur
  kembali **Menunggu persetujuan**. Selama menunggu, faktur tidak bisa dicetak atau dilunasi, dan
  hanya Owner yang dapat menyetujuinya: **… sudah direvisi; hanya Owner yang menyetujui faktur yang
  direvisi.** Perubahan oleh Owner sendiri langsung disetujui.
- Faktur yang sudah diposting hanya dihapus oleh pemegang hak khusus **Hapus transaksi yang sudah
  diposting** (Owner). Pengguna lain memakai tombol **Minta Owner menghapus** di halaman faktur,
  mengisi alasan, lalu Owner memutuskannya di **Permintaan Otorisasi** (UC 20.10).

## UC 13.6 — Tanda terima faktur

| | |
|---|---|
| **Aktor** | Marketing, Keuangan |
| **Pemicu** | Faktur asli diserahkan ke pelanggan untuk dijadwalkan penagihannya (tukar faktur) |
| **Prasyarat** | Faktur pelanggan sudah dibuat dan belum lunas |
| **Hasil** | **Tukar Faktur** tersimpan; **Tanda Terima Faktur** tercetak dua rangkap untuk ditandatangani |

### Langkah

1. Buka **Penjualan → Tukar Faktur**, klik **Buat tukar faktur**.
2. Pilih **Pelanggan**, isi **Tanggal**, **Tanggal tukar** (hari faktur akan ditagih atau diambil)
   dan **Jatuh tempo** (bawaan 30 hari dari hari ini).
3. Di tab **Faktur**, klik **Tambah faktur** dan pilih setiap faktur yang diserahkan. **Tanggal
   faktur** dan **Jatuh tempo** tampil otomatis. Hanya faktur pelanggan itu yang belum lunas yang
   ditawarkan.
4. Tambahkan **Catatan** di tab **Info lainnya** bila perlu, lalu klik **Buat**.
5. Di daftar **Tukar Faktur**, klik **Cetak** pada barisnya.

![Gambar: Formulir tukar faktur dengan daftar faktur yang diserahkan](img/tanda-terima-faktur.jpg)

### Isi Tanda Terima Faktur

| Bagian | Isi |
|---|---|
| Kepala | Nama, alamat dan telepon perusahaan; **Kepada**: pelanggan dan alamat penagihannya |
| Kotak judul | Judul, **Tanggal**, **Nomor**, **Ambil tanggal** (dari **Tanggal tukar**) |
| Kalimat | **Telah diterima faktur-faktur asli berikut untuk ditagihkan pada tanggal pengambilan di atas:** |
| Tabel | **No. faktur** · **Tanggal faktur** · **Jatuh tempo** · **Nilai**, lalu **Total** |
| Tanda tangan | **Diserahkan oleh** dan **Diterima oleh**, dengan **Tgl.** |

Tanda terima dicetak dua rangkap berlabel **Pelanggan** dan **Arsip**.

![Gambar: Cetakan Tanda Terima Faktur](img/cetak-tanda-terima-faktur.jpg)

> **Aturan** — Tukar faktur tidak diposting dan tidak memindahkan uang. Ia hanya mencatat faktur mana
> yang diserahkan dan kapan ditagih. Statusnya menjadi selesai sendiri ketika semua fakturnya lunas.

## UC 13.7 — Mencatat penerimaan pembayaran

| | |
|---|---|
| **Aktor** | Keuangan |
| **Pemicu** | Uang pelanggan masuk: transfer, tunai, atau giro diterima |
| **Prasyarat** | Faktur sudah disetujui dan masih bersisa; hak Buat pada **Penerimaan Penjualan** |
| **Hasil** | **Penerimaan Penjualan** bernomor CB- diposting; pembayaran dialokasikan ke faktur; status faktur menjadi **Dibayar sebagian** atau **Lunas** |

### Langkah

1. Pilih salah satu jalan:
   - di **Faktur Penjualan**, klik **Terima pembayaran** pada faktur (formulir terisi faktur itu);
   - atau buka **Penjualan → Penerimaan Penjualan** dan klik **Buat penerimaan penjualan**.
2. Isi **Diterima dari** (pelanggan), **Bank** (akun kas atau bank tujuan), **Metode pembayaran**
   (**Transfer bank**, **Tunai**, **Cek / giro**, dan lainnya) dan **Tanggal pembayaran**.
3. Untuk giro, isi **No. cek / giro** dan **Tanggal cek**.
4. Di tab **Faktur**, klik **Ambil semua dokumen terbuka** atau tambahkan baris satu per satu. Untuk
   setiap baris isi **Bayar**. Bila pelanggan berhak potongan pembayaran cepat, sistem
   mengusulkannya di **Diskon** dengan **Akun diskon**.
5. Nyalakan **Gunakan nota kredit** bila kredit pelanggan (misalnya dari retur) ikut dipakai.
6. Periksa **Jumlah diterima** (jumlah semua baris **Bayar**), lalu klik **Buat**.

![Gambar: Formulir penerimaan penjualan dengan baris faktur](img/penerimaan-form.jpg)

### Kapan faktur lunas

Faktur menjadi **Lunas** hanya ketika alokasi pembayaran dari dokumen penerimaan mencapai totalnya.
Selama baru sebagian, statusnya **Dibayar sebagian**. Tidak ada tombol atau centang yang membuat
faktur lunas; uang yang dialokasikan adalah satu-satunya jalan. Klaim pelunasan dari sales (Bab 14)
juga berakhir sebagai penerimaan seperti ini.

### Giro

Penerimaan dengan metode **Cek / giro** mendaftarkan giro saat disimpan, berstatus **Beredar**.
Giro yang masih di tangan belum dihitung sebagai uang: penerimaan itu belum memposting apa pun,
faktur tetap **Belum dibayar** dan tetap muncul di umur piutang dan **Penagihan**, dengan kolom
**Giro di tangan** berisi nomor dan jatuh tempo giro.

1. Ketika bank mencairkan giro, klik **Giro cair** pada baris penerimaan di **Penerimaan Penjualan**
   dan isi **Cair pada**. Pada tanggal itu penerimaan diposting langsung ke akun bank dan faktur
   lunas.
2. Bila giro ditolak bank, klik **Giro tolak**, isi **Ditolak pada** dan **Alasan**. Faktur tetap
   terbuka; tidak ada yang perlu dibalik.

> **Aturan:** perilaku ini adalah aturan bisnis **Giro pelanggan baru melunasi faktur saat cair**
> (menyala di Central). Bila Owner mematikannya, faktur dihitung terbayar sejak penerimaan disimpan
> dan dibuka kembali bila giro ditolak.

![Gambar: Daftar penerimaan penjualan dengan kolom giro](img/penerimaan-daftar.jpg)

> **Perhatian** — Pencairan atau penolakan giro dicatat oleh orang lain selain yang memasukkan
> penerimaan (pemisahan tugas). Orang itu memerlukan hak Ubah pada **Penerimaan Penjualan** dan, karena
> penerimaannya dimasukkan pengguna lain, hak khusus **Ubah transaksi pengguna
> lain**. Di matriks Central hak itu dipegang Owner.

### Aturan & penolakan

- Tanggal di periode tertutup ditolak.
- Penerimaan yang barisnya sudah direkonsiliasi dengan rekening koran, atau yang giro-nya sudah cair
  atau ditolak, tidak bisa diubah.
- Penerimaan yang sudah diposting lalu diubah nilai, tanggal atau pelanggannya dilaporkan oleh
  pemantau keamanan kepada administrator.

### Siapa diberi tahu

Tidak ada pemberitahuan otomatis. Pembeli melihat sisa tagihannya berkurang di portal.

## UC 13.8 — Pengawasan pengiriman 30 hari

| | |
|---|---|
| **Aktor** | Sistem (setiap pagi pukul 06.30); Owner dan Marketing membaca dan menindaklanjuti |
| **Pemicu** | Pesanan disetujui 30 hari lalu atau lebih dan belum pernah dilaporkan |
| **Prasyarat** | Tidak ada |
| **Hasil** | Satu ringkasan pagi berisi semua pesanan yang jatuh hari itu, sekali per pesanan; pesanan tampil di **Pantauan Pengiriman** |

### Layar

**Penjualan → Pantauan Pengiriman** memuat semua pesanan yang diterima 30 hari lalu atau lebih,
sudah dilaporkan maupun belum:

| Kolom | Isi |
|---|---|
| **Nomor**, **Pelanggan** | Pesanan (setiap potongan pesanan pecahan berdiri sendiri) |
| **Diterima pada** | Tanggal persetujuan |
| **Umur (hari)** | Hari sejak persetujuan |
| **Barang** | **terkirim**, **terkirim sebagian**, atau **belum terkirim** |
| **Terkirim / dipesan** | Kuantitas dalam satuan dasar |
| **Ditahan di** | Gudang yang masih menahan barangnya |
| **Dilaporkan pada** | Tanggal ringkasan dikirim, atau **belum** |

Filter **Barang** menyaring menurut status kirim. Tombol **Buka pesanan** membuka pesanannya di tab
baru. Kalender juga menandai hari ketika pesanan yang belum terkirim melewati 30 hari (**Pengiriman
lewat 30 hari**).

![Gambar: Layar Pantauan Pengiriman](img/pengawasan-kirim.jpg)

### Langkah

1. Baca **Notifikasi** (menu avatar) atau email berjudul **… pesanan diterima 30 hari lalu atau lebih**.
2. Buka **Penjualan → Pantauan Pengiriman** dan saring **Barang** ke **belum terkirim** atau
   **terkirim sebagian**.
3. Klik **Buka pesanan** dan cari tahu sebabnya bersama gudang dan marketing pelanggan.
4. Putuskan:
   - barang masih akan dikirim: gudang mengirim lewat **Pemenuhan** (UC 13.3);
   - pesanan tidak jadi atau berubah: ubah pesanannya. Mengubah nilai atau baris membuatnya menunggu
     persetujuan lagi dan melepas cadangannya; setelah itu pesanan disetujui ulang atau **Tolak**
     dengan alasan.

> **Aturan** — Sistem tidak melepas apa pun sendiri. Cadangan tetap ditahan sampai admin
> memutuskan. Pesanan yang sudah ada pengirimannya tidak bisa dihapus selama pengiriman itu ada:
> **… tidak dapat dihapus: dokumen lain sudah dibuat darinya.**

### Siapa diberi tahu

Setiap pagi, semua pesanan yang jatuh hari itu dikirim dalam satu ringkasan, lewat notifikasi di panel
dan email dalam bahasa perusahaan, kepada setiap administrator aktif dan kursi marketing pelanggan
masing-masing. Isinya per pesanan: nomor, pelanggan, umur dalam hari, status kirim dengan nomor surat
jalan, dan gudang yang masih menahan barang. Setiap pesanan dilaporkan sekali saja.
