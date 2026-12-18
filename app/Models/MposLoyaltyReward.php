<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MposLoyaltyReward extends Model
{
    use LogsActivity;
    public const TYPE_DISCOUNT = 'DISCOUNT';

    public const TYPE_PRODUCT = 'PRODUCT';

    public const DISCOUNT_AMOUNT = 'AMOUNT';

    public const DISCOUNT_PERCENT = 'PERCENT';

    protected $table = 'mpos_loyalty_reward';

    protected $primaryKey = 'nid';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = true;

    protected $fillable = [
        'cname',
        'ctype',
        'npoint_required',
        'cdiscount_type',
        'ndiscount_value',
        'nid_product',
        'nproduct_qty',
        'nid_outlet',
        'nid_dept',
        'bactive',
    ];

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(MposOutlet::class, 'nid_outlet', 'nid');
    }

    protected function casts(): array
    {
        return [
            'npoint_required' => 'decimal:2',
            'ndiscount_value' => 'decimal:2',
            'nid_product' => 'integer',
            'nproduct_qty' => 'decimal:2',
            'nid_outlet' => 'integer',
            'nid_dept' => 'integer',
            'bactive' => 'boolean',
        ];
    }
}
