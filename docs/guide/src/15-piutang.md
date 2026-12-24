# 15. Piutang dan penagihan

Central menjual secara kredit, jadi setiap faktur yang belum lunas adalah piutang yang harus diawasi.
Bab ini menjelaskan cara sistem menghitung umur piutang, dua batas waktunya (pemberitahuan pada 120
hari dan pembekuan setelah 150 hari), meja penagihan tempat tim mencatat kontak dan janji bayar, dan
apa yang dilihat pelanggan di portal.

![Garis waktu kredit: penerimaan, jatuh tempo, pemberitahuan 120 hari, beku setelah 150 hari](diagrams/garis-waktu-kredit.svg)

| Hari sejak penerimaan | Yang terjadi |
|---|---|
| 0 | Barang diterima pelanggan (tanggal surat jalan); jam umur piutang mulai |
| Sesuai syarat pembayaran (bawaan 30) | Faktur jatuh tempo; di **Penagihan** masuk **Jatuh tempo, tanpa janji** bila belum ada janji |
| 120 | Email pemberitahuan ke pelanggan dan timnya, sekali per faktur; penanda merah di panel; spanduk di portal |
| 151 dan seterusnya | Beku: pesanan baru tidak bisa disetujui dan portal menolak checkout, sampai faktur itu lunas |

Angka 120 dan 150 adalah preferensi di **Preferensi → Aturan Bisnis**: **Tandai pelanggan bila ada
faktur belum dibayar lebih dari (hari)** dan **Bekukan pelanggan bila ada faktur belum dibayar lebih
dari (hari)**. Nilainya berlaku sama untuk semua jenis pelanggan.

> **Aturan** — Pemberitahuan dan pembekuan adalah hitungan, bukan status yang disimpan. Sistem
> menghitung ulang umur faktur tertua setiap kali dibutuhkan, sehingga pembekuan terangkat saat itu
> juga ketika faktur yang menua dilunasi.

## UC 15.1 — Membaca umur piutang

| | |
|---|---|
| **Aktor** | Keuangan, Marketing, Sales, Owner (dengan hak **Lihat data kredit pelanggan** untuk penanda kredit) |
| **Pemicu** | Memeriksa piutang pelanggan, menyiapkan penagihan, atau tutup bulan |
| **Prasyarat** | Hak Lihat pada **Faktur Penjualan** atau pada laporan |
| **Hasil** | Anda tahu berapa lama setiap faktur belum dibayar dan pelanggan mana yang mendekati batas |

### Dari mana umur dihitung

Umur faktur dihitung sejak **tanggal penerimaan** (akseptasi): hari barang diterima pelanggan, yaitu
tanggal surat jalan yang menjadi sumber faktur. Tanggal itu distempel di faktur saat faktur dibuat.
Faktur yang membawa barangnya sendiri (langsung dari pesanan, atau tanpa pesanan) dihitung sejak
tanggalnya sendiri.
**Jatuh tempo** adalah syarat pembayaran yang dihitung dari tanggal penerimaan yang sama.

Pemberitahuan, pembekuan, **Penagihan**, laporan **Umur Piutang**, kolom umur di daftar faktur, portal
dan cetakan semuanya memakai hitungan ini. Piutang pelanggan dijumlahkan dari semua cabang.

### Langkah

Di daftar faktur:

1. Buka **Penjualan → Faktur Penjualan**.
2. Baca kolom **Umur (hari)**. Faktur yang sudah lunas tidak menampilkan umur. Bagi pemegang hak
   **Lihat data kredit pelanggan**, umur di atas 120 hari tampil merah.
3. Kolom **Status** menunjukkan **Belum dibayar**, **Dibayar sebagian**, atau **Lunas**.

![Gambar: Daftar Faktur Penjualan dengan kolom umur](img/faktur-daftar.jpg)

Di laporan:

1. Buka **Laporan → Daftar Laporan**, pilih **Umur Piutang** di kelompok Penjualan.
2. Pilih periode. Umur dihitung pada akhir periode; untuk tanggal yang lalu, faktur yang sudah dibayar
   setelah tanggal itu dibaca dengan saldo pada tanggal itu.
3. Di **Umur dihitung dari**, pilih **Tanggal faktur** (untuk Central artinya sejak tanggal
   penerimaan) atau **Jatuh tempo**.
