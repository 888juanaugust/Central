# 11. Data master

Data master adalah data yang dirujuk semua dokumen: pelanggan, jenis pelanggan, tim pelanggan,
barang dan satuannya, serta cabang dan gudang. Data yang rapi di sini membuat pesanan, harga,
persetujuan dan penagihan berjalan benar.

## UC 11.1 — Mengelola pelanggan

| | |
|---|---|
| **Aktor** | Sales, Marketing, Keuangan, Owner (pemegang hak Buat atau Ubah di layar Pelanggan) |
| **Pemicu** | Ada pelanggan baru, atau data pelanggan berubah: alamat, kontak, syarat dagang, batas kredit |
| **Prasyarat** | Cabang dan jenis pelanggan sudah ada. Bagian batas kredit hanya tampil bagi pemegang hak Lihat data kredit pelanggan |
| **Hasil** | Pelanggan tersimpan dan bisa dipakai di pesanan; syarat jenisnya tersalin; perubahannya tercatat di Log Aktifitas |

### Langkah

1. Buka kelompok **Penjualan**, ubin **Pelanggan**. Daftar menampilkan Nama, Kontak utama, ID
   pelanggan, Diskon, Batas kredit, Sisa kredit, Kategori, Jenis pelanggan, Kategori penjualan,
   Cabang, Alamat dan Syarat pembayaran. **Sisa kredit** adalah batas kredit dikurangi piutang
   terbuka dan pesanan yang belum difaktur di semua perusahaan; merah bila sudah lewat batas.
   Saring dengan **Aktif**, **Kategori** atau **Cabang**.
2. Klik **Buat pelanggan**.
3. Di bagian **Umum**, isi **Nama** (wajib). **ID pelanggan** diberi otomatis dari seri nomornya;
   nyalakan **Isi nomor manual** hanya bila nomornya memang sudah ditentukan. Lengkapi
   **Kategori**, **Telepon kantor**, **Ponsel**, **WhatsApp**, **Email**, lalu pilih **Digunakan di
   cabang**, misalnya Jakarta.
4. Tab **Alamat penagihan**: alamat utama pelanggan (**Jalan**, **Kota**, **Kode pos**,
   **Provinsi**, **Negara**).
5. Tab **Kontak**: klik **Tambah kontak** untuk setiap orang di pelanggan itu, dengan **Nama
   lengkap**, **Jabatan**, **Email**, **Ponsel** dan **Ulang tahun**.
6. Tab **Pengiriman**: **Sama dengan alamat penagihan** menyala sebagai bawaan. Matikan bila barang
   dikirim ke tempat lain, lalu isi **Alamat pengiriman**. Alamat tambahan dimasukkan di **Alamat
   pengiriman lainnya**.
7. Tab **Penjualan**: pilih **Jenis pelanggan** (Bengkel, Toko Sparepart atau Distributor).
   **Kategori penjualan**, **Syarat pembayaran** dan batas umur piutang diisi otomatis dari jenisnya
   saat disimpan (lihat UC 11.2). Lengkapi **Kategori diskon**, **Penjual bawaan** dan **Diskon
   bawaan (%)** bila perlu.
8. Tab **Pajak**: **Jenis identitas pajak**, **Nomor NPWP**, **Nama wajib pajak**, **ID tempat
   kegiatan usaha (NITKU)**, dan **Faktur pajak dikirim ke** bila faktur pajak harus dikirim ke
   alamat email lain. Matikan **Alamat pajak sama dengan alamat penagihan** bila alamat pajaknya
   berbeda.
9. Tab **Lainnya**: di bagian **Batas kredit** pilih **Per pelanggan** atau **Digabung dengan
   pelanggan induk**. Nyalakan **Blokir bila ada faktur berumur lebih dari** dan isi jumlah hari,
   dan/atau **Blokir bila piutang dan pesanan terbuka melebihi** dan isi nilainya. Pilih **Gudang
   bawaan**, misalnya Gudang Jakarta.
10. Klik **Buat**. Setelah itu minta Owner menetapkan timnya di **Tim Pelanggan** (UC 11.3).
11. Untuk memberi orang di pelanggan ini akses portal, buka pelanggannya lalu klik **Undang
    pembeli** di atas formulir (lihat UC 18.1).
12. Semua informasi pelanggan ada di satu halaman. Buka pelanggan yang sudah tersimpan; di bawah tab
    datanya ada empat tab lagi:
    - **Pesanan**: pesanan penjualan pelanggan ini, terbaru di atas, dengan Persetujuan, Status dan
      Total.
    - **Faktur**: faktur penjualannya dengan Jatuh tempo, Status, Umur (hari), Total dan **Saldo**
      yang belum dibayar. Saring dengan **Status** untuk melihat yang belum lunas saja.
    - **Kredit**: Batas kredit, Piutang terbuka (dengan rincian per perusahaan), Pesanan belum
      difaktur, Sisa kredit dan Faktur belum lunas tertua, beserta keadaannya: **Lancar**,
      **Pemberitahuan**, **Melewati batas kredit** atau **Dibekukan**.
    - **Klaim**: klaim pelunasan, retur dan biaya pelanggan ini dalam satu daftar, dengan Jenis,
      Faktur atau keterangan, Nilai, Diajukan dan Status.

    Klik baris pesanan, faktur atau klaim untuk membukanya di tab baru. Menu **Pesanan Penjualan**,
    **Faktur Penjualan** dan layar klaim tetap ada seperti biasa.

