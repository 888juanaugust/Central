<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| The public site's copy
|--------------------------------------------------------------------------
|
| Everything the public site says about the company lives here, so marketing
| copy never scatters across templates. The site is bilingual: Bahasa
| Indonesia by default, English on request. Everything the company says about
| itself is therefore a pair, ['id' => …, 'en' => …], and App\Client\Site\Copy
| picks the side the visitor asked for. A pair must carry both sides;
| SiteCopyTest walks this file and fails the build on a side missing.
|
| The Owner overrides any key here from the Website screen (site_settings);
| what is typed there wins over what is written here.
|
| No prices anywhere on the public site.
|
*/

return [

    // The name customers see: the site's header and title, the buyer portal, the mail sent to
    // them (config/client.php names.customer). The legal name comes from Preferences (the letterhead).
    'short_name' => env('CUSTOMER_NAME', 'Javaindo'),

    'tagline' => [
        'id' => 'Distributor grosir suku cadang otomotif',
        'en' => 'Wholesale distributor of automotive spare parts',
    ],

    // One paragraph for the hero: written for workshops, parts shops and distributors, never retail buyers.
    'summary' => [
        'id' => 'Kami memasok suku cadang otomotif secara grosir ke bengkel, toko sparepart, dan distributor di seluruh Indonesia. Stok siap kirim dari cabang terdekat, harga ditetapkan per pelanggan, dan penagihan yang tertib.',
        'en' => 'We supply automotive spare parts wholesale to workshops, parts shops and distributors across Indonesia. Stock ships from the nearest branch, prices are set per customer, and invoicing is kept in order.',
    ],

    // The sentence printed large on the home's first carton.
    'headline' => [
        'id' => 'Grosir suku cadang otomotif, dikirim dari cabang terdekat.',
        'en' => 'Wholesale automotive spare parts, shipped from the nearest branch.',
    ],

    'profile' => [
        'id' => [
            'Kami adalah distributor grosir suku cadang otomotif. Kami melayani bengkel, toko sparepart, dan distributor, bukan pembeli eceran.',
            'Lewat jaringan pemasok yang dibangun bertahun-tahun, kami menyediakan stok kategori yang paling sering dibutuhkan bengkel: hydraulic part, suspension part, electric part, dan bearing part.',
            'Setiap pelanggan terdaftar mendapat harga yang disepakati, limit kredit yang jelas, dan faktur pajak yang sesuai ketentuan.',
        ],
        'en' => [
            'We are a wholesale distributor of automotive spare parts. We serve workshops, parts shops and distributors, not retail buyers.',
            'Through a supplier network built over many years, we keep stock of the categories workshops need most often: hydraulic parts, suspension parts, electric parts and bearings.',
            'Every registered customer gets prices set by agreement, a clear credit limit, and tax invoices that meet the regulations.',
        ],
    ],

    // Who buys from us.
    'serves' => [
        [
            'title' => ['id' => 'Bengkel', 'en' => 'Workshops'],
            'short' => ['id' => 'Bengkel', 'en' => 'Workshop'],
            'text' => ['id' => 'Suku cadang yang paling sering diganti, siap kirim dalam jumlah yang masuk akal untuk bengkel.', 'en' => 'The parts replaced most often, ready to ship in quantities that make sense for a workshop.'],
        ],
        [
            'title' => ['id' => 'Toko sparepart', 'en' => 'Parts shops'],
            'short' => ['id' => 'Toko', 'en' => 'Parts shop'],
            'text' => ['id' => 'Stok tetap untuk rak toko, dalam dus dan karton, dengan harga grosir yang disepakati.', 'en' => 'Steady stock for the shelf, by the box and the carton, at agreed wholesale prices.'],
        ],
        [
            'title' => ['id' => 'Distributor', 'en' => 'Distributors'],
            'short' => ['id' => 'Distributor', 'en' => 'Distributor'],
            'text' => ['id' => 'Pasokan berkala dalam volume besar, dengan termin kredit dan dokumen yang rapi.', 'en' => 'Regular supply in volume, on credit terms, with the paperwork in order.'],
        ],
    ],

    // How an account opens: the three steps between interested and ordering.
    'steps' => [
        [
            'title' => ['id' => 'Hubungi kami', 'en' => 'Get in touch'],
            'text' => ['id' => 'Kirim nama usaha, kota, dan jenis suku cadang yang Anda butuhkan. Tim penjualan cabang terdekat akan menghubungi Anda.', 'en' => 'Send your business name, city and the kind of parts you need. The sales team of the nearest branch gets back to you.'],
        ],
        [
            'title' => ['id' => 'Akun dan harga disepakati', 'en' => 'Account and prices agreed'],
            'text' => ['id' => 'Kami memverifikasi legalitas usaha, lalu menyepakati harga, limit kredit, dan termin pembayaran Anda.', 'en' => 'We verify the business, then agree your prices, credit limit and payment terms.'],
        ],
        [
            'title' => ['id' => 'Pesan lewat portal', 'en' => 'Order through the portal'],
            'text' => ['id' => 'Ulangi pesanan terakhir, lihat sisa kredit, dan unduh faktur serta surat jalan kapan saja.', 'en' => 'Repeat your last order, see your free credit, and download invoices and delivery notes any time.'],
        ],
    ],

    // Questions a buyer asks before opening an account. An answer may say :credit_days (the
    // default payment term) and :claim_days (the terms of sale); the site fills them in, so the
    // numbers never drift from the terms page. Editable on the Website screen, FAQ tab.
    'faq' => [
        [
            'question' => ['id' => 'Bagaimana cara menjadi pelanggan?', 'en' => 'How do I become a customer?'],
            'answer' => ['id' => 'Hubungi kami lewat WhatsApp, telepon, atau email dengan nama usaha dan kota Anda. Tim penjualan cabang terdekat memverifikasi usaha Anda, lalu menyepakati harga, limit kredit, dan termin pembayaran. Setelah itu Anda mendapat akses ke portal pelanggan.', 'en' => 'Message us on WhatsApp, call or email with your business name and city. The sales team of the nearest branch verifies your business, then agrees your prices, credit limit and payment terms. After that you get access to the customer portal.'],
        ],
        [
            'question' => ['id' => 'Mengapa tidak ada harga di situs ini?', 'en' => 'Why are there no prices on this site?'],
            'answer' => ['id' => 'Kami hanya menjual grosir, dan harga ditetapkan per pelanggan sesuai kesepakatan. Harga Anda tampil di portal pelanggan setelah masuk.', 'en' => 'We sell wholesale only, and prices are set per customer by agreement. Your prices show in the customer portal after you sign in.'],
        ],
        [
            'question' => ['id' => 'Apakah bisa tempo (kredit)?', 'en' => 'Can I buy on credit?'],
            'answer' => ['id' => 'Bisa, untuk pelanggan terdaftar dalam limit kredit yang disepakati. Faktur jatuh tempo :credit_days hari sejak pesanan disetujui, kecuali disepakati lain.', 'en' => 'Yes, for registered customers within the agreed credit limit. An invoice is due :credit_days days after the order is approved, unless agreed otherwise.'],
        ],
        [
            'question' => ['id' => 'Bagaimana cara membayar?', 'en' => 'How do I pay?'],
            'answer' => ['id' => 'Lewat transfer bank, tunai, atau giro. Tidak ada pembayaran online di situs ini; tim keuangan kami mencatat setiap pembayaran dan mencocokkannya dengan faktur Anda.', 'en' => 'By bank transfer, cash or giro. There is no online payment on this site; our finance team records every payment and matches it to your invoices.'],
        ],
        [
            'question' => ['id' => 'Bagaimana pesanan dikirim?', 'en' => 'How is my order delivered?'],
            'answer' => ['id' => 'Dari gudang cabang yang memegang stoknya, lewat ekspedisi rekanan kami. Setiap pengiriman disertai surat jalan, yang juga bisa Anda unduh di portal.', 'en' => 'From the warehouse of the branch that holds the stock, through our expedition partners. Every shipment comes with a surat jalan, which you can also download in the portal.'],
        ],
        [
            'question' => ['id' => 'Bagaimana jika barang kurang, rusak, atau tidak sesuai?', 'en' => 'What if goods arrive short, damaged or wrong?'],
            'answer' => ['id' => 'Sampaikan klaim paling lambat :claim_days hari kerja setelah barang diterima, dengan nomor surat jalan dan foto. Ketentuan lengkapnya ada di Syarat Penjualan.', 'en' => 'Send a claim within :claim_days working days of receiving the goods, with the surat jalan number and photos. The full rules are in the Terms of sale.'],
        ],
    ],

    // Brand names are proper nouns: one spelling only.
    'brands' => ['YUHOLI', 'OSBORN', 'ASTRO', 'STAVO', 'STAVIX', 'SERVO', 'BDAX'],

    // The caption over an address, on the shipping label and the address slips. The panel's own
    // "To" (of a range of dates) reads "Ke" in Indonesian; an address is "Kepada".
    'label' => [
        'to' => ['id' => 'Kepada', 'en' => 'To'],
    ],

    // What is in the carton: the groups of parts on the home's hanging sheets, on the shipping
    // label (their short names) and on the About page. Read from the price list (2026-12): every
    // part type it prices falls in one of these. "drawing" names a drawing under
    // partials/drawings; a name with none gets the carton. The four categories below stay the
    // price list's own (KATEGORI); these groups are how a buyer looks for a part.
    'groups' => [
        [
            'drawing' => 'hydraulic',
            'name' => ['id' => 'Rem & hidraulik', 'en' => 'Brakes & hydraulics'],
            'short' => ['id' => 'Rem', 'en' => 'Brakes'],
            'parts' => [
                'id' => ['Brake master', 'Blok rem', 'Master kopling', 'Booster rem', 'Kaliper', 'Piringan cakram', 'Tromol', 'Kampas rem', 'Repair kit'],
                'en' => ['Brake master', 'Wheel cylinder', 'Clutch master', 'Brake booster', 'Caliper', 'Brake disc', 'Brake drum', 'Brake pads', 'Repair kit'],
            ],
        ],
        [
            'drawing' => 'suspension',
            'name' => ['id' => 'Kaki-kaki & kemudi', 'en' => 'Suspension & steering'],
            'short' => ['id' => 'Kaki-kaki', 'en' => 'Suspension'],
            'parts' => [
                'id' => ['Shock absorber', 'Ball joint', 'Link stabilizer', 'Rack end', 'Tie rod end', 'Lower & upper arm', 'Bushing', 'Pompa power steering'],
                'en' => ['Shock absorber', 'Ball joint', 'Stabilizer link', 'Rack end', 'Tie rod end', 'Lower & upper arm', 'Bushing', 'Power steering pump'],
            ],
        ],
        [
            'drawing' => 'bearing',
            'name' => ['id' => 'Penggerak roda & bearing', 'en' => 'Wheel drive & bearings'],
            'short' => ['id' => 'Penggerak roda', 'en' => 'Wheel drive'],
            'parts' => [
                'id' => ['CV joint', 'As roda', 'Nap roda', 'Center bearing', 'Oil seal'],
                'en' => ['CV joint', 'Axle shaft', 'Wheel hub', 'Center bearing', 'Oil seal'],
            ],
        ],
        [
            'drawing' => 'electric',
            'name' => ['id' => 'Kelistrikan & bahan bakar', 'en' => 'Electrics & fuel'],
            'short' => ['id' => 'Kelistrikan', 'en' => 'Electrics'],
            'parts' => [
                'id' => ['Ignition coil', 'Busi pemanas', 'Kabel busi', 'Fuel pump', 'Pelampung tangki', 'Motor wiper'],
                'en' => ['Ignition coil', 'Glow plug', 'Spark plug cable', 'Fuel pump', 'Fuel level sender', 'Wiper motor'],
            ],
        ],
        [
            'drawing' => 'radiator',
            'name' => ['id' => 'Mesin & pendingin', 'en' => 'Engine & cooling'],
            'short' => ['id' => 'Mesin', 'en' => 'Engine'],
            'parts' => [
                'id' => ['Radiator', 'Water pump', 'Thermostat', 'Turbo', 'As kruk', 'Dekrup', 'Roda gila'],
                'en' => ['Radiator', 'Water pump', 'Thermostat', 'Turbo', 'Crankshaft', 'Clutch cover', 'Flywheel'],
            ],
        ],
        [
            'drawing' => 'gear',
            'name' => ['id' => 'Transmisi & gardan', 'en' => 'Transmission & differential'],
            'short' => ['id' => 'Transmisi', 'en' => 'Transmission'],
            'parts' => [
                'id' => ['Final gear', 'Gigi transmisi', 'Synchronizer', 'Gigi bolu', 'Salib gardan'],
                'en' => ['Final gear', 'Transmission gear', 'Synchronizer', 'Gigi bolu', 'Salib gardan'],
            ],
        ],
        [
            'drawing' => 'cable',
            'name' => ['id' => 'Kabel', 'en' => 'Cables'],
            'short' => ['id' => 'Kabel', 'en' => 'Cables'],
            'parts' => [
                'id' => ['Kabel transmisi', 'Kabel rem tangan', 'Kabel rem', 'Kabel gas', 'Kabel speedometer', 'Kabel kap mesin'],
                'en' => ['Transmission cable', 'Hand brake cable', 'Brake cable', 'Throttle cable', 'Speedometer cable', 'Bonnet cable'],
            ],
        ],
        [
            'drawing' => 'wiper',
            'name' => ['id' => 'Bodi & eksterior', 'en' => 'Body & exterior'],
            'short' => ['id' => 'Bodi', 'en' => 'Body'],
            'parts' => [
                'id' => ['Liner fender', 'Mud guard', 'Wiper blade', 'Shock bagasi'],
                'en' => ['Fender liner', 'Mud guard', 'Wiper blade', 'Tailgate strut'],
            ],
        ],
    ],

    // Category names are the industry's own terms, used verbatim in the price list.
    'categories' => [
        ['name' => 'HYDRAULIC PART', 'description' => ['id' => 'Komponen sistem hidraulik untuk kendaraan penumpang dan niaga.', 'en' => 'Hydraulic system components for passenger and commercial vehicles.']],
        ['name' => 'SUSPENSION PART', 'description' => ['id' => 'Komponen kaki-kaki dan sistem suspensi.', 'en' => 'Undercarriage and suspension system components.']],
        ['name' => 'ELECTRIC PART', 'description' => ['id' => 'Komponen kelistrikan kendaraan.', 'en' => 'Vehicle electrical components.']],
        ['name' => 'BEARING PART', 'description' => ['id' => 'Bearing dan komponen berputar.', 'en' => 'Bearings and rotating components.']],
    ],

    // Partners. Naming a company here is a public claim about a real relationship: list only those who agreed.
    'partners' => [
        ['name' => 'Partner Name One', 'country' => 'Indonesia', 'since' => '2021', 'field' => ['id' => 'Pemasok suku cadang', 'en' => 'Parts supplier'], 'description' => ['id' => 'Uraian singkat kerja sama dengan perusahaan ini.', 'en' => 'A short description of the partnership with this company.']],
        ['name' => 'Partner Name Two', 'country' => 'Indonesia', 'since' => '2022', 'field' => ['id' => 'Distribusi wilayah', 'en' => 'Regional distribution'], 'description' => ['id' => 'Uraian singkat kerja sama dengan perusahaan ini.', 'en' => 'A short description of the partnership with this company.']],
        ['name' => 'Partner Name Three', 'country' => 'Indonesia', 'since' => '2023', 'field' => ['id' => 'Logistik', 'en' => 'Logistics'], 'description' => ['id' => 'Uraian singkat kerja sama dengan perusahaan ini.', 'en' => 'A short description of the partnership with this company.']],
    ],

    // The roadmap page. Public, so it stays honest: status is done | ongoing | planned.
    'roadmap' => [
        ['title' => ['id' => 'Sistem operasional internal', 'en' => 'Internal operations system'], 'status' => 'done', 'description' => ['id' => 'Pesanan, stok, dan penagihan dicatat langsung oleh tim kami sendiri, per cabang, dalam satu pembukuan.', 'en' => 'Orders, stock and invoicing recorded directly by our own team, per branch, in one set of books.']],
        ['title' => ['id' => 'Penjualan kredit dengan penagihan tertib', 'en' => 'Credit sales with orderly collection'], 'status' => 'done', 'description' => ['id' => 'Pembayaran lewat transfer bank, tunai, atau giro, dikonfirmasi dan direkonsiliasi oleh tim keuangan kami.', 'en' => 'Payment by bank transfer, cash or giro, confirmed and reconciled by our finance team.']],
        ['title' => ['id' => 'Portal pelanggan', 'en' => 'Customer portal'], 'status' => 'done', 'description' => ['id' => 'Pelanggan terdaftar mengulang pesanan, memantau kredit dan faktur, dan mengunduh surat jalan.', 'en' => 'Registered customers repeat orders, follow their credit and invoices, and download delivery notes.']],
        ['title' => ['id' => 'Katalog dengan harga masing-masing pelanggan', 'en' => 'Catalogue at each customer\'s own prices'], 'status' => 'ongoing', 'description' => ['id' => 'Katalog lengkap di portal, bisa dicari menurut merk, kategori, dan jenis kendaraan.', 'en' => 'The full catalogue in the portal, searchable by brand, category and vehicle.']],
        ['title' => ['id' => 'Faktur pajak elektronik (Coretax)', 'en' => 'Electronic tax invoices (Coretax)'], 'status' => 'planned', 'description' => ['id' => 'Ekspor faktur pajak dalam format impor Coretax.', 'en' => 'Tax invoice export in the Coretax import format.']],
    ],

    'contact' => [
        'phone' => env('SITE_PHONE', '+62 21 0000 0000'),
        'whatsapp' => env('SITE_WHATSAPP', '+62 800 0000 0000'),
        'email' => env('SITE_EMAIL', 'sales@example.com'),
        'city' => env('SITE_CITY', 'Jakarta'),
        'hours' => [
            'id' => 'Senin sampai Jumat 08.00 sampai 17.00, Sabtu 08.00 sampai 13.00 WIB',
            'en' => 'Monday to Friday 08.00 to 17.00, Saturday 08.00 to 13.00 WIB',
        ],
    ],

    // Legal identity and the values the two legal pages cite.
    'legal' => [
        'entity' => env('SITE_ENTITY', 'CV'),
        'nib' => env('SITE_NIB'),
        'established' => env('SITE_ESTABLISHED'),
        'privacy' => [
            'effective_since' => '2026-11-12',
            'version' => '1.2',
            'email' => env('SITE_PRIVACY_EMAIL'),
            'correction_hours' => 72,
            'breach_notice_hours' => 72,
            'server_location' => 'Jakarta, Indonesia',
        ],
        'terms' => [
            'effective_since' => '2026-11-12',
            'version' => '1.1',
            'late_fee_percent_per_month' => 2,
            'claim_days' => 3,
            'dispute_forum' => 'Pengadilan Negeri Jakarta Pusat',
            // The complaint service of PP 80/2019 Art. 27: working days to acknowledge and to answer.
            'complaint_reply_days' => 2,
            'complaint_resolve_days' => 14,
        ],
        // The government's complaint contact, shown beside the company's own (Permendag 31/2023).
        'complaint_authority' => [
            'name' => 'Direktorat Jenderal Perlindungan Konsumen dan Tertib Niaga, Kementerian Perdagangan',
            'channels' => [
                ['WhatsApp', '0853-1111-1010'],
                ['email', 'pengaduan.konsumen@kemendag.go.id'],
                ['situs', 'simpktn.kemendag.go.id'],
                ['telepon', '(021) 3441839'],
            ],
        ],
    ],

];
