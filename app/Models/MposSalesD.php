<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MposSalesD extends Model
{
    use HasFactory;

    protected $table = 'mpos_sales_d';

    protected $primaryKey = 'nid';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'nid_transaction',
        'nid_product',
        'cname',
        'nqty',
        'nqty_void',
        'nqty_refund',
        'nprice',
        'ncost',
        'nsubtotal',
        'cnote',
        'ftake_away',
        'bis_reward',
        'nqty_sent',
        'nqty_served',
        'dserved_at',
        'nid_served_by',
    ];

    protected function casts(): array
    {
        return [
            'nid_transaction' => 'integer',
            'nid_product' => 'integer',
            'nid_served_by' => 'integer',
            'dserved_at' => 'datetime',

            'ftake_away' => 'integer',
            'nqty' => 'integer',
            'nqty_void' => 'integer',
            'nqty_refund' => 'integer',
            'nqty_sent' => 'integer',
            'nqty_served' => 'integer',

            'nprice' => 'decimal:2',
            'ncost' => 'decimal:2',
            'nsubtotal' => 'decimal:2',

            'dcreated' => 'datetime',
        ];
    }

    public function transaction()
    {
        return $this->belongsTo(
            MposSalesH::class,
            'nid_transaction',
            'nid'
        );
    }

    public function product()
    {
        return $this->belongsTo(
            MposProduct::class,
            'nid_product',
            'nid'
        );
    }
}
