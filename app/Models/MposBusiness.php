<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MposBusiness extends Model
{
    use LogsActivity;
    protected $table = 'mpos_business';

    protected $primaryKey = 'nid';

    public $timestamps = false;

    protected $fillable = [
        'cbusinessname',
        'factive',
    ];

    protected function casts(): array
    {
        return [
            'factive' => 'boolean',
        ];
    }

    public function outlets(): HasMany
    {
        return $this->hasMany(MposOutlet::class, 'nid_business', 'nid');
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(
            MposCust::class,
            'mpos_customer_business',
            'nid_business',
            'nid_customer',
            'nid',
            'nid'
        );
    }
}
