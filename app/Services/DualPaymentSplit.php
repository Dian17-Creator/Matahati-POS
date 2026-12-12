<?php

namespace App\Services;

/**
 * Pemisahan nominal transaksi dual payment (dua metode bayar dalam satu transaksi).
 *
 * Aplikasi kasir mengirim nominal metode 1 lewat ndp_amount, sedangkan nominal metode 2 adalah sisanya.
 * Kelas ini menjadi satu-satunya sumber rumus SQL pemisahan tersebut, agar laporan penjualan,
 * rekap shift, dan ringkasan closing selalu konsisten dengan uang fisik per metode bayar.
 */
class DualPaymentSplit
{
    /**
     * Kondisi transaksi dual payment yang nominalnya valid untuk dipisah.
     */
    public static function splitConditionSql(string $headerTable): string
    {
        return "{$headerTable}.nid_payment_dual IS NOT NULL AND {$headerTable}.ndp_amount > 0 AND {$headerTable}.ndp_amount < {$headerTable}.ngrandtotal";
    }

    /**
     * Porsi (0-1) metode 1 terhadap total transaksi; 1 bila bukan dual payment.
     */
    public static function firstShareSql(string $headerTable): string
    {
        $condition = self::splitConditionSql($headerTable);

        return "(CASE WHEN {$condition} THEN {$headerTable}.ndp_amount / {$headerTable}.ngrandtotal ELSE 1 END)";
    }

    /**
     * Porsi (0-1) metode 2 terhadap total transaksi; 0 bila bukan dual payment.
     */
    public static function secondShareSql(string $headerTable): string
    {
        return '(1 - '.self::firstShareSql($headerTable).')';
    }

    /**
     * Porsi transaksi yang menjadi bagian satu metode bayar tertentu (dipakai saat laporan difilter per metode).
     * Tanpa filter, seluruh transaksi dihitung (porsi 1).
     */
    public static function shareForPaymentSql(string $headerTable, int|string|null $paymentId): string
    {
        if ($paymentId === null || $paymentId === '') {
            return '1';
        }

        $paymentId = (int) $paymentId;
        $condition = self::splitConditionSql($headerTable);

        return "(CASE WHEN {$condition} THEN "
            ."(CASE WHEN {$headerTable}.nid_payment = {$paymentId} THEN ".self::firstShareSql($headerTable)
            ." WHEN {$headerTable}.nid_payment_dual = {$paymentId} THEN ".self::secondShareSql($headerTable)
            .' ELSE 0 END) ELSE 1 END)';
    }
}
