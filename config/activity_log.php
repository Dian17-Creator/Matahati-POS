<?php

use App\Models\MposBusiness;
use App\Models\MposCust;
use App\Models\MposCustType;
use App\Models\MposGrpProduct;
use App\Models\MposIngredients;
use App\Models\MposLoyaltyReward;
use App\Models\MposOutlet;
use App\Models\MposPassKeySetting;
use App\Models\MposPayment;
use App\Models\MposPriceCategory;
use App\Models\MposProduct;
use App\Models\MposProductPrice;
use App\Models\MposSupplier;
use App\Models\MposTaxSetting;
use App\Models\MposUser;
use App\Models\MposVoucher;

/*
|--------------------------------------------------------------------------
| Pengaturan log aktivitas data master
|--------------------------------------------------------------------------
|
| Dipakai trait App\Traits\LogsActivity. Setiap model punya:
| - module   : nama modul yang tampil di log
| - label    : kolom (atau relasi dengan notasi titik) sebagai nama data
| - excluded : kolom yang tidak dicatat (mis. stok yang berubah tiap penjualan)
| - masked   : kolom rahasia, nilainya ditampilkan sebagai ***
| - labels   : nama tampil untuk kolom
|
*/

return [
    /*
     * Kolom teknis yang tidak pernah dicatat pada model mana pun.
     */
    'ignored_fields' => [
        'created_at', 'updated_at', 'dcreated', 'dupdated', 'dedited_at', 'updated_by', 'dlast_transaction',
    ],

    /*
     * Kolom yang perbedaan huruf besar-kecilnya diabaikan (mis. ACTIVE dan Active dianggap sama).
     */
    'case_insensitive_fields' => ['cstatus'],

    /*
     * Batas jumlah kolom yang dirinci per kejadian.
     */
    'max_detail_fields' => 60,

    'models' => [
        MposProduct::class => [
            'module' => 'Produk',
            'label_with_outlet' => true,
            'label' => 'cname',
            'excluded' => ['nqty'],
            'labels' => [
                'cname' => 'Nama Produk',
                'nprice' => 'Harga POS',
                'nprice_online' => 'Harga Online',
                'nprice_buy' => 'Harga Beli',
                'nid_category' => 'Kategori (ID)',
                'nid_outlet' => 'Outlet (ID)',
                'csatuan' => 'Satuan',
                'csatuan_konversi' => 'Satuan Konversi',
                'nkonversi_qty' => 'Kuantitas Konversi',
                'cstatus' => 'Status',
                'nloyalty_point' => 'Loyalty Point',
                'cproduct_type' => 'Tipe Produk',
                'cphotos' => 'Foto',
                'ftrack_stock' => 'Lacak Stok',
                'fshare_stock' => 'Bagi Stok',
                'fcombo' => 'Paket Kombo',
                'dpublish_date' => 'Tanggal Terbit',
            ],
        ],
        MposProductPrice::class => [
            'module' => 'Harga',
            'label' => 'product.cname',
            'labels' => [
                'nprice' => 'Harga',
                'nqty_start' => 'Qty Mulai',
                'nid_cust_type' => 'Tipe Pelanggan (ID)',
            ],
        ],
        MposGrpProduct::class => [
            'module' => 'Kategori',
            'label_with_outlet' => true,
            'label' => 'cname',
            'labels' => [
                'cname' => 'Nama Kategori',
                'ftrack_stock' => 'Lacak Stok',
                'fshow_pos' => 'Tampil di POS',
            ],
        ],
        MposIngredients::class => [
            'module' => 'Bahan Baku',
            'label_with_outlet' => true,
            'label' => 'cname',
            'excluded' => ['nstock'],
            'labels' => [
                'cname' => 'Nama Bahan',
                'csatuan' => 'Satuan',
                'nprice' => 'Harga',
            ],
        ],
        MposCust::class => [
            'module' => 'Pelanggan',
            'label_with_outlet' => true,
            'label' => 'cname',
            'labels' => [
                'cname' => 'Nama',
                'cphone' => 'Telepon',
                'cemail' => 'Email',
                'caddress' => 'Alamat',
                'cmembership_no' => 'No. Member',
                'nid_type' => 'Tipe Pelanggan (ID)',
                'factive' => 'Aktif',
                'dbirth' => 'Tanggal Lahir',
            ],
        ],
        MposCustType::class => [
            'module' => 'Tipe Pelanggan',
            'label_with_outlet' => true,
            'label' => 'cname',
            'labels' => ['cname' => 'Nama'],
        ],
        MposPriceCategory::class => [
            'module' => 'Kategori Harga',
            'label_with_outlet' => true,
            'label' => 'cname',
            'labels' => ['cname' => 'Nama'],
        ],
        MposVoucher::class => [
            'module' => 'Voucher',
            'label_with_outlet' => true,
            'label' => 'ckode',
            'labels' => [
                'ckode' => 'Kode',
                'cdesc' => 'Deskripsi',
                'dstart' => 'Mulai',
                'dend' => 'Berakhir',
                'nqty' => 'Kuota',
                'nmin_spend' => 'Min. Belanja',
                'ndisc_percent' => 'Diskon (%)',
                'ndisc_amount' => 'Diskon (Rp)',
                'cstatus' => 'Status',
            ],
            'excluded' => ['nredeem'],
        ],
        MposPayment::class => [
            'module' => 'Metode Bayar',
            'label_with_outlet' => true,
            'label' => 'cname',
            'labels' => ['cname' => 'Nama'],
        ],
        MposSupplier::class => [
            'module' => 'Supplier',
            'label_with_outlet' => true,
            'label' => 'cname',
            'labels' => [
                'cname' => 'Nama',
                'ccontact_person' => 'Kontak',
                'cphone' => 'Telepon',
                'cemail' => 'Email',
                'caddress' => 'Alamat',
                'factive' => 'Aktif',
            ],
        ],
        MposLoyaltyReward::class => [
            'module' => 'Reward Loyalty',
            'label_with_outlet' => true,
            'label' => 'cname',
            'labels' => [
                'cname' => 'Nama',
                'npoint_required' => 'Poin Dibutuhkan',
                'ndiscount_value' => 'Nilai Diskon',
                'bactive' => 'Aktif',
            ],
        ],
        MposOutlet::class => [
            'module' => 'Outlet',
            'label' => 'cname',
            'labels' => [
                'cname' => 'Nama Outlet',
                'ctransaction_type' => 'Tipe Transaksi',
                'nid_dept' => 'Department (ID)',
                'nid_business' => 'Bisnis (ID)',
            ],
        ],
        MposUser::class => [
            'module' => 'User POS',
            'label' => 'user.name',
            'labels' => [
                'nid_outlet' => 'Outlet (ID)',
                'fowner' => 'Owner',
                'fspv' => 'SPV',
                'fcashier' => 'Kasir',
                'fcaptain' => 'Captain',
            ],
        ],
        MposBusiness::class => [
            'module' => 'Bisnis',
            'label' => 'cbusinessname',
            'labels' => [
                'cbusinessname' => 'Nama Bisnis',
                'factive' => 'Aktif',
            ],
        ],
        MposTaxSetting::class => [
            'module' => 'Pajak',
            'label' => 'ctax_name',
            'labels' => [
                'ctax_name' => 'Nama Pajak',
                'ntax_percent' => 'Persentase Pajak',
                'nservice_charge_percent' => 'Service Charge (%)',
                'bis_tax_included' => 'Pajak Termasuk Harga',
                'creceipt_title' => 'Judul Struk',
                'creceipt_note' => 'Catatan Struk',
            ],
        ],
        MposPassKeySetting::class => [
            'module' => 'Pass Key',
            'label' => 'outlet.cname',
            'masked' => ['cpasskey_unpaid', 'cpasskey_paid', 'cpasskey_discount', 'cpasskey_customer'],
            'labels' => [
                'bpasskey_unpaid_active' => 'Pass Key Belum Bayar Aktif',
                'cpasskey_unpaid' => 'Pass Key Belum Bayar',
                'bpasskey_paid_active' => 'Pass Key Sudah Bayar Aktif',
                'cpasskey_paid' => 'Pass Key Sudah Bayar',
                'bpasskey_discount_active' => 'Pass Key Diskon Aktif',
                'cpasskey_discount' => 'Pass Key Diskon',
                'bpasskey_customer_active' => 'Pass Key Pelanggan Aktif',
                'cpasskey_customer' => 'Pass Key Pelanggan',
            ],
        ],
    ],
];
