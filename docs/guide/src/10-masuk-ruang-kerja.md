# 10. Masuk dan ruang kerja

Bab ini menjelaskan cara masuk ke panel admin, mengatur profil Anda, dan bekerja di ruang kerja:
menu di kiri, layar modul yang dipilih dari ubin, layar yang terbuka sebagai tab, Dashboard,
lonceng persetujuan, notifikasi, dan kalender.

## UC 10.1 — Masuk ke panel

| | |
|---|---|
| **Aktor** | Semua staf |
| **Pemicu** | Anda mulai bekerja, atau sesi Anda sudah berakhir |
| **Prasyarat** | Administrator sudah membuatkan akun aktif untuk Anda di layar Pengguna. Bila domain email staf diaktifkan, alamat Anda berakhiran @javaindo.org. Administrator yang diwajibkan memakai faktor kedua menyiapkan aplikasi authenticator di ponselnya |
| **Hasil** | Ruang kerja terbuka dan menampilkan layar sesuai peran Anda |

### Langkah

1. Buka alamat panel, `/admin`. Dari situs publik Anda juga bisa membuka halaman Masuk (`/masuk`)
   dan memilih jalan masuk untuk staf.
2. Di halaman **Masuk ke akun Anda**, isi **Alamat email** dan **Kata sandi**.
3. Centang **Ingat saya** hanya bila perangkat itu milik Anda sendiri.
4. Klik **Masuk**.
5. Bila akun Anda memakai autentikasi dua faktor, halaman **Verifikasi identitas Anda** terbuka.
   Masukkan kode 6 digit dari aplikasi authenticator, lalu klik **Konfirmasi login**. Bila ponsel
   Anda hilang, klik **Gunakan kode pemulihan sebagai gantinya** dan masukkan salah satu kode
   pemulihan yang Anda simpan saat mengaktifkan 2FA.
6. Pada masuk pertama, atau setelah administrator mengganti kata sandi Anda, sistem langsung membuka
   **Profil** dengan pesan "Pilih kata sandi Anda sendiri sebelum hal lainnya." Isi kata sandi baru
   dan klik **Simpan** (lihat UC 10.2). Layar lain belum bisa dibuka sebelum kata sandi disimpan.
7. Bila Anda administrator dan Owner menyalakan preferensi **Administrator masuk dengan faktor
   kedua** (Preferensi, tab Pembatasan), Profil terbuka dengan pesan "Administrator masuk dengan
   faktor kedua: siapkan aplikasi autentikator di bawah ini sebelum hal lainnya." Di bagian
   **Autentikasi dua faktor (2FA)**, pada **Aplikasi authenticator**, klik **Aktifkan**. Pindai kode
   QR dengan aplikasi authenticator, masukkan kode yang muncul, lalu simpan kode pemulihan di tempat
   yang aman. Kode pemulihan hanya ditampilkan sekali.
8. Bila akun Anda ditugaskan ke lebih dari satu perusahaan, halaman **Pilih perusahaan** terbuka:
   satu kartu per perusahaan, dengan grup akses Anda di sana. Klik perusahaan tempat Anda bekerja.
   Akun yang ditugaskan ke satu perusahaan langsung masuk; akun yang belum ditugaskan ke perusahaan
   mana pun melihat pesan untuk meminta Pemilik menugaskannya, dan hanya bisa keluar.
9. Ruang kerja terbuka dengan tab **Dashboard** di depan (lihat UC 10.3). Di bilah atas, di samping
   jejak, tertulis nama perusahaan yang sedang dibuka. Untuk pindah perusahaan, buka menu profil
   dan klik **Ganti perusahaan** (di atas **Keluar**); tab yang terbuka tidak ikut pindah. Halaman
   yang masih terbuka dari perusahaan lain tidak menyimpan apa pun: halaman itu dimuat ulang ke
   perusahaan yang sedang dibuka.

### Layar

![Gambar: Halaman masuk panel admin](img/login.jpg)

### Aturan & penolakan

- Email atau kata sandi salah, atau akun sudah dinonaktifkan: "Kredensial yang diberikan tidak dapat
  ditemukan." Pesannya sengaja sama untuk semua kasus, supaya orang lain tidak bisa menebak akun
  mana yang ada.
- Lebih dari lima percobaan dalam satu menit: "Terlalu banyak permintaan". Tunggu sampai hitungan
  detiknya habis, lalu coba lagi.
