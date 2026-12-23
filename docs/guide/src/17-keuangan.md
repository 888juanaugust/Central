# 17. Keuangan dan pembukuan

Bab ini untuk Keuangan (contoh: Rina Kartika) dan Pemilik (contoh: Hendra Wijaya). Isinya kas dan
bank, jurnal umum dan pencatatan beban, tutup bulan dan tutup tahun, aset tetap, pajak, laporan,
serta penggajian.

Grup Keuangan memegang seluruh layar **Kas & Bank**, **Buku Besar**, **Aset Tetap**, **Pajak** dan
**Laporan**, ditambah **Proses Akhir Bulan**, faktur dan penerimaan penjualan, faktur dan pembayaran
pembelian, klaim pelunasan dan klaim biaya, **Syarat Pembayaran** dan kode **Pajak**, serta
**Karyawan** dan **Gaji/Tunjangan** untuk penggajian. Keuangan
membaca (tanpa mengubah) seluruh layar persediaan (Barang & Jasa, Gudang, Satuan, Kategori dan Merek
Barang, Barang per Gudang, Stok Minimum, Pemenuhan Pesanan, Permintaan dan Pemindahan Barang,
Penyesuaian Persediaan, Stok Opname), Penawaran Penjualan, Retur Pembelian, Kategori Pemasok,
Kategori Penjualan, Penyesuaian Harga/Diskon, Daftar Harga, Harga Pelanggan dan Cabang. Keuangan
juga memiliki hak khusus **Lihat data kredit pelanggan**, **Simpan dokumen yang melebihi batas
kredit** dan **Ekspor daftar dan laporan**.

Ada tiga hal yang **tidak** dilakukan Keuangan:

- mengubah harga jual;
- membuka kembali bulan yang sudah ditutup (itu hak Pemilik);
- menutup atau membuka kembali tahun buku (itu juga hak Pemilik).

Semua angka di bab ini dibaca dari dokumen. Jurnal, mutasi stok dan alokasi pembayaran dibentuk
oleh lapisan posting setiap kali dokumen disimpan, tidak pernah diketik langsung. Uang disimpan
dalam rupiah bulat, dan pajak dihitung per baris.

## UC 17.1 — Mencatat kas dan bank

| | |
|---|---|
| **Aktor** | Keuangan |
| **Pemicu** | Uang masuk atau keluar di luar faktur (biaya, setoran, pindah dana), giro jatuh tempo, rekening koran bulanan tiba |
| **Prasyarat** | Akun kas dan bank sudah ada di **Akun Perkiraan** (tipe kas dan bank) |
| **Hasil** | Mutasi kas dan bank tercatat dengan jurnalnya; rekening bank cocok dengan buku |

Pembayaran dari pelanggan untuk faktur dicatat di **Penerimaan Penjualan**, atau dengan
memverifikasi **Klaim Pelunasan** yang diajukan Sales atau Marketing. Pembayaran ke pemasok dicatat
di **Pembayaran Pembelian** (lihat bab Pembelian dan stok). Layar di bawah ini untuk uang yang tidak
terkait faktur.

### Langkah

Pembayaran dan penerimaan lain:

1. Buka **Kas & Bank**, lalu **Pembayaran** (uang keluar) atau **Penerimaan** (uang masuk).
2. Pilih **Kas / Bank** dan isi **Tanggal**.
3. Pada tab **Rincian pembayaran** atau **Rincian penerimaan**, isi setiap baris: **Akun**,
   **Nilai**, **Pajak**, **No. faktur pajak** bila ada, dan **Cabang**.
4. Pada tab **Info lainnya**, nyalakan **Nilai termasuk pajak** bila nilai baris sudah termasuk
   PPN. Isi **Penerima** atau **Pembayar** dan **Catatan**.
5. Untuk melunasi pencatatan beban atau gaji, pakai kolom **Melunasi**, atau klik **Ambil
   pencatatan beban dan gaji yang belum dibayar**.
6. Simpan dokumen.

Giro:

1. Saat menerima atau memberi giro, isi **No. cek / giro** dan **Jatuh tempo giro** pada tab
   **Info lainnya**. Giro duduk di akun giro sampai cair atau ditolak.