### Layar

![Gambar: Daftar pelanggan](img/pelanggan-daftar.jpg)

![Gambar: Formulir pelanggan dengan tab di sisi kiri](img/pelanggan-form.jpg)

![Gambar: Tab Pesanan, Faktur, Kredit dan Klaim di halaman pelanggan](img/pelanggan-tab.jpg)

### Aturan & penolakan

- Memilih atau mengganti **Jenis pelanggan** menyalin tingkat harga, syarat pembayaran dan batas
  umur piutang jenis itu ke pelanggan, menimpa isian di formulir pada penyimpanan yang sama.
  Setiap salinan tercatat dengan nilai sebelum dan sesudahnya.
- **Gudang bawaan** adalah gudang rumah pelanggan: pesanan dan pesanan portal dikirim dari sini
  lebih dulu, dan pesanan yang barangnya tersebar dipecah mulai dari gudang ini.
- **Alamat pengiriman** dipakai sebagai alamat kirim pesanan dari portal dan tercetak di surat jalan.
- Tanpa hak Lihat data kredit pelanggan, bagian **Batas kredit**, kolom **Batas kredit** dan
  **Sisa kredit** di daftar, serta tab **Kredit** disembunyikan. Nilai yang tersimpan tidak berubah.
- Tab **Pesanan**, **Faktur** dan **Klaim** hanya tampil bagi yang boleh membuka layar dokumennya,
  dan hanya berisi dokumen yang boleh dilihatnya di layar itu (cabang dan kursi yang sama). Tab itu
  tidak tampil saat membuat pelanggan baru.
- **Sales hanya melihat pelanggannya sendiri**: pelanggan yang kursi sales-nya dia, dan pelanggan
  baru yang belum diberi sales. Pelanggan sales lain tidak tampil di daftar dan tidak bisa dibuka.
  Marketing, Keuangan, Pembelian dan Owner melihat semua pelanggan di cabangnya.
- Tab **Saldo awal** untuk faktur yang masih terbuka pada tanggal mulai data; mengisinya membutuhkan
  hak Simpan transaksi bertanggal sebelum hari ini.
- Pelanggan yang sudah dipakai di dokumen tidak bisa dihapus. Sistem menyebutkan layar yang
  memakainya; matikan **Aktif** sebagai gantinya.
- **Data kunci menunggu Owner.** Bila selain Owner mengubah nama, NPWP dan isian pajaknya, NITKU,
  cabang, jenis pelanggan, kategori, kategori harga atau diskon, diskon bawaan, syarat pembayaran,
  batas kredit, pelanggan induk, penjual, atau **Aktif**, isian itu tetap pada nilai lamanya dan
  perubahan lain tersimpan. Sistem menampilkan **Menunggu Owner** dengan daftar isian yang ditahan, dan
  permintaannya masuk ke **Permintaan Otorisasi** (UC 20.10).
- Anda hanya melihat pelanggan di cabang Anda (dan pelanggan tanpa cabang), kecuali Anda melihat
  semua cabang.
- **Pelanggan sama di semua perusahaan.** Bila Central memegang beberapa perusahaan, pelanggan baru,
  perubahan dan penghapusannya langsung berlaku di setiap perusahaan, dengan ID dan nomor yang sama,
  kontak dan alamatnya. Kategori, jenis pelanggan, kategori harga dan diskon, serta syarat
  pembayaran dicari di perusahaan lain menurut namanya (jenis menurut kodenya), cabang dan mata uang
  menurut kodenya, penjual menurut akunnya, dan akun perkiraan menurut nomornya. Bila tidak ada yang
  cocok, perusahaan itu memakai isian bawaannya (atau mengosongkannya). Setelah itu setiap perusahaan
  memegang cabang, gudang, penjual, akun dan syaratnya sendiri: perubahan di perusahaan lain hanya
  menyentuh isian yang memang diubah, dan bila isian itu tidak ada padanannya, isian perusahaan ini
  tetap. Log aktivitas perusahaan penerima mencatat setiap pelanggan yang datang, berubah atau
  terhapus dari perusahaan lain, siapa pelakunya, nama isiannya, dan isian yang tidak ada padanannya. Kategori, jenis pelanggan, kategori harga dan diskon, serta syarat pembayaran juga
  disamakan di setiap perusahaan saat disimpan; isian bawaan dan penghapusan tetap milik
  perusahaannya.
- Data kunci yang menunggu Owner baru sampai ke perusahaan lain setelah disetujui.
- Pelanggan yang dipakai di perusahaan mana pun tidak bisa dihapus, termasuk yang punya akun pembeli
  atau harga khusus di perusahaan lain; pesannya menyebut perusahaan dan layarnya. Nomor pelanggan berlanjut bersama, jadi dua perusahaan tidak pernah memberi nomor
  yang sama kepada dua pelanggan.
- Akun pembeli, harga khusus pelanggan dan kontak penagihan tetap milik perusahaannya. Kursi sales
  dan marketing ikut pelanggan, tetapi hanya berlaku di perusahaan tempat pemegangnya berperan
  Sales atau Marketing.

> **Perhatian:** Tanggal ulang tahun kontak adalah data pribadi menurut UU PDP. Data itu ikut
> diekspor lewat **Ekspor data pribadi** di halaman pelanggan dan tidak pernah dikirim ke pelanggan.

### Siapa diberi tahu