- Akun yang dinonaktifkan saat sedang dipakai keluar pada klik berikutnya dan kembali ke halaman
  masuk dengan pesan "Akun Anda telah dinonaktifkan."
- Di luar jam akses grup Anda, setiap halaman menjawab "Akses hanya dibuka pukul …" atau "Akses
  ditutup untuk akun Anda." Administrator selalu boleh masuk.
- Setelah domain email staf diaktifkan, sistem menolak menyimpan akun aktif dengan alamat lain:
  "Hanya alamat @javaindo.org yang dapat masuk ke ERP." Akun lama di luar domain dinonaktifkan oleh
  administrator, sehingga tidak bisa masuk lagi.
- Panel staf tidak punya tautan lupa kata sandi. Minta administrator mengisi kata sandi sementara di
  layar **Pengguna**; Anda wajib menggantinya saat masuk berikutnya. Hanya administrator yang boleh
  mengganti kata sandi atau email pengguna lain.

> **Perhatian:** Jangan pernah memberikan kata sandi atau kode authenticator Anda kepada siapa pun,
> termasuk kepada rekan kerja atau administrator. Administrator tidak membutuhkannya.

### Siapa diberi tahu

- Setiap percobaan masuk, berhasil maupun gagal, tercatat di **Log Aktifitas**.
- Administrator menerima email bila ada tebakan kata sandi berulang dari satu alamat atau terhadap
  satu akun, dan bila seorang administrator masuk dari alamat yang tidak terlihat dalam 90 hari
  terakhir.

## UC 10.2 — Mengganti kata sandi dan bahasa di Profil

| | |
|---|---|
| **Aktor** | Semua staf |
| **Pemicu** | Anda ingin mengganti kata sandi atau bahasa layar, atau sistem meminta kata sandi baru pada masuk pertama |
| **Prasyarat** | Anda sudah masuk |
| **Hasil** | Kata sandi baru berlaku pada masuk berikutnya; bahasa baru tampil sejak halaman berikutnya |

### Langkah

1. Klik avatar berisi inisial Anda di kanan atas, lalu pilih **Profil**.
2. Periksa **Nama** dan **Alamat email**.
3. Pilih **Bahasa**: English atau Bahasa Indonesia. Bila dikosongkan, layar mengikuti bahasa
   perusahaan ("Mengikuti perusahaan: …").
4. Untuk mengganti kata sandi, isi **Kata sandi baru** dan **Konfirmasi kata sandi baru**.
5. Bila Anda mengganti kata sandi atau email, isi **Kata sandi saat ini** untuk konfirmasi. Kolom
   ini tidak diminta pada masuk pertama.
6. Klik **Simpan**. Pesan **Disimpan** muncul dan halaman dimuat ulang dalam bahasa pilihan Anda.
7. Untuk tema tampilan, buka lagi menu avatar dan pilih **Mode Terang**, **Mode Gelap** atau
   **Sesuai tema perangkat**. Semua tab yang terbuka langsung mengikuti.
8. Bila Anda ingin memakai faktor kedua walaupun bukan administrator, aktifkan di bagian
   **Autentikasi dua faktor (2FA)** dengan cara yang sama seperti langkah 7 UC 10.1.

### Layar

![Gambar: Halaman Profil: nama, email, bahasa dan kata sandi](img/profil.jpg)

### Aturan & penolakan

- Kata sandi minimal 12 karakter. Di server produksi, kata sandi yang pernah muncul dalam kebocoran
  data publik juga ditolak; pilih kata sandi lain.
- Konfirmasi kata sandi harus sama persis dengan kata sandi baru.
- Kata sandi saat ini yang salah membatalkan penyimpanan.
- Email baru di luar domain staf ditolak: "Hanya alamat @javaindo.org yang dapat masuk ke ERP."
- Kata sandi tidak pernah ditulis ke Log Aktifitas. Untuk rahasia 2FA, log hanya mencatat bahwa
  ada perubahan, tidak pernah nilainya.

> **Aturan:** Pilihan bahasa di Profil hanya mengubah layar Anda sendiri. Dokumen dan email untuk
> pelanggan selalu dikirim dalam bahasa perusahaan.

## UC 10.3 — Bekerja di ruang kerja