2. Saat bank mencairkan giro, klik **Giro cair** di daftar dan isi **Cair pada**.
3. Bila giro ditolak bank, klik **Giro tolak**, isi **Ditolak pada** dan **Alasan**. Apa pun yang
   dilunasi giro itu terbuka kembali.

Transfer antarrekening:

1. Buka **Transfer Bank** dan buat dokumen baru.
2. Isi **Dari kas / bank**, **Jumlah ditransfer** dan **Ke kas / bank**.
3. Bila bank memungut biaya, isi tab **Biaya transfer**.
4. Simpan dokumen.

Rekening koran dan rekonsiliasi:

1. Buka **Rekening Koran**, klik **Impor rekening koran**, pilih **Bank** dan unggah **Berkas CSV
   atau Excel** dari bank. Berkas perlu satu baris judul dengan kolom tanggal, keterangan dan nilai
   (atau kolom debit dan kredit); saldo dan referensi bila bank menyediakannya. Judul kolom dikenali
   dalam bahasa Indonesia maupun Inggris.
2. Buka **Rekonsiliasi Bank**. Pilih **Bank**, isi **Periode dari**, **Periode sampai** dan
   **Saldo akhir rekening koran**.
3. Klik **Cocokkan dengan rekening koran** agar sistem mencocokkan baris buku dengan baris rekening
   koran. Baris yang tersisa dicocokkan satu per satu dengan **Cocokkan**, atau sekaligus dengan
   **Cocokkan semua baris yang tampil**.
4. Bila selisih antara saldo akhir rekening koran dan saldo yang sudah cocok sudah nol, klik **Tutup
   rekonsiliasi**.
5. Untuk melihat mutasi satu rekening dengan saldo berjalan, buka **Histori Bank**.

### Layar

![Gambar: Histori Bank, mutasi satu akun kas atau bank dengan saldo berjalan](img/buku-bank.jpg)

### Aturan & penolakan

- Setiap baris pembayaran atau penerimaan membawa pajak dan cabangnya sendiri. PPN baris dibukukan
  ke akun PPN pada kode pajaknya.
- Nomor voucher kas dan bank membawa kode cabang.
- Menutup rekonsiliasi mengunci dokumen dari setiap baris yang sudah cocok. Dokumen itu tidak bisa
  diubah atau dihapus selama rekonsiliasinya berlaku.
- Dengan aturan **Pemisahan tugas** menyala, orang yang menginput atau terakhir mengubah dokumen
  tidak mencatat pencairan giro dokumen itu dan tidak mencocokkan baris banknya.

## UC 17.2 — Membuat jurnal umum dan pencatatan beban

| | |
|---|---|
| **Aktor** | Keuangan |
| **Pemicu** | Koreksi, reklasifikasi atau beban yang harus diakui sebelum dibayar (misalnya tagihan listrik) |
| **Prasyarat** | Akun yang dipakai aktif di **Akun Perkiraan** |
| **Hasil** | Jurnal seimbang tercatat; beban dan utangnya tercatat sampai dibayar |

### Langkah

Jurnal umum:

1. Buka **Buku Besar**, lalu **Jurnal Umum**, dan klik **Buat jurnal umum**.
2. Isi **Tanggal** dan **Cabang**.
3. Pada tab **Baris jurnal**, isi **Akun**, **Debit** atau **Kredit**, dan **Catatan** setiap
   baris.
4. Simpan. Jurnal yang tidak seimbang ditolak dengan pesan yang menyebut total debit dan kreditnya.

Pencatatan beban:

1. Buka **Pencatatan Beban** dan buat dokumen baru.
2. Pilih **Utang beban** (akun utang tempat beban menunggu dibayar) dan isi **Tanggal**.
3. Pada tab **Rincian beban**, isi **Akun** beban, **Nilai**, **Pajak**, **No. faktur pajak** dan
   **Cabang**.
4. Pada tab **Info lainnya**, isi **Jatuh tempo**.
5. Simpan. Saat dibayar, klik **Bayar** di daftar; sebuah Pembayaran terbuka dengan baris yang
   melunasi pencatatan itu.