- Tiga hari sebelum dan pada hari ulang tahun seorang kontak, tim pelanggan dan administrator
  menerima pengingat sebagai notifikasi di panel dan lewat email. Ulang tahun juga tampil di Kalender bagi yang boleh
  membuka layar Pelanggan.

## UC 11.2 — Mengatur jenis pelanggan

| | |
|---|---|
| **Aktor** | Keuangan, Owner (Sales dan Marketing hanya melihat) |
| **Pemicu** | Syarat dagang suatu jenis pelanggan berubah, atau dibutuhkan jenis baru |
| **Prasyarat** | Kategori penjualan dan syarat pembayaran yang akan dipakai sudah ada |
| **Hasil** | Jenis pelanggan tersimpan; pelanggan jenis itu mendapat syaratnya saat jenisnya dipilih atau saat syaratnya diterapkan ulang |

### Langkah

1. Buka kelompok **Penjualan**, ubin **Jenis Pelanggan**. Daftar menampilkan Kode, Nama, Tingkat
   harga, Syarat pembayaran, Batas umur (hari), jumlah Pelanggan dan Aktif. Sistem sudah menyiapkan
   tiga jenis: BKL Bengkel, TOKO Toko Sparepart dan DIST Distributor.
2. Klik **Buat jenis pelanggan**, atau **Ubah** pada baris yang ada.
3. Isi **Kode** (unik; huruf, angka, tanda hubung) dan **Nama**.
4. Pilih **Tingkat harga (promonya)**: kategori penjualan yang penyesuaian harga dan diskon
   menyeluruhnya menjadi promo jenis ini.
5. Pilih **Syarat pembayaran**: jatuh tempo faktur pelanggan jenis ini.
6. Isi **Blokir bila ada faktur lebih tua dari (hari)** bila jenis ini punya batas umur piutang
   sendiri, di bawah batas pembekuan perusahaan.
7. Isi **Keterangan** bila perlu, pastikan **Aktif** menyala, lalu simpan.
8. Untuk menyalin syarat yang baru ke semua pelanggan jenis itu, klik **Terapkan ulang syarat
   jenis** pada barisnya dan konfirmasi pertanyaan "Terapkan ulang syarat jenis ini?". Sistem
   menampilkan berapa pelanggan yang diperbarui, misalnya "3 pelanggan diperbarui".

### Layar

![Gambar: Layar Jenis Pelanggan](img/tipe-pelanggan.jpg)

### Aturan & penolakan

- Mengubah syarat jenis tidak langsung mengubah pelanggan yang sudah ada. Syarat tersalin hanya
  saat jenis seorang pelanggan dipilih atau diganti, atau saat **Terapkan ulang syarat jenis**
  dijalankan.
- Tingkat harga atau syarat pembayaran yang dikosongkan pada jenis membiarkan milik masing-masing
  pelanggan tetap.
- Batas umur yang kosong atau 0 pada jenis berarti tidak ada batas: saat disalin, blokir umur pada
  pelanggan dimatikan.
- Hari pemberitahuan (120) dan pembekuan (150) berlaku sama untuk semua jenis.
- Bila syarat seorang pelanggan diubah manual setelahnya, nilai itu bertahan sampai jenisnya diganti
  atau syarat jenisnya diterapkan ulang.
- Jenis yang masih dipakai pelanggan tidak bisa dihapus; matikan **Aktif** sebagai gantinya.

## UC 11.3 — Menetapkan tim pelanggan

| | |
|---|---|
| **Aktor** | Owner (Keuangan hanya melihat) |
| **Pemicu** | Ada pelanggan baru, atau ada pergantian sales atau marketing |
| **Prasyarat** | Cabang pelanggan sudah diisi. Calon kursi sales adalah anggota aktif grup Sales yang boleh bekerja di cabang pelanggan. Calon kursi marketing adalah anggota aktif grup Marketing yang melihat semua cabang |
| **Hasil** | Pelanggan punya satu kursi sales dan satu kursi marketing; perubahannya tercatat |

### Langkah

1. Buka kelompok **Penjualan**, ubin **Tim Pelanggan**. Daftar menampilkan No. Pelanggan,
   Pelanggan, Cabang, **Kursi sales** dan **Kursi marketing**. Kursi kosong tertulis "belum
   ditetapkan".
2. Untuk mencari pelanggan yang timnya belum lengkap, pakai saringan **Tim lengkap**. Saringan
   **Kursi sales** dan **Kursi marketing** menampilkan pelanggan seseorang.
3. Klik **Tetapkan tim** pada baris pelanggan, misalnya Acme Trading. Panel "Tim Acme Trading"
   terbuka.
4. Pilih **Kursi sales**, misalnya Budi Santoso, dan **Kursi marketing**, misalnya Siti Rahayu.
5. Klik **Kirim**. Sistem menampilkan "Tim Acme Trading tersimpan".

### Layar

![Gambar: Layar Tim Pelanggan dengan kursi sales dan marketing](img/tim.jpg)

### Aturan & penolakan

Bila penetapan ditolak, sistem menampilkan "Tidak bisa ditetapkan" dengan alasannya:

- "Hanya administrator yang menetapkan tim pelanggan."
- "… bukan anggota grup Sales, jadi tidak bisa memegang kursi sales." (atau grup Marketing untuk
  kursi marketing)
- "… tidak bekerja di …, cabang pelanggan ini." Tambahkan cabang itu ke pengguna di layar
  **Pengguna**, atau pilih sales lain.
