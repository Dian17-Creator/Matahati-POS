<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MposLoyaltyRedemption extends Model
{
    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_REVERSED = 'REVERSED';

    public const SOURCE_ONLINE = 'ONLINE';

    public const SOURCE_OFFLINE = 'OFFLINE';

    protected $table = 'mpos_loyalty_redemption';

    protected $primaryKey = 'nid';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = true;

    protected $fillable = [
        'ctransaction_source',
        'nid_transaction',
        'cnotransaction',
        'nid_customer',
        'cphone_norm',
        'nid_outlet',
        'nid_reward',
        'nseq',
        'cclient_ref',
        'cname_reward',
        'ctype',
        'npoint_used',
        'ndiscount_amount',
        'nid_product',
        'nproduct_qty',
        'cstatus',
        'dredeemed_at',
        'dreversed_at',
    ];

    protected function casts(): array
    {
        return [
            'nid_transaction' => 'integer',
            'nid_customer' => 'integer',
            'nid_outlet' => 'integer',
            'npoint_used' => 'decimal:2',
            'ndiscount_amount' => 'decimal:2',
            'nid_product' => 'integer',
            'nproduct_qty' => 'decimal:2',
            'dredeemed_at' => 'datetime',
            'dreversed_at' => 'datetime',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(MposOutlet::class, 'nid_outlet', 'nid');
    }
}