### Layar

![Gambar: Daftar Jurnal Umum dengan entri dari berbagai jenis transaksi](img/jurnal.jpg)

Daftar **Jurnal Umum** juga menampilkan entri yang dibentuk dari dokumen lain (penerimaan barang,
faktur penjualan, retur, penyesuaian persediaan). Klik **Baris** untuk melihat debit dan kredit
setiap entri. Untuk membaca semua posting per akun dalam satu periode, buka laporan **Buku Besar**
di Daftar Laporan (UC 17.7).

![Gambar: Laporan Buku Besar dengan saldo berjalan per akun](img/buku-besar.jpg)

### Aturan & penolakan

- Jurnal umum harus seimbang.
- Bila aturan bisnis **Jurnal umum tidak pernah diposting ke akun piutang, utang atau persediaan**
  menyala (bawaan Central), baris jurnal pada akun piutang, utang atau persediaan ditolak. Saldo
  awal piutang dimasukkan per pelanggan (tab **Saldo awal** pada **Pelanggan**), saldo awal utang
  per pemasok, dan stok awal lewat penyesuaian persediaan; dengan begitu umur piutang, Penagihan
  dan buku stok selalu melihatnya. Owner dapat mematikan aturan ini di **Preferensi**, tab
  **Aturan Bisnis**.
- Pencatatan beban yang sudah dibayar dikunci sampai pembayarannya dibatalkan. Status dan nilai
  terbayarnya mengikuti alokasi pembayaran.
- Jejak perubahan jurnal dapat dibaca di **Log Aktifitas Jurnal**; mutasi satu akun dengan saldo
  berjalan di **Histori Akun**.
- **Anggaran** tidak pernah di bawah nol. **Transfer Anggaran** memindahkan jumlahnya satu kali,
  berapa kali pun dokumennya disimpan ulang: menyimpan ulang mengembalikan dulu pindahan lama, lalu
  memindahkan yang baru. Transfer yang mengambil lebih dari sisa anggaran bulan dan akun asalnya
  ditolak, begitu pula menghapus transfer yang jumlahnya sudah dipindahkan lagi ke tempat lain
  (hapus transfer yang lebih baru dulu).

## UC 17.3 — Menutup bulan

| | |
|---|---|
| **Aktor** | Keuangan (menutup), Pemilik (membuka kembali) |
| **Pemicu** | Semua transaksi bulan itu sudah masuk dan diperiksa |
| **Prasyarat** | Bulan sudah berakhir; bulan sebelumnya sudah ditutup |
| **Hasil** | Bulan terkunci: tidak ada dokumen bertanggal di bulan itu yang bisa ditambah, diubah atau dihapus |

### Langkah

1. Buka **Perusahaan**, lalu **Proses Akhir Bulan**.
2. Klik **Tutup bulan**. Jendela yang terbuka menyebut bulan berikutnya yang harus ditutup.
3. Periksa **Bulan** dan **Tahun**, isi **Catatan** bila perlu, lalu konfirmasi.
4. Daftar menampilkan bulan itu dengan **Status** **Ditutup**, **Ditutup pada** dan **Oleh**.

Membuka kembali (Pemilik):

1. Pada daftar, klik **Buka kembali** di baris bulan terakhir yang ditutup.
2. Konfirmasi. Dokumen di bulan itu dapat diubah lagi sampai bulan ditutup ulang.

### Layar

![Gambar: Proses Akhir Bulan dengan tombol Tutup bulan](img/tutup-bulan.jpg)

### Aturan & penolakan

- Bulan ditutup berurutan. Menutup bulan yang bukan giliran berikutnya ditolak, begitu pula bulan
  yang belum berakhir.
- Bulan yang ditutup menolak dokumen baru, perubahan dan penghapusan yang bertanggal di dalamnya,
  baik pada tanggal lama maupun tanggal baru dari sebuah perubahan.
- Hanya bulan terakhir yang ditutup yang dapat dibuka kembali, dan hanya oleh pengguna dengan hak
  khusus **Buka kembali periode yang ditutup**. Di Central hak ini hanya dimiliki Pemilik.