4. Baca baris per pelanggan: **Pelanggan**, jumlah faktur **Terbuka**, kolom umur (bawaan **Belum
   jatuh tempo**, 1–30, 31–60, 61–90, > 90), **Total**, dan **Terlama (hari)**. Baris terakhir adalah
   totalnya.

![Gambar: Laporan Umur Piutang per pelanggan](img/umur-piutang.jpg)

> **Tips** — Lebar dan rentang kolom umur diatur di **Preferensi**: **Interval umur (hari)** dan
> **Rentang umur (hari)**.

> **Perhatian** — Preferensi **Hitung umur piutang dari** untuk Central bernilai **Tanggal faktur**,
> artinya sejak tanggal penerimaan. Bila diganti ke **Jatuh tempo**, pemeriksaan kredit saat
> persetujuan dan di portal ikut menghitung dari jatuh tempo, sehingga pembekuan datang lebih lambat
> dari aturan 150 hari. Jangan mengubahnya tanpa keputusan Owner.

## UC 15.2 — Pemberitahuan 120 hari

| | |
|---|---|
| **Aktor** | Sistem (setiap malam pukul 00.30) |
| **Pemicu** | Faktur disetujui yang belum lunas mencapai umur 120 hari dan belum pernah diberitahukan |
| **Prasyarat** | **Tandai pelanggan bila ada faktur belum dibayar lebih dari (hari)** tidak 0 |
| **Hasil** | Satu email per faktur ke pelanggan dan timnya; faktur tercatat sudah diberitahukan |

### Langkah

Pemberitahuan berjalan sendiri:

1. Setiap malam sistem mencari faktur yang disetujui, belum lunas, berumur 120 hari atau lebih sejak
   tanggal penerimaan, dan belum punya catatan pemberitahuan.
2. Untuk setiap faktur, sistem menulis catatan pemberitahuannya lebih dulu, lalu mengirim email.
   Bila proses berjalan dua kali, email tetap terkirim sekali.
3. Email dikirim dalam bahasa perusahaan, atas nama dagang Javaindo, ke alamat email pelanggan serta
   alamat kursi sales dan kursi marketing yang aktif.

Isi email, dengan subjek **Faktur INV-… sudah berumur … hari**:

- nomor dan tanggal faktur, umurnya dalam hari, dan sisa yang masih terbuka;
- tanggal mulai pembekuan (**Mulai …, transaksi baru pada akun ini terkunci sampai faktur
  dilunasi.**), atau bahwa akun sudah terkunci bila tanggal itu sudah lewat;
- salam penutup dengan nama perusahaan.

Yang Anda lakukan setelahnya: buka **Penagihan** (UC 15.4), hubungi pelanggan, dan catat hasilnya.

Contoh: faktur Northwind Workshop berumur 128 hari. Pemberitahuannya sudah terkirim ke Northwind
Workshop, Budi Santoso dan Siti Rahayu; di Penagihan, kolom **Umur piutang** fakturnya bertuliskan
**peringatan terkirim**.

### Penanda di panel dan portal

Selain email, faktur yang lewat 120 hari terlihat di beberapa tempat:

- di formulir pesanan dan dokumen penjualan lain, petunjuk merah **Lewat jatuh tempo: ada faktur yang
  berumur lebih dari 120 hari** di samping nama pelanggan (bagi pemegang hak **Lihat data kredit
  pelanggan**);
- kolom **Umur (hari)** merah di **Faktur Penjualan**;
- spanduk di portal pelanggan (UC 15.5).

### Aturan & penolakan

- Setiap faktur diberitahukan sekali saja, walaupun tetap belum dibayar sesudahnya.
- Faktur yang belum disetujui tidak diberitahukan.
- Bila tidak ada satu alamat pun (pelanggan tanpa email, kursi kosong atau nonaktif), catatan
  pemberitahuan tetap ditulis dan log sistem mencatat bahwa tidak ada penerima.

### Siapa diberi tahu

Pelanggan (alamat email di data pelanggan), kursi sales dan kursi marketing pelanggan yang aktif.
Tidak ada notifikasi di panel untuk pemberitahuan ini.

## UC 15.3 — Beku kredit setelah 150 hari