| | |
|---|---|
| **Aktor** | Semua staf |
| **Pemicu** | Anda perlu membuka satu atau beberapa layar untuk bekerja |
| **Prasyarat** | Anda sudah masuk |
| **Hasil** | Layar yang Anda butuhkan terbuka sebagai tab dan tetap menyimpan isiannya saat Anda berpindah tab |

### Langkah

1. Lihat menu di sisi kiri. Baris **Dashboard** paling atas membuka tab Dashboard. Di bawahnya ada
   satu baris untuk setiap modul (kelompok layar) yang boleh Anda buka, masing-masing dengan ikon dan
   namanya. **Pengaturan** berada di bagian bawah, di atas **Ciutkan menu**.
2. Di Dashboard, mulai bekerja dari salam **Selamat datang** ke bawah:
   - **Pencarian.** Ketik di kotak "Cari layar, pelanggan, faktur, atau barang". Nama layar yang cocok
     muncul lebih dulu di bawah **Layar**, lalu data yang cocok. Klik sebuah hasil untuk membukanya
     sebagai tab. Kotak **Cari** di bagian atas memberi hasil yang sama dari layar mana pun.
   - **Pintasan.** Sampai sepuluh ubin layar yang ditetapkan untuk peran Anda. Angka kecil di
     sudut ubin adalah banyaknya hal yang menunggu di layar itu; pada ubin **Penagihan** angkanya
     adalah banyaknya faktur yang sudah mencapai hari pemberitahuan umur piutang.
   - **Angka perusahaan.** **Penjualan bulan ini**, **Piutang belum lunas**, **Utang belum lunas** dan
     **Kas dan bank**, hanya bagi pengguna yang boleh membuka **Daftar Laporan** dan tidak dibatasi
     cabang.
3. Di kolom **Menunggu Anda** di sebelah kanan (di jendela yang kurang lebar: di bawah pintasan dan
   angka perusahaan, lihat langkah 12), lihat apa yang menunggu keputusan atau pekerjaan Anda. Angka di judulnya adalah jumlah semuanya. Di bawahnya ada satu tab untuk setiap bagian yang
   berisi: **Persetujuan**, **Otorisasi**, **Klaim untuk diverifikasi** dan, untuk akun gudang,
   **Perlu disiapkan**. Tiap bagian menampilkan lima baris pertama; klik sebuah baris untuk membukanya
   sebagai tab, atau tautan **Buka …** untuk membuka layarnya. Di bawahnya, blok **Faktur lewat jatuh
   tempo** memuat lima faktur tertua yang boleh Anda tagih, dengan umurnya, dan tautan **Buka
   Penagihan**.
4. Klik sebuah modul di menu kiri. Layar modul itu tampil di tempat tab, dikelompokkan menjadi
   **Transaksi dan proses**, **Pengaturan dan data master**, serta **Penelusuran, alat bantu dan
   laporan**. Ketik di kotak "Cari di …" untuk menyaring ubin; Enter membuka yang pertama. Untuk
   menutupnya, klik modul itu lagi, tekan Escape, atau klik tanda silang.
5. Klik sebuah ubin. Layarnya terbuka sebagai tab baru di bagian atas. Bila layar itu sudah
   terbuka, tab yang ada yang diaktifkan.
6. Pindah antar tab dengan mengklik judulnya, atau dengan tombol panah, Home dan End saat deretan tab
   aktif. Isian yang belum disimpan tetap ada di tabnya, juga saat Anda membuka layar modul.
7. Lihat jejak di kiri atas: ikon rumah, nama modul, lalu nama layar tab yang sedang tampil. Klik ikon
   rumah untuk kembali ke Dashboard, atau nama modul untuk membuka layar-layarnya. Layar yang tidak
   ada di menu modul, misalnya Profil, hanya menampilkan judulnya.
8. Tautan ke layar lain di dalam sebuah tab, misalnya nomor dokumen, membuka tab baru.
9. Tutup tab dengan tanda silang di judulnya, atau dengan klik tengah mouse. Bila tab itu masih
   punya perubahan yang belum disimpan, sistem bertanya "Tab ini memiliki perubahan yang belum
   disimpan. Tetap tutup?"
10. Paling banyak 10 tab terbuka bersamaan. Membuka layar kesebelas menutup tab yang paling lama
    tidak dipakai (tidak pernah Dashboard, tab yang sedang tampil, atau tab dengan perubahan yang belum
    disimpan), lalu muncul pemberitahuan "Paling banyak 10 tab terbuka, jadi "…" ditutup." Bila semua
    tab lain masih punya perubahan yang belum disimpan, layar baru tidak dibuka sampai salah satu
    disimpan atau ditutup.
