<?php

namespace App\Services;

use App\Models\MposOutlet;
use App\Models\MposSalesH;
use Illuminate\Support\Facades\DB;

/**
 * Query builder laporan rincian penjualan (dipakai halaman laporan, export, dan email terjadwal).
 */
class SalesDetailReportService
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

    /**
     * Sumber data per tipe transaksi beserta outlet yang dibaca dari sumber tersebut.
     * Outlet bisa berupa satu ID, array ID (gabungan department), atau kosong (semua outlet).
     *
     * @param  int|string|array<int, int>|null  $outletId
     * @return array<int, array{0: string, 1: string, 2: string, 3: int|string|array<int, int>|null}>
     */
    protected function resolveSources($outletId, string $category): array
    {
        if (is_array($outletId)) {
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
            if (!empty($onlineIds) && $category !== 'OFFLINE') {
                $sources[] = ['mpos_sales_h', 'mpos_sales_d', 'ONLINE', $onlineIds];
            }
            if (!empty($offlineIds) && $category !== 'ONLINE') {
                $sources[] = ['mpos_sls_h', 'mpos_sls_d', 'OFFLINE', $offlineIds];
            }

            return $sources !== [] ? $sources : [['mpos_sls_h', 'mpos_sls_d', 'OFFLINE', []]];
        }

        if (!empty($outletId) && (int) $outletId > 0) {
            $type = MposOutlet::resolveTransactionTypeForOutlet((int) $outletId);

            return $type === MposOutlet::TRANSACTION_TYPE_OFFLINE
                ? [['mpos_sls_h', 'mpos_sls_d', 'OFFLINE', $outletId]]
                : [['mpos_sales_h', 'mpos_sales_d', 'ONLINE', $outletId]];
        }

        return match ($category) {
            'ONLINE' => [['mpos_sales_h', 'mpos_sales_d', 'ONLINE', $outletId]],
            'OFFLINE' => [['mpos_sls_h', 'mpos_sls_d', 'OFFLINE', $outletId]],
            default => [
                ['mpos_sales_h', 'mpos_sales_d', 'ONLINE', $outletId],
                ['mpos_sls_h', 'mpos_sls_d', 'OFFLINE', $outletId],
            ],
        };
    }

    /**
     * Terapkan filter outlet pada query header: array dibatasi ke outlet yang boleh diakses.
     *
     * @param  int|string|array<int, int>|null  $outletId
     */
    protected function applyOutletFilter($query, string $headerTable, $outletId): void
    {
        if (is_array($outletId)) {
            $ids = $this->allowedOutletIds === null
                ? $outletId
                : array_values(array_intersect($outletId, $this->allowedOutletIds));
            $query->whereIn("{$headerTable}.nid_outlet", $ids);
        } elseif (!empty($outletId)) {
            $query->where("{$headerTable}.nid_outlet", $outletId);
        } elseif ($this->allowedOutletIds !== null) {
            $query->whereIn("{$headerTable}.nid_outlet", $this->allowedOutletIds);
        }
    }

    public function buildTransactionsQuery($startDate, $endDateParsed, $status, $outletId, $paymentId = '', string $sortCol = 'dtransaction', string $sortDir = 'desc', string $category = '')
    {
        $sources = $this->resolveSources($outletId, $category);

        $subQueries = [];
        foreach ($sources as [$headerTable, $detailTable, $catLabel, $sourceOutletId]) {
            $subQueries[] = $this->buildSingleSourceTransactionsQuery(
                $headerTable,
                $detailTable,
                $catLabel,
                $startDate,
                $endDateParsed,
                $status,
                $sourceOutletId,
                $paymentId
            );
        }

        $combined = array_shift($subQueries);
        foreach ($subQueries as $sub) {
            $combined->unionAll($sub);
        }

        $query = DB::query()->fromSub($combined, 'combined_sales');

        $validSortCols = [
            'dtransaction', 'cnotransaction', 'payment_name', 'display_status',
            'cashier_name', 'final_customer_name', 'gross_sales', 'total_void_refund',
            'ndiscount', 'ntax', 'nservice_charge', 'nrounding', 'nshipping_cost', 'net_sales',
            'total_cost', 'laba', 'nvisitor',
        ];
        $orderCol = in_array($sortCol, $validSortCols, true) ? $sortCol : 'dtransaction';
        $query->orderBy($orderCol, $sortDir);
        if ($orderCol !== 'dtransaction') {
            $query->orderBy('dtransaction', 'desc');
        }

        return $query;
    }

    private function buildSingleSourceTransactionsQuery(
        string $headerTable,
        string $detailTable,
        string $categoryLabel,
        $startDate,
        $endDateParsed,
        $status,
        $outletId,
        $paymentId = ''
    ) {
        $query = DB::table($headerTable)
            ->leftJoin('mpos_payment', "{$headerTable}.nid_payment", '=', 'mpos_payment.nid')
            ->leftJoin('mpos_payment as p_dual', "{$headerTable}.nid_payment_dual", '=', 'p_dual.nid')
            ->leftJoin('mpos_user', "{$headerTable}.nid_user", '=', 'mpos_user.nid')
            ->leftJoin('muser', 'mpos_user.nid_user', '=', 'muser.nid')
            ->leftJoin('mpos_cust', "{$headerTable}.nid_customer", '=', 'mpos_cust.nid')
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' >= ?', [$startDate])
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' <= ?', [$endDateParsed])
            ->whereNull("{$headerTable}.nid_parent_transaction");

        $this->applyOutletFilter($query, $headerTable, $outletId);

        $itemDeductions = $this->itemDeductionsQuery($detailTable);

        $reversals = DB::table($headerTable)
            ->select(
                'nid_parent_transaction',
                DB::raw('SUM(ABS(ngrandtotal)) as reversal_amount'),
                DB::raw("SUM(CASE WHEN cstatus = 'VOID' THEN ABS(ngrandtotal) ELSE 0 END) as reversal_void"),
                DB::raw("SUM(CASE WHEN cstatus = 'REFUND' THEN ABS(ngrandtotal) ELSE 0 END) as reversal_refund")
            )
            ->whereNotNull('nid_parent_transaction')
            ->groupBy('nid_parent_transaction');

        $query->leftJoinSub($itemDeductions, 'items', function ($join) use ($headerTable) {
            $join->on("{$headerTable}.nid", '=', 'items.nid_transaction');
        });

        $query->leftJoinSub($reversals, 'rev', function ($join) use ($headerTable) {
            $join->on("{$headerTable}.nid", '=', 'rev.nid_parent_transaction');
        });

        if (!empty($status)) {
            if ($status === 'VOID') {
                $query->where(function ($q) use ($headerTable) {
                    $q->where("{$headerTable}.cstatus", 'VOID')
                      ->orWhereRaw("COALESCE(rev.reversal_amount, 0) >= {$headerTable}.ngrandtotal AND {$headerTable}.ngrandtotal > 0");
                });
            } elseif ($status === 'REFUND') {
                $query->where(function ($q) use ($headerTable) {
                    $q->where("{$headerTable}.cstatus", 'REFUND')
                      ->orWhere('rev.reversal_refund', '>', 0);
                });
            } else {
                $query->where("{$headerTable}.cstatus", $status)
                      ->whereRaw("COALESCE(rev.reversal_amount, 0) < {$headerTable}.ngrandtotal");
            }
        }

        if (!empty($paymentId)) {
            $query->where(function ($q) use ($headerTable, $paymentId) {
                $q->where("{$headerTable}.nid_payment", $paymentId)
                  ->orWhere("{$headerTable}.nid_payment_dual", $paymentId);
            });
        }

        $grossSalesSql = "{$headerTable}.nsubtotal";
        $netSalesSql = $this->buildNetSalesSql($headerTable);
        $splitPaymentSql = DualPaymentSplit::splitConditionSql($headerTable);
        $firstPaymentShareSql = DualPaymentSplit::firstShareSql($headerTable);
        $totalCostSql = "CASE WHEN {$headerTable}.csource = 'OLSERA' THEN CASE WHEN {$headerTable}.ntotal_cost IS NOT NULL THEN {$headerTable}.ntotal_cost ELSE 0 END WHEN {$headerTable}.cstatus IN ('VOID', 'CANCELLED', 'REFUND') THEN 0 WHEN GREATEST(COALESCE(items.item_void_refund, 0), COALESCE(rev.reversal_amount, 0)) >= {$headerTable}.ngrandtotal THEN 0 WHEN items.min_cost >= 0 THEN items.total_cost ELSE 0 END";
        $labaSql = "CASE WHEN {$headerTable}.csource = 'OLSERA' THEN COALESCE({$headerTable}.ntotal_profit, 0) WHEN {$headerTable}.cstatus IN ('VOID', 'CANCELLED', 'REFUND') OR (COALESCE(rev.reversal_amount, 0) >= {$headerTable}.ngrandtotal AND {$headerTable}.ngrandtotal > 0) THEN 0 ELSE GREATEST(0, {$headerTable}.ngrandtotal - GREATEST(COALESCE(items.item_void_refund, 0), COALESCE(rev.reversal_amount, 0))) - (CASE WHEN items.min_cost >= 0 THEN items.total_cost ELSE 0 END) END";

        return $query->select(
            "{$headerTable}.nid",
            "{$headerTable}.cnotransaction",
            "{$headerTable}.nid_customer",
            "{$headerTable}.dtransaction",
            "{$headerTable}.nsubtotal",
            "{$headerTable}.ndiscount",
            "{$headerTable}.ntax",
            "{$headerTable}.ngrandtotal",
            "{$headerTable}.nservice_charge",
            "{$headerTable}.nrounding",
            "{$headerTable}.nshipping_cost",
            "{$headerTable}.nvisitor",
            "{$headerTable}.cnote",
            "{$headerTable}.cstatus",
            "{$headerTable}.csource",
            "{$headerTable}.ntotal_cost",
            "{$headerTable}.ntotal_profit",
            DB::raw("'{$categoryLabel}' as ctransaction_category"),
            'mpos_payment.cname as payment_name',
            'p_dual.cname as payment_dual_name',
            'muser.cname as cashier_name',
            DB::raw("COALESCE(NULLIF(NULLIF(TRIM({$headerTable}.cname_customer), ''), 'Umum'), NULLIF(NULLIF(TRIM(mpos_cust.cname), ''), 'Umum'), '-') as final_customer_name"),
            DB::raw("CASE 
                WHEN {$headerTable}.csource = 'OLSERA' THEN 0 
                WHEN {$headerTable}.cstatus IN ('VOID', 'CANCELLED', 'REFUND') THEN ABS({$headerTable}.ngrandtotal)
                ELSE GREATEST(COALESCE(items.item_void_refund, 0), COALESCE(rev.reversal_amount, 0)) 
            END as total_void_refund"),
            DB::raw("{$totalCostSql} as total_cost"),
            'items.min_cost',
            DB::raw("CASE 
                WHEN {$headerTable}.cstatus IN ('VOID', 'CANCELLED', 'REFUND') THEN {$headerTable}.cstatus
                WHEN COALESCE(rev.reversal_amount, 0) >= {$headerTable}.ngrandtotal AND {$headerTable}.ngrandtotal > 0 THEN 'VOID'
                ELSE {$headerTable}.cstatus 
            END as display_status"),
            DB::raw("{$grossSalesSql} as gross_sales"),
            DB::raw("{$netSalesSql} as net_sales"),
            DB::raw("{$labaSql} as laba"),
            DB::raw("({$netSalesSql}) * ({$firstPaymentShareSql}) as payment_amount"),
            DB::raw("CASE WHEN {$splitPaymentSql} THEN ({$netSalesSql}) * (1 - ({$firstPaymentShareSql})) ELSE 0 END as payment_dual_amount")
        );
    }

    public function buildSummaryQuery($startDate, $endDateParsed, $outletId, $status = '', $paymentId = '', string $category = '')
    {
        $sources = $this->resolveSources($outletId, $category);

        $subQueries = [];
        foreach ($sources as [$headerTable, $detailTable, $catLabel, $sourceOutletId]) {
            $subQueries[] = $this->buildSingleSourceSummaryRowsQuery(
                $headerTable,
                $detailTable,
                $startDate,
                $endDateParsed,
                $sourceOutletId,
                $status,
                $paymentId
            );
        }

        $combined = array_shift($subQueries);
        foreach ($subQueries as $sub) {
            $combined->unionAll($sub);
        }

        return DB::query()
            ->fromSub($combined, 'summary_rows')
            ->select(
                DB::raw('COUNT(*) as total_transaksi'),
                DB::raw('COALESCE(SUM(gross_sales), 0) as gross_sales'),
                DB::raw('COALESCE(SUM(net_sales), 0) as net_sales'),
                DB::raw('COALESCE(SUM(total_void_refund), 0) as total_void_refund'),
                DB::raw('COALESCE(SUM(total_discount), 0) as total_discount'),
                DB::raw('COALESCE(SUM(total_tax), 0) as total_tax'),
                DB::raw('COALESCE(SUM(total_service), 0) as total_service'),
                DB::raw('COALESCE(SUM(total_rounding), 0) as total_rounding'),
                DB::raw('COALESCE(SUM(total_shipping), 0) as total_shipping'),
                DB::raw('COALESCE(SUM(total_visitor), 0) as total_visitor'),
                DB::raw('COALESCE(SUM(valid_total_cost), 0) as valid_total_cost'),
                DB::raw('COALESCE(SUM(invalid_cost_count), 0) as invalid_cost_count'),
                DB::raw('COALESCE(SUM(valid_total_laba), 0) as valid_total_laba'),
                DB::raw('COALESCE(SUM(invalid_profit_count), 0) as invalid_profit_count')
            );
    }

    private function buildSingleSourceSummaryRowsQuery(
        string $headerTable,
        string $detailTable,
        $startDate,
        $endDateParsed,
        $outletId,
        $status = '',
        $paymentId = ''
    ) {
        $summaryQuery = DB::table($headerTable)
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' >= ?', [$startDate])
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' <= ?', [$endDateParsed])
            ->whereNull("{$headerTable}.nid_parent_transaction");

        $this->applyOutletFilter($summaryQuery, $headerTable, $outletId);

        if (!empty($paymentId)) {
            $summaryQuery->where(function ($q) use ($headerTable, $paymentId) {
                $q->where("{$headerTable}.nid_payment", $paymentId)
                  ->orWhere("{$headerTable}.nid_payment_dual", $paymentId);
            });
        }

        $itemDeductions = $this->itemDeductionsQuery($detailTable);

        $reversals = DB::table($headerTable)
            ->select(
                'nid_parent_transaction',
                DB::raw('SUM(ABS(ngrandtotal)) as reversal_amount'),
                DB::raw("SUM(CASE WHEN cstatus = 'VOID' THEN ABS(ngrandtotal) ELSE 0 END) as reversal_void"),
                DB::raw("SUM(CASE WHEN cstatus = 'REFUND' THEN ABS(ngrandtotal) ELSE 0 END) as reversal_refund")
            )
            ->whereNotNull('nid_parent_transaction')
            ->groupBy('nid_parent_transaction');

        $summaryQuery->leftJoinSub($itemDeductions, 'items', function ($join) use ($headerTable) {
            $join->on("{$headerTable}.nid", '=', 'items.nid_transaction');
        });

        $summaryQuery->leftJoinSub($reversals, 'rev', function ($join) use ($headerTable) {
            $join->on("{$headerTable}.nid", '=', 'rev.nid_parent_transaction');
        });

        if (!empty($status)) {
            if ($status === 'VOID') {
                $summaryQuery->where(function ($q) use ($headerTable) {
                    $q->where("{$headerTable}.cstatus", 'VOID')
                      ->orWhereRaw("COALESCE(rev.reversal_amount, 0) >= {$headerTable}.ngrandtotal AND {$headerTable}.ngrandtotal > 0");
                });
            } elseif ($status === 'REFUND') {
                $summaryQuery->where(function ($q) use ($headerTable) {
                    $q->where("{$headerTable}.cstatus", 'REFUND')
                      ->orWhere('rev.reversal_refund', '>', 0);
                });
            } else {
                $summaryQuery->where("{$headerTable}.cstatus", $status)
                             ->whereRaw("COALESCE(rev.reversal_amount, 0) < {$headerTable}.ngrandtotal");
            }
        } else {
            $summaryQuery->where(function ($q) use ($headerTable) {
                $q->whereIn("{$headerTable}.cstatus", [
                    MposSalesH::STATUS_PAID,
                    MposSalesH::STATUS_COMPLETED,
                    MposSalesH::STATUS_VOID,
                    MposSalesH::STATUS_REFUND,
                ])->orWhere(function ($sub) use ($headerTable) {
                    $sub->whereNotIn("{$headerTable}.cstatus", [
                        MposSalesH::STATUS_CANCELLED,
                        MposSalesH::STATUS_DRAFT,
                    ])->whereNotNull("{$headerTable}.nid_payment");
                });
            });
        }

        $netSalesSql = $this->buildNetSalesSql($headerTable);

        // Saat difilter per metode bayar, transaksi dual payment hanya dihitung porsi metode tersebut
        // supaya total laporan sama dengan uang fisik di metode itu.
        $share = DualPaymentSplit::shareForPaymentSql($headerTable, $paymentId);

        return $summaryQuery->select(
            DB::raw("{$headerTable}.nsubtotal * {$share} as gross_sales"),
            DB::raw("({$netSalesSql}) * {$share} as net_sales"),
            DB::raw("(CASE
                WHEN {$headerTable}.csource = 'OLSERA' THEN 0
                WHEN {$headerTable}.cstatus IN ('VOID', 'CANCELLED', 'REFUND') THEN ABS({$headerTable}.ngrandtotal)
                ELSE GREATEST(COALESCE(items.item_void_refund, 0), COALESCE(rev.reversal_amount, 0))
            END) * {$share} as total_void_refund"),
            DB::raw("{$headerTable}.ndiscount * {$share} as total_discount"),
            DB::raw("{$headerTable}.ntax * {$share} as total_tax"),
            DB::raw("{$headerTable}.nservice_charge * {$share} as total_service"),
            DB::raw("{$headerTable}.nrounding * {$share} as total_rounding"),
            DB::raw("COALESCE({$headerTable}.nshipping_cost, 0) * {$share} as total_shipping"),
            DB::raw("{$headerTable}.nvisitor as total_visitor"),
            DB::raw("(CASE
                WHEN {$headerTable}.csource = 'OLSERA' THEN
                    CASE WHEN {$headerTable}.ntotal_cost IS NOT NULL THEN {$headerTable}.ntotal_cost ELSE 0 END
                WHEN {$headerTable}.cstatus IN ('VOID', 'CANCELLED', 'REFUND') THEN 0
                WHEN GREATEST(COALESCE(items.item_void_refund, 0), COALESCE(rev.reversal_amount, 0)) >= {$headerTable}.ngrandtotal THEN 0
                WHEN items.min_cost >= 0 THEN
                    items.total_cost
                ELSE 0
            END) * {$share} as valid_total_cost"),
            DB::raw("CASE 
                WHEN {$headerTable}.csource = 'OLSERA' AND {$headerTable}.ntotal_cost IS NULL THEN 1
                WHEN ({$headerTable}.csource IS NULL OR {$headerTable}.csource != 'OLSERA') AND items.min_cost < 0 THEN 1
                ELSE 0 
            END as invalid_cost_count"),
            DB::raw("(CASE
                WHEN {$headerTable}.csource = 'OLSERA' THEN
                    CASE WHEN {$headerTable}.ntotal_profit IS NOT NULL THEN {$headerTable}.ntotal_profit ELSE 0 END
                WHEN {$headerTable}.cstatus IN ('VOID', 'CANCELLED', 'REFUND') THEN 0
                WHEN GREATEST(COALESCE(items.item_void_refund, 0), COALESCE(rev.reversal_amount, 0)) >= {$headerTable}.ngrandtotal THEN 0
                WHEN items.min_cost >= 0 THEN
                    ({$headerTable}.ngrandtotal - GREATEST(COALESCE(items.item_void_refund, 0), COALESCE(rev.reversal_amount, 0)) - COALESCE(items.total_cost, 0))
                ELSE 0
            END) * {$share} as valid_total_laba"),
            DB::raw("CASE 
                WHEN {$headerTable}.csource = 'OLSERA' AND {$headerTable}.ntotal_profit IS NULL THEN 1
                WHEN ({$headerTable}.csource IS NULL OR {$headerTable}.csource != 'OLSERA') AND items.min_cost < 0 THEN 1
                ELSE 0 
            END as invalid_profit_count")
        );
    }

    /**
     * Build SQL expression for net sales matching the report table column.
     * Ongkos kirim ikut dalam penjualan nett (nett = total transaksi dikurangi void/refund). Laba = Nett - Modal, sehingga ongkir ikut dihitung di laba.
     */
    private function buildNetSalesSql(string $headerTable): string
    {
        return "CASE
            WHEN {$headerTable}.csource = 'OLSERA' THEN {$headerTable}.ngrandtotal
            WHEN {$headerTable}.cstatus IN ('VOID', 'CANCELLED', 'REFUND')
                OR (COALESCE(rev.reversal_amount, 0) >= {$headerTable}.ngrandtotal AND {$headerTable}.ngrandtotal > 0) THEN 0
            ELSE GREATEST(0, {$headerTable}.ngrandtotal - GREATEST(COALESCE(items.item_void_refund, 0), COALESCE(rev.reversal_amount, 0)))
        END";
    }

    /**
     * Subquery agregat per transaksi. Baris yang ncost-nya 0 dan produknya tanpa resep/kombo
     * dihitung memakai nprice_buy produk saat laporan dibuka (perkiraan, data tidak diubah).
     */
    protected function itemDeductionsQuery(string $detailTable): \Illuminate\Database\Query\Builder
    {
        $effectiveCost = "CASE WHEN {$detailTable}.ncost > 0 THEN {$detailTable}.ncost
            WHEN cost_product.nid IS NOT NULL AND COALESCE(cost_product.fcombo, 0) = 0
                AND NOT EXISTS (SELECT 1 FROM mpos_recipe cost_recipe WHERE cost_recipe.nid_product = cost_product.nid)
            THEN COALESCE(cost_product.nprice_buy, 0)
            ELSE {$detailTable}.ncost END";

        return DB::table($detailTable)
            ->leftJoin('mpos_product as cost_product', 'cost_product.nid', '=', "{$detailTable}.nid_product")
            ->select(
                "{$detailTable}.nid_transaction",
                DB::raw("SUM(({$detailTable}.nqty_void + {$detailTable}.nqty_refund) * {$detailTable}.nprice) as item_void_refund"),
                DB::raw("SUM(({$effectiveCost}) * ({$detailTable}.nqty - {$detailTable}.nqty_void - {$detailTable}.nqty_refund)) as total_cost"),
                DB::raw("MIN({$effectiveCost}) as min_cost")
            )
            ->groupBy("{$detailTable}.nid_transaction");
    }
}
