<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MposCust extends Model
{
    use HasFactory;

    protected $table = 'mpos_cust';

    protected $primaryKey = 'nid';
    public $timestamps = false;
    protected $fillable = [
        'nid_type',
        'cname',
        'cgender',
        'cmembership_no',
        'cphone',
        'dbirth',
        'cnotes',
        'cemail',
        'caddress',
        'cpostal_code',
        'ccountry',
        'cprovince',
        'ccity',
        'cdistrict',
        'nid_outlet',
        'factive',
        'dlast_transaction',
    ];

    protected function casts(): array
    {
        return [
            'nid_type' => 'integer',
            'dbirth' => 'date:Y-m-d',
            'factive' => 'boolean',
            'dlast_transaction' => 'datetime',
        ];
    }

    /**
     * Normalisasi nomor HP ke format 62xxxxxxxxxx. Mengembalikan null bila kosong atau tidak valid.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $normalized = $digits;
        } elseif (str_starts_with($digits, '0')) {
            $normalized = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $normalized = '62'.$digits;
        } else {
            $normalized = $digits;
        }

        $length = strlen($normalized);

        return $length >= 10 && $length <= 15 ? $normalized : null;
    }

    public function type()
    {
        return $this->belongsTo(
            MposCustType::class,
            'nid_type',
            'nid'
        );
    }

    public function sales()
    {
        return $this->hasMany(
            MposSalesH::class,
            'nid_customer',
            'nid'
        );
    }

    public function outlet()
    {
        return $this->belongsTo(MposOutlet::class, 'nid_outlet', 'nid');
    }

    public function custType()
    {
        return $this->belongsTo(MposCustType::class, 'nid_type', 'nid');
    }

    public function customerType()
    {
        return $this->belongsTo(MposCustType::class, 'nid_type', 'nid');
    }
}