- "… harus melihat semua cabang untuk memegang kursi marketing."
- "… bukan pengguna aktif."

- Menetapkan kursi sales juga mengisi **Penjual** pelanggan dengan penjual milik login sales itu
  (setiap login Sales otomatis menjadi penjual). Baris pesanan dan faktur pelanggan lalu terisi
  penjual itu, dan laporan per penjual serta komisi mengikutinya. Perubahan penjual tercatat bersama
  perubahan kursi.

> **Aturan:** Kursi marketing menyetujui pesanan pelanggan itu; Owner selalu boleh menyetujui.
> Sales tidak pernah menyetujui. Pelanggan tanpa kursi marketing mengikuti aturan persetujuan bawaan
> sistem, jadi pastikan setiap pelanggan aktif punya tim lengkap.

### Siapa diberi tahu

- Tim menerima email pemberitahuan piutang pada hari ke-120 dan pengingat ulang tahun kontak.
- Kursi marketing menerima laporan Pantauan Pengiriman untuk pesanan pelanggannya.
- Klaim, daftar Penagihan dan **Penjualan Saya** yang dilihat Sales dan Marketing dibatasi pada
  pelanggan yang kursinya mereka pegang.

## UC 11.4 — Mengelola barang dan satuan

| | |
|---|---|
| **Aktor** | Pembelian, Owner (Sales hanya melihat) |
| **Pemicu** | Data barang perlu dilengkapi atau dikoreksi, atau barang baru perlu dibuat di luar daftar harga |
| **Prasyarat** | Merek, kategori dan satuan (PCS, SET, CTN) sudah ada |
| **Hasil** | Barang tersimpan dengan satuan dasar dan satuan kemasan yang benar |

Sebagian besar barang dibuat otomatis saat daftar harga diterbitkan (bab 12) atau diimpor (UC
11.8): nama, merek, kategori, nomor part, mobil, tipe produk dan isi karton barang baru mengikuti
berkas. Barang yang sudah ada hanya mendapat harga baru dari daftar harga; datanya tetap. Layar ini
dipakai untuk melengkapi dan mengoreksi.

### Langkah

1. Buka kelompok **Persediaan**, ubin **Barang & Jasa**. Daftar menampilkan Kode barang, Tipe,
   Satuan, Nama barang, Merek, Kategori, Stok tersedia, Di gudang saya, Harga jual dan Stok minimum.
   Saring dengan **Aktif**, **Jenis barang**, **Kategori** atau **Merek**.
2. Klik **Buat barang**, atau buka barang yang ada, misalnya OS-2001 Shock absorber depan Innova.
3. Di bagian **Barang**, isi **Nama barang** dan **Kode barang**. Kode barang sama dengan KODE di
   daftar harga. Pilih **Jenis barang** (biasanya Barang persediaan), **Satuan dasar** (PCS atau
   SET), **Merek** dan **Kategori**. **Nomor part**, **Mobil** dan **Tipe produk** hanya bisa dibaca;
   isinya datang dari daftar harga.
4. Tab **Satuan**: pada **Satuan lainnya** klik **Tambah satuan**, pilih **Satuan** (misalnya CTN)
   dan isi **Isi (satuan dasar)**. Satuan dasar bernilai 1; satu karton berisi 12 PCS memiliki rasio
   12.
5. Tab **Penjualan / Pembelian**: atur **Kuantitas penjualan minimum**, **Stok minimum** dan, bila
   perlu, **Stok minimum per gudang**. **Harga beli** hanya tampil bagi pemegang hak Lihat HPP dan
   margin barang.
6. Tab **Harga**: **Harga jual per kategori penjualan** bila sebuah tingkat harga punya harga sendiri
   untuk barang ini.
7. Simpan.

### Layar

![Gambar: Daftar Barang & Jasa](img/barang-daftar.jpg)

![Gambar: Formulir barang dengan tab Satuan](img/barang-form.jpg)

### Aturan & penolakan

- Setiap baris dokumen menyimpan satuan dan jumlah yang diketik beserta jumlahnya dalam satuan
  dasar. Buku stok selalu dalam satuan dasar. Contoh: 2 CTN dengan rasio 12 tercatat sebagai 24 PCS.
- Jumlah dalam satuan dasar selalu dihitung sistem dari data barang, termasuk untuk pesanan dari
  portal.
- Saat daftar harga membuat barang baru, satuan CTN dibuat dengan rasio QTY_PER_CTN bila nilainya
  lebih dari 1. Satuan dasar ditentukan sekali, saat barang pertama kali dibuat dari berkas. Rasio
  karton barang yang sudah ada diubah di formulirnya.
- Stok awal hanya bisa diisi oleh pemegang hak Lihat HPP dan margin barang.
- Barang yang sudah dipakai di dokumen atau buku stok tidak bisa dihapus; matikan **Aktif**.
- **Data kunci menunggu Owner.** Bila selain Owner mengubah kode, nama, satuan dasar, merek, kategori,
  pajak, **Aktif**, atau rasio satuan yang sudah ada, isian itu tetap pada nilai lamanya dan perubahan
  lain tersimpan; permintaannya masuk ke **Permintaan Otorisasi** (UC 20.10). Penerbitan daftar harga
  tidak terkena aturan ini.