11. Tombol **Batal** di layar yang baru dibuka sebagai tab kembali ke daftar layar itu, tetap di dalam
    tab.
12. Bila perlu ruang lebih lebar, klik **Ciutkan menu**: menu tinggal ikon, dan nama muncul saat kursor
    berada di atas ikon. Klik lagi untuk membentangkannya; peramban mengingat pilihan Anda. Di layar
    sempit (di bawah 1024 piksel) menu disembunyikan; buka dengan tombol **Buka menu** di atas.
    Kolom **Menunggu Anda** berdiri di bawah pintasan dan angka perusahaan setiap kali Dashboard tidak
    cukup lebar untuk dua kolom. Dengan menu terbentang, itu terjadi pada jendela yang lebih sempit
    dari sekitar 1280 piksel; **Ciutkan menu** mengembalikan kolom ke sebelah kanan selama jendela
    tidak lebih sempit dari sekitar 1100 piksel.
13. Klik lonceng **Menunggu persetujuan Anda** di kanan atas untuk melihat dokumen yang bisa Anda
    setujui sekarang. Klik sebuah baris untuk membukanya sebagai tab.
14. Untuk membaca pengingat dari sistem, klik avatar Anda di kanan atas lalu **Notifikasi**. Gunakan
    **Tandai semua sudah dibaca** atau **Bersihkan** setelah selesai. **Keluar** juga ada di menu
    avatar ini.
15. Untuk melihat jadwal, buka modul **Perusahaan**, ubin **Kalender**. Pilih tampilan **Bulan**,
    **Minggu** atau **Agenda** (30 hari ke depan), klik **Hari ini** untuk kembali ke hari ini, dan
    **Buat catatan** untuk menambah catatan sendiri.

### Layar

![Gambar: Dashboard: menu kiri, pencarian, pintasan, angka perusahaan dan kolom Menunggu Anda](img/workspace.jpg)

![Gambar: Layar modul Penjualan, dipilih dari menu kiri](img/workspace-menu.jpg)

![Gambar: Layar yang terbuka sebagai tab, dengan jejak modul dan layar di atasnya](img/workspace-tab.jpg)

### Aturan & penolakan

- Tab **Dashboard** selalu menjadi tab pertama dan tidak bisa ditutup.
- Kolom **Menunggu Anda** hanya memuat hal yang boleh Anda kerjakan sendiri: klaim atau permintaan
  otorisasi yang Anda ajukan tidak muncul di sana, dan bagian yang kosong tidak ditampilkan. Bila
  tidak ada apa pun: "Tidak ada yang menunggu Anda." Isinya dimuat setelah halaman tampil dan
  diperbarui saat Anda kembali ke tab Dashboard, paling sering sekali semenit.
- Warna umur pada **Faktur lewat jatuh tempo** menjadi kuning sejak hari pemberitahuan dan merah
  setelah lewat hari pembekuan (lihat bab 15). Blok itu hanya tampil bagi yang boleh membuka
  Penagihan.
- Daftar tab yang terbuka diingat browser selama Anda masuk dan dibuka lagi saat halaman dimuat ulang.
  Setiap kali masuk (juga setelah berganti akun), ruang kerja dimulai dari Dashboard saja. Isian yang
  belum disimpan tidak ikut diingat; simpan pekerjaan Anda sebelum memuat ulang.
- Tautan ke sebuah layar dari email atau bookmark selalu terbuka sebagai tab di dalam ruang kerja.
- Pemberitahuan di pojok layar (misalnya "Disimpan", hasil impor, penolakan) tetap tampil sampai
  Anda menutupnya dengan tanda ×; tidak ada yang hilang sendiri saat Anda sedang membaca bagian
  lain.
- Lonceng **Menunggu persetujuan Anda** hanya memuat dokumen yang boleh Anda setujui dan boleh Anda
  buka, paling baru di atas, sampai sepuluh baris. Isinya diperbarui setiap menit. Bila kosong:
  "Tidak ada yang menunggu persetujuan Anda."
