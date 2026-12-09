<?php

/**
 * Catatan perubahan per versi. Versi terbaru di paling atas.
 * Kunci "changes": Baru, Ubah, Perbaiki.
 */
return [
    [
        'version' => '1.0.0',
        'date' => '2026-12-09',
        'changes' => [
            'Baru' => [
                'Loyalty point: poin per produk, saldo poin pelanggan, dan riwayat poin di halaman pelanggan.',
                'Import poin loyalty dari Excel untuk pelanggan (saldo awal) dan produk.',
                'Laporan penjualan harian dikirim ke email per outlet atau per departemen.',
                'Halaman Tentang Aplikasi dan keterangan versi di sidebar.',
            ],
            'Ubah' => [
                'Form tambah pelanggan: semua outlet tercentang secara default, ditambah pilihan Semua Outlet.',
            ],
            'Perbaiki' => [
                'Penerima email laporan yang sudah dihapus tidak muncul kembali setelah halaman dimuat ulang.',
            ],
        ],
    ],
];