> **Perhatian:** **Harga jual per satuan dasar** di data barang hanyalah salinan harga list dan
> ditimpa setiap kali daftar harga terbit. Untuk barang yang ada di daftar harga, harga list yang
> dipakai. Ubah harga lewat **Daftar Harga** atau **Harga Pelanggan**, bukan di sini.

> **Perhatian:** Jangan mengganti Kode barang untuk barang yang ada di daftar harga. Daftar harga
> mengenali barang dari KODE; kode yang diganti membuat unggahan berikutnya membuat barang baru.

## UC 11.5 — Mengatur cabang dan gudang

| | |
|---|---|
| **Aktor** | Owner (Cabang, Akun Gudang); Pembelian dan Owner (Gudang) |
| **Pemicu** | Cabang atau gudang baru dibuka, atau datanya berubah |
| **Prasyarat** | Preferensi Multi cabang menyala (sudah menyala untuk Central) |
| **Hasil** | Cabang punya kode untuk nomor dokumen; setiap cabang punya gudang dan gudang barang rusaknya |

### Langkah

1. Buka kelompok **Perusahaan**, ubin **Cabang**, lalu klik **Buat cabang** atau **Ubah**.
2. Di tab **Umum**, isi **Kode cabang** (wajib, singkat dan unik, huruf dan angka, paling banyak 8
   karakter, disimpan dalam huruf besar), misalnya SBY untuk Surabaya. Isi **Nama**, **Nomor
   telepon**, **Alamat**, serta **Lintang** dan **Bujur**. Nyalakan **Cabang bawaan** hanya untuk
   cabang pusat.
3. Di tab **Info pajak**, isi **ID tempat kegiatan usaha (NITKU)** cabang itu.
4. Di tab **Pengguna**, biarkan **Tersedia untuk semua pengguna** menyala, atau matikan dan pilih
   pengguna yang boleh bekerja di cabang itu. Simpan.
5. Buka kelompok **Persediaan**, ubin **Gudang**, lalu klik **Buat gudang**. Isi **Nama**, misalnya
   Gudang Surabaya, **Keterangan**, **Penanggung jawab** dan **Cabang**. Isi alamat di tab **Info
   lainnya**. Simpan.
6. Buat juga gudang barang rusak untuk cabang itu: gudang baru dengan **Cabang** yang sama dan
   **Gunakan sebagai gudang barang rusak** menyala, misalnya Gudang Rusak SBY.
7. Bila gudang itu punya petugas gudang, buka **Persediaan**, ubin **Akun Gudang**, lalu klik **Ikat
   akun** pada baris gudang dan pilih anggota aktif grup Gudang.

### Aturan & penolakan

- Nomor dokumen memuat kode cabang dan dihitung per cabang setiap bulan: `SO-PST-2611-0001` di
  Jakarta dan `SO-SBY-2611-0001` di Surabaya. Ini berlaku untuk penawaran, pesanan, pengiriman
  (`SJ-`), faktur, retur penjualan, penerimaan barang, pemindahan barang, penyesuaian persediaan dan
  voucher kas dan bank.
- Dokumen tidak bisa dinomori di cabang yang belum punya kode. Cabang pusat mendapat kode PST saat
  instalasi.
- **Lintang** dan **Bujur** dipakai untuk tautan peta di halaman Kontak situs publik, yang memuat
  setiap cabang aktif.
- Saat instalasi, setiap cabang mendapat satu gudang barang rusak, misalnya Gudang Rusak PST. Cabang
  yang dibuat belakangan tidak mendapatkannya otomatis; buat sendiri seperti langkah 6.
- Stok di gudang barang rusak tidak pernah dijual, tidak dihitung tersedia di portal, tidak ikut
  direservasi dan tidak pernah dipakai Pemenuhan untuk mengirim.
- Retur rusak masuk ke gudang barang rusak cabang fakturnya; bila cabang itu tidak punya, dipakai
  gudang barang rusak cabang lain. Bila tidak ada sama sekali, verifikasi ditolak: "Tidak ada gudang
  barang rusak: tambahkan satu (ditandai "barang rusak") sebelum memverifikasi retur rusak."
- Satu gudang, satu akun gudang aktif. Mengikat akun kedua ditolak: "… dipegang …: satu gudang, satu
  akun. Nonaktifkan akun lama dulu." Mengikat akun memindahkan pengguna itu ke cabang gudangnya.
- Pengguna yang dibatasi pada cabang tertentu hanya melihat dan mencatat dokumen cabang itu.
- Cabang atau gudang yang sudah dipakai tidak bisa dihapus; matikan **Aktif**.

## UC 11.6 — Mengimpor pelanggan

| | |
|---|---|
| **Aktor** | Pemegang hak Buat di layar Pelanggan (Sales, Marketing, Keuangan, Owner) |
| **Pemicu** | Banyak pelanggan masuk sekaligus: data dari sistem lama, atau daftar dari tim |
| **Prasyarat** | Cabang, jenis pelanggan, syarat pembayaran, penjual dan gudang yang disebut di berkas sudah ada |
| **Hasil** | Pelanggan baru ditambahkan; pelanggan yang sudah ada tidak diubah. Tiga pemberitahuan: jumlah yang ditambahkan, baris yang sudah ada (tidak diimpor) dan baris yang ditolak beserta alasannya |

### Langkah

