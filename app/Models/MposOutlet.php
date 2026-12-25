<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MposOutlet extends Model
{
    use LogsActivity;
    use HasFactory;


    public const TRANSACTION_TYPE_ONLINE = 'ONLINE';

    public const TRANSACTION_TYPE_OFFLINE = 'OFFLINE';

    public const TRANSACTION_TYPES = [
        self::TRANSACTION_TYPE_ONLINE,
        self::TRANSACTION_TYPE_OFFLINE,
    ];

    protected $table = 'mpos_outlet';

    protected $primaryKey = 'nid';

    public $timestamps = false;

    protected $fillable = [
        'nid_dept',
        'nid_business',
        'cname',
        'ctransaction_type',
        'ccode_trx',
    ];

    /**
     * Karakter untuk kode transaksi OFFLINE (tanpa 0/O dan 1/I agar mudah dibaca).
     */
    private const OFFLINE_CODE_LETTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const OFFLINE_CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const CODE_GENERATION_MAX_ATTEMPTS = 50;

    /**
     * Buat kode transaksi 3 karakter yang unik di seluruh outlet.
     * ONLINE: 3 digit angka (100-999). OFFLINE: huruf+angka, minimal 1 huruf.
     * Panggil di dalam DB transaction agar pengecekan unik konsisten.
     */
    public static function generateUniqueTransactionCode(string $transactionType): string
    {
        $isOffline = strtoupper($transactionType) === self::TRANSACTION_TYPE_OFFLINE;

        for ($attempt = 0; $attempt < self::CODE_GENERATION_MAX_ATTEMPTS; $attempt++) {
            $code = $isOffline ? self::randomOfflineCode() : (string) random_int(100, 999);

            if (! static::where('ccode_trx', $code)->lockForUpdate()->exists()) {
                return $code;
            }
        }

        throw new \RuntimeException('Gagal membuat kode transaksi outlet yang unik. Coba lagi.');
    }

    private static function randomOfflineCode(): string
    {
        $chars = [];
        for ($i = 0; $i < 3; $i++) {
            $chars[] = self::OFFLINE_CODE_CHARS[random_int(0, strlen(self::OFFLINE_CODE_CHARS) - 1)];
        }

        if (! preg_match('/[A-Z]/', implode('', $chars))) {
            $chars[random_int(0, 2)] = self::OFFLINE_CODE_LETTERS[random_int(0, strlen(self::OFFLINE_CODE_LETTERS) - 1)];
        }

        return implode('', $chars);
    }

    public function resolvedTransactionType(): string
    {
        return strtoupper(trim((string) ($this->ctransaction_type ?? ''))) === self::TRANSACTION_TYPE_OFFLINE
            ? self::TRANSACTION_TYPE_OFFLINE
            : self::TRANSACTION_TYPE_ONLINE;
    }

    public function isOfflineTransaction(): bool
    {
        return $this->resolvedTransactionType() === self::TRANSACTION_TYPE_OFFLINE;
    }

    public static function resolveTransactionTypeForOutlet(?int $outletId): ?string
    {
        if (! $outletId || $outletId <= 0) {
            return null;
        }

        $outlet = static::find($outletId);

        return $outlet ? $outlet->resolvedTransactionType() : self::TRANSACTION_TYPE_ONLINE;
    }


    /**
     * ID outlet yang diberikan beserta outlet lain dalam bisnis yang sama.
     *
     * @param  array<int, int>  $outletIds
     * @return array<int, int>
     */
    public static function idsSharingBusiness(array $outletIds): array
    {
        $businessIds = static::whereIn('nid', $outletIds)->whereNotNull('nid_business')->pluck('nid_business');

        return static::whereIn('nid_business', $businessIds)
            ->pluck('nid')
            ->merge($outletIds)
            ->map(fn ($outletId): int => (int) $outletId)
            ->unique()
            ->values()
            ->all();
    }

    public function posUsers()
    {
        return $this->hasMany(
            MposUser::class,
            'nid_outlet',
            'nid'
        );
    }

    public function products()
    {
        return $this->hasMany(
            MposProduct::class,
            'nid_outlet',
            'nid'
        );
    }

    public function ingredients()
    {
        return $this->hasMany(
            MposIngredients::class,
            'nid_outlet',
            'nid'
        );
    }

    public function sales()
    {
        return $this->hasMany(
            MposSalesH::class,
            'nid_outlet',
            'nid'
        );
    }

    public function offlineSales()
    {
        return $this->hasMany(
            MposSalesoffH::class,
            'nid_outlet',
            'nid'
        );
    }

    public function taxSettings()
    {
        return $this->hasMany(
            MposTaxSetting::class,
            'nid_outlet',
            'nid'
        );
    }

    public function business()
    {
        return $this->belongsTo(MposBusiness::class, 'nid_business', 'nid');
    }

    public function department()
    {
        return $this->belongsTo(Mdepartment::class, 'nid_dept', 'nid');
    }
}
