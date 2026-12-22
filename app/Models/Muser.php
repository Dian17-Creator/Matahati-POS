<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Laravel\Sanctum\HasApiTokens;

class Muser extends Authenticatable
{
    use HasApiTokens, HasFactory;
    protected $table = 'muser';
    protected $primaryKey = 'nid';
    public $timestamps = false;

    private ?bool $cachedIsCashierLevel = null;

    private ?bool $cachedIsReportLevel = null;

    protected $fillable = [
        'cemail',
        'cmailaddress',
        'cphone',
        'cktp',
        'cname',
        'cfullname',
        'caccnumber',
        'cpassword',
        'dtanggalmasuk',
        'dcreated',
        'fadmin',
        'fsuper',
        'fhrd',
        'factive',
        'fsenior',
        'niddept',
        'niddeptpayroll',
        'cdeptname',
        'finger_id',
        'rekening_id',
        'bank',
        'fface_approved',
        'fnotif',
    ];
    protected $hidden = [
        'cpassword',
    ];
    protected $casts = [
        'dcreated' => 'datetime:Y-m-d H:i:s',
        'fadmin' => 'boolean',
        'fsuper' => 'boolean',
        'fhrd' => 'boolean',
        'fsenior' => 'boolean',
        'finger_id' => 'integer',
        'factive' => 'boolean',
        'fnotif' => 'boolean',
        'fface_approved' => 'boolean',
    ];

    protected $appends = ['name'];

    public function getNameAttribute(): ?string
    {
        return $this->cname ?? $this->cfullname ?? null;
    }
    public function getAuthPassword()
    {
        return $this->cpassword;
    }

    public function getAuthPasswordName()
    {
        return 'cpassword';
    }
    public function isSuperAdmin()
    {
        return $this->fsuper == 1;
    }
    public function isAdmin()
    {
        return $this->fadmin == 1;
    }
    public function isHrd()
    {
        return $this->fhrd == 1;
    }
    public function isSenior()
    {
        return $this->fsenior == 1;
    }

    public function posUser()
    {
        return $this->hasOne(MposUser::class, 'nid_user', 'nid');
    }

    public function posUsers()
    {
        return $this->hasMany(MposUser::class, 'nid_user', 'nid');
    }

    public function isOwner()
    {
        if ($this->posUser && (bool) $this->posUser->fowner) {
            return true;
        }

        return $this->posUsers()->where('fowner', 1)->exists();
    }

    public function spvOutlets()
    {
        return $this->hasMany(MposUserSpv::class, 'nid_user', 'nid');
    }

    /**
     * Determine whether this user is strictly at the Report level in POS
     * (has freport = 1 and no other POS role such as Owner, SPV, Captain, or Cashier).
     * Report users may only open the report menu in the web back-office.
     */
    public function isReportLevel(): bool
    {
        if ($this->cachedIsReportLevel !== null) {
            return $this->cachedIsReportLevel;
        }

        $posRoles = $this->posUsers()->get(['fowner', 'fspv', 'fcaptain', 'fcashier', 'freport']);

        $hasReportRole = $posRoles->contains(fn (MposUser $row): bool => (bool) $row->freport);
        $hasOtherRole = $posRoles->contains(
            fn (MposUser $row): bool => (bool) ($row->fowner || $row->fspv || $row->fcaptain || $row->fcashier)
        );

        return $this->cachedIsReportLevel = $hasReportRole && ! $hasOtherRole;
    }

    public function isSpv()
    {
        if ($this->isReportLevel()) {
            return false;
        }

        if ($this->posUser && (bool) $this->posUser->fspv) {
            return true;
        }

        if ($this->spvOutlets()->exists()) {
            return true;
        }

        return $this->posUsers()->where('fspv', 1)->exists();
    }

    public function isOwnerLevel(): bool
    {
        // 1. Direct Owner in POS (fowner = 1)
        if ($this->isOwner()) {
            return true;
        }

        // 2. If user is assigned as SPV, Captain, Cashier, or Report in POS without owner, they are below owner level
        if ($this->isReportLevel() || $this->isSpv()) {
            return false;
        }

        $hasLowerPosRole = $this->posUsers()
            ->where(function ($q) {
                $q->where('fcaptain', 1)
                  ->orWhere('fcashier', 1)
                  ->orWhere('fspv', 1);
            })
            ->exists();

        if ($hasLowerPosRole) {
            return false;
        }

        // 3. Super Admin or Admin from muser
        return (bool) ($this->isSuperAdmin() || $this->isAdmin());
    }

    /**
     * Determine whether this user is strictly at the Cashier level in POS
     * (has fcashier = 1 and no higher POS role such as Owner, SPV, or Captain).
     */
    public function isCashierLevel(): bool
    {
        if ($this->cachedIsCashierLevel !== null) {
            return $this->cachedIsCashierLevel;
        }

        if ($this->isOwner() || $this->isSpv()) {
            return $this->cachedIsCashierLevel = false;
        }

        $hasCaptainRole = $this->posUsers()->where('fcaptain', 1)->exists();
        if ($hasCaptainRole) {
            return $this->cachedIsCashierLevel = false;
        }

        $hasCashierRole = ($this->posUser && (bool) $this->posUser->fcashier)
            || $this->posUsers()->where('fcashier', 1)->exists();

        return $this->cachedIsCashierLevel = $hasCashierRole;
    }

    /**
     * Determine whether this user is allowed to perform Create/Update/Delete
     * operations in the web back-office.
     */
    public function canModifyWebData(): bool
    {
        return ! $this->isCashierLevel();
    }

    public function getRoleNameAttribute(): string
    {
        if ($this->isOwner()) {
            return 'Owner';
        }

        $posUser = $this->posUser ?: $this->posUsers()->first();

        if ($posUser && $posUser->fspv) {
            return 'Supervisor';
        }

        if ($posUser && $posUser->fcaptain) {
            return 'Captain';
        }

        if ($posUser && $posUser->fcashier) {
            return 'Kasir';
        }

        if ($posUser && $posUser->freport) {
            return 'Laporan';
        }

        if ($this->isSpv()) {
            return 'Supervisor';
        }

        if ($this->isSuperAdmin()) {
            return 'Super Admin';
        }

        if ($this->isAdmin()) {
            return 'Admin';
        }

        return $this->cdeptname ?: 'Staff';
    }

    public function department()
    {
        return $this->belongsTo(Mdepartment::class, 'niddept', 'nid');
    }
}
