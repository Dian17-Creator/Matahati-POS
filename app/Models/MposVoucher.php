<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MposVoucher extends Model
{
    use LogsActivity;
    use HasFactory;

    protected $table = 'mpos_voucher';

    protected $primaryKey = 'nid';

    public $timestamps = false;

    protected $fillable = [
        'nid_outlet',
        'ckode',
        'cdesc',
        'dstart',
        'dend',
        'nqty',
        'nredeem',
        'nmin_spend',
        'ndisc_percent',
        'ndisc_amount',
        'cstatus',
    ];

    protected function casts(): array
    {
        return [
            'nid_outlet' => 'integer',
            'dstart' => 'date',
            'dend' => 'date',

            'nqty' => 'integer',
            'nredeem' => 'integer',

            'nmin_spend' => 'decimal:2',
            'ndisc_percent' => 'decimal:2',
            'ndisc_amount' => 'decimal:2',
        ];
    }

    public function outlet()
    {
        return $this->belongsTo(
            MposOutlet::class,
            'nid_outlet',
            'nid'
        );
    }

    public function sales()
    {
        return $this->hasMany(
            MposSalesH::class,
            'nid_voucher',
            'nid'
        );
    }

    public function grpProducts(): BelongsToMany
    {
        return $this->belongsToMany(
            MposGrpProduct::class,
            'mpos_voucher_grp_product',
            'nid_voucher',
            'nid_grp_product',
            'nid',
            'nid'
        );
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(
            MposProduct::class,
            'mpos_voucher_product',
            'nid_voucher',
            'nid_product',
            'nid',
            'nid'
        );
    }

    public function custTypes(): BelongsToMany
    {
        return $this->belongsToMany(
            MposCustType::class,
            'mpos_voucher_cust_type',
            'nid_voucher',
            'nid_cust_type',
            'nid',
            'nid'
        );
    }

    public function comboProducts(): BelongsToMany
    {
        return $this->belongsToMany(
            MposProduct::class,
            'mpos_voucher_combo',
            'nid_voucher',
            'nid_combo_product',
            'nid',
            'nid'
        );
    }
}