| | |
|---|---|
| **Aktor** | Sistem; Marketing dan Owner merasakannya saat menyetujui; pembeli merasakannya di portal |
| **Pemicu** | Faktur tertua pelanggan yang belum lunas berumur lebih dari 150 hari |
| **Prasyarat** | **Bekukan pelanggan bila ada faktur belum dibayar lebih dari (hari)** tidak 0 |
| **Hasil** | Pesanan baru pelanggan tidak bisa disetujui dan portal menolak pesanan, sampai faktur itu lunas |

### Yang diblokir

Pembekuan berlaku tegas setelah 150 hari, artinya mulai hari ke-151:

1. **Persetujuan pesanan** ditolak oleh pemeriksaan kredit: **… dibekukan: ada faktur yang belum
   dibayar selama … hari (batasnya 150). Lunasi terlebih dahulu.** Ini berlaku di **Persetujuan
   Pesanan** maupun di tombol **Setujui** biasa.
2. **Checkout portal** dan **Pesan ulang** ditolak: **Pesanan baru terkunci: ada faktur berumur lebih
   dari 150 hari. Lunasi dulu, lalu pesan lagi.**

Staf masih bisa mencatat pesanan untuk pelanggan beku, tetapi pesanan itu akan tetap menunggu dan
tidak dapat disetujui.

Contoh: Globex Distribution punya faktur berumur 160 hari. Siti Rahayu mencoba menyetujui pesanan
baru Globex dan ditolak. Di Penagihan, faktur itu bertanda **terkunci**; Siti mencatat janji bayar
pelanggan (UC 15.4). Begitu Keuangan mencatat penerimaan yang melunasi faktur itu, pesanan Globex
bisa disetujui lagi.

### Cara mengangkat pembekuan

1. Pelanggan membayar faktur yang menua.
2. Keuangan mencatat penerimaannya (UC 13.7), atau memverifikasi klaim pelunasan dari sales atau
   marketing (UC 14.1).
3. Saat faktur itu **Lunas**, pembekuan terangkat seketika. Bila masih ada faktur lain yang juga lewat
   150 hari, pelanggan tetap beku sampai faktur itu pun lunas.

> **Aturan** — Tidak ada hak yang melewati pembekuan, termasuk hak **Simpan dokumen yang melebihi
> batas kredit**. Hak itu hanya melewati batas nilai kredit.

> **Perhatian** — Pembayaran sebagian tidak mengangkat pembekuan. Yang dihitung adalah umur faktur
> tertua yang belum lunas.

### Kredit gabungan beberapa perusahaan

Bila Central memegang beberapa perusahaan, pemeriksaan kredit menjumlahkan piutang, pesanan terbuka
dan faktur tertua pelanggan di setiap perusahaan yang aktif. Hari pemberitahuan dan hari beku tetap
milik perusahaan yang sedang dibuka.

- Faktur berumur lebih dari 150 hari di satu perusahaan membekukan pelanggan di semua perusahaan.
  Pembekuan terangkat begitu faktur itu lunas di perusahaannya.
- **Persetujuan Pesanan**, baris kredit di formulir pesanan dan strip kredit portal menyebut
  perusahaan yang memegang utang, misalnya "Termasuk Rp 2.000.000 di PT Contoh Dua".
- Pemberitahuan utang tetap dikirim oleh perusahaan yang fakturnya menua, sekali per faktur.

## UC 15.4 — Meja penagihan

| | |
|---|---|
| **Aktor** | Sales dan Marketing (pelanggan timnya), Keuangan (faktur di cabangnya), Owner |
| **Pemicu** | Setiap hari kerja: ada faktur yang jatuh tempo, janji yang jatuh hari ini, atau janji yang meleset |
| **Prasyarat** | Hak Ubah pada **Penagihan** dan hak **Lihat data kredit pelanggan** untuk mencatat kontak |
| **Hasil** | Setiap kontak dan janji bayar tercatat; daftar kerja menunjukkan apa yang harus dikerjakan hari ini |

### Layar

**Penjualan → Penagihan** memuat faktur disetujui yang belum lunas dan menjadi tanggung jawab Anda.

