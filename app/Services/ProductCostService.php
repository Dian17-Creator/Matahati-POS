<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class ProductCostService
{
    public const BONUS_ALLOCATE = 'allocate';

    public const BONUS_ZERO = 'zero';

    /**
     * Harga pokok rata-rata tertimbang. Stok lama <= 0 memakai harga baru.
     */
    public static function weightedAverage(float $oldStock, float $oldCost, float $newQty, float $newUnitCost): float
    {
        if ($newQty <= 0) {
            return round($oldCost, 2);
        }

        if ($oldStock <= 0) {
            return round($newUnitCost, 2);
        }

        $totalQty = $oldStock + $newQty;

        return round((($oldStock * $oldCost) + ($newQty * $newUnitCost)) / $totalQty, 2);
    }

    /**
     * Hitung harga pokok per unit untuk tiap baris PO. Baris dengan ncost 0 dianggap bonus.
     * Mode allocate: bonus diberi bobot harga referensi lalu semua baris diskalakan agar
     * total nilai = total yang dibayar. Mode zero: harga apa adanya.
     *
     * @param array<int|string, array{qty: float, cost: float, reference_cost?: float}> $lines
     * @return array<int|string, float> harga pokok bersih per unit, dengan key sama seperti input
     */
    public static function allocateUnitCosts(array $lines, string $method = self::BONUS_ALLOCATE): array
    {
        $result = [];
        $paidQty = 0.0;
        $paidTotal = 0.0;
        $hasBonus = false;

        foreach ($lines as $key => $line) {
            $qty = (float) $line['qty'];
            $cost = (float) $line['cost'];
            $result[$key] = $cost;

            if ($qty <= 0) {
                continue;
            }

            if ($cost > 0) {
                $paidQty += $qty;
                $paidTotal += $qty * $cost;
            } else {
                $hasBonus = true;
            }
        }

        if ($method !== self::BONUS_ALLOCATE || !$hasBonus || $paidTotal <= 0) {
            return $result;
        }

        $averagePaid = $paidTotal / $paidQty;
        $weightedTotal = $paidTotal;

        foreach ($lines as $key => $line) {
            if ((float) $line['qty'] > 0 && (float) $line['cost'] <= 0) {
                $reference = (float) ($line['reference_cost'] ?? 0);
                $result[$key] = $reference > 0 ? $reference : $averagePaid;
                $weightedTotal += (float) $line['qty'] * $result[$key];
            }
        }

        $factor = $paidTotal / $weightedTotal;

        foreach ($result as $key => $cost) {
            $result[$key] = round($cost * $factor, 4);
        }

        return $result;
    }

    /**
     * Catat perubahan harga beli ke log audit.
     *
     * @param array<string, mixed> $context
     */
    public static function logPriceChange(string $source, int $productId, float $oldCost, float $newCost, array $context = []): void
    {
        if (abs($oldCost - $newCost) < 0.005) {
            return;
        }

        Log::channel('price_audit')->info('nprice_buy changed', $context + [
            'source' => $source,
            'nid_product' => $productId,
            'old' => $oldCost,
            'new' => $newCost,
            'user' => auth()->user()?->email ?? auth()->id(),
        ]);
    }
}
