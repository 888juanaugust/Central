# Lampiran C. Daftar layar

Layar disusun per grup menu dalam urutan menu kiri workspace, dengan Pengaturan di kaki menu (enum `App\Filament\Modul`) dan, di dalam
grup, dalam urutan menu yang sama dengan halaman `docs/standard/`. Nama Indonesia diambil dari
`lang/id/menu.php` (layar base) dan `lang/id.json` (layar Central); nama Inggris adalah nama yang
tampil bila bahasa pengguna English. Tanda bintang (\*) menandai layar milik Central (kunci
`client__…`). Rincian setiap field dan kolom ada di `docs/standard/`.

Kolom Catatan menyebut keadaan di instalasi Central: layar dari modul yang dimatikan (departemen,
proyek) dan layar yang mengikuti preferensi tidak tampil di menu, tetapi tetap ada di
kode. Layanan vendor dari menu standar yang tidak direproduksi (`isReplicated() = false`) tidak
dicantumkan.

## Perusahaan

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| Mata Uang | Currencies | Mata uang dan tabel kursnya | Tersembunyi: Multiple currencies mati, Central satu mata uang |
| Cabang | Branches | Cabang (kode untuk nomor dokumen, koordinat) | |
| Departemen | Departments | Pohon departemen untuk tag dokumen | Modul mati |
| Proyek | Projects | Proyek untuk tag dokumen | Modul mati |
| Pajak | Tax Codes | Kode pajak, tarif dan akunnya; PPN 12 % DPP 11/12 | |
| Syarat Pembayaran | Payment Terms | Termin jatuh tempo dan diskon pembayaran awal | |
| Ekspedisi | Shipping Methods | Ekspedisi pengiriman, dipilih di pesanan dan saat Deliver | |
| FOB | FOB Terms | Syarat FOB | |
| Gaji/Tunjangan | Salary Components | Komponen gaji | |
| Karyawan | Employees | Karyawan, termasuk salesman pada dokumen dan komisi | |
| Transaksi Berulang | Recurring Transactions | Dokumen yang dibuat terjadwal oleh `erp:recurring` | |
| Proses Akhir Bulan | Month-end Process | Menutup bulan berurutan; membuka kembali butuh hak khusus | |
| Kontak | Contacts | Daftar kontak pelanggan dan pemasok | |
| Transaksi Favorit | Memorized Transactions | Template dokumen yang diisi tangan | |
| Kalender | Calendar | Jatuh tempo, giro, transaksi berulang, akhir bulan, dan tanda modul Central | |
| Log Aktifitas | Activity Log | Catatan append-only siapa melakukan apa, dengan revisi dokumen | |
| Situs web\* | Website | Owner menimpa teks situs publik (kontak, tentang, mitra, rencana, FAQ, nilai halaman hukum), dalam dua bahasa, diaudit | |
| Gambar Situs\* | Website Images | Slide promo dan foto galeri beranda, dengan tanggal dan urutan | |
| Tutup Buku Tahunan\* | Year-end Close | Mengunci tahun buku setelah daftar periksanya lengkap; dibuka kembali oleh Owner dengan alasan | |
| Permintaan Otorisasi\* | Authorization Requests | Owner memutuskan penghapusan faktur dan perubahan data kunci pelanggan dan barang yang diminta staf; di atasnya faktur yang menunggu Owner | |
| Perusahaan\* | Companies | Owner membuat perusahaan dengan pembukuan sendiri, mengubah nama, logo dan status aktifnya, dan memilih staf yang boleh masuk | |

## Buku Besar

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| Akun Perkiraan | Chart of Accounts | Pohon akun dan saldo awal | |
| Pencatatan Beban | Expense Accruals | Beban ke akun mana pun dengan pajak dan cabang per baris | |
| Pencatatan Gaji | Payroll Entries | Penggajian per karyawan dan komponen | |
| Jurnal Umum | Journal Vouchers | Jurnal manual yang harus seimbang | |
| Monitor Anggaran | Budget Monitor | Anggaran dibanding realisasi | |
| Transfer Anggaran | Budget Transfers | Memindahkan anggaran antar akun dan bulan | |
| Anggaran | Budgets | Anggaran per akun per bulan | |
| Histori Akun | Account History | Buku besar satu akun dengan saldo berjalan | |
| Log Aktifitas Jurnal | Journal Activity Log | Jejak perubahan jurnal | |