| Kolom | Isi |
|---|---|
| **Pelanggan**, **Faktur**, **Tanggal**, **Jatuh tempo** | Data faktur |
| **Umur** | Hari sejak tanggal penerimaan |
| **Saldo** | Sisa yang belum dibayar |
| **Umur piutang** | **aman**; **terkunci** dengan tanggal (lewat 120 hari, pemberitahuan belum terkirim; tanggal itu adalah tanggal pembekuan); **peringatan terkirim**; atau **terkunci** (sudah beku) |
| **Tindakan** | **Janji hari ini**, **Janji meleset**, **Jatuh tempo, tanpa janji**, atau **Lainnya** |
| **Kontak terakhir** | Tanggal dan hasil kontak terakhir |
| **Janji** | Tanggal janji, jumlah bila disebut, dan keadaannya: **ditepati**, **meleset**, atau **sisa** (tanggalnya belum tiba) |

Filter **Tindakan** menyaring daftar menurut kelompok kerja hari ini.

![Gambar: Layar Penagihan dengan kolom tindakan dan janji](img/penagihan.jpg)

### Langkah

1. Buka **Penjualan → Penagihan**. Mulai dari filter **Tindakan**: **Janji hari ini**, lalu **Janji
   meleset**, lalu **Jatuh tempo, tanpa janji**.
2. Hubungi pelanggan.
3. Klik **Catat kontak** pada fakturnya, lalu isi:
   - **Cara**: **Telepon**, **WhatsApp**, **Kunjungan**, atau **Email**;
   - **Hasil**: **Janji bayar**, **Minta tempo**, **Tidak terhubung**, **Menyengketakan faktur**, atau
     **Mengaku sudah bayar**;
   - untuk **Janji bayar**: **Akan bayar pada** (hari ini atau nanti) dan **Jumlah dijanjikan**
     (kosongkan untuk seluruh sisa);
   - **Kapan** kontak terjadi (bawaan sekarang) dan **Catatan**.
4. Klik konfirmasi. Sistem menampilkan **Kontak dicatat**.
5. Klik **Riwayat** untuk membaca semua kontak faktur itu: hasil, waktu, cara, siapa yang menghubungi,
   janji dan catatannya.
6. Bila pelanggan sudah menyerahkan pembayaran kepada Anda, klik **Ajukan pelunasan** untuk mengajukan
   klaim pelunasan (UC 14.1).

### Kapan janji ditepati

Janji tidak memindahkan uang dan tidak pernah ditandai ditepati dengan tangan.

- **Ditepati**: faktur sudah lunas, atau penerimaan bertanggal sejak hari kontak melunasi paling tidak
  jumlah yang dijanjikan (atau seluruh sisa pada hari kontak bila jumlah tidak disebut).
- **Meleset**: tanggal janji sudah lewat tanpa pembayaran itu. Faktur pindah ke **Janji meleset**.
- **Sisa**: tanggal janji belum tiba. Pada hari janji, faktur muncul di **Janji hari ini**.

Faktur tanpa janji yang sudah lewat jatuh tempo masuk **Jatuh tempo, tanpa janji**. Sisanya, termasuk
janji yang sudah ditepati, ada di **Lainnya**.

> **Perhatian** — Hasil **Mengaku sudah bayar** tidak melunasi apa pun. Faktur baru lunas ketika
> Keuangan mencatat penerimaannya. Bila uangnya diserahkan lewat Anda, ajukan klaim pelunasan.

### Aturan & penolakan

- Mencatat kontak butuh dua hak: **Mencatat kontak perlu hak Ubah pada Penagihan dan hak melihat data
  kredit.**
- Sales dan Marketing hanya menagih pelanggan timnya: **… bukan pelanggan Anda.**
- Faktur lunas tidak bisa ditagih: **… sudah lunas; tidak ada yang perlu ditagih.**
- Janji butuh tanggal: **Janji perlu tanggal pelanggan akan membayar.**, dan tanggal itu tidak boleh
  lewat: **Janji tidak bisa untuk hari yang sudah lewat.**
- Jumlah yang dijanjikan, bila diisi, harus di atas nol.
- Hasil selain **Janji bayar** tidak menyimpan tanggal maupun jumlah janji.

## UC 15.5 — Kredit pelanggan di portal

