# 31. Invarian dan alur data

Sembilan invarian di `CLAUDE.md` adalah janji yang dipegang sistem terhadap pembukuan. Semuanya
lahir dari satu kebutuhan: angka di buku harus bisa ditelusuri ke dokumen yang membuatnya, dan
tidak ada jalan pintas yang membuat angka berubah tanpa jejak. Bab ini menjelaskan setiap invarian,
alasannya, dan kode yang menegakkannya.

> **Aturan:** Bila sebuah perubahan tampaknya mengharuskan salah satu invarian dilanggar,
> berhenti dan tanyakan dulu. Invarian bukan pedoman gaya; pelanggarannya biasanya baru terlihat
> berbulan-bulan kemudian sebagai selisih di neraca.

| No. | Invarian | Mengapa |
|---|---|---|
| 1 | Posting diturunkan dari dokumen, dan hanya lapisan posting yang menulisnya | Jurnal, stok dan pelunasan selalu bisa dibangun ulang dari dokumen; tidak ada angka yatim |
| 2 | Dokumen boleh diubah dan dihapus, tunduk pada hak, kunci periode dan blocker; setiap perubahan tercatat | Kesalahan input diperbaiki di sumbernya, bukan ditambal dengan jurnal koreksi, tanpa kehilangan jejak |
| 3 | Uang disimpan sebagai BIGINT rupiah | Tidak ada galat pembulatan bilangan pecahan pada total |
| 4 | Pajak dihitung per baris | Faktur pajak dan SPT bisa direkonsiliasi baris demi baris |
| 5 | Stok per gudang, biaya rata-rata bergerak, setiap pergerakan bertanggal dokumen | Nilai persediaan dan HPP konsisten walau dokumen dimundurkan tanggalnya |
| 6 | Satuan dimodelkan | Karton, set dan pcs tidak tertukar; ledger stok selalu dalam satuan dasar |
| 7 | Status lunas hanya ditetapkan oleh pelunasan | Faktur tidak pernah "lunas" tanpa uang yang dialokasikan kepadanya |
| 8 | Cabang adalah tag dalam satu set buku | Satu ledger, satu stok, satu biaya rata-rata, satu daftar pemasok |
| 9 | Harga adalah satu fungsi, dan hasilnya dibekukan saat persetujuan | Riwayat pesanan tidak berubah ketika daftar harga berganti |

## Dokumen dan posting

**Dokumen** adalah apa yang disunting orang: faktur, penerimaan, pengiriman, penyesuaian, jurnal
umum, dan sebagainya. **Posting** adalah akibat dokumen di ledger: baris jurnal
(`journal_entries`, `journal_lines`), pergerakan stok (`stock_movements`) dan alokasi pembayaran
(`payment_allocations`). Posting tidak pernah ditulis tangan; ia dibangkitkan ulang dari dokumen
setiap kali dokumen disimpan.

![Alur dari dokumen ke posting dan cache](diagrams/alur-dokumen-posting.svg)

### Jalur tulis dokumen

Setiap layar dokumen menyimpan lewat `App\Domain\Posting\DocumentRepository`, dalam satu transaksi
basis data:

1. **Penjaga** (`DocumentGuard`): cabang pengguna, tanggal lama dan tanggal baru di periode yang
   terbuka, hak mundur tanggal, hak mengubah dokumen orang lain, dan semua blocker.
2. **Simpan** header dan baris.
3. **Posting** bila dokumen mengimplementasikan `Postable`: `PostingService::post()`.
4. **Segarkan hulu**: status pemenuhan dokumen sumber (misalnya pesanan yang ditarik ke
   pengiriman) dihitung ulang oleh `FulfilmentService`.
5. **Sinkronkan persetujuan** lewat `ApprovalEngine`.
6. **Catat revisi** (`Revisions::record`, ke `document_revisions`) dan **audit**
   (`Auditor::log`, ke `audit_logs`), dengan keadaan sebelum dan sesudah.

### Layanan posting

`PostingService::post()` adalah satu-satunya jalan menuju ledger:

1. menegaskan periode tanggal dokumen terbuka (`PeriodLock::assertOpen`);
2. mengunci dan **menggantikan** (supersede) posting aktif dokumen itu, bila ada;
3. membiarkan dokumen menyatakan akibatnya ke `PostingBuilder` (`buildPostings()`), lalu
   menegaskan debit sama dengan kredit;
4. menyisipkan baris `postings` baru dengan `posting_key` dokumen dan nomor revisi berikutnya;
5. menulis satu `journal_entries` beserta `journal_lines`-nya;
6. memanggil penulis tambahan yang didaftarkan modul: `StockLedger` (pergerakan stok dan cache
   biaya), `AllocationLedger` (alokasi pembayaran dan status lunas), harga beli terakhir, dan di
   Central, konsumsi reservasi stok;
7. memberi tahu pendengar unpost tentang posting yang baru digantikan, agar cache yang bergantung
   padanya disegarkan.

`posting_key` adalah identitas dokumen yang stabil lintas revisi, berbentuk `alias:id`, misalnya
`sales_invoice:42`. Indeks unik parsial `postings_active_key` memastikan hanya ada satu posting
aktif per kunci (`WHERE superseded_at IS NULL`).

Posting lama **tidak dibalik dengan jurnal kebalikan**: ia hanya diberi `superseded_at` dan
`superseded_by`, dan semua pembaca ledger menyaring posting aktif. Revisi lama tetap tersimpan
sebagai sejarah. `unpost()` (saat dokumen dihapus) hanya menggantikan tanpa menulis yang baru.

### Ditegakkan oleh basis data

Ketentuan "hanya bertambah" tidak hanya bergantung pada disiplin kode. Trigger PostgreSQL menolak
`UPDATE` dan `DELETE` pada tabel berikut, dan migrasi `guard_append_only_tables_against_truncate`
menolak `TRUNCATE`:

| Tabel | Ketentuan |
|---|---|
| `postings` | Hanya boleh digantikan: satu-satunya `UPDATE` yang diizinkan adalah mengisi `superseded_at` dan `superseded_by` pada baris aktif |
| `journal_entries`, `journal_lines` | Append-only |
| `stock_movements` | Append-only |
| `payment_allocations` | Append-only |
| `document_revisions`, `audit_logs` | Append-only |
| `bank_reconciliation_items`, `approval_decisions`, `tax_invoice_mails` | Append-only |
| `stock_reservations` (Central) | Append-only |

> **Perhatian:** Karena ledger menolak `TRUNCATE`, memulihkan cadangan ke basis data hidup hanya
> bisa dilakukan ke basis data yang kosong atau sudah di-drop (lihat bab 32 dan 33).

### Cache yang selalu bisa dibangun ulang

Beberapa kolom adalah cache dari ledger, disimpan demi kecepatan: `item_costs` (kuantitas, biaya
rata-rata, nilai per barang per gudang), `paid_amount` dan `payment_status` pada dokumen yang
dilunasi, serta `accepted_at` pada faktur penjualan (dicap dari persetujuan pesanan). Jumlah yang
dicadangkan tidak disimpan sebagai kolom; ia selalu dijumlahkan dari ledger reservasi. Semuanya
harus bisa dihitung ulang dari ledger. `central:integrity` membaca ledger terhadap cache setiap malam dan melaporkan selisih,
tanpa memperbaiki apa pun: selisih adalah bug yang harus dicari dokumen penyebabnya, lalu
diperbaiki dengan memposting ulang dokumen itu, tidak pernah dengan mengubah angka.

## Dokumen boleh diubah dan dihapus

Dokumen yang sudah diposting boleh disunting atau dihapus, dengan syarat:

- **Hak akses**: hak Ubah atau Hapus pada layarnya; menghapus dokumen yang sudah diposting
  membutuhkan hak khusus "Hapus transaksi yang sudah diposting"; menyunting dokumen yang dibuat
  orang lain membutuhkan "Edit other users' transactions"; memberi tanggal sebelum hari ini
  membutuhkan "Simpan transaksi bertanggal sebelum hari ini".
