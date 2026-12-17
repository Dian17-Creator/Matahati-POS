<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MposSalesH;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class PosReportController extends Controller
{
    /**
     * Get Product Sales Summary Report
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function productSummary(Request $request)
    {
        try {
            // Validation for optional/required filters
            $validator = Validator::make($request->all(), [
                'date_from' => 'required|date',
                'date_to' => 'nullable|date|after_or_equal:date_from',
                'nid_outlet' => 'nullable|integer',
                'outlet_id' => 'nullable|integer',
                'nid_category' => 'nullable|integer',
                'nid_user' => 'nullable|integer',
                'ctransaction_category' => 'nullable|string',
                'category' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $dateFrom = $request->input('date_from');
            $dateTo = $request->input('date_to', $dateFrom);

            $buildSubQuery = function ($headerTable, $detailTable) use ($dateFrom, $dateTo, $request) {
                $q = DB::table("{$detailTable} as sd")
                    ->join("{$headerTable} as sh", 'sd.nid_transaction', '=', 'sh.nid')
                    ->leftJoin('mpos_product as p', 'sd.nid_product', '=', 'p.nid')
                    ->leftJoin('mpos_grp_product as gp', 'p.nid_category', '=', 'gp.nid')
                    // Hanya transaksi asli. Transaksi reversal (-VOID / -PARTIAL-n / -REFUND) tidak dihitung
                    // sebagai pengurang karena pembatalannya sudah tercermin di transaksi asli.
                    ->whereNull('sh.nid_parent_transaction')
                    ->whereIn('sh.cstatus', [
                        MposSalesH::STATUS_PAID,
                        MposSalesH::STATUS_COMPLETED,
                    ])
                    // Void/refund penuh membuat transaksi reversal tanpa mengubah qty transaksi asli.
                    ->whereNotExists(function ($sub) use ($headerTable) {
                        $sub->select(DB::raw(1))
                            ->from("{$headerTable} as rev_trx")
                            ->whereColumn('rev_trx.nid_parent_transaction', 'sh.nid')
                            ->where(function ($q) {
                                $q->where('rev_trx.cnotransaction', 'like', '%-VOID')
                                    ->orWhere('rev_trx.cnotransaction', 'like', '%-REFUND');
                            });
                    })
                    ->whereDate(DB::raw('COALESCE(sh.dpayment_date, sh.dtransaction)'), '>=', $dateFrom)
                    ->whereDate(DB::raw('COALESCE(sh.dpayment_date, sh.dtransaction)'), '<=', $dateTo);

                $outletId = $request->input('nid_outlet') ?? $request->input('outlet_id');
                if ($outletId) {
                    $q->where('sh.nid_outlet', $outletId);
                }

                if ($request->filled('nid_category')) {
                    $q->where('p.nid_category', $request->input('nid_category'));
                }

                if ($request->filled('nid_user')) {
                    $q->where('sh.nid_user', $request->input('nid_user'));
                }

                $q->select([
                    'p.nid as product_id',
                    'sd.cname as product_name',
                    DB::raw("COALESCE(gp.cname, 'Lainnya') as category_name"),
                    'sd.nprice as price',
                    DB::raw('SUM(sd.nqty - COALESCE(sd.nqty_void, 0) - COALESCE(sd.nqty_refund, 0)) as sold_qty'),
                    // Calculate net total sales after deducting proportional bill discount
                    DB::raw("SUM(
                        ((sd.nqty - COALESCE(sd.nqty_void, 0) - COALESCE(sd.nqty_refund, 0)) * sd.nprice) -
                        CASE
                            WHEN COALESCE(sh.nsubtotal, 0) > 0 THEN
                                (((sd.nqty - COALESCE(sd.nqty_void, 0) - COALESCE(sd.nqty_refund, 0)) * sd.nprice) / sh.nsubtotal) * COALESCE(sh.ndiscount, 0)
                            ELSE 0
                        END
                    ) as total_sales")
                ])
                ->groupBy(
                    'p.nid',
                    'sd.cname',
                    DB::raw("COALESCE(gp.cname, 'Lainnya')"),
                    'sd.nprice'
                );

                return $q;
            };

            $onlineItems = $buildSubQuery('mpos_sales_h', 'mpos_sales_d')->get();
            $offlineItems = $buildSubQuery('mpos_sls_h', 'mpos_sls_d')->get();

            $mergedMap = [];
            foreach ($onlineItems->concat($offlineItems) as $item) {
                $pId = (int) $item->product_id;
                $pName = trim((string) $item->product_name);
                $key = $pId > 0 ? "ID_{$pId}" : "NAME_{$pName}";
                $price = (float) $item->price;

                if (!isset($mergedMap[$key])) {
                    $mergedMap[$key] = (object) [
                        'product_id' => $pId,
                        'product_name' => $pName,
                        'category_name' => (string) $item->category_name,
                        'price' => $price,
                        'sold_qty' => 0,
                        'total_sales' => 0.0,
                    ];
                }

                $mergedMap[$key]->sold_qty += (int) $item->sold_qty;
                $mergedMap[$key]->total_sales += (float) $item->total_sales;
            }

            $items = collect($mergedMap)->values()->filter(function ($item) {
                return $item->sold_qty > 0 && $item->total_sales > 0;
            })->sortByDesc('sold_qty')->values();

            // Format items types
            $items->transform(function ($item) {
                $item->product_id = (int) $item->product_id;
                $item->price = (float) $item->price;
                $item->sold_qty = (int) $item->sold_qty;
                $item->total_sales = (float) $item->total_sales;
                return $item;
            });

            // Calculate grand totals
            $grandTotalQty = $items->sum('sold_qty');
            $grandTotalSales = $items->sum('total_sales');

            return response()->json([
                'success' => true,
                'message' => 'Product sales summary retrieved successfully',
                'data' => [
                    'summary' => [
                        'grand_total_qty' => (int) $grandTotalQty,
                        'grand_total_sales' => (float) $grandTotalSales,
                    ],
                    'items' => $items
                ]
            ]);
        } catch (\Throwable $e) {
            Log::error('Gagal memuat ringkasan penjualan produk: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data ringkasan penjualan produk: ' . $e->getMessage(),
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }
}