1. Buka kelompok **Penjualan**, ubin **Pelanggan**, lalu klik **Unduh template**. Template adalah
   buku kerja Excel (.xlsx) dengan susunan **Daftar Pelanggan** hasil ekspor sistem sebelumnya:
   judul kolomnya sama dan urutannya sama (**ID Pelanggan**, **Nama**, **Kategori**, **Kontak**,
   **No. Telp. Bisnis** … **Gudang Default**), lalu isian yang hanya ada di Central (**WhatsApp**,
   **Aktif**, **Jenis Pelanggan**, kontak, alamat pengiriman dan alamat pajak lengkap, **Pelanggan
   Induk**), dengan satu baris contoh.
2. Isi satu baris per pelanggan, atau pakai langsung berkas **Daftar Pelanggan** yang diekspor dari
   sistem sebelumnya, tanpa diubah. Kolom yang tidak disimpan Central (**No.**, **Mata Uang Utama**,
   **Konsinyasi**, akun-akun, **Saldo …**, **Karakter/Angka/Tanggal**, **Nomor VA**, **Default
   Penjual 2–5**, **Detail Transaksi**) dilewati. Judul lain seperti **No. Pelanggan**, **Telepon**,
   **Batas Kredit** juga dikenali; besar-kecil huruf dan tanda baca tidak berpengaruh.