- Bulan di dalam tahun buku yang sudah ditutup tidak bisa dibuka kembali. Tahunnya dibuka lebih
  dulu di **Tutup Buku Tahunan** (UC 17.4).
- Penutupan dan pembukaan kembali dicatat di log aktivitas.

### Siapa diberi tahu

Setiap pagi pukul 07.30 WIB sistem memeriksa bulan berikutnya yang harus ditutup. Bila sudah lewat
lebih dari sepuluh hari sejak akhir bulan itu, anggota grup Keuangan dan para administrator
mendapat notifikasi di panel dan email "Bulan … masih terbuka", sekali untuk setiap bulan.

## UC 17.4 — Menutup tahun buku

| | |
|---|---|
| **Aktor** | Pemilik; Keuangan dapat membaca layar |
| **Pemicu** | Semua bulan dalam tahun buku sudah ditutup |
| **Prasyarat** | Seluruh daftar periksa terpenuhi (lihat di bawah) |
| **Hasil** | Tahun buku terkunci; tidak ada bulan di dalamnya yang bisa dibuka kembali |

Layar **Tutup Buku Tahunan** (grup **Perusahaan**) menampilkan daftar periksa setiap tahun fiskal:

| Butir | Artinya |
|---|---|
| **Setiap bulan dalam tahun ini sudah ditutup** | Semua bulan tahun itu berstatus Ditutup |
| **Penyusutan sudah diposting untuk setiap bulan** | Penyusutan diposting untuk setiap bulan sebuah aset aktif dipakai |
| **Hitungan semester tahun ini sudah disetujui** | Kedua lembar hitung semester (1 Januari dan 1 Juli) sudah disetujui |
| **Buku-buku cocok** | Pemeriksaan keutuhan buku tidak menemukan selisih (lihat layar Operasi) |

### Langkah

1. Buka **Perusahaan**, lalu **Tutup Buku Tahunan**.
2. Baca daftar periksa tahun fiskal yang akan ditutup. Butir yang belum terpenuhi menyebut apa yang
   masih terbuka. Bila semuanya terpenuhi, layar menulis "Semua sudah siap; Pemilik dapat menutup
   tahun."
3. Klik **Tutup tahun …**, isi **Catatan** bila perlu, lalu konfirmasi.
4. Tahun itu tampil di bagian **Tahun yang ditutup** dengan tanggal dan nama penutupnya.

Membuka kembali tahun (Pemilik):

1. Klik **Buka kembali** pada tahun yang ditutup.
2. Isi **Alasan**. Tanpa alasan, pembukaan ditolak.
3. Konfirmasi. Setelah itu bulan di dalamnya dapat dibuka kembali di Proses Akhir Bulan.

### Layar

![Gambar: Tutup Buku Tahunan dengan daftar periksa tahun fiskal](img/tutup-tahun.jpg)

### Aturan & penolakan

- Tutup tahun adalah **kunci**, bukan jurnal penutup. Tidak ada jurnal penutup yang diposting:
  neraca tetap menghitung laba ditahan dari buku seperti biasa. Akuntan perlu tahu bahwa cara ini
  berbeda dari jurnal penutup di sistem lama.
- Hanya administrator yang menutup dan membuka kembali tahun.
- Tahun dibuka kembali dari yang paling akhir. Bila tahun sesudahnya sudah ditutup, buka tahun itu
  lebih dulu.
- Penutupan dan pembukaan kembali dicatat di log aktivitas, termasuk alasannya.
- Kalender menandai akhir tahun fiskal bagi siapa pun yang boleh membuka Proses Akhir Bulan.

## UC 17.5 — Mengelola aset tetap

| | |
|---|---|
| **Aktor** | Keuangan |
| **Pemicu** | Perusahaan membeli, mengubah, menjual atau memindahkan aset (kendaraan, rak gudang, komputer) |
| **Prasyarat** | Modul aset tetap menyala (Preferensi, tab **Fitur**); **Kategori Aset** sudah berisi akun dan metode penyusutan |
| **Hasil** | Aset tercatat, disusutkan setiap bulan, dan keluar dari buku dengan laba atau ruginya saat dijual |

