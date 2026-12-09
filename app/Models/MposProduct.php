<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Auth;

class MposProduct extends Model
{
    use HasFactory;

    protected $table = 'mpos_product';

    protected $primaryKey = 'nid';

    public $timestamps = false;

    public const SATUAN_LIST = [
        'PCS',
        'GRAM',
        'KG',
        'ML',
        'LITER',
        'PACK',
        'DUS',
        'KARTON',
        'BUNGKUS',
        'BOTOL',
        'CUP',
        'SACHET',
        'PORSI',
        'KALENG',
        'TABUNG',
        'BUTIR',
        'BIJI',
    ];

    protected static ?bool $productTypeColumnExists = null;
    protected static ?bool $satuanColumnExists = null;

    protected $fillable = [
        'cname',
        'nloyalty_point',
        'cproduct_type',
        'csatuan',
        'csatuan_konversi',
        'nkonversi_qty',
        'nid_category',
        'nid_outlet',
        'nprice',
        'nprice_online',
        'nprice_buy',
        'nqty',
        'cphotos',
        'cstatus',
        'fcombo',
        'ftrack_stock',
        'updated_by',
        'updated_at',
        'dcreated',
        'dpublish_date',
    ];

    public static function hasProductTypeColumn(): bool
    {
        if (static::$productTypeColumnExists === null) {
            try {
                static::$productTypeColumnExists = \Illuminate\Support\Facades\Schema::hasColumn('mpos_product', 'cproduct_type');
            } catch (\Throwable $e) {
                static::$productTypeColumnExists = false;
            }
        }

        return static::$productTypeColumnExists;
    }

    public static function hasSatuanColumn(): bool
    {
        if (static::$satuanColumnExists === null) {
            try {
                static::$satuanColumnExists = \Illuminate\Support\Facades\Schema::hasColumn('mpos_product', 'csatuan');
            } catch (\Throwable $e) {
                static::$satuanColumnExists = false;
            }
        }

        return static::$satuanColumnExists;
    }

    protected function casts(): array
    {
        return [
            'nprice' => 'decimal:2',
            'nprice_online' => 'decimal:2',
            'nprice_buy' => 'decimal:2',
            'nkonversi_qty' => 'decimal:2',
            'nqty' => 'integer',
            'fcombo' => 'boolean',
            'ftrack_stock' => 'boolean',
            'updated_at' => 'datetime',
            'dcreated' => 'datetime',
            'dpublish_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MposProduct $product) {
            if (empty($product->dcreated)) {
                $product->dcreated = Carbon::now();
            }
            if (Auth::check() && empty($product->updated_by)) {
                $product->updated_by = Auth::id();
            }
            if (empty($product->updated_at)) {
                $product->updated_at = Carbon::now();
            }
        });

        static::updating(function (MposProduct $product) {
            if (Auth::check()) {
                $product->updated_by = Auth::id();
            }
            $product->updated_at = Carbon::now();
        });
    }

    public function updatedBy()
    {
        return $this->belongsTo(Muser::class, 'updated_by', 'nid');
    }


    public function category()
    {
        return $this->belongsTo(
            MposGrpProduct::class,
            'nid_category',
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

    public function recipes()
    {
        return $this->hasMany(
            MposRecipe::class,
            'nid_product',
            'nid'
        );
    }


    public function comboItems()
    {
        return $this->hasMany(
            MposCombo::class,
            'nid_combo_product',
            'nid'
        );
    }


    public function includedInCombos()
    {
        return $this->hasMany(
            MposCombo::class,
            'nid_product',
            'nid'
        );
    }

    public function salesDetails()
    {
        return $this->hasMany(
            MposSalesD::class,
            'nid_product',
            'nid'
        );
    }

    public function productPrices()
    {
        return $this->hasMany(
            MposProductPrice::class,
            'nid_product',
            'nid'
        );
    }

    public function vouchers(): BelongsToMany
    {
        return $this->belongsToMany(
            MposVoucher::class,
            'mpos_voucher_product',
            'nid_product',
            'nid_voucher',
            'nid',
            'nid'
        );
    }

    public function comboVouchers(): BelongsToMany
    {
        return $this->belongsToMany(
            MposVoucher::class,
            'mpos_voucher_combo',
            'nid_combo_product',
            'nid_voucher',
            'nid',
            'nid'
        );
    }
}