- **Kunci periode** pada tanggal lama **dan** tanggal baru (`PeriodLock`).
- **Blocker**: penjaga menanyai setiap blocker yang didaftarkan modul.

| Blocker | Didaftarkan oleh | Menolak bila |
|---|---|---|
| `ReconciledBlocker` | Kas & Bank | Dokumen sudah direkonsiliasi dengan rekening koran |
| `GiroBlocker` | Kas & Bank | Giro dokumen sudah dicairkan atau ditolak |
| `SettledBlocker` | Buku Besar | Dokumen sudah dilunasi sebagian atau seluruhnya |
| `ReferencedBlocker` | Buku Besar | Dokumen lain sudah dibuat dari dokumen ini |
| `AssetFromBill` | Aset Tetap | Faktur pembelian yang barisnya dicatat sebagai aset tetap |

Data master (pelanggan, barang, akun, kode pajak) yang masih dipakai juga tidak bisa dihapus;
layar menolak dengan menyebut di mana data itu dipakai dan menyarankan untuk menonaktifkannya.

### Kunci periode dan tutup buku

`App\Domain\Posting\PeriodLock` menolak setiap posting bertanggal di bulan yang ditutup, dan tidak
ada yang boleh diposting sebelum tanggal mulai data di Preferensi. Bulan ditutup berurutan (bulan
setelah penutupan terakhir) dan dibuka kembali dengan urutan terbalik, sehingga rentang tertutup
selalu bersambung. Membuka kembali bulan butuh hak khusus "Buka kembali periode yang ditutup" dan
diaudit.

Central menambahkan **Tutup Buku Tahunan** (`BooksModule`) sebagai kunci, bukan jurnal penutup:
Owner menutup tahun buku setelah semua bulannya ditutup, penyusutan diposting, dua lembar hitung
semester disetujui dan sapuan integritas bersih. Bulan di dalam tahun yang ditutup tidak bisa
dibuka kembali sampai Owner membuka tahunnya dengan alasan. Laba ditahan tetap dihitung dari buku.

### Jejak audit

Setiap pembuatan, perubahan dan penghapusan dokumen menulis dua catatan:

- `document_revisions`: nomor revisi, aksi, dan isi dokumen sebelum dan sesudah (jsonb);
- `audit_logs`: siapa, kapan, aksi apa, nomor dokumen, alamat IP pelaku, dan ringkasan perubahan.

Keduanya hanya bertambah. Field terenkripsi dan field tersembunyi dicatat sebagai "berubah", tidak
pernah nilainya. Perubahan massal (hak, keanggotaan) mencatat apa yang berubah, dan setiap tindakan
yang memengaruhi uang ikut tercatat, termasuk baris anak sebuah master (`RecordsChildActivity`).

## Uang, pajak dan satuan

**Uang adalah BIGINT rupiah.** Total, nilai baris, DPP dan pajak disimpan sebagai bilangan bulat.
Harga satuan boleh `DECIMAL(18,4)` bila pecahan tak terhindarkan, dibulatkan per baris.

**Pajak per baris.** Setiap baris dokumen berharga menyimpan `tax_code_id`, `dpp_amount` (dasar
pengenaan pajak) dan `tax_amount`. Total dokumen adalah jumlah baris. PPN 12 % dengan DPP 11/12
(PMK 131/2024, kode transaksi Coretax 04) adalah satu **kode pajak** di master Pajak, bukan
konstanta di kode.

> **Perhatian:** Setiap perubahan logika pajak dikonfirmasi dulu dengan akuntan perusahaan.

**Satuan dimodelkan.** Barang punya satuan dasar (PCS atau SET) dan satuan lain dengan rasio
konversi (`qty_per_ctn` untuk karton). Baris dokumen menyimpan satuan yang dimasukkan, kuantitasnya,
dan `base_quantity`. Ledger stok selalu dalam satuan dasar. Di portal, kuantitas dasar selalu
diturunkan dari barangnya di server, tidak pernah diambil dari permintaan browser.

## Biaya rata-rata bergerak dan pembiayaan ulang