### Langkah

Mencatat perolehan:

1. Buka **Aset Tetap**, lalu **Aset Tetap**, dan klik **Buat aset tetap**. Cara lain: pada baris
   faktur pembelian, pakai **Catat sebagai aset tetap**; nama, tanggal, kuantitas dan nilai bersih
   baris itu terisi.
2. Isi **Nama**, **Tanggal pembelian**, **Dipakai sejak** dan **Kategori aset**. **Metode
   penyusutan**, **Umur manfaat (bulan)** dan akun-akunnya mengikuti kategori.
3. Isi **Kuantitas** dan **Nilai residu**.
4. Pada tab **Akun pengeluaran**, isi akun asal biaya (akun kas atau bank untuk pembelian tunai,
   akun utang untuk pembelian kredit), keterangan, tanggal dan nilainya.
5. Pada tab **Info lainnya**, isi **Lokasi awal** dan **Cabang**. Untuk aset yang juga dicatat
   untuk pajak, nyalakan **Aset fiskal** dan pilih **Kelompok aset fiskal**.
6. Simpan.

Menyusutkan:

1. Penyusutan diposting otomatis pada hari terakhir setiap bulan pukul 23.30 WIB.
2. Untuk menyusulkan bulan yang belum diposting, klik **Jalankan penyusutan** pada daftar Aset
   Tetap, isi **Sampai dengan bulan**, lalu konfirmasi. Bulan yang sudah diposting tidak diulang.

Mengubah, melepas dan memindahkan:

1. **Perubahan Aset Tetap**: pilih **Jenis perubahan** (data atau revaluasi), **Aset**, lalu isi
   metode, nilai residu atau umur manfaat yang baru, dan tambahan biaya pada tab pengeluaran.
2. **Disposisi Aset Tetap**: pilih **Aset**, isi **Kuantitas** dan **Akun laba / rugi**. Bila aset
   dijual, nyalakan **Dijual**, isi **Hasil penjualan** dan **Hasil masuk ke**. Sistem menampilkan
   nilai buku aset dan membukukan laba atau ruginya.
3. **Pindah Aset**: isi **Dari lokasi**, **Ke lokasi** dan rincian aset yang dipindah. Daftar aset
   per tempat dapat dibaca di **Aset per Lokasi**.

### Layar

![Gambar: Daftar Aset Tetap dengan tombol Buat aset tetap dan Jalankan penyusutan](img/aset-tetap.jpg)

### Aturan & penolakan

- Penyusutan memakai metode garis lurus atau saldo menurun, sampai nilai residu.
- Pembukuan pajak (fiskal) adalah laporan, tidak diposting. Tab **Fiskal** pada aset menampilkan
  penyusutan per tahun fiskal; **Jadwal Penyusutan** di katalog laporan dapat beralih antara buku
  komersial dan buku pajak.
- Faktur pembelian yang menjadi asal aset dikunci selama aset itu ada.
- Penyusutan untuk setiap bulan sebuah aset dipakai adalah salah satu butir daftar periksa tutup
  tahun.

## UC 17.6 — Mengurus pajak dan faktur pajak

| | |
|---|---|
| **Aktor** | Keuangan |
| **Pemicu** | Faktur penjualan perlu dilaporkan ke Coretax; masa pajak berakhir |
| **Prasyarat** | Modul pajak menyala; identitas pajak perusahaan diisi di **Preferensi**; NPWP pelanggan diisi pada data pelanggan |
| **Hasil** | Faktur pajak diekspor, nomor seri kembali tercatat, faktur pajak dikirim ke pelanggan, SPT Masa PPN tersimpan |

Pajak dihitung **per baris**. Setiap baris dokumen menyimpan kode pajaknya, dasar pengenaan pajak
(DPP) dan pajaknya; total dokumen adalah jumlah baris. PPN 12 % dengan DPP 11/12 dari harga
(PMK 131/2024, kode transaksi Coretax 04) adalah satu **kode pajak**, bukan angka yang tertanam di
program. Kode bawaannya bernama "VAT 12% (burden 11%, base 11/12)".

