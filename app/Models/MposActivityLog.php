<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MposActivityLog extends Model
{
    public const ACTION_CREATE = 'CREATE';

    public const ACTION_UPDATE = 'UPDATE';

    public const ACTION_DELETE = 'DELETE';

    public const ACTION_POST = 'POST';

    public const ACTION_CANCEL = 'CANCEL';

    public const ACTION_LOGIN = 'LOGIN';

    public const ACTION_LOGOUT = 'LOGOUT';

    public const ACTION_LOGIN_FAILED = 'LOGIN_FAILED';

    public const ACTION_VOID = 'VOID';

    public const ACTION_VOID_ITEM = 'VOID_ITEM';

    public const ACTION_REFUND = 'REFUND';

    public const ACTION_REFUND_ITEM = 'REFUND_ITEM';

    public const SOURCE_WEB = 'WEB';

    public const SOURCE_API = 'API';

    public const SOURCE_SYSTEM = 'SYSTEM';

    protected $table = 'mpos_activity_log';

    protected $primaryKey = 'nid';

    public $timestamps = false;

    protected $fillable = [
        'dcreated_at',
        'nid_user',
        'cuser_name',
        'nid_outlet',
        'cmodule',
        'caction',
        'centity_type',
        'nentity_id',
        'nparent_entity_id',
        'centity_label',
        'cdescription',
        'csource',
        'crequest_url',
        'cip_address',
        'cuser_agent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dcreated_at' => 'datetime',
            'nid_user' => 'integer',
            'nid_outlet' => 'integer',
            'nentity_id' => 'integer',
            'nparent_entity_id' => 'integer',
        ];
    }

    public function details(): HasMany
    {
        return $this->hasMany(MposActivityDetail::class, 'nid_activity', 'nid');
    }
}
