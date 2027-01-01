<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MposCust extends Model
{
    use LogsActivity;
    use HasFactory;

    protected $table = 'mpos_cust';

    protected $primaryKey = 'nid';
    public $timestamps = false;
    protected $fillable = [
        'nid_type',
        'cname',
        'cgender',
        'cmembership_no',
        'cphone',
        'dbirth',
        'cnotes',
        'cemail',
        'caddress',
        'cpostal_code',
        'ccountry',
        'cprovince',
        'ccity',
        'cdistrict',
        'nid_outlet',
        'factive',
        'dlast_transaction',
    ];

    protected function casts(): array
    {
        return [
            'nid_type' => 'integer',
            'dbirth' => 'date:Y-m-d',
            'factive' => 'boolean',
            'dlast_transaction' => 'datetime',
        ];
    }

    /**
     * Nomor HP selalu disimpan dalam format +62xxxxxxxxxx (semua jalur simpan: web, API kasir, import).
     */
    protected function cphone(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => static::formatPhoneForStorage($value),
        );
    }

    /**
     * Format penyimpanan nomor HP: +62xxxxxxxxxx. Nomor kosong menjadi null, nomor yang tidak valid
     * (terlalu pendek / panjang) disimpan apa adanya agar data tidak hilang.
     */
    public static function formatPhoneForStorage(?string $phone): ?string
    {
        $trimmed = trim((string) $phone);

        if ($trimmed === '') {
            return null;
        }

        $normalized = static::normalizePhone($trimmed);

        return $normalized !== null ? '+'.$normalized : $trimmed;
    }

    /**
     * Normalisasi nomor HP ke format 62xxxxxxxxxx. Mengembalikan null bila kosong atau tidak valid.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $normalized = $digits;
        } elseif (str_starts_with($digits, '0')) {
            $normalized = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $normalized = '62'.$digits;
        } else {
            $normalized = $digits;
        }

        $length = strlen($normalized);

        return $length >= 10 && $length <= 15 ? $normalized : null;
    }

    /**
     * Cari customer dengan nomor HP yang sama (format 08.., 62.., +62.. dianggap sama)
     * di antara customer yang terlihat di outlet-outlet tersebut.
     *
     * @param  array<int, int>  $outletIds
     */
    public static function findByPhoneInOutlets(?string $phone, array $outletIds): ?self
    {
        $normalized = static::normalizePhone($phone);

        if ($normalized === null) {
            return null;
        }

        $variants = [$normalized, '+'.$normalized];
        if (str_starts_with($normalized, '62')) {
            $local = substr($normalized, 2);
            array_push($variants, '0'.$local, $local);
        }

        return static::whereIn('cphone', $variants)
            ->visibleInOutlets($outletIds)
            ->orderBy('nid')
            ->first();
    }

    public function type()
    {
        return $this->belongsTo(
            MposCustType::class,
            'nid_type',
            'nid'
        );
    }

    public function sales()
    {
        return $this->hasMany(
            MposSalesH::class,
            'nid_customer',
            'nid'
        );
    }

    public function outlet()
    {
        return $this->belongsTo(MposOutlet::class, 'nid_outlet', 'nid');
    }

    /**
     * Relasi dan agregat yang dipakai CustomersExport.
     */
    public function scopeWithExportData(Builder $query): Builder
    {
        return $query->with(['type', 'outlet'])
            ->withMax('sales', 'dtransaction')
            ->withCount(['sales' => function (Builder $sales): void {
                $sales->whereNotIn('cstatus', ['CANCELLED', 'DRAFT', 'VOID', 'REFUND']);
            }]);
    }

    /**
     * Customer yang terlihat di outlet tertentu: outlet asalnya cocok, atau salah satu bisnisnya
     * (tabel pivot mpos_customer_business) memiliki outlet tersebut.
     *
     * @param  array<int, int|string>  $outletIds
     */
    public function scopeVisibleInOutlets(Builder $query, array $outletIds): Builder
    {
        return $query->where(function (Builder $scoped) use ($outletIds): void {
            $scoped->whereIn('nid_outlet', $outletIds)
                ->orWhereHas('businesses.outlets', function (Builder $outlet) use ($outletIds): void {
                    $outlet->whereIn('mpos_outlet.nid', $outletIds);
                });
        });
    }

    /**
     * ID outlet tempat customer ini tampil: outlet asal, semua outlet di bisnisnya,
     * dan outlet dari baris duplikat lama (nama + HP sama) selama belum digabung.
     *
     * @return array<int, int>
     */
    public function sharedOutletIds(): array
    {
        $businessIds = $this->businesses()->pluck('mpos_business.nid');

        $businessOutletIds = $businessIds->isEmpty()
            ? collect()
            : MposOutlet::whereIn('nid_business', $businessIds)->pluck('nid');

        $legacyOutletIds = static::where('cname', $this->cname)
            ->where('cphone', $this->cphone)
            ->pluck('nid_outlet');

        return $businessOutletIds
            ->merge($legacyOutletIds)
            ->push($this->nid_outlet)
            ->filter()
            ->map(fn ($outletId): int => (int) $outletId)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Bisnis tempat customer ini terdaftar (lewat tabel pivot mpos_customer_business).
     */
    public function businesses(): BelongsToMany
    {
        return $this->belongsToMany(
            MposBusiness::class,
            'mpos_customer_business',
            'nid_customer',
            'nid_business',
            'nid',
            'nid'
        );
    }

    public function custType()
    {
        return $this->belongsTo(MposCustType::class, 'nid_type', 'nid');
    }

    public function customerType()
    {
        return $this->belongsTo(MposCustType::class, 'nid_type', 'nid');
    }
}
