<?php

namespace App\Models\Concerns;

use App\Models\MposLoyaltyPoint;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Menambahkan atribut `loyalty_points_total` (poin yang didapat transaksi ini, sesuai catatan
 * mpos_loyalty_points) ke JSON transaksi agar app bisa mencetaknya di struk.
 * Gunakan with('loyaltyPoint') pada query daftar untuk menghindari N+1.
 */
trait HasLoyaltyPointTotal
{
    public function initializeHasLoyaltyPointTotal(): void
    {
        $this->append('loyalty_points_total');
    }

    public function loyaltyPoint(): HasOne
    {
        return $this->hasOne(MposLoyaltyPoint::class, 'nid_transaction', 'nid')
            ->where('ctransaction_source', $this->loyaltySource())
            ->where('ctype', MposLoyaltyPoint::TYPE_TRANSACTION);
    }

    public function getLoyaltyPointsTotalAttribute(): float
    {
        return round((float) ($this->loyaltyPoint?->npoint_earned ?? 0), 2);
    }

    abstract protected function loyaltySource(): string;
}
