<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Metode HPP barang bonus (item PO dengan harga 0)
    |--------------------------------------------------------------------------
    |
    | allocate : biaya pembelian dibagi ke semua unit (termasuk bonus) sehingga
    |            total nilai persediaan sama dengan total yang dibayar.
    | zero     : barang bonus bernilai 0, harga rata-rata turun.
    |
    */
    'bonus_cost_method' => env('POS_BONUS_COST_METHOD', 'allocate'),

];
