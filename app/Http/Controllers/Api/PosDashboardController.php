<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MposSalesH;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonPeriod;

class PosDashboardController extends Controller
{
    public function dashboard(Request $request)
    {
        $validated = $request->validate([
            'date_from' => 'required|date_format:Y-m-d',
            'date_to' => 'required|date_format:Y-m-d|after_or_equal:date_from',
            'nid_outlet' => 'nullable|integer',
            'outlet_id' => 'nullable|integer',
            'ctransaction_category' => 'nullable|string',
            'category' => 'nullable|string',
        ]);

        $dateFrom = $validated['date_from'];
        $dateTo = $validated['date_to'];
        $nidOutlet = $validated['nid_outlet'] ?? $validated['outlet_id'] ?? $request->input('nid_outlet') ?? $request->input('outlet_id');

        if (!empty($nidOutlet) && (int) $nidOutlet > 0) {
            $outletType = \App\Models\MposOutlet::resolveTransactionTypeForOutlet((int) $nidOutlet);
            $isOffline = ($outletType === \App\Models\MposOutlet::TRANSACTION_TYPE_OFFLINE);
        } else {
            $categoryFilter = strtoupper(trim((string) ($request->input('ctransaction_category') ?? $request->input('category') ?? 'OFFLINE')));
            $isOffline = ($categoryFilter === 'OFFLINE');
        }

        $headerTable = $isOffline ? 'mpos_sls_h' : 'mpos_sales_h';
        $detailTable = $isOffline ? 'mpos_sls_d' : 'mpos_sales_d';

        // Hanya transaksi asli yang dihitung. Void/refund dikurangkan per transaksi (item void/refund atau
        // transaksi reversal, diambil yang terbesar), sama seperti dashboard web. Transaksi reversal tidak
        // dijumlahkan langsung karena transaksi asli yang sudah di-void per item tidak ikut terhitung.
        $paymentDateExpr = 'COALESCE(dpayment_date, dtransaction)';

        $itemDeductions = DB::table($detailTable)
            ->select('nid_transaction', DB::raw('SUM((nqty_void + nqty_refund) * nprice) as total_void_refund'))
            ->groupBy('nid_transaction');

        $reversals = DB::table($headerTable)
            ->select('nid_parent_transaction', DB::raw('SUM(ABS(ngrandtotal)) as reversal_amount'))
            ->whereNotNull('nid_parent_transaction')
            ->groupBy('nid_parent_transaction');

        $netExpr = "(CASE WHEN {$headerTable}.csource = 'OLSERA' THEN {$headerTable}.ngrandtotal
            ELSE GREATEST(0, {$headerTable}.ngrandtotal - GREATEST(COALESCE(items.total_void_refund, 0), COALESCE(rev.reversal_amount, 0))) END)";
        $partialExpr = "(CASE WHEN {$headerTable}.csource = 'OLSERA' THEN 0
            ELSE GREATEST(COALESCE(items.total_void_refund, 0), COALESCE(rev.reversal_amount, 0)) END)";

        $paidOriginalsQuery = function () use ($headerTable, $dateFrom, $dateTo, $nidOutlet, $itemDeductions, $reversals) {
            $query = DB::table($headerTable)
                ->leftJoinSub($itemDeductions, 'items', "{$headerTable}.nid", '=', 'items.nid_transaction')
                ->leftJoinSub($reversals, 'rev', "{$headerTable}.nid", '=', 'rev.nid_parent_transaction')
                ->whereNull("{$headerTable}.nid_parent_transaction")
                ->whereIn("{$headerTable}.cstatus", [
                    MposSalesH::STATUS_PAID,
                    MposSalesH::STATUS_COMPLETED,
                ])
                ->whereDate(DB::raw("COALESCE({$headerTable}.dpayment_date, {$headerTable}.dtransaction)"), '>=', $dateFrom)
                ->whereDate(DB::raw("COALESCE({$headerTable}.dpayment_date, {$headerTable}.dtransaction)"), '<=', $dateTo);

            if ($nidOutlet) {
                $query->where("{$headerTable}.nid_outlet", $nidOutlet);
            }

            return $query;
        };

        // 1. Total Penjualan Bersih (Net Sales). Ongkos kirim ikut dalam penjualan, sama seperti laporan penjualan.
        $totals = $paidOriginalsQuery()
            ->selectRaw("SUM({$netExpr}) as net_sales, SUM({$partialExpr}) as partial_void_refund")
            ->first();
        $totalSales = max(0, (float) ($totals->net_sales ?? 0));

        // 2. Total Pembatalan / Refund = transaksi yang di-void/refund penuh + void/refund sebagian pada transaksi lunas
        $fullRefundQuery = DB::table($headerTable)
            ->whereNull('nid_parent_transaction')
            ->whereIn('cstatus', [
                MposSalesH::STATUS_VOID,
                MposSalesH::STATUS_REFUND,
            ])
            ->whereDate(DB::raw($paymentDateExpr), '>=', $dateFrom)
            ->whereDate(DB::raw($paymentDateExpr), '<=', $dateTo);

        if ($nidOutlet) {
            $fullRefundQuery->where('nid_outlet', $nidOutlet);
        }

        $totalRefund = (float) $fullRefundQuery->sum(DB::raw('ABS(ngrandtotal)')) + (float) ($totals->partial_void_refund ?? 0);

        // 3. Sales By Date (Per Hari)
        $dailyNet = $paidOriginalsQuery()
            ->selectRaw("DATE(COALESCE({$headerTable}.dpayment_date, {$headerTable}.dtransaction)) as date, SUM({$netExpr}) as net_total")
            ->groupByRaw("DATE(COALESCE({$headerTable}.dpayment_date, {$headerTable}.dtransaction))")
            ->pluck('net_total', 'date');

        $salesByDate = [];
        $period = CarbonPeriod::create($dateFrom, $dateTo);
        foreach ($period as $date) {
            $dateStr = $date->format('Y-m-d');
            $total = (float) ($dailyNet[$dateStr] ?? 0);
            $salesByDate[] = [
                'date' => $dateStr,
                'total' => max(0, $total)
            ];
        }
        // 4. Top Sales by Product Group
        // Hanya transaksi asli. Qty void/refund per item dikurangkan di baris aslinya, dan transaksi yang
        // di-void/refund penuh dikeluarkan. Transaksi reversal tidak dijumlahkan karena tanggalnya adalah
        // tanggal pembatalan, sehingga tanggal penjualan asli akan tetap terhitung penuh.
        $netQtyExpr = "({$detailTable}.nqty - COALESCE({$detailTable}.nqty_void, 0) - COALESCE({$detailTable}.nqty_refund, 0))";
        $netTotalExpr = "({$detailTable}.nsubtotal - (COALESCE({$detailTable}.nqty_void, 0) + COALESCE({$detailTable}.nqty_refund, 0)) * {$detailTable}.nprice)";

        $soldItemsQuery = function () use ($headerTable, $detailTable, $dateFrom, $dateTo, $nidOutlet) {
            $query = DB::table($detailTable)
                ->join($headerTable, "{$detailTable}.nid_transaction", '=', "{$headerTable}.nid")
                ->join('mpos_product', "{$detailTable}.nid_product", '=', 'mpos_product.nid')
                ->join('mpos_grp_product', 'mpos_product.nid_category', '=', 'mpos_grp_product.nid')
                ->whereNull("{$headerTable}.nid_parent_transaction")
                ->whereIn("{$headerTable}.cstatus", [
                    MposSalesH::STATUS_PAID,
                    MposSalesH::STATUS_COMPLETED,
                ])
                ->whereNotExists(function ($reversal) use ($headerTable) {
                    // Void/refund penuh membuat reversal tanpa mengubah status maupun qty transaksi asli.
                    $reversal->select(DB::raw(1))
                        ->from("{$headerTable} as rev_trx")
                        ->whereColumn('rev_trx.nid_parent_transaction', "{$headerTable}.nid")
                        ->where(function ($q) {
                            $q->where('rev_trx.cnotransaction', 'like', '%-VOID')
                                ->orWhere('rev_trx.cnotransaction', 'like', '%-REFUND');
                        });
                })
                ->whereDate(DB::raw("COALESCE({$headerTable}.dpayment_date, {$headerTable}.dtransaction)"), '>=', $dateFrom)
                ->whereDate(DB::raw("COALESCE({$headerTable}.dpayment_date, {$headerTable}.dtransaction)"), '<=', $dateTo);

            if ($nidOutlet) {
                $query->where("{$headerTable}.nid_outlet", $nidOutlet);
            }

            return $query;
        };

        $topProductGroups = $soldItemsQuery()
            ->selectRaw('MIN(mpos_grp_product.nid) as nid')
            ->selectRaw('UPPER(TRIM(mpos_grp_product.cname)) as name')
            ->selectRaw("SUM({$netQtyExpr}) as qty")
            ->selectRaw("SUM({$netTotalExpr}) as total")
            ->groupBy(DB::raw('UPPER(TRIM(mpos_grp_product.cname))'))
            ->havingRaw('qty > 0')
            ->orderBy('total', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($item) use ($detailTable, $soldItemsQuery, $netQtyExpr, $netTotalExpr) {
                $groupItems = $soldItemsQuery()
                    ->whereRaw('UPPER(TRIM(mpos_grp_product.cname)) = ?', [strtoupper(trim($item->name))])
                    ->selectRaw("mpos_product.nid, COALESCE(NULLIF(TRIM({$detailTable}.cname), ''), mpos_product.cname) as name, SUM({$netQtyExpr}) as qty, SUM({$netTotalExpr}) as total")
                    ->groupBy('mpos_product.nid', DB::raw("{$detailTable}.cname"), 'mpos_product.cname')
                    ->havingRaw('qty > 0')
                    ->orderBy('qty', 'desc')
                    ->get()
                    ->map(function ($prod) {
                        return [
                            'name' => $prod->name,
                            'qty' => (int) $prod->qty,
                            'total' => (float) $prod->total,
                        ];
                    });

                return [
                    'nid' => (int) $item->nid,
                    'name' => $item->name,
                    'qty' => (int) $item->qty,
                    'total' => (float) $item->total,
                    'items' => $groupItems,
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Dashboard berhasil diambil',
            'data' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'total_sales' => $totalSales,
                'total_refund' => $totalRefund,
                'sales_by_date' => $salesByDate,
                'top_product_groups' => $topProductGroups
            ]
        ]);
    }
}
