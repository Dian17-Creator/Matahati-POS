<?php

namespace App\Services;

use App\Models\MposOutlet;
use App\Models\MposSalesH;
use Illuminate\Support\Facades\DB;

/**
 * Query builder laporan item penjualan (dipakai halaman laporan, export, dan email terjadwal).
 */
class SalesItemReportService
{
    /**
     * Daftar outlet yang boleh dibaca. Null berarti tanpa pembatasan outlet.
     *
     * @var array<int, int>|null
     */
    protected ?array $allowedOutletIds = null;

    /**
     * @param  array<int, int>|null  $outletIds
     */
    public function restrictToOutlets(?array $outletIds): static
    {
        $this->allowedOutletIds = $outletIds;

        return $this;
    }

    public function buildBaseQuery($startDate, $endDateParsed, $outletId, $productId, $search)
    {
        if (is_array($outletId)) {
            // Banyak outlet (mis. gabungan satu department): tiap outlet dibaca dari sumber sesuai tipe transaksinya.
            $onlineIds = [];
            $offlineIds = [];
            foreach (array_unique(array_map('intval', $outletId)) as $id) {
                if (MposOutlet::resolveTransactionTypeForOutlet($id) === MposOutlet::TRANSACTION_TYPE_OFFLINE) {
                    $offlineIds[] = $id;
                } else {
                    $onlineIds[] = $id;
                }
            }

            $sources = [];
            if (!empty($onlineIds)) {
                $sources[] = ['mpos_sales_h', 'mpos_sales_d', 'ONLINE', $onlineIds];
            }
            if (!empty($offlineIds)) {
                $sources[] = ['mpos_sls_h', 'mpos_sls_d', 'OFFLINE', $offlineIds];
            }
            if (empty($sources)) {
                $sources[] = ['mpos_sls_h', 'mpos_sls_d', 'OFFLINE', []];
            }
        } elseif (!empty($outletId) && (int) $outletId > 0) {
            $type = MposOutlet::resolveTransactionTypeForOutlet((int) $outletId);
            $sources = $type === MposOutlet::TRANSACTION_TYPE_OFFLINE
                ? [['mpos_sls_h', 'mpos_sls_d', 'OFFLINE', $outletId]]
                : [['mpos_sales_h', 'mpos_sales_d', 'ONLINE', $outletId]];
        } else {
            $sources = [
                ['mpos_sales_h', 'mpos_sales_d', 'ONLINE', $outletId],
                ['mpos_sls_h', 'mpos_sls_d', 'OFFLINE', $outletId],
            ];
        }

        $subQueries = [];
        foreach ($sources as [$headerTable, $detailTable, $catLabel, $sourceOutletId]) {
            $subQueries[] = $this->buildSingleSourceItemQuery(
                $headerTable,
                $detailTable,
                $catLabel,
                $startDate,
                $endDateParsed,
                $sourceOutletId,
                $productId,
                $search
            );
        }

        $combined = array_shift($subQueries);
        foreach ($subQueries as $sub) {
            $combined->unionAll($sub);
        }

        return DB::query()->fromSub($combined, 'combined_items');
    }