### Langkah

Memeriksa kode pajak:

1. Buka **Perusahaan**, lalu **Pajak** (daftar kode pajak).
2. Setiap kode memuat **Jenis pajak**, **Tarif (%)**, DPP sebagai **Pembilang** dan **Penyebut**,
   **Akun pajak penjualan**, **Akun pajak pembelian** dan **Kode pajak bawaan**.

Mengekspor faktur pajak ke Coretax:

1. Buka **Pajak**, lalu **e-Faktur CTAS**.
2. Atur penyaring: **Pajak**, **Bulan**, **Tahun**, **Dari tanggal**, **Sampai tanggal**,
   **Cabang**, **Dokumen** (**Faktur pajak** untuk pembeli ber-NPWP, **Digunggung** bila pembeli
   tanpa NPWP) dan **Status** (**Draf**, **Diekspor**, **Bernomor**).
3. Baca kolom **Info**: di sana tertulis apa yang akan terjadi pada berkas, misalnya pembeli tanpa
   NPWP atau barang tanpa kode barang.
4. Centang faktur yang akan dilaporkan, lalu klik **Ekspor yang dipilih**. Berkas XML untuk impor
   massal Coretax terunduh. Ekspor terdahulu dapat diunduh lagi dari **Ekspor sebelumnya**.
5. Setelah Coretax memberi nomor seri, klik **Tempel nomor seri** dan tempel daftar dengan format
   satu per baris: nomor faktur, lalu nomor seri.

Mengirim faktur pajak ke pelanggan:

1. Buka **Email Faktur Pajak**.
2. Klik **Unggah PDF Coretax** dan unggah PDF dari Coretax sekaligus. Sistem mencocokkan setiap PDF
   dengan fakturnya lewat nomor seri di nama atau isi berkas. Berkas yang tidak cocok dilaporkan dan
   dapat dilampirkan tangan dengan **Lampirkan PDF**.
3. Klik **Kirim**, atau **Kirim yang dipilih** untuk banyak faktur. Email berisi PDF Coretax dan
   faktur perusahaan, dikirim ke alamat faktur pajak pelanggan atau, bila kosong, email pelanggan.

SPT Masa PPN:

1. Buka **Laporan**, lalu **SPT PPN / PPNBM**, dan atur periodenya.
2. Klik **Simpan SPT** untuk menyimpan ringkasan periode itu sebagai catatan bernomor. Ringkasan
   yang tersimpan dapat dibuka di **SPT tersimpan**.

### Layar

![Gambar: e-Faktur CTAS dengan penyaring masa pajak dan daftar faktur](img/coretax.jpg)

### Aturan & penolakan

- Faktur yang sudah bernomor seri dikunci sebagai sudah dilaporkan. Untuk koreksi, klik **Hapus
  nomor seri** di e-Faktur CTAS; nomor lama tetap tersimpan di log aktivitas.
- Faktur yang diekspor lebih dari sekali tampil sebagai pembetulan.
- Format CSV lama tetap tersedia di **e-Faktur Legacy** untuk mengulang pelaporan lama.
- Faktur yang sudah dikirim dengan nomor serinya hanya dikirim lagi lewat **Kirim ulang**. Setiap
  pengiriman dan hasilnya (terkirim, gagal, dilewati) tercatat dan tampil pada faktur.
- Integrasi langsung dengan API Coretax tidak termasuk versi ini; pertukaran data selalu lewat
  berkas.
- Setiap perubahan logika pajak dikonfirmasi lebih dulu dengan akuntan.

## UC 17.7 — Membaca laporan

| | |
|---|---|
| **Aktor** | Keuangan, Pemilik |
| **Pemicu** | Tutup bulan, rapat pemilik, pemeriksaan piutang dan utang |
| **Prasyarat** | Tidak ada |
| **Hasil** | Laporan dihitung saat dibuka dan dapat diekspor ke Excel |

### Langkah