## Kas & Bank

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| Klaim Biaya\* | Expense Claims | Sales mengajukan biaya; Finance (bukan pengaju) memverifikasinya menjadi pembayaran kas | |
| Pembayaran | Payments | Pengeluaran kas dan bank multi-baris, dengan giro | |
| Penerimaan | Receipts | Penerimaan kas dan bank multi-baris, dengan giro | |
| Transfer Bank | Bank Transfers | Pemindahan dana antar rekening kas dan bank | |
| Rekening Koran | Bank Statements | Impor mutasi bank dari CSV atau Excel | |
| Histori Bank | Bank Book | Mutasi satu rekening dengan saldo berjalan | |
| Rekonsiliasi Bank | Bank Reconciliation | Mencocokkan rekening koran dengan buku; baris yang cocok mengunci dokumennya | |

## Penjualan

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| Persetujuan Pesanan\* | Order Approvals | Pesanan menunggu persetujuan dengan kredit dan stok; menyetujui, menolak, dan memecah pesanan lintas gudang | |
| Pantauan Pengiriman\* | Delivery Watch | Pesanan yang diterima lebih dari 30 hari dan nasib barangnya | |
| Klaim Pelunasan\* | Settlement Claims | Tim mengajukan bukti pelunasan faktur; Finance memverifikasinya menjadi penerimaan | |
| Penagihan\* | Collections | Meja penagihan: faktur yang dikejar, kontak dan janji bayar | |
| Klaim Retur\* | Return Claims | Sales mengajukan retur; Purchasing memverifikasinya menjadi retur penjualan, baik atau rusak per baris | |
| Penjualan Saya\* | My Sales | Faktur belum lunas, umur piutang, faktur penjualan dan komisi per faktur dari pelanggan sendiri, untuk Sales dan Marketing | |
| Poin Pelanggan\* | Customer Points | Saldo poin setiap pelanggan, nilainya dan yang segera berakhir; Owner mengatur poin dari sini | Hanya Owner yang melihatnya selama poin mati |
| Penawaran Penjualan | Sales Quotations | Penawaran kepada pelanggan | |
| Pesanan Penjualan | Sales Orders | Pesanan; disetujui oleh kursi marketing, mencadangkan stok | |
| Pengiriman Pesanan | Delivery Orders | Pengiriman (surat jalan, nomor `SJ-`), mengeluarkan stok | |
| Uang Muka Penjualan | Sales Down Payments | Uang muka pelanggan, dipotong di faktur | |
| Faktur Penjualan | Sales Invoices | Faktur, menua sejak pesanannya disetujui | |
| Penerimaan Penjualan | Sales Receipts | Pembayaran pelanggan; satu-satunya jalan menuju status lunas | |
| Retur Penjualan | Sales Returns | Barang kembali dan kredit kepada pelanggan | |
| Tukar Faktur | Invoice Exchanges | Penyerahan faktur untuk penagihan; dicetak sebagai Tanda Terima Faktur | |
| Kategori Pelanggan | Customer Categories | Pengelompokan pelanggan | |
| Kategori Penjualan | Price Categories | Tier harga dan diskon umum tier | |
| Pelanggan | Customers | Pelanggan dengan alamat, kontak, pajak, plafon dan jenisnya | |
| Penyesuaian Harga/Diskon | Price & Discount Adjustments | Penyesuaian harga dan diskon per tier, berlaku sejak tanggal | |
| Komisi Penjual | Salesman Commissions | Aturan dan laporan komisi | |
| Target Penjualan | Sales Targets | Target dan kemajuannya | |
| Check In | Check-ins | Kunjungan sales ke pelanggan | |
| Harga Pelanggan\* | Customer Prices | Harga atau diskon khusus pelanggan, per barang atau umum, dengan patahan kuantitas dan tanggal | |
| Jenis Pelanggan\* | Customer Types | Bengkel, Toko Sparepart, Distributor: tier, termin dan batas umur kredit yang disalin ke pelanggan | |
| Tim Pelanggan\* | Customer Teams | Kursi sales dan marketing setiap pelanggan, ditetapkan Owner, diaudit | |
| Akun Pembeli\* | Buyer Accounts | Mengundang, menonaktifkan dan mengaktifkan login portal pembeli | |