    private function buildSingleSourceItemQuery(
        string $headerTable,
        string $detailTable,
        string $categoryLabel,
        $startDate,
        $endDateParsed,
        $outletId,
        $productId,
        $search
    ) {
        $detailTotals = DB::table($detailTable)
            ->select('nid_transaction', DB::raw('SUM(nsubtotal) as sum_detail_subtotal'))
            ->groupBy('nid_transaction');

        $baseQuery = DB::table($detailTable)
            ->join($headerTable, "{$detailTable}.nid_transaction", '=', "{$headerTable}.nid")
            ->leftJoinSub($detailTotals, 'dtot', "{$headerTable}.nid", '=', 'dtot.nid_transaction')
            ->leftJoinSub($this->voucherEligibleTotals($headerTable, $detailTable), 'vtot', "{$headerTable}.nid", '=', 'vtot.nid_transaction')
            ->leftJoin('mpos_voucher', "{$headerTable}.nid_voucher", '=', 'mpos_voucher.nid')
            ->leftJoin('mpos_cust', "{$headerTable}.nid_customer", '=', 'mpos_cust.nid')
            ->leftJoin('mpos_product', "{$detailTable}.nid_product", '=', 'mpos_product.nid')
            ->leftJoin('mpos_user', "{$headerTable}.nid_user", '=', 'mpos_user.nid')
            ->leftJoin('muser', 'mpos_user.nid_user', '=', 'muser.nid')
            ->leftJoin('mpos_outlet', "{$headerTable}.nid_outlet", '=', 'mpos_outlet.nid')
            ->leftJoin('mpos_payment', "{$headerTable}.nid_payment", '=', 'mpos_payment.nid')
            ->leftJoin('mpos_payment as p_dual', "{$headerTable}.nid_payment_dual", '=', 'p_dual.nid')
            ->where(function ($q) use ($headerTable) {
                $q->whereIn("{$headerTable}.cstatus", [
                    MposSalesH::STATUS_PAID,
                    MposSalesH::STATUS_COMPLETED,
                ])->orWhere(function ($sub) use ($headerTable) {
                    $sub->whereNotIn("{$headerTable}.cstatus", [
                        MposSalesH::STATUS_CANCELLED,
                        MposSalesH::STATUS_DRAFT,
                        MposSalesH::STATUS_VOID,
                        MposSalesH::STATUS_REFUND,
                    ])->whereNotNull("{$headerTable}.nid_payment");
                });
            })
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' >= ?', [$startDate])
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' <= ?', [$endDateParsed])
            ->whereRaw("({$detailTable}.nqty - {$detailTable}.nqty_void - {$detailTable}.nqty_refund) > 0")
            ->whereNotExists(function ($sub) use ($headerTable) {
                $sub->select(DB::raw(1))
                    ->from("{$headerTable} as rev_trx")
                    ->whereColumn('rev_trx.nid_parent_transaction', "{$headerTable}.nid")
                    ->where(function ($q) {
                        $q->where('rev_trx.cnotransaction', 'like', '%-VOID')
                          ->orWhere('rev_trx.cnotransaction', 'like', '%-REFUND');
                    });
            });

        if (is_array($outletId)) {
            $outletIds = $this->allowedOutletIds === null
                ? $outletId
                : array_values(array_intersect($outletId, $this->allowedOutletIds));
            $baseQuery->whereIn("{$headerTable}.nid_outlet", $outletIds);
        } elseif (!empty($outletId)) {
            $baseQuery->where("{$headerTable}.nid_outlet", $outletId);
        } elseif ($this->allowedOutletIds !== null) {
            $baseQuery->whereIn("{$headerTable}.nid_outlet", $this->allowedOutletIds);
        }

        if (!empty($productId)) {
            $baseQuery->where("{$detailTable}.nid_product", $productId);
        }

        if (!empty($search)) {
            $baseQuery->where(function ($q) use ($headerTable, $detailTable, $search) {
                $q->where("{$headerTable}.cnotransaction", 'like', "%{$search}%")
                  ->orWhere("{$detailTable}.cname", 'like', "%{$search}%")
                  ->orWhere('mpos_cust.cname', 'like', "%{$search}%")
                  ->orWhere("{$headerTable}.cname_customer", 'like', "%{$search}%");
            });
        }

        $netQtyExpr = "({$detailTable}.nqty - {$detailTable}.nqty_void - {$detailTable}.nqty_refund)";
        $isLegacyOlseraNetExpr = "({$headerTable}.csource = 'OLSERA' AND {$headerTable}.ndiscount > 0 AND (ABS({$headerTable}.nsubtotal - {$headerTable}.ngrandtotal) < 0.01 OR (COALESCE(dtot.sum_detail_subtotal, 0) > 0 AND ABS(COALESCE(dtot.sum_detail_subtotal, 0) - {$headerTable}.ngrandtotal) < ABS(COALESCE(dtot.sum_detail_subtotal, 0) - {$headerTable}.nsubtotal))))";
        $discountBaseExpr = "(CASE WHEN {$isLegacyOlseraNetExpr} AND COALESCE(dtot.sum_detail_subtotal, 0) > 0 THEN dtot.sum_detail_subtotal ELSE {$headerTable}.nsubtotal END)";
        $lineExpr = "({$netQtyExpr} * {$detailTable}.nprice)";

        // Porsi voucher hanya dibagi ke item yang berhak; sisanya (diskon manual, tebus poin) ke semua item.
        $voucherNominalExpr = "(CASE WHEN mpos_voucher.ndisc_percent > 0 THEN vtot.eligible_subtotal * mpos_voucher.ndisc_percent / 100.0 WHEN mpos_voucher.ndisc_amount < vtot.eligible_subtotal THEN mpos_voucher.ndisc_amount ELSE vtot.eligible_subtotal END)";
        $voucherPortionExpr = "(CASE WHEN COALESCE(vtot.eligible_subtotal, 0) <= 0 THEN 0 WHEN {$voucherNominalExpr} < {$headerTable}.ndiscount THEN {$voucherNominalExpr} ELSE {$headerTable}.ndiscount END)";
        $voucherShareExpr = '(CASE WHEN COALESCE(vtot.eligible_subtotal, 0) > 0 AND ' . $this->voucherEligibleCondition($detailTable)
            . " THEN {$lineExpr} * 1.0 / vtot.eligible_subtotal * {$voucherPortionExpr} ELSE 0 END)";

        $itemDiscountExpr = "(CASE WHEN {$discountBaseExpr} > 0 AND {$headerTable}.ndiscount > 0 THEN {$voucherShareExpr} + {$lineExpr} * 1.0 / {$discountBaseExpr} * ({$headerTable}.ndiscount - {$voucherPortionExpr}) ELSE 0 END)";
        $totalPenjualanExpr = "(CASE WHEN {$isLegacyOlseraNetExpr} THEN ({$netQtyExpr} * {$detailTable}.nprice) ELSE GREATEST(0, ({$netQtyExpr} * {$detailTable}.nprice) - {$itemDiscountExpr}) END)";
        $totalModalExpr = "({$netQtyExpr} * {$detailTable}.ncost)";

        return $baseQuery->select([
            "{$detailTable}.nid as item_id",
            "{$detailTable}.nid_product",
            "{$detailTable}.cname as item_name",
            "{$detailTable}.nprice",
            "{$detailTable}.ncost",
            "{$detailTable}.nqty",
            "{$detailTable}.nqty_void",
            "{$detailTable}.nqty_refund",
            "{$headerTable}.nid as transaction_id",
            "{$headerTable}.cnotransaction",
            "{$headerTable}.dtransaction",
            "{$headerTable}.csource",
            "{$headerTable}.cordertype",
            'mpos_payment.cname as payment_name',
            'p_dual.cname as payment_dual_name',
            'mpos_product.nprice as basic_price',
            "{$headerTable}.nsubtotal as transaction_subtotal",
            "{$headerTable}.ndiscount as transaction_discount",
            "{$headerTable}.cstatus",
            DB::raw("'{$categoryLabel}' as ctransaction_category"),
            'muser.cname as cashier_name',
            DB::raw("COALESCE(NULLIF(NULLIF(TRIM({$headerTable}.cname_customer), ''), 'Umum'), NULLIF(NULLIF(TRIM(mpos_cust.cname), ''), 'Umum'), '-') as customer_name"),
            'mpos_outlet.cname as outlet_name',
            DB::raw("COALESCE(NULLIF(TRIM({$detailTable}.cnote), ''), NULLIF(TRIM({$headerTable}.cnote), '')) as cnote"),
            DB::raw("{$netQtyExpr} as net_qty"),
            DB::raw("({$netQtyExpr} * COALESCE((SELECT SUM(combo_child.nqty) FROM mpos_combo combo_child WHERE combo_child.nid_combo_product = {$detailTable}.nid_product), 1)) as total_unit_qty"),
            DB::raw("{$itemDiscountExpr} as item_discount"),
            DB::raw("{$totalPenjualanExpr} as total_penjualan"),
            DB::raw("{$totalModalExpr} as total_modal"),
            DB::raw("({$totalPenjualanExpr} - {$totalModalExpr}) as laba"),
        ]);
    }

    /**
     * Kondisi SQL "item ini berhak atas voucher transaksinya", sama dengan aturan di aplikasi kasir:
     * grup, produk, atau paket yang dipilih. Daftar paket kosong pada voucher terbatas berarti semua paket.
     * Membutuhkan join mpos_voucher dan mpos_product pada query pemanggil.
     */
    private function voucherEligibleCondition(string $detailTable): string
    {
        $inGroups = 'EXISTS (SELECT 1 FROM mpos_voucher_grp_product vg WHERE vg.nid_voucher = mpos_voucher.nid';
        $inProducts = 'EXISTS (SELECT 1 FROM mpos_voucher_product vp WHERE vp.nid_voucher = mpos_voucher.nid';
        $inCombos = 'EXISTS (SELECT 1 FROM mpos_voucher_combo vc WHERE vc.nid_voucher = mpos_voucher.nid';

        return "({$inGroups} AND vg.nid_grp_product = mpos_product.nid_category)"
            . " OR {$inProducts} AND vp.nid_product = {$detailTable}.nid_product)"
            . " OR {$inCombos} AND vc.nid_combo_product = {$detailTable}.nid_product)"
            . " OR (mpos_product.fcombo = 1 AND NOT {$inCombos}) AND ({$inGroups}) OR {$inProducts}))))";
    }

    /**
     * Total item yang berhak atas voucher, per transaksi.
     */
    private function voucherEligibleTotals(string $headerTable, string $detailTable): \Illuminate\Database\Query\Builder
    {
        return DB::table($detailTable)
            ->join($headerTable, "{$detailTable}.nid_transaction", '=', "{$headerTable}.nid")
            ->join('mpos_voucher', "{$headerTable}.nid_voucher", '=', 'mpos_voucher.nid')
            ->join('mpos_product', "{$detailTable}.nid_product", '=', 'mpos_product.nid')
            ->whereRaw($this->voucherEligibleCondition($detailTable))
            ->groupBy("{$detailTable}.nid_transaction")
            ->select(
                "{$detailTable}.nid_transaction",
                DB::raw("SUM(({$detailTable}.nqty - {$detailTable}.nqty_void - {$detailTable}.nqty_refund) * {$detailTable}.nprice) as eligible_subtotal")
            );
    }

    public function buildSummaryQuery($baseQuery)
    {
        $summaryQuery = clone $baseQuery;

        return $summaryQuery->select([
            DB::raw('COALESCE(SUM(total_unit_qty), 0) as total_qty'),
            DB::raw('COALESCE(SUM(item_discount), 0) as total_discount'),
            DB::raw('COALESCE(SUM(total_penjualan), 0) as total_penjualan'),
            DB::raw('COALESCE(SUM(total_modal), 0) as total_modal'),
            DB::raw('COALESCE(SUM(laba), 0) as total_laba'),
        ]);
    }

    public function buildItemsQuery($baseQuery, string $sortCol = 'dtransaction', string $sortDir = 'desc')
    {
        $itemsQuery = clone $baseQuery;
        $itemsQuery->select('*');

        $validSortCols = [
            'cnotransaction', 'dtransaction', 'cashier_name', 'item_name',
            'customer_name', 'net_qty', 'total_penjualan', 'total_modal', 'laba',
        ];
        $orderCol = in_array($sortCol, $validSortCols, true) ? $sortCol : 'dtransaction';

        $itemsQuery->orderBy($orderCol, $sortDir);
        if ($orderCol !== 'dtransaction') {
            $itemsQuery->orderBy('dtransaction', 'desc');
        }
        $itemsQuery->orderBy('item_id', 'desc');

        return $itemsQuery;
    }
}
