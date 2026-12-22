<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MposUser extends Model
{
    use LogsActivity;
    use HasFactory;

    protected $table = 'mpos_user';

    protected $primaryKey = 'nid';

    public $timestamps = false;

    protected $fillable = [
        'nid_user',
        'nid_outlet',
        'fowner',
        'fspv',
        'fcashier',
        'fcaptain',
        'freport',
    ];

    protected function casts(): array
    {
        return [
            'fowner' => 'boolean',
            'fspv' => 'boolean',
            'fcashier' => 'boolean',
            'fcaptain' => 'boolean',
            'freport' => 'boolean',
        ];
    }

    protected $appends = ['cname', 'name'];

    public function getCnameAttribute(): ?string
    {
        return $this->user->cname ?? $this->user->name ?? null;
    }

    public function getNameAttribute(): ?string
    {
        return $this->user->cname ?? $this->user->name ?? null;
    }

    public function user()
    {
        return $this->belongsTo(
            Muser::class,
            'nid_user',
            'nid'
        );
    }

    public function spvOutlets()
    {
        return $this->hasMany(
            MposUserSpv::class,
            'nid_user',
            'nid_user'
        );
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
            'nid_user',
            'nid'
        );
    }
}
