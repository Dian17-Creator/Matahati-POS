<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MposLoyaltySetting extends Model
{
    public const SCOPE_OUTLET = 'OUTLET';

    public const SCOPE_DEPARTMENT = 'DEPARTMENT';

    public const SCOPE_ALL = 'ALL';

    protected $table = 'mpos_loyalty_setting';

    protected $primaryKey = 'nid';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = true;

    protected $fillable = [
        'cscope',
        'nid_outlet',
        'nid_dept',
        'bactive',
        'nredeem_points',
        'nredeem_discount',
        'nredeem_max_discount',
        'nexpiry_months',
    ];

    protected function casts(): array
    {
        return [
            'nid_outlet' => 'integer',
            'nid_dept' => 'integer',
            'bactive' => 'boolean',
            'nredeem_points' => 'decimal:2',
            'nredeem_discount' => 'decimal:2',
            'nredeem_max_discount' => 'decimal:2',
            'nexpiry_months' => 'integer',
        ];
    }
}