| | |
|---|---|
| **Aktor** | Pembeli (pengguna portal pelanggan) |
| **Pemicu** | Pembeli masuk ke portal |
| **Prasyarat** | Login portal aktif yang diundang staf dari **Akun Pembeli** |
| **Hasil** | Pembeli selalu tahu sisa kreditnya, tagihannya, dan kapan akunnya akan terkunci |

### Yang dilihat pembeli

Di atas setiap halaman portal ada strip kredit:

| Isian | Artinya |
|---|---|
| **Sisa kredit** | Batas kredit dikurangi tagihan dan pesanan terbuka; **tanpa batas** bila pelanggan tidak punya batas nilai; merah bila habis |
| **Tagihan Anda** | Piutang yang masih terbuka |
| **Dipesan** | Pesanan yang sudah disetujui tetapi belum difakturkan |

Di atas strip, spanduk muncul menurut umur faktur tertua:

- Lewat 120 hari: **Faktur INV-… sudah berumur … hari. Mulai … pesanan baru terkunci sampai faktur
  dilunasi.**
- Lewat 150 hari: **Akun Anda terkunci untuk pesanan baru: faktur INV-… sudah berumur … hari. Lunasi
  dan pemesanan langsung terbuka lagi.** Halaman **Keranjang** menambahkan **Pesanan baru terkunci
  sampai faktur yang jatuh tempo dilunasi. Hubungi sales Anda.**

Di **Beranda**, kotak **Faktur terbuka** memuat setiap faktur yang belum lunas dengan **Jatuh tempo**,
**Hari** (**Lewat … hari** atau **jatuh tempo … hari lagi**), **Total**, **Saldo**, dan tombol **PDF**
untuk mengunduh fakturnya.

![Gambar: Strip kredit di atas keranjang portal](img/portal-keranjang.jpg)

### Langkah

1. Pembeli masuk ke portal dan membaca strip kredit serta spanduknya.
2. Di keranjang, bila total melebihi sisa kredit, portal memperingatkan **Pesanan ini melebihi sisa
   kredit Anda; marketing Anda yang memutuskan.** Pesanan tetap bisa diajukan; marketing yang
   memutuskan saat persetujuan.
3. Bila akun terkunci, pembeli melunasi faktur yang menua. Setelah Keuangan mencatat penerimaannya,
   spanduk hilang dan pemesanan terbuka lagi tanpa tindakan staf lain.

> **Tips** — Bila pelanggan menelepon karena akunnya terkunci, buka **Penagihan**, saring
> **Tindakan**, dan catat kontaknya di sana. Janji bayar tidak membuka kunci; hanya pelunasan.

## UC 15.6 — Piutang dan komisi per penjual

| | |
|---|---|
| **Aktor** | Keuangan dan Owner (semua penjual); Sales dan Marketing (pelanggannya sendiri) |
| **Pemicu** | Penagihan mingguan, rapat penjualan, atau perhitungan komisi akhir bulan |
| **Prasyarat** | Keuangan dan Owner: hak Lihat pada **Daftar Laporan**. Sales dan Marketing: hak Lihat pada **Penjualan Saya** |
| **Hasil** | Setiap penjual tahu faktur mana yang belum lunas, berapa umurnya, dan komisi dari setiap faktur |

Setiap login Sales otomatis menjadi **Penjual** (karyawan bertanda penjual) dengan nama dan email
login itu, sehingga muncul di kolom **Penjual** pada baris pesanan dan faktur. Saat Owner menetapkan
kursi sales pelanggan (UC 11.3), penjual pelanggan itu ikut diisi dengan penjual milik kursi sales.
Faktur masuk ke penjual baris pertamanya; bila kosong, ke penjual pelanggannya.

### Langkah (Keuangan dan Owner)

1. Buka **Laporan → Daftar Laporan**. Di kelompok Penjualan pilih salah satu dari empat laporan:
   - **Faktur Belum Lunas per Penjual**: faktur yang masih terutang pada akhir periode, dengan
     **Umur dihitung dari** (tanggal penerimaan), **Jatuh tempo**, **Hari**, **Total**, **Dibayar**
     dan **Saldo**.
   - **Umur Piutang per Penjual**: utang setiap pelanggan dibagi menurut umur, dalam kolom yang sama
     dengan laporan **Umur Piutang**.
   - **Faktur Penjualan per Penjual**: faktur bertanggal dalam periode dengan **DPP**, **PPN**,
     **Total**, **Saldo** dan **Status**.
   - **Komisi per Faktur**: komisi periode dari laporan komisi dibagi ke setiap faktur dan retur
     menurut porsinya dalam penjualan penjual itu. Jumlahnya sama persis dengan laporan komisi.
     **Laba bruto** tampil hanya bagi pemegang hak **Lihat harga pokok**.
