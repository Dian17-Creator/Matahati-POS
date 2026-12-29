<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\MposCashMovement;
use App\Models\MposCust;
use App\Models\MposOutlet;
use App\Models\MposSalesH;
use App\Models\MposUser;
use App\Traits\ResolvesOutletScope;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    use ResolvesOutletScope;

    public function index(Request $request)
    {
        // 1. Date Range Handling (Default Hari Ini)
        $today = Carbon::today()->format('Y-m-d');
        $yesterday = Carbon::yesterday()->format('Y-m-d');
        $thisMonthStart = Carbon::now()->startOfMonth()->format('Y-m-d');
        $thisMonthEnd = Carbon::now()->endOfMonth()->format('Y-m-d');
        $lastMonthStart = Carbon::now()->subMonth()->startOfMonth()->format('Y-m-d');
        $lastMonthEnd = Carbon::now()->subMonth()->endOfMonth()->format('Y-m-d');
        $sevenDaysAgo = Carbon::now()->subDays(6)->format('Y-m-d');

        $defaultStartDate = $today;
        $defaultEndDate = $today;

        $startDate = $request->input('start_date', $defaultStartDate);
        $endDate = $request->input('end_date', $defaultEndDate);

        // If start date is after end date, swap them safely
        if ($startDate > $endDate) {
            $temp = $startDate;
            $startDate = $endDate;
            $endDate = $temp;
        }

        $endDateParsed = Carbon::parse($endDate)->endOfDay();

        // 2. Outlet Scope Resolution
        $selectedOutletId = $this->resolveOutletIdFromRequest($request, 'nid_outlet');
        $isCashierOnly = $this->isCashierOnlyUser();
        $isSuperAdmin = $this->isSuperAdminUser();
        $isOutletLocked = $this->isOutletLocked();
        $outlets = $this->getAvailableOutlets();
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        $activeOutletName = 'Semua Outlet';
        if (!empty($selectedOutletId)) {
            $matched = collect($outlets)->firstWhere('nid', $selectedOutletId);
            if (!$matched) {
                $matched = \App\Models\MposOutlet::find($selectedOutletId);
            }
            $activeOutletName = $matched ? $matched->cname : ('Outlet #' . $selectedOutletId);
        } else {
            $activeOutletName = 'Semua Outlet';
        }

        // 3. Date Label formatting (matching Olsera pill format)
        if ($startDate === $today && $endDate === $today) {
            $dateLabel = 'Hari Ini (' . Carbon::parse($today)->format('d M Y') . ')';
        } elseif ($startDate === $yesterday && $endDate === $yesterday) {
            $dateLabel = 'Kemarin (' . Carbon::parse($yesterday)->format('d M Y') . ')';
        } elseif ($startDate === $sevenDaysAgo && $endDate === $today) {
            $dateLabel = '7 Hari yang lalu ' . Carbon::parse($startDate)->format('d M Y') . ' - ' . Carbon::parse($endDate)->format('d M Y');
        } elseif ($startDate === $thisMonthStart && $endDate === $thisMonthEnd) {
            $dateLabel = 'Bulan Ini (' . Carbon::parse($startDate)->format('d M Y') . ' - ' . Carbon::parse($endDate)->format('d M Y') . ')';
        } elseif ($startDate === $lastMonthStart && $endDate === $lastMonthEnd) {
            $dateLabel = 'Bulan Lalu (' . Carbon::parse($startDate)->format('d M Y') . ' - ' . Carbon::parse($endDate)->format('d M Y') . ')';
        } else {
            $dateLabel = Carbon::parse($startDate)->format('d M Y') . ' - ' . Carbon::parse($endDate)->format('d M Y');
        }

        // 4. Metric 1: Pelanggan Baru
        $newCustomersCount = 0;
        if (Schema::hasColumn('mpos_cust', 'dcreated')) {
            $custQuery = DB::table('mpos_cust')
                ->where('dcreated', '>=', $startDate)
                ->where('dcreated', '<=', $endDateParsed);
            if (!empty($selectedOutletId)) {
                $custQuery->where('nid_outlet', $selectedOutletId);
            } elseif (!$this->isSuperAdminUser()) {
                $custQuery->whereIn('nid_outlet', $allowedOutletIds);
            }
            $newCustomersCount = $custQuery->count();
        } elseif (Schema::hasColumn('mpos_cust', 'created_at')) {
            $custQuery = DB::table('mpos_cust')
                ->where('created_at', '>=', $startDate)
                ->where('created_at', '<=', $endDateParsed);
            if (!empty($selectedOutletId)) {
                $custQuery->where('nid_outlet', $selectedOutletId);
            } elseif (!$this->isSuperAdminUser()) {
                $custQuery->whereIn('nid_outlet', $allowedOutletIds);
            }
            $newCustomersCount = $custQuery->count();
        } else {
            $sourcesForCust = $this->resolveDashboardSources($selectedOutletId);
            $custFirstQueries = [];
            foreach ($sourcesForCust as [$hTable, $dTable]) {
                $q = DB::table($hTable)
                    ->select('nid_customer', DB::raw('MIN(dtransaction) as first_trx'))
                    ->whereNotNull('nid_customer');
                if (!empty($selectedOutletId)) {
                    $q->where('nid_outlet', $selectedOutletId);
                } elseif (!$this->isSuperAdminUser()) {
                    $q->whereIn('nid_outlet', $allowedOutletIds);
                }
                $custFirstQueries[] = $q->groupBy('nid_customer');
            }
            $combinedFirst = array_shift($custFirstQueries);
            foreach ($custFirstQueries as $subQ) {
                $combinedFirst->unionAll($subQ);
            }
            $firstSales = DB::query()
                ->fromSub($combinedFirst, 'all_first')
                ->select('nid_customer')
                ->groupBy('nid_customer')
                ->havingRaw('MIN(first_trx) >= ? AND MIN(first_trx) <= ?', [$startDate, $endDateParsed]);

            $newCustomersCount = DB::table(DB::raw("({$firstSales->toSql()}) as sub"))
                ->mergeBindings($firstSales)
                ->count();
        }

        $sources = $this->resolveDashboardSources($selectedOutletId);
        $isSuperAdmin = $this->isSuperAdminUser();

        // 5. Metric 2: Pesanan & Metric 3: Pendapatan
        $totalPesanan = 0;
        $totalPendapatan = 0.0;
        $partialVoidRefund = 0.0;

        foreach ($sources as [$headerTable, $detailTable]) {
            $salesBaseQuery = $this->buildSourceSalesBase($headerTable, $startDate, $endDateParsed, $selectedOutletId, $allowedOutletIds, $isSuperAdmin);
            $totalPesanan += (clone $salesBaseQuery)->count();

            $itemDeductions = DB::table($detailTable)
                ->select(
                    'nid_transaction',
                    DB::raw('SUM((nqty_void + nqty_refund) * nprice) as total_void_refund')
                )
                ->groupBy('nid_transaction');

            $reversals = DB::table($headerTable)
                ->select(
                    'nid_parent_transaction',
                    DB::raw('SUM(ABS(ngrandtotal)) as reversal_amount')
                )
                ->whereNotNull('nid_parent_transaction')
                ->groupBy('nid_parent_transaction');

            $salesSummary = (clone $salesBaseQuery)
                ->leftJoinSub($itemDeductions, 'items', function ($join) use ($headerTable) {
                    $join->on("{$headerTable}.nid", '=', 'items.nid_transaction');
                })
                ->leftJoinSub($reversals, 'rev', function ($join) use ($headerTable) {
                    $join->on("{$headerTable}.nid", '=', 'rev.nid_parent_transaction');
                })
                ->selectRaw("
                    SUM(CASE 
                        WHEN {$headerTable}.csource = 'OLSERA' THEN {$headerTable}.ngrandtotal 
                        ELSE GREATEST(0, {$headerTable}.ngrandtotal - GREATEST(COALESCE(items.total_void_refund, 0), COALESCE(rev.reversal_amount, 0))) 
                    END) as net_sales,
                    SUM(CASE 
                        WHEN {$headerTable}.csource = 'OLSERA' THEN 0 
                        ELSE GREATEST(COALESCE(items.total_void_refund, 0), COALESCE(rev.reversal_amount, 0)) 
                    END) as partial_void_refund
                ")
                ->first();

            $totalPendapatan += max(0, (float) ($salesSummary->net_sales ?? 0));
            $partialVoidRefund += (float) ($salesSummary->partial_void_refund ?? 0);
        }

        // 6. Metric 4: Pengeluaran (Cash out movements)
        $totalPengeluaran = 0;
        if (Schema::hasTable('mpos_cash_movement')) {
            $cashOutQuery = DB::table('mpos_cash_movement')
                ->join('mpos_shift', 'mpos_cash_movement.nid_shift', '=', 'mpos_shift.nid')
                ->where('mpos_cash_movement.ctype', MposCashMovement::TYPE_CASH_OUT)
                ->where('mpos_cash_movement.dcreated_at', '>=', $startDate)
                ->where('mpos_cash_movement.dcreated_at', '<=', $endDateParsed);

            if (!empty($selectedOutletId)) {
                $cashOutQuery->where('mpos_shift.nid_outlet', $selectedOutletId);
            } elseif (!$isSuperAdmin) {
                $cashOutQuery->whereIn('mpos_shift.nid_outlet', $allowedOutletIds);
            }

            $totalPengeluaran = (float) $cashOutQuery->sum('mpos_cash_movement.namount');
        }

        // 7. Metric 5: Pengembalian (Full void & refund + partial void & refund)
        $fullRefundVoidAmount = 0.0;
        foreach ($sources as [$headerTable, $detailTable]) {
            $refundVoidQuery = DB::table($headerTable)
                ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' >= ?', [$startDate])
                ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' <= ?', [$endDateParsed])
                ->whereNull("{$headerTable}.nid_parent_transaction")
                ->whereIn('cstatus', [MposSalesH::STATUS_REFUND, MposSalesH::STATUS_VOID, MposSalesH::STATUS_CANCELLED]);

            if (!empty($selectedOutletId)) {
                $refundVoidQuery->where("{$headerTable}.nid_outlet", $selectedOutletId);
            } elseif (!$isSuperAdmin) {
                $refundVoidQuery->whereIn("{$headerTable}.nid_outlet", $allowedOutletIds);
            }

            $fullRefundVoidAmount += (float) $refundVoidQuery->sum(DB::raw('ABS(ngrandtotal)'));
        }
        $totalPengembalian = $fullRefundVoidAmount + $partialVoidRefund;

        // 8. Metric 6: Rata-rata penjualan per transaksi
        $averageSales = $totalPesanan > 0 ? ($totalPendapatan / $totalPesanan) : 0;

        // 9. Grup Produk Terjual Terbanyak & Produk Terjual per Grup
        $itemSubQueries = [];
        foreach ($sources as [$headerTable, $detailTable]) {
            $itemSubQueries[] = $this->buildSourceItemQuery($headerTable, $detailTable, $startDate, $endDateParsed, $selectedOutletId, $allowedOutletIds, $isSuperAdmin);
        }
        $itemSalesBase = array_shift($itemSubQueries);
        foreach ($itemSubQueries as $subItemQuery) {
            $itemSalesBase->unionAll($subItemQuery);
        }

        // Top Product Groups
        $topGroups = DB::query()
            ->fromSub($itemSalesBase, 'sub')
            ->where('is_package', 0)
            ->select(
                'category_name',
                DB::raw("SUM(net_qty) as total_qty")
            )
            ->groupBy('category_name')
            ->havingRaw("SUM(net_qty) > 0")
            ->orderBy('total_qty', 'desc')
            ->get()
            ->map(function ($item) {
                $item->category_id = $item->category_name;
                return $item;
            });

        $maxGroupQty = $topGroups->max('total_qty') ?: 1;

        // Breakdown Products per Group (sorted ascending to match Olsera view)
        $productsByGroupRaw = DB::query()
            ->fromSub($itemSalesBase, 'sub')
            ->where('is_package', 0)
            ->select(
                'category_name',
                'product_name',
                DB::raw("SUM(net_qty) as total_qty")
            )
            ->groupBy('category_name', 'product_name')
            ->havingRaw("SUM(net_qty) > 0")
            ->orderBy('total_qty', 'asc')
            ->get()
            ->map(function ($item) {
                $item->category_id = $item->category_name;
                return $item;
            });

        $groupedProducts = $productsByGroupRaw->groupBy('category_id');

        // Daftar paket terjual (hanya tampilan, tidak masuk total grup).
        $packageItems = DB::query()
            ->fromSub($itemSalesBase, 'sub')
            ->where('is_package', 1)
            ->select('product_name', DB::raw('SUM(net_qty) as total_qty'))
            ->groupBy('product_name')
            ->havingRaw('SUM(net_qty) > 0')
            ->orderBy('total_qty', 'desc')
            ->get();

        return view('dashboard.index', compact(
            'startDate',
            'endDate',
            'selectedOutletId',
            'activeOutletName',
            'outlets',
            'isCashierOnly',
            'isSuperAdmin',
            'isOutletLocked',
            'allowedOutletIds',
            'dateLabel',
            'newCustomersCount',
            'totalPesanan',
            'totalPendapatan',
            'totalPengeluaran',
            'totalPengembalian',
            'averageSales',
            'topGroups',
            'maxGroupQty',
            'groupedProducts',
            'packageItems',
            'today',
            'yesterday',
            'thisMonthStart',
            'thisMonthEnd',
            'lastMonthStart',
            'lastMonthEnd',
            'sevenDaysAgo'
        ));
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    protected function resolveDashboardSources(?int $selectedOutletId): array
    {
        if (!empty($selectedOutletId) && (int) $selectedOutletId > 0) {
            $type = MposOutlet::resolveTransactionTypeForOutlet((int) $selectedOutletId);

            return $type === MposOutlet::TRANSACTION_TYPE_OFFLINE
                ? [['mpos_sls_h', 'mpos_sls_d']]
                : [['mpos_sales_h', 'mpos_sales_d']];
        }

        return [
            ['mpos_sales_h', 'mpos_sales_d'],
            ['mpos_sls_h', 'mpos_sls_d'],
        ];
    }

    /**
     * @param  array<int, int>  $allowedOutletIds
     */
    protected function buildSourceSalesBase(
        string $headerTable,
        string $startDate,
        string $endDateParsed,
        ?int $selectedOutletId,
        array $allowedOutletIds,
        bool $isSuperAdmin
    ) {
        $query = DB::table($headerTable)
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' >= ?', [$startDate])
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' <= ?', [$endDateParsed])
            ->whereNull("{$headerTable}.nid_parent_transaction")
            ->where(function ($q) {
                $q->whereIn('cstatus', [
                    MposSalesH::STATUS_PAID,
                    MposSalesH::STATUS_COMPLETED,
                ])->orWhere(function ($sub) {
                    $sub->whereNotIn('cstatus', [
                        MposSalesH::STATUS_CANCELLED,
                        MposSalesH::STATUS_DRAFT,
                        MposSalesH::STATUS_VOID,
                        MposSalesH::STATUS_REFUND,
                    ])->whereNotNull('nid_payment');
                });
            });

        if (!empty($selectedOutletId)) {
            $query->where("{$headerTable}.nid_outlet", $selectedOutletId);
        } elseif (!$isSuperAdmin) {
            $query->whereIn("{$headerTable}.nid_outlet", $allowedOutletIds);
        }

        return $query;
    }

    /**
     * @param  array<int, int>  $allowedOutletIds
     */
    protected function buildSourceItemQuery(
        string $headerTable,
        string $detailTable,
        string $startDate,
        string $endDateParsed,
        ?int $selectedOutletId,
        array $allowedOutletIds,
        bool $isSuperAdmin
    ) {
        $query = DB::table($detailTable)
            ->join($headerTable, "{$detailTable}.nid_transaction", '=', "{$headerTable}.nid")
            ->leftJoin('mpos_product', "{$detailTable}.nid_product", '=', 'mpos_product.nid')
            ->leftJoin('mpos_grp_product', 'mpos_product.nid_category', '=', 'mpos_grp_product.nid')
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' >= ?', [$startDate])
            ->whereRaw(MposSalesH::reportDateExpression($headerTable) . ' <= ?', [$endDateParsed])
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
            });

        if (!empty($selectedOutletId)) {
            $query->where("{$headerTable}.nid_outlet", $selectedOutletId);
        } elseif (!$isSuperAdmin) {
            $query->whereIn("{$headerTable}.nid_outlet", $allowedOutletIds);
        }

        $netQtyExpr = "({$detailTable}.nqty - {$detailTable}.nqty_void - {$detailTable}.nqty_refund)";

        // Produk non-paket dihitung apa adanya.
        $directItems = (clone $query)
            ->leftJoin('mpos_combo as cb', "{$detailTable}.nid_product", '=', 'cb.nid_combo_product')
            ->whereNull('cb.nid')
            ->select(
                DB::raw("UPPER(TRIM(COALESCE(NULLIF(TRIM(mpos_grp_product.cname), ''), 'Tanpa Kategori'))) as category_name"),
                DB::raw("COALESCE(NULLIF(TRIM({$detailTable}.cname), ''), 'Produk') as product_name"),
                DB::raw("{$netQtyExpr} as net_qty"),
                DB::raw('0 as is_package')
            );

        // Paket dipecah menjadi produk isinya (isi x qty paket), sama seperti laporan Qty Produk Terjual.
        $comboComponents = (clone $query)
            ->join('mpos_combo as cb', "{$detailTable}.nid_product", '=', 'cb.nid_combo_product')
            ->join('mpos_product as cp', 'cb.nid_product', '=', 'cp.nid')
            ->leftJoin('mpos_grp_product as cg', 'cp.nid_category', '=', 'cg.nid')
            ->select(
                DB::raw("UPPER(TRIM(COALESCE(NULLIF(TRIM(cg.cname), ''), 'Tanpa Kategori'))) as category_name"),
                DB::raw("COALESCE(NULLIF(TRIM(cp.cname), ''), 'Produk') as product_name"),
                DB::raw("({$netQtyExpr} * cb.nqty) as net_qty"),
                DB::raw('0 as is_package')
            );

        // Nama paket hanya untuk ditampilkan (is_package = 1); tidak dihitung di total grup karena isinya sudah dihitung.
        $comboPackages = (clone $query)
            ->whereExists(function ($sub) use ($detailTable) {
                $sub->select(DB::raw(1))
                    ->from('mpos_combo as cbx')
                    ->whereColumn('cbx.nid_combo_product', "{$detailTable}.nid_product");
            })
            ->select(
                DB::raw("'PAKET' as category_name"),
                DB::raw("COALESCE(NULLIF(TRIM({$detailTable}.cname), ''), 'Paket') as product_name"),
                DB::raw("{$netQtyExpr} as net_qty"),
                DB::raw('1 as is_package')
            );

        return $directItems->unionAll($comboComponents)->unionAll($comboPackages);
    }
}
