# 14. Klaim dua kunci

Uang dan barang di Central bergerak dengan dua kunci. Orang pertama, biasanya sales atau marketing
pelanggan, **mengajukan** klaim: pelanggan sudah membayar, sales mengeluarkan biaya, atau barang
kembali. Orang kedua yang berbeda **memverifikasi** klaim itu, dan baru saat itulah dokumen yang
memindahkan uang atau stok dibuat, atas nama pemverifikasi.

![Dua kunci: yang mengajukan tidak pernah memverifikasi](diagrams/dua-kunci.svg)

| Klaim | Layar | Yang mengajukan | Yang memverifikasi | Dokumen yang dibuat |
|---|---|---|---|---|
| Pelunasan piutang | **Penjualan → Klaim Pelunasan** | Kursi sales atau marketing pelanggan, atau Owner | Keuangan | **Penerimaan Penjualan** |
| Biaya sales | **Kas & Bank → Klaim Biaya** | Anggota grup Sales | Keuangan | **Pembayaran** kas/bank |
| Retur | **Penjualan → Klaim Retur** | Kursi sales pelanggan, Owner, atau pembeli dari portal (bab 18) | Pembelian | **Retur Penjualan** |

Semua klaim punya tiga status: **Menunggu verifikasi**, lalu **Terverifikasi** atau **Ditolak**.
Keduanya final. Klaim tidak bernomor; klaim dikenali dari nomor urutnya (misalnya **Klaim pelunasan
#12**) dan dari dokumen yang dihasilkannya.

> **Aturan** — Yang mengajukan klaim tidak pernah memverifikasinya: dua kunci, dua orang. Aturan ini
> berlaku juga untuk Owner. Pemverifikasi harus memegang hak Ubah pada layar klaim itu; hak Buat saja
> hanya cukup untuk mengajukan.

Ketentuan yang sama untuk ketiga klaim:

- Daftar klaim dibatasi cabang Anda. Sales dan Marketing hanya melihat klaim pelanggan timnya;
  seorang sales hanya melihat klaim biayanya sendiri.
- Filter **Status** di daftar klaim terpasang ke **Menunggu verifikasi**; ubah filternya untuk
  melihat klaim yang sudah diputuskan.
- Penolakan wajib disertai catatan di **Alasan** (**Penolakan perlu catatan.**).
- Pengajuan, verifikasi dan penolakan tercatat di Log Aktifitas.
- Sistem tidak mengirim pemberitahuan saat klaim diajukan. Pemverifikasi memantau daftar klaim
  dengan filter **Menunggu verifikasi**.

## UC 14.1 — Klaim pelunasan piutang

| | |
|---|---|
| **Aktor** | Pengaju: kursi sales atau marketing pelanggan, atau Owner. Pemverifikasi: Keuangan |
| **Pemicu** | Pelanggan menyerahkan pembayaran kepada sales atau marketing, atau mengabarkan sudah membayar |
| **Prasyarat** | Faktur sudah disetujui dan masih bersisa; belum ada klaim lain yang menunggu verifikasi untuk faktur itu |
| **Hasil** | Klaim **Terverifikasi** dan **Penerimaan Penjualan** dibuat atas nama Keuangan, yang melunasi faktur sebesar jumlah klaim; atau klaim **Ditolak** dengan alasan |

### Langkah: mengajukan

1. Buka **Penjualan → Klaim Pelunasan**, klik **Ajukan pelunasan**. Dari **Penagihan** (Bab 15), tombol
   **Ajukan pelunasan** pada baris faktur membuka formulir yang sama dengan faktur dan sisanya terisi.
2. Pilih **Pelanggan**. Hanya pelanggan tim Anda yang ditawarkan (Owner: semua pelanggan aktif).
3. Pilih **Faktur**. Hanya faktur yang disetujui dan masih bersisa yang ditawarkan.
4. Isi **Jumlah diterima**. Petunjuk di bawahnya menyebut **Sisa** faktur.
5. Isi **Cara uang diserahkan**: di mana, kapan, dan bagaimana. Misalnya transfer tanggal berapa ke
   rekening mana, tunai diterima siapa, atau giro dengan nomornya.
6. Klik **Buat**. Sistem menampilkan **Klaim diajukan; Keuangan akan memverifikasinya.**

Contoh: Budi Santoso, sales Acme Trading, menerima kabar transfer untuk `INV-PST-2611-0001` dan
mengajukan klaim pelunasan. Rina Kartika dari Keuangan mencocokkannya dengan mutasi bank lalu
memverifikasinya.

### Langkah: memverifikasi

1. Buka **Penjualan → Klaim Pelunasan**, klik **Buka klaim** di baris klaimnya. Halaman klaim memuat
   status, pelanggan, faktur, **Sisa saat ini**, **Jumlah diterima**, **Diajukan oleh** dan **Cara
   uang diserahkan**.
2. Cocokkan dengan rekening koran atau kas.
3. Klik **Verifikasi dan catat penerimaan**. Jendela menyebut **… untuk INV-…, atas nama Anda.**
4. Pilih **Uang masuk ke** (akun kas atau bank), isi **Tanggal penerimaan** (bawaan hari ini) dan
   **Catatan** bila perlu.
5. Konfirmasi. Sistem menampilkan **Penerimaan CB-… dicatat** dan membuka penerimaan itu.

Bila uangnya tidak ada atau keterangannya salah, klik **Tolak** dan tulis **Alasan**. Klaim yang
ditolak tidak memindahkan uang; pengaju bisa mengajukan klaim baru.

![Gambar: Halaman klaim pelunasan dengan tombol verifikasi](img/klaim-pelunasan.jpg)

### Penerimaan yang dibuat

Penerimaan dibuat dari seri voucher kas/bank dengan kode cabang faktur, tercatat atas nama
pemverifikasi, dengan satu baris yang melunasi faktur sebesar jumlah klaim. Metodenya **Tunai** bila
nama akun yang dipilih memuat kata "kas" atau "cash", selain itu **Transfer bank**. Penerimaan
diposting seperti penerimaan biasa: kunci periode berlaku, pembayaran dialokasikan, dan faktur menjadi
**Dibayar sebagian** atau **Lunas** oleh alokasi itu (UC 13.7).

### Aturan & penolakan

- Hanya kursi tim atau Owner yang mengajukan: **Hanya sales atau marketing …, atau administrator,
  yang mengajukan klaim untuk pelanggan ini.**
- Faktur belum disetujui: **… belum disetujui; belum ada yang dapat dibuat darinya.**
- Faktur tanpa sisa: **… tidak punya sisa yang perlu dilunasi.**
- Jumlah di luar batas: **Jumlah harus antara 1 dan sisa ….**
- Cara penyerahan kosong: **Sebutkan di mana, kapan, dan bagaimana uang diserahkan.**
- Satu klaim menunggu per faktur: **… sudah punya klaim yang menunggu verifikasi.**
- Saat verifikasi, sisa faktur diperiksa lagi. Bila sisanya kini lebih kecil dari klaim (misalnya
  pembayaran lain sudah dicatat): **Sisa … kini di bawah klaim; tim mengajukan klaim baru.**
- Pengaju yang mencoba memverifikasi: **Yang mengajukan klaim tidak pernah memverifikasinya: dua
  kunci, dua orang.** Tombol verifikasi pun tidak tampil baginya; halaman klaim menulis **Keuangan
  memverifikasi klaim ini; yang mengajukan tidak pernah memverifikasinya.**

## UC 14.2 — Klaim biaya sales

| | |
|---|---|
| **Aktor** | Pengaju: anggota grup Sales. Pemverifikasi: Keuangan |
| **Pemicu** | Sales mengeluarkan uang di jalan atau untuk salah satu pelanggannya (bensin, tol, parkir, ongkos kirim) |
| **Prasyarat** | Pengeluaran sudah terjadi (tanggal tidak di masa depan); kuitansi disimpan untuk Keuangan |
| **Hasil** | Klaim **Terverifikasi** dan **Pembayaran** kas/bank dibuat atas nama Keuangan, hari ini, pada akun beban yang dipilih; atau klaim **Ditolak** |

### Langkah: mengajukan

1. Buka **Kas & Bank → Klaim Biaya**, klik **Ajukan biaya**.
2. Isi tanggal pengeluaran (tidak boleh setelah hari ini) dan **Nilai**.
3. Di **Untuk pelanggan**, pilih pelanggan bila biaya itu untuk pelanggan Anda. Biarkan kosong
   (**Tidak ada: biaya jalan**) untuk biaya jalan umum.
4. Isi **Dipakai untuk**: apa, di mana, dan untuk siapa. Kuitansinya tetap Anda simpan untuk Keuangan.
5. Klik **Buat**.

### Langkah: memverifikasi

1. Buka **Kas & Bank → Klaim Biaya**, klik **Buka klaim** di baris klaimnya.
2. Periksa kuitansinya.
3. Klik **Verifikasi dan bayar**. Jendela menyebut **… kepada …, sebagai pembayaran kas atas nama Anda,
   hari ini.**
4. Pilih **Akun beban** (bawaan akun 6300 Freight Out; ganti bila perlu) dan **Dibayar dari** (akun kas
   atau bank). Isi **Catatan** bila perlu.
5. Konfirmasi. Sistem menampilkan **Pembayaran CB-… dicatat** dan membuka pembayaran itu.

Bila biaya tidak wajar atau tanpa bukti, klik **Tolak** dan tulis **Alasan**.

![Gambar: Daftar klaim biaya sales](img/klaim-biaya.jpg)

### Pembayaran yang dibuat

Pembayaran bertanggal hari verifikasi, bernomor dari seri voucher kas/bank dengan kode cabang klaim,
penerimanya nama sales, dengan satu baris di akun beban terpilih sebesar nilai klaim. Catatannya
memuat keterangan klaim dan nama pelanggan bila ada. Pembayaran langsung disetujui saat disimpan,
kecuali perusahaan menetapkan penyetuju untuk pembayaran di **Penyetuju Transaksi**.

### Aturan & penolakan

- Hanya anggota grup Sales: **Hanya anggota grup Sales yang mengajukan klaim biaya.** Marketing tidak
  mengajukan klaim biaya.
- Pelanggan harus pelanggan sales itu sendiri: **… bukan pelanggan Anda.**
- **Jumlah harus di atas nol.**, **Tanggal tidak boleh di masa depan.**, dan keterangan wajib diisi:
  **Sebutkan uangnya dipakai untuk apa.**
- Sales hanya melihat klaim biayanya sendiri.

## UC 14.3 — Klaim retur

| | |
|---|---|
| **Aktor** | Pengaju: kursi sales pelanggan, Owner, atau pembeli dari portal (UC 18.7). Pemverifikasi: Pembelian (pemegang hak Ubah pada **Klaim Retur**) |
| **Pemicu** | Pelanggan mengembalikan barang dari sebuah faktur |
| **Prasyarat** | Faktur sudah disetujui; kuantitas yang kembali tidak melebihi sisa yang boleh kembali; untuk baris rusak, cabang punya Gudang Rusak |
| **Hasil** | Klaim **Terverifikasi** dan **Retur Penjualan** dibuat atas nama Pembelian: stok masuk, pelanggan mendapat kredit penuh; atau klaim **Ditolak** dan stok tidak berubah |

### Langkah: mengajukan

1. Buka **Penjualan → Klaim Retur**, klik **Ajukan retur**.
2. Pilih **Pelanggan** (hanya pelanggan yang Anda pegang sebagai kursi sales) dan **Faktur**.
3. Periksa **Kembali ke gudang**. Isinya terisi gudang bawaan pelanggan.
4. Isi **Alasan**.
5. Di bagian **Yang kembali**, klik **Tambah baris** untuk setiap barang: pilih **Baris faktur**
   (pilihannya menyebut berapa yang **boleh kembali**), isi **Kuantitas**, dan pilih **Ketentuan**:
   **Baik** atau **Rusak**. Ini usulan Anda; pemverifikasi yang memutuskan.
6. Klik **Buat**.

### Langkah: memverifikasi

1. Buka **Penjualan → Klaim Retur**, klik **Buka klaim** di baris klaimnya.
2. Periksa barang fisiknya bersama gudang.
3. Klik **Verifikasi dan posting retur**. Jendela menyebut **Barang diterima di … dan retur penjualan
   dibuat atas nama Anda.**
4. Isi **Tanggal retur**. Di **Kondisi setiap baris**, tetapkan **Ketentuan** setiap barang: **Baik**
   atau **Rusak**. Isi **Catatan** bila perlu.
5. Konfirmasi. Sistem menampilkan **Retur penjualan SR-… diposting** dan membuka retur itu.

Contoh: Budi Santoso mengajukan retur SV-5001 Kampas rem depan Brio dari faktur Acme Trading dan
menandainya **Rusak**. Agus Pratama dari Pembelian memeriksa barangnya, membenarkan kondisinya, dan
memverifikasi. Barang masuk ke Gudang Rusak cabang Jakarta, dan Acme Trading mendapat kredit penuh.

![Gambar: Halaman klaim retur dengan kondisi setiap baris](img/klaim-retur.jpg)

### Retur yang dibuat

Retur Penjualan bertipe faktur dengan faktur itu sebagai sumber, bernomor di cabang faktur, dibuat
atas nama pemverifikasi. Barisnya disalin dari baris faktur beserta harga, diskon dan kode pajaknya.

- Baris **Baik** masuk ke gudang di **Kembali ke gudang**.
- Baris **Rusak** masuk ke Gudang Rusak cabang faktur, dengan catatan baris "Rusak".
- Pelanggan dikredit penuh untuk semua baris, baik maupun rusak. Kredit itu bisa dipakai lewat
  **Gunakan nota kredit** saat mencatat penerimaan.
- Barang masuk kembali dengan biaya saat barang itu keluar di faktur tersebut, atau dengan harga
  beli terakhir, sesuai Preferensi.

> **Aturan** — Stok baru bergerak saat verifikasi. Klaim yang ditolak tidak mengubah stok maupun
> piutang.

### Barang rusak

Stok di Gudang Rusak tidak pernah dihitung tersedia: tidak untuk portal, tidak untuk cadangan
pesanan, tidak untuk pemecahan pesanan, dan tidak pernah dikirim dari **Pemenuhan**. Layar
**Persediaan → Barang Rusak** memuat isinya, dengan kolom **Kode barang**, **Nama barang**,
**Gudang**, **Stok tersedia**, **Umur (hari)**, **Dari retur**, dan **Nilai** (hanya bagi pemegang hak
**Lihat HPP dan margin barang**). Baris tertua tampil paling atas.

Pembelian menindaklanjuti setiap barang dengan salah satu cara:

1. **Hapus buku**: isi **Jumlah (satuan dasar)**, **Tanggal**, **Akun kerugian** (bawaan 6600
   Damaged Goods Loss, dibuat di bagan akun bila belum ada) dan **Catatan**. Sistem membuat
   **Penyesuaian Persediaan** negatif di Gudang Rusak dan menampilkan **Dihapusbukukan: ADJ-…**.
2. **Kembalikan ke pemasok**: membuka formulir **Retur Pembelian** di tab baru untuk diisi.

![Gambar: Layar Barang Rusak dengan tombol hapus buku](img/barang-rusak.jpg)

### Aturan & penolakan

- Hanya kursi sales pelanggan atau Owner yang mengajukan dari panel staf: **Hanya sales … atau
  administrator yang mengajukan retur untuk pelanggan ini.** Marketing tidak mengajukan klaim retur.
- Pembeli juga mengajukan dari portal (UC 18.7). Klaim itu tercatat atas nama akun **Portal**;
  kolom **Diajukan oleh** menulis **Dari portal: <nama pembeli>**, dan halaman klaim menampilkan foto
  barang yang dikirim pembeli. Fotonya hanya terbuka bagi staf yang berhak melihat **Klaim Retur**.
  Verifikasinya sama: Pembelian, dua kunci.
- Faktur harus disetujui.
- Kuantitas dibatasi: yang difakturkan, dikurangi yang sudah diretur, dikurangi klaim lain yang masih
  menunggu pada baris yang sama: **…: hanya … lagi yang bisa kembali dari ….**
- Alasan wajib: **Sebutkan alasan barang kembali.** Minimal satu baris: **Sebutkan paling tidak satu
  baris yang kembali.**
- Baris rusak tanpa Gudang Rusak aktif: **Tidak ada gudang barang rusak: tambahkan satu (ditandai
  "barang rusak") sebelum memverifikasi retur rusak.**
- Hapus buku tidak boleh melebihi stok di Gudang Rusak dan hanya berlaku untuk gudang barang rusak.