1. Buka **Laporan**, lalu **Daftar Laporan**.
2. Pilih laporan dari kelompoknya.
3. Isi penyaring: periode (**Dari**, **Sampai**), **Cabang**, dan penyaring khusus laporan itu.
4. Baca laporan. Klik **Ekspor ke Excel** bila perlu menyimpannya.

| Kelompok | Laporan |
|---|---|
| Penjualan | Rincian Piutang Pelanggan, Pesanan Penjualan Terbuka, Umur Piutang, Penjualan per Pelanggan, Penjualan per Barang, Penjualan per Penjual |
| Pembelian | Pesanan Pembelian Terbuka, Umur Utang, Pembelian per Barang, Pembelian per Pemasok, Rincian Utang Pemasok |
| Persediaan | Nilai Persediaan per Gudang, Kartu Stok |
| Kas & Bank | Mutasi Kas & Bank |
| Aset Tetap | Jadwal Penyusutan |
| Keuangan | Neraca, Laporan Arus Kas, Buku Besar, Laporan Laba Rugi, Laporan Perubahan Ekuitas, Neraca Saldo |

Beberapa laporan yang paling sering dipakai:

- **Neraca**: aset, kewajiban dan ekuitas pada akhir periode. Laba tahun-tahun fiskal sebelumnya
  tampil sebagai laba ditahan, dan laba tahun fiskal berjalan sebagai **Laba bersih tahun
  berjalan**.
- **Laporan Laba Rugi**: pendapatan, harga pokok penjualan, beban dan laba bersih periode, per
  cabang bila diminta.
- **Buku Besar**: setiap posting setiap akun dalam periode, dengan saldo berjalan. Untuk satu akun
  saja, pakai **Histori Akun** di grup Buku Besar.
- **Umur Piutang** dan **Umur Utang**: saldo terbuka per pelanggan atau pemasok menurut umurnya,
  dalam kelompok yang diatur di Preferensi (mula-mula: belum jatuh tempo, 1–30, 31–60, 61–90 dan
  lebih dari 90 hari). **Umur dihitung dari** dapat diubah per laporan.

### Layar

![Gambar: Daftar Laporan, katalog laporan per kelompok](img/katalog-laporan.jpg)

![Gambar: Neraca per akhir periode](img/neraca.jpg)

### Aturan & penolakan

- Tidak ada angka laporan yang disimpan. Semua dihitung dari jurnal dan buku stok setiap kali
  laporan dibuka.
- Piutang pelanggan di semua laporan menua sejak hari barangnya diterima pelanggan (tanggal surat
  jalan), bukan sejak tanggal faktur. Barang yang keluar bersama fakturnya menua sejak tanggal faktur.
- Pengguna yang dibatasi cabang hanya menjalankan laporan untuk salah satu cabangnya, tidak untuk
  semua cabang.
- Tombol **Ekspor ke Excel** hanya tampil bagi pengguna dengan hak khusus **Ekspor daftar dan
  laporan**.

## UC 17.8 — Menggaji karyawan

| | |
|---|---|
| **Aktor** | Keuangan |
| **Pemicu** | Akhir bulan, atau karyawan baru masuk, pindah atau keluar |
| **Prasyarat** | Modul penggajian menyala (Preferensi → Fitur); akun gaji di Preferensi → Akun sudah benar |
| **Hasil** | Gaji, BPJS dan PPh Pasal 21 sebulan tercatat sebagai jurnal, dibayar dari Kas & Bank, dan bukti potongnya siap diekspor ke Coretax |

### Langkah

Data karyawan (sekali, lalu bila berubah):

1. Buka **Perusahaan**, lalu **Karyawan**, dan buat atau buka karyawan.
2. Isi **Data pribadi** (nama, **Nomor KTP (NIK)**, kontak) dan **Kepegawaian** (**ID karyawan**,
   jabatan, **Tanggal masuk**, cabang). **Tanggal keluar** menghentikan penggajian sesudah bulan
   itu, dan pada bulan itu pajak setahun dihitung.
