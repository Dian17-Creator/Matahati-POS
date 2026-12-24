<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MposSalesH extends Model
{
    use HasFactory;
    use \App\Models\Concerns\HasLoyaltyPointTotal;

    protected function loyaltySource(): string
    {
        return MposLoyaltyPoint::SOURCE_ONLINE;
    }

    // Order Types
    public const ORDER_TYPE_DINE_IN = 'DINE_IN';

    public const ORDER_TYPE_TAKE_AWAY = 'TAKE_AWAY';

    public const ORDER_TYPE_ONLINE = 'ONLINE';

    public const ORDER_TYPE_RESERVATION = 'RESERVATION';

    public const ORDER_TYPE_GOFOOD = 'GOFOOD';

    public const ORDER_TYPE_GRABFOOD = 'GRABFOOD';

    public const ORDER_TYPE_SHOPEEFOOD = 'SHOPEEFOOD';

    public const ORDER_TYPE_TRAVELOKAEATS = 'TRAVELOKAEATS';

    public const FOOD_DELIVERY_TYPES = [
        self::ORDER_TYPE_GOFOOD,
        self::ORDER_TYPE_GRABFOOD,
        self::ORDER_TYPE_SHOPEEFOOD,
        self::ORDER_TYPE_TRAVELOKAEATS,
    ];

    public const ORDER_TYPES = [
        self::ORDER_TYPE_DINE_IN,
        self::ORDER_TYPE_TAKE_AWAY,
        self::ORDER_TYPE_ONLINE,
        self::ORDER_TYPE_RESERVATION,
        self::ORDER_TYPE_GOFOOD,
        self::ORDER_TYPE_GRABFOOD,
        self::ORDER_TYPE_SHOPEEFOOD,
        self::ORDER_TYPE_TRAVELOKAEATS,
    ];

    public static function isFoodDeliveryOrderType(?string $orderType): bool
    {
        return in_array(strtoupper(trim((string) $orderType)), self::FOOD_DELIVERY_TYPES, true);
    }

    public static function isOnlineOrderType(?string $orderType): bool
    {
        $normalized = strtoupper(trim((string) $orderType));

        return $normalized === self::ORDER_TYPE_ONLINE || self::isFoodDeliveryOrderType($normalized);
    }

    /**
     * Ekspresi SQL tanggal acuan laporan: tanggal bayar, atau tanggal transaksi bila belum dibayar.
     * Dipakai bersama untuk tabel online (mpos_sales_h) dan offline (mpos_sls_h).
     */
    public static function reportDateExpression(?string $table = null): string
    {
        $prefix = $table ? "{$table}." : '';

        return "COALESCE({$prefix}dpayment_date, {$prefix}dtransaction)";
    }

    // Statuses
    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_PAID = 'PAID';

    public const STATUS_CANCELLED = 'CANCELLED';

    public const STATUS_VOID = 'VOID';

    public const STATUS_REFUND = 'REFUND';

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PAID,
        self::STATUS_CANCELLED,
        self::STATUS_VOID,
        self::STATUS_REFUND,
        self::STATUS_COMPLETED,
    ];

    protected $table = 'mpos_sales_h';

    protected $primaryKey = 'nid';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'cnotransaction',
        'dtransaction',
        'dpayment_date',

        'nid_customer',
        'nid_user',
        'nid_shift',
        'nid_outlet',
        'nid_voucher',
        'nid_payment',
        'nid_payment_dual',
        'nid_parent_transaction',

        'cname_customer',

        'nqueue',
        'cordertype',
        'nvisitor',
        'ctable',

        'nsubtotal',
        'ndiscount',
        'ntax',
        'ngrandtotal',

        'npaid',
        'ndp_amount',
        'nremaining_amount',
        'nchange',

        'nitem',
        'cnote',
        'cremark',

        'cstatus',
        'ccancel_note',
        'cvoid_note',
        'crefund_note',
        'csource',
        'nservice_charge',
        'nrounding',
        'nshipping_cost',
        'ccourier',
        'ntotal_cost',
        'ntotal_profit',
        'cpdf_url',
        'dcreated',
        'dcompleted_at',
    ];

    protected function casts(): array
    {
        return [
            'dtransaction' => 'datetime',
            'dpayment_date' => 'datetime',
            'dcreated' => 'datetime',
            'dcompleted_at' => 'datetime',

            'nid_customer' => 'integer',
            'nid_user' => 'integer',
            'nid_shift' => 'integer',
            'nid_outlet' => 'integer',
            'nid_voucher' => 'integer',
            'nid_payment' => 'integer',
            'nid_payment_dual' => 'integer',
            'nid_parent_transaction' => 'integer',

            'nqueue' => 'integer',
            'nvisitor' => 'integer',
            'nitem' => 'integer',

            'nsubtotal' => 'decimal:2',
            'ndiscount' => 'decimal:2',
            'ntax' => 'decimal:2',
            'ngrandtotal' => 'decimal:2',
            'ntotal_cost' => 'decimal:2',
            'ntotal_profit' => 'decimal:2',

            'npaid' => 'decimal:2',
            'ndp_amount' => 'decimal:2',
            'nremaining_amount' => 'decimal:2',
            'nchange' => 'decimal:2',
            'nservice_charge' => 'decimal:2',
            'nshipping_cost' => 'decimal:2',
            'nrounding' => 'decimal:2',
        ];
    }

    /**
     * Prepare a date for array / JSON serialization.
     *
     * @return string
     */
    protected function serializeDate(\DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    protected static function booted()
    {
        static::saved(function ($sale) {
            if ($sale->nid_customer && $sale->dtransaction) {
                $customer = MposCust::find($sale->nid_customer);
                if ($customer) {
                    MposCust::where('cname', $customer->cname)
                        ->where('cphone', $customer->cphone)
                        ->update(['dlast_transaction' => $sale->dtransaction]);
                }
            }
        });
    }

    public function customer()
    {
        return $this->belongsTo(
            MposCust::class,
            'nid_customer',
            'nid'
        );
    }

    public function posUser()
    {
        return $this->belongsTo(
            MposUser::class,
            'nid_user',
            'nid'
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

    public function voucher()
    {
        return $this->belongsTo(
            MposVoucher::class,
            'nid_voucher',
            'nid'
        );
    }

    public function payment()
    {
        return $this->belongsTo(
            MposPayment::class,
            'nid_payment',
            'nid'
        );
    }

    public function paymentDual()
    {
        return $this->belongsTo(
            MposPayment::class,
            'nid_payment_dual',
            'nid'
        );
    }

    public function details()
    {
        return $this->hasMany(
            MposSalesD::class,
            'nid_transaction',
            'nid'
        );
    }

    public function shift()
    {
        return $this->belongsTo(
            MposShift::class,
            'nid_shift',
            'nid'
        );
    }

    public function parentTransaction()
    {
        return $this->belongsTo(
            MposSalesH::class,
            'nid_parent_transaction',
            'nid'
        );
    }

    public function reversals()
    {
        return $this->hasMany(
            MposSalesH::class,
            'nid_parent_transaction',
            'nid'
        );
    }
}
