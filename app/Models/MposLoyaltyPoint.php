<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MposLoyaltyPoint extends Model
{
    public const SOURCE_ONLINE = 'ONLINE';

    public const SOURCE_OFFLINE = 'OFFLINE';

    public const TYPE_TRANSACTION = 'TRANSACTION';

    protected $table = 'mpos_loyalty_points';

    protected $primaryKey = 'nid';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = true;

    protected $fillable = [
        'cphone_norm',
        'nid_customer',
        'nid_outlet',
        'nid_dept',
        'ctransaction_source',
        'nid_transaction',
        'cnotransaction',
        'ctype',
        'npoint_earned',
        'npoint_redeemed',
        'dtransaction',
        'dexpired_at',
        'cnote',
    ];

    protected function casts(): array
    {
        return [
            'nid_customer' => 'integer',
            'nid_outlet' => 'integer',
            'nid_dept' => 'integer',
            'nid_transaction' => 'integer',
            'npoint_earned' => 'decimal:2',
            'npoint_redeemed' => 'decimal:2',
            'dtransaction' => 'datetime',
            'dexpired_at' => 'date',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(MposOutlet::class, 'nid_outlet', 'nid');
    }
}