## Pembelian

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| Pesanan Pembelian | Purchase Orders | Pesanan kepada pemasok | |
| Penerimaan Barang | Goods Receipts | Barang masuk dari pesanan pembelian | |
| Uang Muka Pembelian | Purchase Down Payments | Uang muka kepada pemasok | |
| Faktur Pembelian | Purchase Invoices | Tagihan pemasok, termasuk biaya yang dibebankan ke barang | |
| Pembayaran Pembelian | Purchase Payments | Pembayaran tagihan pemasok | |
| Retur Pembelian | Purchase Returns | Barang dikembalikan ke pemasok | |
| Klaim Pemasok | Vendor Claims | Barang terutang antara perusahaan dan pemasok | |
| Harga Pemasok | Vendor Prices | Harga beli bawaan per pemasok dan barang | |
| Kategori Pemasok | Vendor Categories | Pengelompokan pemasok | |
| Pemasok | Vendors | Pemasok dengan termin, pajak, rekening dan kontak | |
| Perintah Pembayaran | Payment Orders | Instruksi ke bank untuk membayar beberapa tagihan | |
| Transfer Pemasok | Vendor Transfers | Membayar banyak pemasok dalam satu dokumen | |

## Persediaan

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| Pemenuhan\* | Fulfilment | Antrean gudang: pesanan disetujui yang barangnya dipegang gudang ini, daftar ambil, Deliver | |
| Lembar Hitung\* | Count Sheets | Hitung stok terjadwal (harian dan semester); gudang menghitung, Purchasing menyetujui | |
| Barang Rusak\* | Damaged Goods | Isi Gudang Rusak per cabang, dengan umur dan retur asalnya; dihapusbukukan dari sini | |
| Permintaan Barang | Purchase Requisitions | Permintaan pembelian internal | |
| Pemindahan Barang | Item Transfers | Pemindahan antar gudang dengan tahap dalam perjalanan | |
| Penyesuaian Persediaan | Inventory Adjustments | Penyesuaian kuantitas atau nilai, dan stok awal | |
| Perintah Stok Opname | Stock Opname Orders | Perintah hitung manual per gudang | |
| Hasil Stok Opname | Stock Opname Results | Hasil hitung dan selisihnya, disetujui orang lain | |
| Barang & Jasa | Items & Services | Barang dengan satuan, harga, akun, kode pajak dan stok minimum | |
| Gudang | Warehouses | Gudang per cabang, termasuk penanda gudang barang rusak | |
| Satuan Barang | Units | Satuan dan konversinya | |
| Kategori Barang | Item Categories | Kategori barang; di Central: HYDRAULIC PART, SUSPENSION PART, ELECTRIC PART, BEARING PART | |
| Merek Barang | Item Brands | Merek yang dijual | |
| Pemenuhan Pesanan | Order Fulfilment | Yang dipesan dan belum dikirim, dan yang perlu dipesan | |
| Barang per Gudang | Stock by Warehouse | Kuantitas dan nilai per barang per gudang | |
| Barang Stok Minimum | Minimum Stock | Barang di bawah minimum dan jumlah yang perlu dipesan | |
| Daftar Harga\* | Price List | Impor, pratinjau selisih, rem pengaman, publikasi versi, ekspor | |
| Umur Stok\* | Stock Age | Umur stok di tangan per lapisan penerimaan, dalam ember umur | |
| Akun Gudang\* | Warehouse Accounts | Mengikat satu akun Warehouse ke satu gudang | |

## Aset Tetap

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| Aset Tetap | Fixed Assets | Aset, metode dan umur penyusutannya | |
| Kategori Aset | Asset Categories | Kategori dengan akun dan metode | |
| Kategori Aset Tetap Pajak | Fiscal Asset Categories | Golongan fiskal dan tarifnya | |
| Perubahan Aset Tetap | Asset Changes | Revaluasi atau penambahan biaya | |
| Disposisi Aset Tetap | Asset Disposals | Pelepasan aset dengan laba atau rugi | |
| Pindah Aset | Asset Transfers | Pemindahan antar lokasi dan cabang | |
| Aset per Lokasi | Assets by Location | Daftar aset menurut lokasinya | |