3. Tab **PPh**: nyalakan **Potong PPh Pasal 21**, lalu isi **NPWP**, **Status kepegawaian** dan
   **Status penghasilan tidak kena pajak (PTKP)**. Untuk karyawan yang masuk di tengah tahun dari
   pemberi kerja lain, isi penghasilan neto dan pajak yang sudah dipotong di sana.
4. Tab **Gaji bulanan**: tambahkan komponen yang **Dibayar setiap bulan** dengan jumlahnya, dan
   pilih kepesertaan BPJS Kesehatan, BPJS Ketenagakerjaan dan Jaminan Pensiun serta tarif JKK.
5. Tab **Rekening gaji**: bank, nomor rekening dan nama pemilik rekening. Simpan.

Komponen gaji: **Perusahaan** → **Gaji/Tunjangan** memuat komponen (gaji pokok, lembur, THR, BPJS
yang dibayar perusahaan) dengan jenis dan akun bebannya.

Penggajian bulanan:

1. Buka **Buku Besar**, lalu **Pencatatan Gaji**, dan klik buat baru.
2. Pilih **Jenis pembayaran** **Bulanan**, **Bulan periode** dan **Tahun periode**, lalu isi
   **Tanggal** dan **Jatuh tempo**.
3. Di tab **Karyawan**, klik **Hitung penggajian** dan konfirmasi. Sistem mengisi baris setiap
   karyawan aktif dari tab **Gaji bulanan**-nya, menambahkan BPJS, dan menghitung PPh Pasal 21.
   Baris tetap bisa diubah; sesudah mengubah, klik **Hitung ulang pajak**. Untuk pembayaran
   **Non-bulanan** (misalnya THR), klik **Ambil semua karyawan aktif** dan isi jumlahnya sendiri.
4. Periksa **Neto yang dibayar**, lalu simpan. Jurnalnya: beban gaji dan BPJS di debit, utang gaji,
   utang PPh dan utang BPJS di kredit.
5. Untuk membayar, klik **Bayar** di baris pencatatan pada daftar. Pembayaran Kas & Bank terbuka
   dengan satu baris yang melunasi sisa gaji; pilih kas atau bank, lalu simpan.

Bukti potong:

1. Buka **Laporan**, lalu **SPT PPh Ps.21**. Pilih **Bulan** dan **Tahun**; daftar menampilkan bruto,
   kategori TER, tarif dan PPh setiap karyawan. Klik **Ekspor bukti potong bulanan (Coretax XML)**
   untuk berkas yang diimpor ke Coretax.
2. Setelah Desember, atau setelah karyawan keluar, buka **Bukti Potong PPh Ps.21**, pilih **Tahun**,
   lalu **Cetak A1** per karyawan atau **Ekspor bukti potong A1 (Coretax XML)**. **Ekspor
   sebelumnya** menyimpan setiap berkas yang pernah dibuat.

### Layar

![Gambar: Karyawan, tab Gaji bulanan dengan komponen dan kepesertaan BPJS](img/karyawan-gaji.jpg)

![Gambar: Pencatatan Gaji November sesudah Hitung penggajian, dengan PPh Pasal 21 per karyawan](img/pencatatan-gaji.jpg)

### Aturan & penolakan

- Januari sampai November memotong tarif efektif bulanan (TER, PMK 168/2023) sesuai kategori PTKP
  dari bruto sebulan. Desember, atau bulan karyawan keluar, menghitung pajak setahun dengan tarif
  Pasal 17 dan memotong selisihnya.
- Sistem tidak menambah 20 % untuk karyawan tanpa NPWP. Sejak 2024 NIK penduduk berlaku sebagai
  NPWP; aturan ini menunggu konfirmasi akuntan.
- NIK, NPWP dan nomor rekening karyawan disimpan terenkripsi. Ekspor data pribadi karyawan butuh hak
  khusus **Ekspor daftar dan laporan**.
- Pencatatan gaji adalah dokumen: penguncian bulan yang ditutup berlaku, dan pencatatan yang sudah
  dibayar tidak dapat diubah atau dihapus sebelum pembayarannya dihapus.
- Karyawan yang terhubung dengan login Sales tetap menjadi penjual. Aktif atau tidaknya mengikuti
  login itu.