3. Simpan sebagai XLSX atau CSV (pemisah koma, titik koma atau tab).
4. Klik **Impor**, pilih berkasnya, lalu klik **Kirim**. Sistem menampilkan pemberitahuan:
   - **… ditambahkan**: jumlah pelanggan baru;
   - **… sudah ada, tidak diimpor**: setiap baris yang pelanggannya sudah ada, dengan nomor baris,
     nama di berkas dan pelanggan yang sudah ada ("Sudah ada sebagai C-00012 SINAR JAYA; tidak
     diimpor."), atau yang nomornya muncul dua kali di berkas;
   - **… baris ditolak**: setiap baris yang salah, dengan nomor baris, kolom dan nilainya.
   Setiap pemberitahuan tetap tampil sampai Anda menutupnya (tanda ×). Lima belas baris pertama
   ditampilkan, sisanya dihitung.
5. Perbaiki baris yang ditolak di berkas, lalu impor lagi berkas yang sama. Baris yang sudah masuk
   kini tercantum sebagai sudah ada dan tidak digandakan.
6. Minta Owner menetapkan tim pelanggan baru di **Tim Pelanggan** (UC 11.3).

### Aturan & penolakan

- **Impor hanya menambah.** Baris yang **ID Pelanggan**-nya sudah ada (besar-kecil huruf tidak
  berpengaruh) tidak diimpor dan pelanggan itu tetap seperti semula, termasuk kontak dan alamatnya.
  Baris tanpa ID dibandingkan menurut nama. Nomor yang muncul lagi di baris berikutnya berkas yang
  sama juga tidak diimpor. Mengubah pelanggan yang sudah ada dilakukan di formulirnya (UC 11.1).
- **ID Pelanggan.** Nomor yang belum dipakai disimpan apa adanya, jadi nomor dari sistem lama tetap
  berlaku. Baris tanpa nomor diberi nomor berikutnya dari seri yang belum dipakai pelanggan lain.
- **"-" berarti kosong**, seperti di ekspor sistem sebelumnya (misalnya **Kategori Harga** "-").
- **Dipakai di Cabang.** **[Semua Cabang]** berarti pelanggan dipakai di semua cabang; **Kantor
  Pusat** berarti cabang utama, kecuali ada cabang yang bernama persis begitu. Cabang lain
  (misalnya **GUDANG B**, **MAKASSAR**) dicari menurut kode atau nama, jadi buat dulu cabangnya di
  **Cabang** dengan nama yang sama.
- **Kategori** (wilayah) dan **Kategori Harga**/**Kategori Diskon** yang belum ada ditambahkan
  otomatis bila Anda berhak Buat di layar Kategori Pelanggan atau Kategori Penjualan; bila tidak,
  baris ditolak.
- **Pelanggan baru** mendapat nilai bawaan formulir untuk kolom yang kosong: cabang bawaan Anda,
  aktif, kategori, kategori penjualan dan syarat pembayaran bawaan, alamat kirim dan alamat pajak
  sama dengan alamat penagihan, kode negara IDN.
- **Kontak.** Satu baris memuat satu kontak (**Kontak**, **Jabatan Kontak**, **Email Kontak**, **HP Kontak**, **Ulang Tahun Kontak**).
  Ulang tahun ditulis 17/04/1985, 17-04-1985 atau 1985-04-17. Kolom kontak tanpa **Kontak**
  ditolak. Kontak berikutnya ditambahkan di formulir pelanggan.
- **Alamat pengiriman lainnya** (**Alamat Pengiriman Lain**) menjadi satu alamat pengiriman
  tambahan pelanggan baru.
- **Isian yang dicari menurut nama**: kategori, jenis pelanggan (kode atau nama), kategori
  penjualan dan diskon, penjual (nomor atau nama), gudang bawaan, pelanggan induk (nomor atau nama)
  dan cabang (kode atau nama). Bila tidak ada: "Data … belum ada; tambahkan dulu atau kosongkan
  kolomnya." Bila ada dua yang bernama sama, pakai kode atau nomornya.
- **Syarat pembayaran** dicari menurut nama. Bila tidak ketemu, jumlah hari ("net 90", "30 Hari")
  memilih satu-satunya syarat aktif dengan jatuh tempo itu tanpa diskon bayar cepat; **C.O.D**
  berarti 0 hari (bayar di tempat). Syarat **Net 120** tersedia untuk pelanggan dengan tempo 120
  hari: pemberitahuan utang jatuh pada hari jatuh tempo dan pembekuan 30 hari sesudahnya.
- **Tipe Wajib Pajak** NPWP atau NIK; **Jenis Dokumen** CTAS_INVOICE berarti faktur pajak,
  DIGUNGGUNG berarti digunggung; **Default Total Faktur sudah termasuk Pajak** YA/TIDAK.
- **Jumlah Limit Piutang** ditulis seperti di ekspor ("50000.000000"); 0 berarti tanpa batas
  nilai.
- **Jenis pelanggan** menyalin syarat jenisnya dan menimpa kolom kategori penjualan, syarat
  pembayaran dan batas umur piutang di baris yang sama, seperti di formulir (UC 11.2).
- **Jumlah Limit Piutang** 0 mematikan blokir menurut nilai; **Nilai Umur Piutang (hari)** 0
  mematikan blokir menurut umur. **Pelanggan Induk** mengalihkan batas kredit ke pelanggan induk. Ketiga kolom ini
  memerlukan hak Lihat data kredit pelanggan.
- **Ya/tidak** (aktif, harga termasuk pajak) ditulis ya/tidak, yes/no, 1/0 atau aktif/nonaktif.
  Nomor NPWP tanpa tipe wajib pajak dianggap NPWP.
- Karena impor tidak mengubah pelanggan yang sudah ada, tidak ada data kunci yang menunggu Owner
  lewat impor. Perubahan data kunci tetap lewat formulir (UC 11.1). Cabang di berkas harus cabang
  tempat Anda bekerja.
- Satu baris adalah satu kesatuan: bila satu selnya salah, tidak ada bagian baris itu yang
  tersimpan.
- Faksimile lebih dari 30 karakter ditolak; pendekkan di berkas.
- Tim pelanggan, saldo awal, akun per pelanggan dan mata uang tidak diimpor. Tim diatur di **Tim
  Pelanggan**, saldo awal di tab **Saldo awal** formulir.
- Berkas yang diunggah dihapus setelah dibaca; setiap impor tercatat di Log Aktifitas dengan
  jumlah yang ditambahkan, yang sudah ada dan yang ditolak.
- Pemasok (**Pembelian → Pemasok**) dan barang (**Persediaan → Barang & Jasa**, UC 11.8) diimpor
  dengan cara yang sama: unduh template, isi, klik **Impor**. Baris yang nomornya (atau, tanpa nomor, namanya) sudah
  ada tidak diimpor dan tercantum di pemberitahuan **… sudah ada, tidak diimpor**.

## UC 11.7 — Mengimpor karyawan

| | |
|---|---|
| **Aktor** | Pemegang hak Buat di layar Karyawan (Keuangan, Owner) |
| **Pemicu** | Data karyawan dari sistem sebelumnya dipindahkan sekaligus |
| **Prasyarat** | Cabang yang disebut di berkas sudah ada (**Perusahaan → Cabang**) |
| **Hasil** | Karyawan baru ditambahkan; karyawan yang sudah ada tidak diubah. Pemberitahuan yang sama seperti impor pelanggan |

### Langkah

1. Buka kelompok **Perusahaan**, ubin **Karyawan**, lalu klik **Unduh template**. Template adalah
   buku kerja Excel dengan kolom berurutan: **No.**, **Nama Lengkap**, **Sapaan**, **Posisi
   Jabatan**, **Email**, **Handphone**, **No. Telp. Bisnis**, **No. Telp. Rumah**, **No.
   WhatsApp**, **Kewarganegaraan**, **ID Karyawan**, **Tgl Masuk**, **No. KTP**, **Cabang**,
   **Departemen**, **Penjual**, **Catatan**, **Jalan**, **Kota**, **K.Pos**, **Provinsi**,
   **Negara**, **Dikenakan PPh 21**, **No. NPWP**, **Status Pekerja**, **Dikenakan PTKP**, **Status
   PTKP**, **Bulan Mulai Gajian**, **Tahun Mulai Gajian**, **Penghasilan Sebelumnya**, **PPh
   Sebelumnya**, **Nama Bank**, **Rekening Gaji**, **Atas Nama**, dengan satu baris contoh.
2. Isi satu baris per karyawan. Simpan sebagai XLSX atau CSV.
3. Klik **Impor**, pilih berkasnya, lalu klik **Kirim**. Baca pemberitahuannya seperti di UC 11.6,
   langkah 4, dan tutup setiap pemberitahuan setelah dibaca.
4. Lengkapi gaji bulanan setiap karyawan di formulirnya, tab **Gaji bulanan** (UC 17.8).

### Aturan & penolakan

- **Impor hanya menambah.** Baris yang **ID Karyawan**-nya sudah ada, atau tanpa ID yang namanya
  sudah ada, tidak diimpor; karyawan itu tetap seperti semula. ID baru disimpan apa adanya; baris
  tanpa ID diberi nomor dari seri karyawan.
- **Nama Lengkap** wajib. **No.** hanya nomor urut baris dan **Departemen** tidak disimpan.
- **Sapaan**: Bapak/Bpk/Pak/Sdr, Ibu/Ny atau Nona/Sdri. **Tgl Masuk** ditulis 02/01/2024,
  02-01-2024 atau 2024-01-02.
- **Cabang** menurut kode atau nama; **Kantor Pusat** berarti cabang utama. Cabang harus cabang
  tempat Anda bekerja.
- **Penjual**, **Dikenakan PPh 21** dan **Dikenakan PTKP** ditulis Ya/Tidak. **Dikenakan PTKP**
  Tidak mengosongkan **Status PTKP**.
- **Status Pekerja**: Pegawai Tetap atau Pegawai Tidak Tetap (juga kontrak, harian). **Status
  PTKP**: TK/0 sampai K/3, boleh ditulis TK0 atau K1.
- **Bulan Mulai Gajian** 1–12 atau nama bulan (Maret, Mar). **Tahun Mulai Gajian** empat angka.
  **Penghasilan Sebelumnya** dan **PPh Sebelumnya** dalam rupiah, tidak negatif.
- **Nama Bank** dicari menurut nama lengkap (Bank Central Asia (BCA)), nama tanpa kata "Bank"
  (Mandiri), singkatan dalam kurung (BCA) atau kode SWIFT. Bank yang belum ada di daftar bank
  ditambahkan dengan nama yang ditulis, sekali saja; periksa ejaannya supaya tidak ada dua nama
  untuk satu bank.
- **No. KTP**, **No. NPWP** dan **Rekening Gaji** disimpan terenkripsi, seperti di formulir.
  KTP dan NPWP paling panjang 30 karakter, rekening 50.
- Satu baris adalah satu kesatuan: bila satu selnya salah, tidak ada bagian baris itu yang
  tersimpan.

## UC 11.8 — Mengimpor barang

| | |
|---|---|
| **Aktor** | Pemegang hak Buat di layar Barang & Jasa (Pembelian, Owner) |
| **Pemicu** | Barang baru dimasukkan sekaligus: template yang diisi, atau laporan stok per gudang dari sistem sebelumnya |
| **Prasyarat** | Merek, kategori dan satuan yang disebut di template sudah ada. Untuk laporan stok: hak Buat di layar Merek Barang, supaya merek baru ditambahkan |
| **Hasil** | Barang baru ditambahkan dengan harga jualnya sendiri; barang yang sudah ada tidak diubah. Pemberitahuan yang sama seperti impor pelanggan |

### Langkah

1. Buka kelompok **Persediaan**, ubin **Barang & Jasa**.
2. Pilih berkasnya:
   - **template**: klik **Unduh template**, isi satu baris per barang (**number**, **name**, merek,
     kategori, satuan, harga jual), simpan sebagai XLSX atau CSV; atau
   - **laporan stok per gudang (Kuantitas Barang per Gudang)** dari sistem sebelumnya, apa adanya,
     tanpa diubah.
3. Klik **Impor**, pilih berkasnya, lalu klik **Kirim**. Sistem mengenali sendiri laporan stok dari
   baris judulnya (**Kode Barang** dan **Nama Barang**). Laporan sekitar sepuluh ribu barang
   memerlukan beberapa menit; biarkan tab terbuka sampai pemberitahuan muncul.
4. Baca pemberitahuannya seperti di UC 11.6, langkah 4, dan tutup setiap pemberitahuan setelah
   dibaca.
5. Masukkan stok awal lewat **Penyesuaian Persediaan** (bab 16) bersama biayanya, lalu lengkapi
   kategori, nomor part dan isi karton di formulir barang (UC 11.4).

### Cara laporan stok dibaca oleh impor barang

- **Kode Barang** menjadi kode barang, utuh (termasuk tanda *, spasi dan garis miring). **Nama
  Barang** menjadi nama barang.
- **Kategori Barang**, yang hanya tertulis di baris pertama setiap kelompok, menjadi **merek** semua
  baris kelompok itu. Merek dicocokkan tanpa memperhatikan besar-kecil huruf; merek yang belum ada
  ditambahkan. Tanpa hak Buat di layar Merek Barang, baris dengan merek baru ditolak.
- Harga jual adalah satu-satunya **Def. Hrg. Jual** yang bukan nol di gudang mana pun, dibulatkan
  ke rupiah. Barang tanpa harga di semua gudang tetap diimpor tanpa harga jual.
- Satuan dasar selalu PCS. Kategori, nomor part dan isi karton tidak ada di laporan.
- **Kuantitas tidak dibaca**, dan tidak ada versi daftar harga yang ditulis.

### Aturan & penolakan

- **Impor hanya menambah.** Baris yang kodenya sudah ada (besar-kecil huruf tidak berpengaruh), atau
  muncul lagi di baris berikutnya berkas yang sama, tidak diimpor; barang itu tetap seperti semula,
  termasuk harganya.
- Baris laporan tanpa **Kode Barang** atau **Nama Barang**, atau dengan harga berbeda antar-gudang,
  ditolak dengan nomor barisnya.
- **Impor barang atau daftar harga?** Impor barang memberi setiap barang baru harga jualnya sendiri,
  tanpa riwayat versi dan tanpa rem pengaman. Bila katalog itu harus menjadi daftar harga yang
  berlaku, dengan peninjauan perbedaan, rem dan riwayat versi, unggah laporan yang sama di **Daftar
  Harga** dengan format **Laporan stok per gudang** (UC 12.1). Harga dari versi daftar harga selalu
  didahulukan dari harga jual di data barang.
- Berkas yang diunggah dihapus setelah dibaca; setiap impor tercatat di Log Aktifitas dengan
  jumlahnya dan nama pembaca laporan stok.
