<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MposCustType extends Model
{
    use LogsActivity;
    use HasFactory;

    protected $table = 'mpos_cust_type';

    protected $primaryKey = 'nid';

    public $incrementing = true;
    protected $keyType = 'int';

    public $timestamps = false; // Assuming no timestamps as per description

    protected $fillable = [
        'cname',
        'nid_outlet',
    ];

    public function customers()
    {
        return $this->hasMany(
            MposCust::class,
            'nid_type',
            'nid'
        );
    }

    public function outlet()
    {
        return $this->belongsTo(MposOutlet::class, 'nid_outlet', 'nid');
    }

    public function vouchers(): BelongsToMany
    {
        return $this->belongsToMany(
            MposVoucher::class,
            'mpos_voucher_cust_type',
            'nid_cust_type',
            'nid_voucher',
            'nid',
            'nid'
        );
    }
}