- Kalender hanya menampilkan peristiwa dari layar yang boleh Anda buka, dalam cabang Anda: jatuh
  tempo piutang dan utang, giro jatuh tempo, transaksi berulang, akhir bulan dan catatan; ditambah
  dari Central: **Pengiriman lewat 30 hari**, **Lembar hitung jatuh tempo**, **Ulang tahun** kontak
  pelanggan dan **Akhir tahun** buku.

### Siapa diberi tahu

Pengingat di **Notifikasi** (menu avatar) diperbarui setiap menit dan juga dikirim lewat email
dalam bahasa perusahaan.

| Pengingat | Penerima | Kapan |
|---|---|---|
| Pesanan yang barangnya belum semua keluar | Semua administrator aktif dan kursi marketing pelanggan | Pagi hari, 30 hari setelah pesanan disetujui, sekali per pesanan |
| Lembar hitung yang belum dihitung | Akun gudang dan Pembelian | Setiap pagi, untuk lembar yang lewat harinya |
| Lembar hitung yang menunggu persetujuan | Pembelian | Setiap pagi |
| Ulang tahun kontak pelanggan | Tim pelanggan dan administrator | Tiga hari sebelumnya dan pada harinya |
| Bulan yang perlu ditutup | Keuangan dan administrator | Bila bulan berikutnya untuk ditutup sudah lewat lebih dari sepuluh hari, sekali per bulan |

## UC 10.4 — Mengenali ruang kerja sesuai peran

| | |
|---|---|
| **Aktor** | Semua staf, misalnya Budi Santoso (Sales) dan Joko Susilo (Gudang) |
| **Pemicu** | Anda masuk untuk pertama kali, atau peran Anda baru diubah |
| **Prasyarat** | Owner sudah memasukkan Anda ke grup akses peran Anda |
| **Hasil** | Anda tahu layar mana yang menjadi tugas Anda dan di mana letaknya |

### Langkah

1. Lihat menu di kiri. Hanya modul yang memuat setidaknya satu layar yang boleh Anda buka yang
   tampil, dan di dalamnya hanya ubin yang boleh Anda buka. Dashboard pun mengikuti peran:
   pintasannya berbeda, dan kolom **Menunggu Anda** hanya berisi bagian yang menjadi tugas Anda.
2. Sales, seperti Budi Santoso, antara lain melihat:
   - **Penjualan**: Penawaran Penjualan, Pesanan Penjualan, Pengiriman Pesanan, Faktur Penjualan,
     Penerimaan Penjualan, Retur Penjualan, Pelanggan, Jenis Pelanggan, Harga Pelanggan, Klaim
     Pelunasan, Klaim Retur, Penagihan, Check In, Komisi Penjual, Target Penjualan;
   - **Kas & Bank**: Klaim Biaya;
   - **Persediaan**: Barang & Jasa, Daftar Harga, Barang per Gudang, Pemenuhan Pesanan;
   - **Perusahaan**: Kalender, Kontak; **Laporan**: Analisis Produk.
3. Gudang, seperti Joko Susilo, hanya melihat:
   - **Persediaan**: Pemenuhan, Lembar Hitung, Barang per Gudang, Umur Stok;
   - **Penjualan**: Pengiriman Pesanan, untuk mencetak surat jalan.
   Di setiap layar itu ia hanya melihat gudangnya sendiri, Gudang Jakarta. Di Dashboard, bagian
   **Perlu disiapkan** memuat pesanan yang menunggu dikirim dari gudang itu.
4. Bila ada layar yang Anda butuhkan tetapi tidak tampil, minta Owner menyesuaikan grup Anda di
   **Akses Grup** atau memberi hak pribadi di **Pengguna**. Muat ulang halaman setelah haknya
   diubah.

### Layar

![Gambar: Dashboard seorang Sales](img/ruang-kerja-sales.jpg)

![Gambar: Dashboard akun gudang: hanya layar gudangnya](img/ruang-kerja-gudang.jpg)

### Aturan & penolakan

- Layar yang tidak boleh Anda buka tidak tampil sebagai ubin, dan bila alamatnya dibuka langsung,
  sistem menolaknya.
- Kolom yang membutuhkan hak khusus, seperti HPP atau batas kredit, disembunyikan di layar yang boleh
  Anda buka bila Anda tidak memegang hak itu.
- Akun gudang tidak melihat apa pun di luar gudang yang diikatkan kepadanya: tidak ada HPP, data
  kredit, katalog atau pesanan.