`stock_movements` mencatat setiap pergerakan setiap barang di setiap gudang: tanggal dokumen, arah
(`in` atau `out`), kuantitas dasar, biaya satuan dan total biaya, posting asalnya, serta cabang.
Cache-nya adalah `item_costs` (`qty_on_hand`, `avg_cost`, `total_value`) per barang per gudang.

`App\Domain\Inventory\Costing\CostEngine` memutar ulang ledger untuk satu pasangan barang dan
gudang dalam urutan tanggal dokumen, **penerimaan sebelum pengeluaran pada hari yang sama**, lalu
urutan input. Sebuah pengeluaran membawa rata-rata dari semua yang bertanggal sampai hari itu, dan
biayanya dibekukan di postingnya.

Ketika sebuah pergerakan mendarat di tanggal yang sudah punya pergerakan sesudahnya (dokumen
dimundurkan tanggalnya atau disunting), `Recoster` memposting ulang setiap dokumen sesudahnya yang
menyentuh pasangan itu, dalam urutan tanggal, penerimaan lebih dulu, agar biaya pengeluarannya
mengikuti rata-rata yang baru:

- sampai 50 dokumen dikerjakan di dalam transaksi permintaan itu sendiri;
- lebih dari itu, sisanya dikerjakan oleh `RecostJob` di antrean, satu batch pada satu waktu
  (`WithoutOverlapping('recost')`), dalam satu transaksi, dan aman dijalankan dua kali.

Pembiayaan ulang tidak pernah menjangkau sebelum periode terbuka pertama, karena posting di bulan
tertutup ditolak.

`StockLedger` juga menolak stok negatif kecuali aturan bisnis **Allow Negative Stock** dinyalakan
(di Central mati).

## Reservasi stok

Di Central, stok **dicadangkan saat pesanan disetujui dan keluar saat dikirim**. Reservasi adalah
ledger tersendiri, `stock_reservations`, bukan kolom yang diperbarui di tempat.

| Jenis baris | Tanda | Kapan |
|---|---|---|
| `held` | positif | Pesanan disetujui di bawah aturan Sales Order Approval |
| `consumed` | negatif | Pengiriman yang ditarik dari pesanan diposting |
| `released` | negatif | Pesanan ditolak, suntingan membuka ulang persetujuan, atau barang dikirim dari gudang lain |
| `reopened` | positif | Pengiriman di-unpost; baris ini menyebut baris yang dibaliknya (`reverses_id`) |

Yang dipegang satu baris pesanan adalah jumlah semua barisnya. Trigger menolak `UPDATE` dan
`DELETE`; baris yang salah dibalik oleh baris lain.

`App\Client\Domain\Stock\Reservations` mengerjakan ledger ini:

- `sync()` dipanggil dari hook `changed` jenis persetujuan pesanan, sehingga ledger mengikuti
  keputusan persetujuan.
- `reserve()` mengunci baris `item_costs` setiap barang dan gudang (`lockForUpdate`) agar dua
  persetujuan tidak memakai stok bebas yang sama. Stok tersedia adalah stok di tangan dikurangi yang
  sudah dipegang. Bila kurang, persetujuan gagal dengan `InsufficientStockException`.
- Konsumsi terjadi di dalam posting pengiriman (penulis yang didaftarkan `OrdersModule` pada
  `PostingService`), dan unpost pengiriman mengembalikan pegangan.
- Barang yang dipegang untuk pesanan lain tidak pernah keluar: pengiriman yang akan mengambilnya
  ditolak.
- Tidak ada yang kedaluwarsa. Tiga puluh hari setelah penerimaan pesanan, `central:delivery-watch`
  melaporkan pesanan yang barangnya belum semua keluar; admin menolak atau menyuntingnya.

### Alur pesanan

```text
draft -> menunggu persetujuan -> disetujui -> dikirim -> difakturkan -> lunas
                |                     |
             ditolak         expired (reservasi dilepas)
```

Diagram di `CLAUDE.md` memuat cabang "expired". Dalam kode yang berjalan, reservasi **tidak
kedaluwarsa dengan sendirinya**: ia dilepas ketika pesanan ditolak atau ketika suntingan membuka
ulang persetujuannya, dan pantauan pengiriman 30 hari hanya melaporkan, tidak melepas.

