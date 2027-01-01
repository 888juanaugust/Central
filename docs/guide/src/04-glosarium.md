# 4. Glosarium

Istilah yang dipakai di Central dan di buku ini, urut abjad. Padanan Inggris ditulis bila
membantu, misalnya bila Anda memakai panel dalam bahasa Inggris.

| Istilah | Padanan Inggris | Arti |
|---|---|---|
| Akseptasi | Acceptance | Hari barang diterima pelanggan: tanggal surat jalan (atau tanggal faktur bila barang keluar bersama faktur). Umur piutang dan jatuh tempo faktur dihitung sejak hari ini |
| Akun gudang | Warehouse account | Akun anggota grup Gudang yang diikat ke tepat satu gudang. Satu gudang hanya punya satu akun gudang aktif |
| Akun pembeli | Buyer account | Akun pelanggan untuk masuk ke portal pembeli, dibuat dan diundang dari layar Akun Pembeli. Terpisah dari akun staf |
| Alokasi pembayaran | Payment allocation | Bagian dari sebuah penerimaan yang melunasi faktur tertentu. Faktur lunas bila alokasinya mencapai total |
| Beku kredit | Credit freeze | Keadaan pelanggan yang punya faktur belum lunas lebih dari 150 hari sejak akseptasi: pesanan baru tidak disetujui dan checkout portal ditolak sampai faktur itu lunas |
| Cabang | Branch | Penanda pada dokumen dan jurnal di dalam satu pembukuan. Kodenya ikut di nomor dokumen, misalnya PST dan SBY |
| Coretax | Coretax | Sistem administrasi pajak Direktorat Jenderal Pajak. Central membuat berkas XML faktur pajak untuk diimpor ke Coretax; unggahnya dilakukan orang, bukan sistem |
| Daftar siapkan | Pick list | Daftar barang yang dipesan untuk satu pesanan di satu gudang, dipakai Gudang untuk menyiapkan barang |
| Dus, karton (CTN) | Carton | Satuan kemasan. Isinya per barang diatur sebagai rasio terhadap satuan dasar, misalnya 1 CTN berisi 12 PCS |
| Faktur pajak | Tax invoice | Faktur PPN untuk pembeli. PPN 12 % dengan dasar pengenaan 11/12 dari harga adalah satu kode pajak, dihitung per baris |
| Faktur penjualan | Sales invoice | Tagihan kepada pelanggan, biasanya dibuat dari pengiriman. Nomornya memuat kode cabang, misalnya INV-PST-2611-0001 |
| Giro | Giro, cheque | Bilyet giro yang diterima atau diberikan. Giro tercatat di akun giro sampai cair atau ditolak bank |
| Gudang | Warehouse | Tempat stok disimpan. Setiap gudang milik satu cabang; stok dan harga pokok dihitung per gudang |
| Gudang rusak | Damaged-goods warehouse | Gudang khusus barang retur yang rusak, satu per cabang (Gudang Rusak). Stoknya tidak pernah dijual dan tidak dihitung tersedia |
| HPP | Cost of goods sold | Harga pokok penjualan. Dihitung dengan rata-rata bergerak per barang per gudang. Hanya terlihat oleh pemegang hak Lihat HPP dan margin barang |
| Jatuh tempo | Due date | Hari faktur harus dibayar: syarat pembayaran dihitung dari hari akseptasi. Syarat bawaan Net 30 |
| Jenis pelanggan | Customer type | Bengkel, Toko Sparepart atau Distributor, beserta syarat dagangnya: tingkat harga, syarat pembayaran dan batas umur piutang |
| Kategori penjualan | Price category | Tingkat harga pelanggan. Aturan harga dan diskon menyeluruhnya menjadi promo tingkat itu |
| Klaim | Claim | Pernyataan yang diajukan satu orang dan diverifikasi orang lain: Klaim Pelunasan, Klaim Biaya, Klaim Retur |
| KODE | Item code, SKU | Kode barang, kunci di daftar harga. Sama dengan Kode barang di layar Barang & Jasa |
| Kursi sales, kursi marketing | Sales seat, marketing seat | Dua posisi dalam tim pelanggan. Kursi marketing menyetujui pesanan pelanggan itu |
| Lembar hitung | Count sheet | Lembar stok opname yang disusun otomatis: harian untuk barang yang keluar hari itu, dan semesteran (1 Januari dan 1 Juli) untuk semua barang |
| Log Aktifitas | Activity log | Catatan permanen siapa melakukan apa dan kapan, dengan isi dokumen sebelum dan sesudah perubahan |
| NITKU | Business location ID | Nomor Identitas Tempat Kegiatan Usaha; identitas pajak per lokasi usaha, diisi pada cabang dan pelanggan |
| NPWP | Tax ID | Nomor Pokok Wajib Pajak |
| Opname | Stock count | Penghitungan fisik stok. Selisihnya dibukukan sebagai penyesuaian setelah disetujui orang selain penghitung |
| Pantauan pengiriman | Delivery watch | Laporan pesanan yang 30 hari setelah disetujui barangnya belum semua keluar |
| Pelunasan | Settlement | Pembayaran yang melunasi faktur. Klaim pelunasan adalah pernyataan tim pelanggan bahwa pelanggan sudah membayar, yang diverifikasi Keuangan |
| Pemenuhan | Fulfilment | Antrean pesanan yang sudah disetujui dan menunggu dikirim dari sebuah gudang |
| Pemisahan tugas | Segregation of duties | Aturan bahwa penginput atau pengubah terakhir sebuah dokumen tidak menyetujuinya |
| Penagihan | Collections | Daftar faktur belum lunas yang perlu dikejar, dengan catatan kontak dan janji bayar |
| Periode | Period | Satu bulan buku. Bulan yang ditutup menolak dokumen baru, perubahan dan penghapusan bertanggal di dalamnya |
| Poin pelanggan | Customer points | Poin yang didapat pelanggan dari faktur yang lunas tepat waktu dan ditukar dengan potongan atas pesanan berikutnya. Satu saldo untuk semua perusahaan (bab 21) |
| Portal pembeli | Buyer portal | Panel kedua di `/portal` untuk pelanggan |
| Posting | Posting | Jurnal, mutasi stok dan alokasi yang diturunkan sistem dari dokumen. Tidak pernah diketik tangan |
| Rata-rata bergerak | Moving average | Cara menghitung harga pokok: setiap barang masuk mengubah rata-rata harga pokok di gudangnya |
| Rem pengaman | Safety brake | Penahan penerbitan daftar harga bila lebih dari 20 % harga berubah atau satu harga bergerak lebih dari 50 %. Butuh konfirmasi kedua yang diketik |
| Reservasi stok | Stock reservation | Stok yang dipesan untuk pesanan yang sudah disetujui. Tercatat di buku reservasi tersendiri dan tidak pernah kedaluwarsa |
| Ruang kerja | Workspace | Halaman utama panel: menu modul di kiri, Dashboard, dan setiap layar terbuka sebagai tab |
| Satuan dasar | Base unit | Satuan terkecil barang: PCS atau SET. Buku stok selalu dalam satuan dasar |
| Segregasi tugas | Segregation of duties | Lihat pemisahan tugas |
| Surat jalan | Delivery note | Cetakan pengiriman (nomor SJ-): kode barang, jumlah, satuan, nama barang, ekspedisi, tiga kolom tanda tangan, tanpa harga |
| Surat pengantar | Covering slip | Cetakan pengiriman kedua: jumlah koli, kresek, ikat dan palet, kendaraan dan nomor polisinya, barang, Penerima dan Hormat kami |
| Tanda terima faktur | Invoice receipt | Cetakan dari Tukar Faktur: daftar faktur yang diserahkan ke pelanggan untuk dijadwalkan pembayarannya |
| Tim | Team | Satu kursi sales dan satu kursi marketing yang memegang seorang pelanggan, ditetapkan Owner |
| Tukar faktur | Invoice exchange | Pencatatan penyerahan faktur kepada pelanggan untuk penagihan |
| Tutup buku | Period close, year-end close | Menutup bulan di Proses Akhir Bulan, dan mengunci tahun buku di Tutup Buku Tahunan |
| Umur piutang | Receivable age | Jumlah hari sejak akseptasi faktur. Dipakai untuk pemberitahuan (120 hari), pembekuan (lebih dari 150 hari) dan laporan umur piutang |
| Umur stok | Stock age | Berapa lama stok di gudang sejak masuk, dihitung dari buku stok dengan barang tertua dianggap keluar lebih dulu |
| Versi daftar harga | Price list version | Satu terbitan daftar harga. Harga tidak pernah diubah di tempat; setiap terbitan adalah versi baru |
