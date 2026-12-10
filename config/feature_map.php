<?php

/**
 * Peta Fitur: daftar fitur POS dan Back Office yang sudah berjalan.
 *
 * Tiap fitur memiliki kunci:
 * - name        : nama fitur.
 * - description : penjelasan satu kalimat.
 * - platforms   : back_office, pos_android, office_app (aplikasi Back Office mobile).
 * - route       : nama route halaman utamanya (null bila fitur ada di aplikasi, bukan di web).
 * - route_params: parameter query untuk route (opsional).
 * - access      : all (semua level) atau owner (hanya level Owner).
 * - note        : syarat atau catatan penting (opsional).
 *
 * Level Kasir tetap melihat halaman web yang bukan khusus Owner, tetapi hanya-baca.
 */
return [
    /*
     * Platform yang saat ini ditampilkan di halaman Peta Fitur.
     * Tambahkan pos_android atau office_app untuk menampilkan fitur aplikasi.
     */
    'enabled_platforms' => ['back_office'],

    'platforms' => [
        'back_office' => 'Back Office',
        'pos_android' => 'POS Android',
        'office_app' => 'Aplikasi Back Office',
    ],

    'modules' => [
        [
            'key' => 'dashboard',
            'title' => 'Dashboard',
            'icon' => 'bi-speedometer2',
            'features' => [
                [
                    'name' => 'Dashboard Penjualan',
                    'description' => 'Ringkasan penjualan dan performa outlet yang sedang aktif.',
                    'platforms' => ['back_office', 'office_app', 'pos_android'],
                    'route' => 'dashboard',
                    'access' => 'all',
                ],
                [
                    'name' => 'Ganti Outlet Aktif',
                    'description' => 'Berpindah outlet untuk melihat data outlet lain milik user.',
                    'platforms' => ['back_office'],
                    'route' => 'dashboard',
                    'access' => 'all',
                    'note' => 'Pilihan outlet ada di header halaman.',
                ],
            ],
        ],
        [
            'key' => 'product',
            'title' => 'Produk & Inventori',
            'icon' => 'bi-box-seam',
            'features' => [
                [
                    'name' => 'Produk',
                    'description' => 'Kelola produk, harga per outlet, resep, poin loyalty, serta import dan export Excel.',
                    'platforms' => ['back_office', 'office_app'],
                    'route' => 'products.index',
                    'access' => 'all',
                ],
                [
                    'name' => 'Harga Bertingkat (per Tipe Pelanggan / Jumlah Beli)',
                    'description' => 'Harga khusus untuk tipe pelanggan tertentu atau mulai jumlah beli tertentu.',
                    'platforms' => ['back_office'],
                    'route' => 'products.index',
                    'access' => 'all',
                    'howto' => [
                        'Buka Produk, lalu klik produk yang ingin diatur untuk masuk ke halaman detail.',
                        'Cari bagian "Daftar Tingkat Harga" lalu klik "Tambah Tingkat Harga".',
                        'Pilih Tipe Pelanggan, isi Qty Mulai (jumlah beli minimal), dan harganya, lalu Simpan.',
                        'Untuk mengubahnya, klik "Ubah Tingkat Harga" pada baris yang bersangkutan.',
                    ],
                ],
                [
                    'name' => 'Resep Produk',
                    'description' => 'Daftar bahan baku yang dipakai untuk membuat satu produk.',
                    'platforms' => ['back_office'],
                    'route' => 'products.index',
                    'access' => 'all',
                    'howto' => [
                        'Buka Produk, lalu klik produk untuk masuk ke halaman detail.',
                        'Cari bagian "Daftar Bahan/Resep" lalu tambahkan bahan beserta jumlahnya.',
                        'Resep banyak produk sekaligus bisa diisi lewat import file Excel / CSV di bagian yang sama.',
                        'Bahan baku dibuat lebih dulu di menu Bahan Baku.',
                    ],
                ],
                [
                    'name' => 'Poin Loyalty per Produk',
                    'description' => 'Jumlah poin yang didapat pelanggan setiap membeli produk ini.',
                    'platforms' => ['back_office'],
                    'route' => 'products.index',
                    'access' => 'all',
                    'howto' => [
                        'Buka Produk, lalu klik produk untuk masuk ke halaman detail.',
                        'Isi kartu "Loyalty Point" lalu simpan. Kartu ini terpisah dari kartu Harga.',
                        'Poin otomatis masuk saat transaksi selesai dan hanya untuk pelanggan yang punya nomor HP.',
                    ],
                ],
                [
                    'name' => 'Pengaturan Lanjutan Produk',
                    'description' => 'Opsi pelacakan stok, produk kombo, konversi satuan, dan harga online.',
                    'platforms' => ['back_office'],
                    'route' => 'products.index',
                    'access' => 'all',
                    'howto' => [
                        'Buka Produk, klik "Edit Produk" pada produk yang dimaksud.',
                        'Aktifkan "Lacak Inventori?" bila stok produk perlu dihitung.',
                        'Aktifkan "Produk Kombo?" untuk produk berupa paket.',
                        'Isi Konversi Satuan dan Kuantitas Konversi bila produk dijual dalam satuan berbeda.',
                        'Harga POS dipakai di kasir, Harga Online dipakai untuk penjualan online.',
                    ],
                ],
                [
                    'name' => 'Import dan Export Produk',
                    'description' => 'Menambah atau mengubah banyak produk sekaligus lewat file Excel.',
                    'platforms' => ['back_office'],
                    'route' => 'products.index',
                    'access' => 'all',
                    'howto' => [
                        'Buka Produk, lalu klik Export untuk mengunduh data produk sebagai Excel.',
                        'Ubah isinya di Excel, lalu klik Import dan pilih file .xlsx tersebut.',
                    ],
                ],
                [
                    'name' => 'Kategori',
                    'description' => 'Kelompok produk yang tampil sebagai filter di POS.',
                    'platforms' => ['back_office', 'office_app', 'pos_android'],
                    'route' => 'categories.index',
                    'access' => 'all',
                ],
                [
                    'name' => 'Bahan Baku',
                    'description' => 'Master bahan untuk resep dan stok.',
                    'platforms' => ['back_office'],
                    'route' => 'ingredients.index',
                    'access' => 'all',
                ],
                [
                    'name' => 'Combo / Paket',
                    'description' => 'Paket produk dengan harga tersendiri, bisa disalin ke outlet lain.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'combos.index',
                    'access' => 'all',
                ],
                [
                    'name' => 'Salin Paket Combo ke Outlet Lain',
                    'description' => 'Menyalin paket produk dari satu outlet ke outlet lain tanpa membuat ulang.',
                    'platforms' => ['back_office'],
                    'route' => 'combos.index',
                    'access' => 'all',
                    'howto' => [
                        'Buka Combo / Paket lalu klik "Salin Paket Produk".',
                        'Pilih Outlet Asal dan Outlet Tujuan, lalu pilih paket yang ingin disalin.',
                    ],
                ],
                [
                    'name' => 'Stok Masuk',
                    'description' => 'Pencatatan barang masuk, termasuk penerimaan dari pembelian dan import Excel/PDF.',
                    'platforms' => ['back_office'],
                    'route' => 'inventory.index',
                    'route_params' => ['tab' => 'stok_masuk'],
                    'access' => 'all',
                    'howto' => [
                        'Pilih "Terima dari Pembelian" untuk memasukkan stok dari pembelian (PO) yang sudah diterima.',
                        'Stok masuk manual diisi lewat tombol tambah, lengkap dengan alasan penerimaan.',
                        'Untuk banyak barang sekaligus, import dari file Excel atau PDF dokumen.',
                    ],
                ],
                [
                    'name' => 'Stok Keluar',
                    'description' => 'Pencatatan barang keluar, dengan import Excel/PDF.',
                    'platforms' => ['back_office'],
                    'route' => 'inventory.index',
                    'route_params' => ['tab' => 'stok_keluar'],
                    'access' => 'all',
                    'howto' => [
                        'Isi tanggal keluar dan alasan pengeluaran.',
                        'Untuk memindahkan stok antar outlet, pilih "Transfer ke Outlet" lalu tentukan outlet tujuan.',
                        'Bisa juga import dari file Excel atau PDF.',
                    ],
                ],
                [
                    'name' => 'Produksi Stok',
                    'description' => 'Mengolah bahan menjadi produk jadi lengkap dengan biaya tambahan.',
                    'platforms' => ['back_office'],
                    'route' => 'inventory.index',
                    'route_params' => ['tab' => 'produksi_stok'],
                    'access' => 'all',
                ],
                [
                    'name' => 'Stok Opname',
                    'description' => 'Penyesuaian stok berdasarkan hasil hitung fisik, bisa diexport ke Excel.',
                    'platforms' => ['back_office'],
                    'route' => 'inventory.index',
                    'route_params' => ['tab' => 'stok_opname'],
                    'access' => 'all',
                    'howto' => [
                        'Isi Tanggal Opname dan Catatan Opname, lalu tambahkan produk beserta hasil hitung fisiknya.',
                        'Selama berstatus Draf, Qty System ikut diperbarui otomatis mengikuti pembelian dan penjualan terbaru.',
                        'Klik "Posting Sekarang" bila data sudah benar. Setelah terposting, data tidak bisa diubah lagi.',
                        'Dokumen bisa diexport ke Excel atau dicetak.',
                    ],
                ],
                [
                    'name' => 'Pergerakan Stok',
                    'description' => 'Riwayat keluar masuk stok per produk, bisa diexport ke Excel.',
                    'platforms' => ['back_office', 'office_app'],
                    'route' => 'inventory.index',
                    'route_params' => ['tab' => 'pergerakan_stok'],
                    'access' => 'all',
                    'howto' => [
                        'Pilih rentang tanggal pada kolom Dari dan Sampai, lalu klik "Terapkan Tanggal".',
                        'Hasilnya bisa diexport ke Excel.',
                    ],
                ],
            ],
        ],
        [
            'key' => 'marketing',
            'title' => 'Marketing',
            'icon' => 'bi-tag',
            'features' => [
                [
                    'name' => 'Voucher',
                    'description' => 'Voucher diskon per outlet, per jenis pelanggan, kategori, atau produk.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'vouchers.index',
                    'access' => 'all',
                    'howto' => [
                        'Isi Kode Voucher, lalu pilih Diskon Nominal (Rp) atau Diskon Persen (%).',
                        'Isi Minimal Belanja bila voucher hanya berlaku di atas nominal tertentu.',
                        'Aktifkan saklar "Kuota tidak terbatas" bila voucher tanpa batas pemakaian, dan "Tidak ada kadaluarsa" bila tanpa tanggal berakhir.',
                        'Batasi pemakaian di bagian "Berlaku untuk": Tipe Pelanggan, Grup Produk, Produk, atau Paket Produk.',
                        'Satu voucher bisa dibuat untuk beberapa outlet sekaligus lewat Pilih Outlet (Multi Outlet).',
                        'Kolom Total Terpakai menunjukkan berapa kali voucher sudah dipakai.',
                    ],
                ],
                [
                    'name' => 'Loyalty Point: Reward',
                    'description' => 'Katalog reward tebus poin berupa produk gratis atau diskon.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'loyalty-rewards.index',
                    'access' => 'all',
                    'note' => 'Tebus poin dari kasir membutuhkan aplikasi Android versi terbaru.',
                    'howto' => [
                        'Klik tambah reward, lalu pilih jenis: Produk (gratis) atau Diskon.',
                        'Isi Besar Poin yang harus ditukar. Nama reward dibuat otomatis, tidak perlu diketik.',
                        'Reward Produk dipilih dari satu outlet, reward Diskon diisi nominal Rp atau persen.',
                        'Saldo poin dihitung per departemen outlet, jadi poin dari satu departemen tidak bisa dipakai di departemen lain.',
                    ],
                ],
                [
                    'name' => 'Loyalty Point: Poin per Produk',
                    'description' => 'Poin yang didapat pelanggan untuk tiap produk yang dibeli, diatur di detail produk.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'products.index',
                    'access' => 'all',
                    'note' => 'Poin otomatis dihitung saat transaksi selesai dan dibatalkan saat void atau refund.',
                ],
            ],
        ],
        [
            'key' => 'customer',
            'title' => 'Pelanggan & Supplier',
            'icon' => 'bi-people',
            'features' => [
                [
                    'name' => 'Pelanggan',
                    'description' => 'Data pelanggan, saldo poin, riwayat poin dan tebus poin, serta import dan export.',
                    'platforms' => ['back_office', 'pos_android', 'office_app'],
                    'route' => 'customers.index',
                    'access' => 'all',
                    'howto' => [
                        'Klik nama pelanggan untuk membuka profil. Tab "Riwayat Pesanan" berisi transaksinya.',
                        'Tab "Loyalty Point" menampilkan saldo, poin yang didapat, poin yang ditukar, dan poin yang dikembalikan akibat void atau refund.',
                        'Isi No HP agar pelanggan bisa mendapat poin. Pelanggan tanpa nomor HP tidak mendapat poin.',
                        'Banyak pelanggan sekaligus bisa dimasukkan lewat Import Pelanggan (Excel).',
                        'Di form pelanggan baru, pilih "Semua Outlet" agar pelanggan dapat dipakai di seluruh outlet.',
                    ],
                ],
                [
                    'name' => 'Jenis Pelanggan',
                    'description' => 'Pengelompokan pelanggan, dipakai juga untuk syarat voucher.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'customer-types.index',
                    'access' => 'all',
                ],
                [
                    'name' => 'Supplier',
                    'description' => 'Data pemasok untuk pembelian dan retur.',
                    'platforms' => ['back_office'],
                    'route' => 'suppliers.index',
                    'access' => 'all',
                ],
            ],
        ],
        [
            'key' => 'transaction',
            'title' => 'Transaksi & Pembayaran',
            'icon' => 'bi-receipt',
            'features' => [
                [
                    'name' => 'Pembelian',
                    'description' => 'Purchase order ke supplier, penerimaan barang, pembayaran, cetak, dan import PDF.',
                    'platforms' => ['back_office', 'office_app'],
                    'route' => 'purchases.index',
                    'access' => 'all',
                ],
                [
                    'name' => 'Retur Pembelian',
                    'description' => 'Pengembalian barang ke supplier beserta pembayarannya.',
                    'platforms' => ['back_office'],
                    'route' => 'purchases.index',
                    'access' => 'all',
                    'howto' => [
                        'Di halaman Pembelian, buka tab "Retur Pembelian".',
                        'Pilih Supplier, lalu pilih Nomor Pembelian (PO yang sudah diterima).',
                        'Pilih barang dan jumlah yang dikembalikan, isi Catatan Retur, lalu posting.',
                    ],
                ],
                [
                    'name' => 'Penjualan',
                    'description' => 'Daftar transaksi penjualan per status (butuh proses, selesai, pengembalian, dibatalkan) dan detailnya.',
                    'platforms' => ['back_office'],
                    'route' => 'sales.index',
                    'access' => 'all',
                    'howto' => [
                        'Gunakan tab di bagian atas: Butuh Proses, Selesai, Pengembalian, dan Dibatalkan.',
                        'Klik nomor transaksi untuk melihat Info Pesanan, Produk Pesanan, Catatan, dan Log.',
                        'Transaksi yang di-void atau di-refund muncul sebagai baris terpisah dengan akhiran -VOID atau -REFUND.',
                        'Void dan refund dilakukan dari aplikasi kasir, halaman ini hanya untuk melihat.',
                    ],
                ],
                [
                    'name' => 'Kasir: Order dan Pembayaran',
                    'description' => 'Order dine-in, take away, dan delivery, pembayaran tunggal atau dual, meja resto, dan catatan order.',
                    'platforms' => ['pos_android'],
                    'route' => null,
                    'access' => 'all',
                ],
                [
                    'name' => 'Kasir: Tahan Pesanan',
                    'description' => 'Menyimpan pesanan sementara lalu membukanya kembali.',
                    'platforms' => ['pos_android'],
                    'route' => null,
                    'access' => 'all',
                ],
                [
                    'name' => 'Kasir: Void dan Refund',
                    'description' => 'Pembatalan transaksi atau per item, dilindungi Pass Key.',
                    'platforms' => ['pos_android'],
                    'route' => null,
                    'access' => 'all',
                ],
                [
                    'name' => 'Kasir: Tebus Poin',
                    'description' => 'Pelanggan menukar poin dengan reward saat checkout.',
                    'platforms' => ['pos_android'],
                    'route' => null,
                    'access' => 'all',
                    'note' => 'Butuh aplikasi Android versi terbaru dan kolom database loyalty di server.',
                ],
                [
                    'name' => 'Kasir: Cetak Struk dan Dapur',
                    'description' => 'Cetak struk dan tiket dapur lewat printer Bluetooth.',
                    'platforms' => ['pos_android'],
                    'route' => null,
                    'access' => 'all',
                ],
                [
                    'name' => 'Layar Dapur',
                    'description' => 'Pesanan masuk untuk dapur dan penandaan item yang sudah dibuat.',
                    'platforms' => ['pos_android'],
                    'route' => null,
                    'access' => 'all',
                ],
                [
                    'name' => 'Shift Kasir',
                    'description' => 'Buka dan tutup shift beserta laporan penutupan.',
                    'platforms' => ['pos_android'],
                    'route' => null,
                    'access' => 'all',
                ],
            ],
        ],
        [
            'key' => 'report',
            'title' => 'Laporan & Pembukuan',
            'icon' => 'bi-bar-chart-line',
            'features' => [
                [
                    'name' => 'Laporan Rincian Penjualan',
                    'description' => 'Rincian tiap transaksi beserta diskon, pajak, laba, dan catatan kasir. Bisa diexport ke Excel.',
                    'platforms' => ['back_office', 'office_app'],
                    'route' => 'reports.sales-detail',
                    'access' => 'all',
                    'howto' => [
                        'Atur rentang tanggal (Dari, Sampai), lalu saring berdasarkan Outlet, Metode Pembayaran, atau Status Transaksi dan klik Terapkan. Reset mengembalikan semua filter.',
                        'Klik tombol Excel untuk mengunduh laporan sesuai filter. Kolom Catatan di Excel berisi catatan yang diisi kasir.',
                        'Transaksi dari Olsera bisa dimasukkan lewat "Import Transaksi Olsera".',
                    ],
                ],
                [
                    'name' => 'Laporan Penjualan per Item',
                    'description' => 'Penjualan dikelompokkan per produk, bisa diexport ke Excel.',
                    'platforms' => ['back_office'],
                    'route' => 'reports.sales-item',
                    'access' => 'all',
                ],
                [
                    'name' => 'Laporan Pelanggan per Produk',
                    'description' => 'Produk yang dibeli tiap pelanggan, bisa diexport ke Excel.',
                    'platforms' => ['back_office'],
                    'route' => 'reports.customer-product',
                    'access' => 'all',
                ],
                [
                    'name' => 'Email Laporan Harian',
                    'description' => 'Laporan penjualan dikirim otomatis ke email setiap pukul 07.00.',
                    'platforms' => ['back_office'],
                    'route' => 'settings.pos.report-email',
                    'access' => 'all',
                    'howto' => [
                        'Pilih Mode Pengiriman: per outlet atau per departemen.',
                        'Klik "Tambah Email Penerima" untuk menambah alamat yang menerima laporan.',
                        'Laporan terkirim otomatis setiap hari pukul 07.00 dan membutuhkan scheduler server berjalan.',
                    ],
                ],
                [
                    'name' => 'Rekap dan Ringkasan Produk',
                    'description' => 'Rekap penjualan dan ringkasan produk terjual langsung di kasir.',
                    'platforms' => ['pos_android'],
                    'route' => null,
                    'access' => 'all',
                ],
            ],
        ],
        [
            'key' => 'staff',
            'title' => 'Pegawai',
            'icon' => 'bi-person-badge',
            'features' => [
                [
                    'name' => 'Outlet',
                    'description' => 'Kelola outlet dan departemennya.',
                    'platforms' => ['back_office'],
                    'route' => 'outlets.index',
                    'access' => 'owner',
                ],
                [
                    'name' => 'Pegawai POS',
                    'description' => 'Akun kasir dan pegawai beserta level aksesnya.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'pos-users.index',
                    'access' => 'owner',
                ],
            ],
        ],
        [
            'key' => 'setting',
            'title' => 'Pengaturan',
            'icon' => 'bi-gear',
            'features' => [
                [
                    'name' => 'Pajak & Biaya',
                    'description' => 'Pajak dan service charge yang dipakai di kasir.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'settings.tax',
                    'access' => 'all',
                ],
                [
                    'name' => 'Metode Pembayaran',
                    'description' => 'Daftar metode pembayaran yang tersedia di kasir.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'payments.index',
                    'access' => 'all',
                ],
                [
                    'name' => 'Catatan Struk',
                    'description' => 'Teks tambahan yang dicetak pada struk.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'settings.pos.receipt',
                    'access' => 'all',
                ],
                [
                    'name' => 'Pass Key',
                    'description' => 'Kode otorisasi untuk aksi sensitif seperti void dan refund.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'settings.pos.pass-key',
                    'access' => 'all',
                ],
                [
                    'name' => 'Layout Meja Resto',
                    'description' => 'Pengaturan area dan meja untuk dine-in.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'settings.pos.resto.layout',
                    'access' => 'all',
                    'howto' => [
                        'Klik "Tambah Tempat & Meja" lalu isi Nama Tempat / Area (misalnya Indoor).',
                        'Isi Daftar Nama Meja untuk area tersebut.',
                        'Area dan mejanya bisa diubah lewat "Edit Tempat & Meja" atau dihapus.',
                    ],
                ],
                [
                    'name' => 'Food Delivery',
                    'description' => 'Harga produk per platform delivery dan import dari Olsera.',
                    'platforms' => ['back_office', 'pos_android'],
                    'route' => 'settings.pos.food-delivery',
                    'access' => 'all',
                    'howto' => [
                        'Pilih platform delivery, lalu klik "Tambah Produk" untuk memilih produk yang dijual di platform itu.',
                        'Gunakan "Preset Harga" untuk menaikkan (markup) atau menurunkan (markdown) harga semua produk platform sekaligus.',
                        'Harga satu produk juga bisa diubah langsung, dan platform bisa diaktifkan atau dinonaktifkan.',
                    ],
                ],
                [
                    'name' => 'Profil dan Ganti Password',
                    'description' => 'Data akun dan penggantian password.',
                    'platforms' => ['back_office'],
                    'route' => 'profile',
                    'access' => 'all',
                ],
                [
                    'name' => 'Tentang Aplikasi',
                    'description' => 'Versi aplikasi dan catatan perubahan.',
                    'platforms' => ['back_office'],
                    'route' => 'settings.about',
                    'access' => 'all',
                ],
            ],
        ],
    ],
];