Setiap transisi adalah peristiwa tercatat dengan pelaku dan waktu: mesin persetujuan base, status
pemenuhan dan pelunasan, tidak pernah flag yang dibalik di tempat. Persetujuan (`SeatApproval`)
dilakukan oleh kursi marketing pelanggan atau Owner (Sales tidak pernah menyetujui). Dalam satu
transaksi persetujuan:

1. memastikan penyetuju memegang kursi marketing pelanggan atau administrator;
2. memastikan setiap baris punya harga yang berlaku (`PriceSnapshots::assertPriced`);
3. menjalankan cek kredit base: batas nominal, batas umur, dan hari pembekuan;
4. memastikan pesanan tidak perlu dipecah (bila perlu, ditolak tombol biasa dan disetujui dari
   layar Persetujuan Pesanan);
5. setelah disetujui: mencap alasan harga dan versi daftar harga pada baris, lalu mencadangkan stok.

Bila barangnya tersebar di beberapa gudang, `OrderSplitter` menyusun rencana: gudang rumah
pelanggan lebih dulu, lalu gudang lain di cabang pelanggan, lalu sisanya menurut banyaknya barang
pesanan yang mereka pegang. Induk menyimpan bagian gudang rumah; setiap gudang lain mendapat
pesanan saudara yang dinomori di cabang gudang itu dan ditautkan lewat `split_parent_id`. Semua
potongan disetujui, dicek kreditnya dan dicadangkan dalam satu transaksi, atau tidak satu pun.

## Pelunasan dan status lunas

`paid` hanya ditetapkan oleh pelunasan. Dokumen pembayaran (penerimaan penjualan, pembayaran
pembelian, dan sebagainya) menyatakan alokasinya di posting; `AllocationLedger` menulisnya ke
`payment_allocations`, lalu `SettlementService::refresh()` menghitung:

- `paid_amount` = jumlah `amount + discount` dari alokasi aktif (cache, hanya ditulis di sini);
- `payment_status` diturunkan dari total dokumen (dikurangi uang muka) dan `paid_amount`.

Dokumen yang masih menunggu persetujuan atau ditolak tidak bisa dilunasi. Tidak ada payment
gateway: Finance mencatat setiap transfer, tunai atau giro yang cair sebagai penerimaan. Di Central,
kursi tim pelanggan dapat mengajukan **klaim pelunasan**, tetapi baru Finance (bukan pengaju) yang
memverifikasinya menjadi penerimaan penjualan atas nama Finance.

Giro yang ditolak membuka kembali apa yang dilunasinya.

### Jam penerimaan dan umur piutang

Base menghitung umur faktur dari tanggal faktur. Central mengganti seam `AgingDate` dengan
`AcceptanceAging`: faktur menua sejak **pesanannya disetujui**. Tanggal itu dicap di
`sales_invoices.accepted_at` dari `sales_orders.approved_at` (persetujuan paling awal di antara
pesanan sumber baris-barisnya, langsung atau lewat pengiriman); faktur tanpa pesanan menua dari
tanggalnya sendiri. Jatuh tempo adalah termin dihitung dari hari itu (bawaan 30 hari).

Pemberitahuan ke pelanggan dan tim dikirim pada hari ke-120, dan pembekuan (tidak ada transaksi
baru) berlaku **setelah lewat** hari ke-150, terangkat begitu faktur yang tua itu lunas. Semuanya
aritmetika turunan lewat preferensi `CreditCheck`, bukan keadaan yang disimpan.

## Harga adalah satu fungsi

Setiap baris jual (keranjang, penawaran, pesanan, faktur) dihargai melalui satu seam:
`App\Domain\Sales\Contracts\Prices`. Base mengikatnya ke `ListPrices`; Central mengikatnya ke
`App\Client\Domain\Pricing\CentralPrices`, yang memakai `PriceResolver` base di dalamnya. Urutan
penentuan harga:

| Urutan | Sumber | Alasan (`PriceReason`) |
|---|---|---|
| 1 | Aturan pelanggan di Harga Pelanggan: aturan barang sebelum aturan umum, patahan kuantitas tertinggi yang tercapai | `customer_price` atau `customer_discount` |
| 2 | Aturan tier untuk barang itu: penyesuaian harga atau harga barang untuk kategori harga | `tier_price` atau `tier_item_price` |
| 3 | Diskon umum tier pada harga daftar (atau diskon barang yang lebih besar) | `tier_discount` |
| 4 | Harga daftar dari versi daftar harga yang berlaku pada tanggal dokumen | `list_price` |
| 5 | Harga barang base | `base_price` |
| tidak ada | Tidak ada yang menghargai barang | `unpriced` (persetujuan pesanan ditolak) |

Harga dihitung dan diperiksa di server (`SellingPriceGuard`): browser tidak dipercaya untuk harga,
diskon, termin pajak, kurs atau biaya. Saat pesanan disetujui, `PriceSnapshots::stamp()` mencatat
`price_reason` dan `price_list_version_id` pada setiap baris; harga itu sendiri sudah terkunci
saat baris disimpan. Riwayat dibaca dari snapshot ini, tidak pernah dengan menggabung ke daftar
harga yang hidup.

Daftar harga sendiri berupa **versi**. Impor tidak pernah menulis ke harga yang hidup dan tidak
pernah melakukan `UPDATE` pada harga: setiap publikasi menyisipkan versi baru, dan versi lama
digantikan.

## Cabang sebagai tag

Cabang (cabang Central) adalah **tag** di dalam satu set buku, bukan buku terpisah. `branch_id`
ada pada dokumen, `postings`, `journal_entries`, `journal_lines` dan `stock_movements`. Satu
ledger, satu stok, satu biaya rata-rata, satu daftar pemasok. Setiap cabang punya gudang, dan nomor
dokumen membawa kode cabang.

- Pengguna dapat dibatasi ke cabang tertentu (`BranchLimit`): ia hanya melihat catatan cabangnya
  (dan yang tidak bertag cabang), hanya membukukan ke cabangnya, dan menjalankan laporan untuk satu
  cabangnya.
- Eksposur dan umur piutang pelanggan dijumlahkan **lintas cabang**, sedangkan total per cabang
  tetap terlingkup.
- Sales harus berada di cabang pelanggan; marketing bersifat global dan membaca semua cabang.

## Penomoran dengan token cabang

Pola nomor dokumen disusun dari token `App\Domain\Numbering\PatternToken`: tahun (`2026`), tahun
pendek (`26`), bulan (`10`), bulan Romawi (`X`), hari, **kode cabang** (`JKT`), penghitung dan teks
pemisah. Dokumen dengan pola yang memuat token cabang membutuhkan cabang yang punya kode.

`DocumentSeriesSeeder` mengubah seri bawaan jenis dokumen yang memindahkan barang dan uang menjadi
pola `PREFIKS-BR-YYMM-####` dengan penghitung per cabang yang diulang setiap bulan, misalnya
`SO-JKT-2610-0001`:

| Jenis dokumen | Prefiks |
|---|---|
| Penawaran penjualan, pesanan penjualan, faktur penjualan, retur penjualan | prefiks bawaan base |
| Pengiriman pesanan (surat jalan) | `SJ` |
| Penerimaan barang, pemindahan barang, penyesuaian persediaan | prefiks bawaan base |
| Voucher kas dan bank | prefiks bawaan base |

Seeder hanya mengubah seri "Default" yang belum disentuh; seri yang sudah diubah pemilik di layar
Penomoran dibiarkan. Cabang bawaan mendapat kode `PST` (pusat) sampai pemilik menggantinya.

Untuk memeriksa invarian setelah perubahan besar, jalankan `php artisan central:integrity`. Tanpa
temuan berarti setiap jurnal aktif dan neraca saldo seimbang, `item_costs` sama dengan pemutaran
ulang pergerakan, `paid_amount` dan `payment_status` sama dengan alokasi, dan reservasi tidak ada
yang di bawah nol, tidak ada pembalikan yang diterapkan dua kali, serta tidak ada yang dipegang
melebihi stok di tangan.
