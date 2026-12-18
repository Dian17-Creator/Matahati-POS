<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MposActivityDetail extends Model
{
    public const TYPE_FIELD = 'FIELD';

    public const TYPE_ITEM = 'ITEM';

    protected $table = 'mpos_activity_detail';

    protected $primaryKey = 'nid';

    public $timestamps = false;

    protected $fillable = [
        'nid_activity',
        'cdetail_type',
        'nid_ref',
        'cref_label',
        'cfield_name',
        'cfield_label',
        'cold_value',
        'cnew_value',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MposActivityLog::class, 'nid_activity', 'nid');
    }
}