2. Pilih periode dan, bila perlu, satu **Penjual**. Tanpa pilihan, semua penjual tampil.
3. Baca baris per penjual: judul berisi nama penjual, baris rinci, lalu **Jumlah …** penjual itu.
   Baris terakhir adalah **Total keseluruhan**.

![Gambar: Faktur Belum Lunas per Penjual](img/laporan-penjual.jpg)

### Langkah (Sales dan Marketing)

1. Buka **Penjualan**, lalu **Penjualan Saya**.
2. Di **Tampilkan**, pilih **Faktur belum lunas**, **Umur piutang**, **Faktur penjualan** atau
   **Komisi per faktur**, lalu pilih periode.
3. Sales melihat pelanggan yang kursi sales-nya dia, ditambah faktur yang barisnya menyebut dia
   sebagai penjual, di cabangnya sendiri. Marketing melihat pelanggan yang kursi marketing-nya dia,
   di semua cabang.
4. Tampilan komisi hanya memuat komisi penjual milik login itu sendiri.

![Gambar: Penjualan Saya bagi Sales](img/penjualan-saya.jpg)

> **Aturan** — Penjualan Saya tidak pernah menampilkan harga pokok, laba, atau komisi orang lain.
> Login Sales yang belum terhubung ke penjual tidak melihat komisi apa pun.

> **Tips** — Setelah login Sales dibuat atau diimpor, perintah `central:salespeople` (berjalan setiap
> hari pukul 06.40, dan otomatis setelah `central:import-staff`) menghubungkan login ke penjual dan
> mengisi penjual pelanggan yang masih kosong dari kursi sales-nya.

## UC 15.7 — Grafik penjualan

| | |
|---|---|
| **Aktor** | Sales dan Marketing (pelanggannya sendiri); Owner, Keuangan dan Pembelian (semua penjualan) |
| **Pemicu** | Rapat penjualan, rencana kunjungan, atau rencana belanja stok |
| **Prasyarat** | Hak Lihat pada **Laporan Penjualan** |
| **Hasil** | Terlihat bulan mana yang ramai, barang mana yang paling laku, dan merek serta kategori mana yang paling banyak terjual |

### Langkah

1. Buka **Laporan**, lalu **Laporan Penjualan**.
2. Pilih periode di **Dari** dan **Sampai** (bawaan: awal tahun sampai hari ini). Di **Diukur
   dengan**, pilih **Nilai bersih** (sebelum PPN) atau **Kuantitas** (dalam satuan dasar).
3. Bila perlu, batasi pada satu **Cabang**, **Merek** atau **Kategori**. Semua grafik ikut berubah.
4. Empat angka di atas memuat penjualan neto, jumlah faktur, jumlah pelanggan dan jumlah barang
   yang terjual.
5. Baca empat grafik: **Penjualan per bulan** (setiap bulan dalam periode, termasuk bulan tanpa
   penjualan), **Barang terlaris** (sepuluh teratas), **Per merek** dan **Per kategori**.
6. Arahkan kursor ke batang (atau pindah dengan Tab) untuk melihat nilai bersih, kuantitas dan
   porsinya. Klik **Tampilkan sebagai tabel** untuk melihat angkanya; tabel Barang terlaris
   memuat semua barang yang terjual.

![Gambar: Laporan Penjualan bagi Sales](img/laporan-penjualan.jpg)

> **Aturan** — Laporan Penjualan dihitung dari faktur penjualan, sebelum PPN. Retur tidak
> dikurangkan; lihat retur di Analisis Produk (tampilan Paling banyak diretur). Sales dan Marketing
> hanya melihat pelanggannya sendiri, sama seperti di Penjualan Saya. Laporan ini tidak memuat harga
> pokok atau laba.
