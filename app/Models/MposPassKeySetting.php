<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MposPassKeySetting extends Model
{
    use LogsActivity;
    use HasFactory;

    protected $table = 'mpos_pass_key_setting';

    protected $primaryKey = 'nid';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = true;

    protected $fillable = [
        'nid_outlet',
        'bpasskey_unpaid_active',
        'cpasskey_unpaid',
        'bpasskey_paid_active',
        'cpasskey_paid',
        'bpasskey_discount_active',
        'cpasskey_discount',
        'bpasskey_customer_active',
        'cpasskey_customer',
    ];

    protected function casts(): array
    {
        return [
            'nid_outlet' => 'integer',
            'bpasskey_unpaid_active' => 'boolean',
            'bpasskey_paid_active' => 'boolean',
            'bpasskey_discount_active' => 'boolean',
            'bpasskey_customer_active' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(MposOutlet::class, 'nid_outlet', 'nid');
    }

    public static function getForOutlet(int $outletId): ?self
    {
        return static::where('nid_outlet', $outletId)->first();
    }
}