## Pajak

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| e-Faktur CTAS | e-Tax Invoice Export | Ekspor faktur pajak keluaran ke XML impor massal Coretax; nomor seri ditempel kembali | |
| Email Faktur Pajak | Email Tax Invoice | Mengirim PDF Coretax dan faktur perusahaan ke pelanggan, dengan log append-only | |
| e-Faktur Legacy | Legacy e-Tax Export | Format CSV lama untuk mereproduksi pelaporan terdahulu | |

## Laporan

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| Analisis Produk\* | Product Analytics | Paling laku, paling jarang diambil, tidak pernah terjual, stok tertua, paling banyak diretur, perputaran | |
| Laporan Penjualan\* | Sales Report | Grafik penjualan per bulan, barang terlaris, per merek dan per kategori, masing-masing dengan tabelnya; Sales dan Marketing melihat pelanggannya sendiri | |
| Daftar Laporan | Report Catalogue | Katalog laporan (neraca, laba rugi, buku besar, umur piutang dan utang, laporan per penjual, laporan pembelian, dan lainnya), dihitung saat dibuka, ekspor Excel | |
| SPT PPN / PPNBM | VAT Return | Rekap pajak keluaran dan masukan per masa | |
| SPT PPh Ps.21 | Income Tax Art. 21 Return | Penggajian sebulan dan ekspor BPMP | |
| Bukti Potong PPh Ps.21 | Withholding Slips | Bukti potong A1 per karyawan | |

## Pengaturan

| Layar | Nama Inggris | Fungsi | Catatan |
|---|---|---|---|
| Preferensi | Preferences | Identitas perusahaan, fitur, akun bawaan, aturan bisnis, pembatasan, bahasa dan format | |
| Akses Grup | Access Groups | Lima hak per layar dan hak khusus setiap grup | |
| Pengguna | Users | Login staf, grup, cabang dan gudangnya; dinonaktifkan, tidak dihapus | |
| Penomoran | Numbering | Pola nomor dokumen per jenis, termasuk token cabang | |
| Desain Cetakan | Print Layouts | Layout cetak per jenis dokumen, termasuk template Surat Jalan dan Surat Pengantar | |
| Penyetuju Transaksi | Transaction Approvers | Aturan persetujuan per jenis dokumen | |
| Operasi\* | Operations | Kesehatan server, cadangan, temuan integritas, kartu keamanan | |
| Kesiapan Peluncuran\* | Launch Readiness | Pemeriksaan otomatis dan pernyataan sebelum dipakai sungguhan | |

## Portal pembeli

Portal (`/portal`) adalah panel tersendiri dan tidak memakai kunci layar atau grup akses; setiap
pembeli hanya melihat datanya sendiri.

| Halaman | Fungsi |
|---|---|
| Beranda | Pesan ulang pesanan terakhir dengan kuantitas yang bisa diubah, faktur terbuka dengan jatuh tempo, pesanan terakhir; saldo poin selama poin aktif |
| Katalog | Barang yang dijual dengan harga pembeli dan lencana ketersediaan, tanpa angka stok |
| Keranjang | Baris dalam satuan barang, estimasi harga hari ini dan sisa plafon; checkout menjadi pesanan menunggu persetujuan |
| Pesanan | Pesanan pembeli, dengan PDF pesanan dan surat jalan; **Tukar poin** selama pesanan menunggu persetujuan |
| Faktur | Faktur pembeli, dengan PDF faktur dan **Ajukan klaim** selama batas hari klaim; poin yang membayarnya |
| Poin | Saldo, nilai, riwayat dan cara kerja poin; hanya tampil selama poin aktif |
| Klaim | Klaim retur atas faktur pelanggan pembeli, dengan status dan catatan keputusan |
| Profil | Nama, telepon, email, bahasa dan kata sandi |

Strip kredit (sisa plafon, utang, pesanan berjalan, spanduk pembekuan) tampil di atas setiap
halaman portal.
