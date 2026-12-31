<?php

namespace App\Http\Controllers\Report;

use App\Exports\StockInReportExport;
use App\Http\Controllers\Controller;
use App\Models\MposStockMutation;
use App\Traits\ResolvesOutletScope;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class StockInReportController extends Controller
{
    use ResolvesOutletScope;

    private const VALID_SORT_COLUMNS = [
        'cno_ref', 'dmutation', 'product_name', 'supplier_name', 'ncost', 'nsubtotal', 'nqty',
    ];

    public function index(Request $request)
    {
        $filters = $this->resolveFilters($request);

        $baseQuery = $this->buildBaseQuery($filters);
        $summary = $this->buildSummaryQuery($baseQuery);
        $items = $this->buildItemsQuery($baseQuery, $filters['sortCol'], $filters['sortDir'])
            ->paginate($request->has('print') ? 1000 : 50)
            ->withQueryString();

        return view('reports.stock_in.index', array_merge($filters, [
            'items' => $items,
            'summary' => $summary,
        ]));
    }

    public function exportExcel(Request $request)
    {
        $filters = $this->resolveFilters($request);

        $outletName = $filters['outletScope']['label'];

        $baseQuery = $this->buildBaseQuery($filters);
        $summary = $this->buildSummaryQuery($baseQuery);
        $items = $this->buildItemsQuery($baseQuery, $filters['sortCol'], $filters['sortDir'])->get();

        $startDate = $filters['startDate'];
        $endDate = $filters['endDate'];
        $dateSuffix = $startDate === $endDate
            ? Carbon::parse($startDate)->format('d-m-Y')
            : Carbon::parse($startDate)->format('d-m-Y') . '_sd_' . Carbon::parse($endDate)->format('d-m-Y');

        return Excel::download(
            new StockInReportExport($items, $summary, $startDate, $endDate, $outletName),
            "laporan_stok_masuk_{$dateSuffix}.xlsx"
        );
    }

    /**
     * @return array{startDate: string, endDate: string, outletScope: array<string, mixed>, outletIds: array<int, int>|null, search: string, sortCol: string, sortDir: string}
     */
    private function resolveFilters(Request $request): array
    {
        $startDate = $request->input('start_date', Carbon::now()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        if ($startDate > $endDate) {
            $endDate = $startDate;
        }

        $outletScope = $this->resolveReportOutletScope($request);

        $sortCol = $request->input('sort_col', 'dmutation');
        if (!in_array($sortCol, self::VALID_SORT_COLUMNS, true)) {
            $sortCol = 'dmutation';
        }
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        return [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'outletScope' => $outletScope,
            'outletIds' => $outletScope['outletIds'],
            'search' => trim((string) $request->input('search', '')),
            'sortCol' => $sortCol,
            'sortDir' => $sortDir,
        ];
    }

    /**
     * Stok masuk yang sudah benar-benar masuk (POSTED), per item.
     *
     * @param  array<string, mixed>  $filters
     */
    private function buildBaseQuery(array $filters): Builder
    {
        $query = DB::table('mpos_stock_mutations as m')
            ->where('m.ctype', MposStockMutation::TYPE_IN)
            ->where('m.cstatus', MposStockMutation::STATUS_POSTED)
            ->where('m.dmutation', '>=', $filters['startDate'] . ' 00:00:00')
            ->where('m.dmutation', '<=', $filters['endDate'] . ' 23:59:59');

        if ($filters['outletIds'] !== null) {
            $query->whereIn('m.nid_outlet', $filters['outletIds']);
        } elseif (!$this->isSuperAdminUser()) {
            $query->whereIn('m.nid_outlet', $this->getUserAllowedOutletIds());
        }

        $query
            ->leftJoin('mpos_product as p', 'm.nid_product', '=', 'p.nid')
            ->leftJoin('mpos_ingredients as i', 'm.nid_ingredient', '=', 'i.nid')
            ->leftJoin('mpos_purchase_h as ph', function ($join) {
                $join->on('ph.cno_purchase', '=', DB::raw("TRIM(SUBSTRING_INDEX(SUBSTRING(m.cnote, 5), ' (', 1))"))
                    ->whereRaw("m.cnote LIKE 'PO: %'");
            })
            ->leftJoin('mpos_supplier as s', 'ph.nid_supplier', '=', 's.nid');

        if ($filters['search'] !== '') {
            $keyword = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('m.cno_ref', 'like', $keyword)
                    ->orWhere('p.cname', 'like', $keyword)
                    ->orWhere('i.cname', 'like', $keyword)
                    ->orWhere('s.cname', 'like', $keyword)
                    ->orWhere('m.creason', 'like', $keyword)
                    ->orWhere('m.cnote', 'like', $keyword);
            });
        }

        return $query;
    }

    private function buildSummaryQuery(Builder $baseQuery): object
    {
        return (clone $baseQuery)
            ->select([
                DB::raw('COALESCE(SUM(m.nqty), 0) as total_qty'),
                DB::raw('COALESCE(SUM(m.nsubtotal), 0) as total_subtotal'),
            ])
            ->first();
    }

    private function buildItemsQuery(Builder $baseQuery, string $sortCol, string $sortDir): Builder
    {
        $supplierExpr = "COALESCE(s.cname, CASE WHEN m.creason LIKE 'Penerimaan Supplier: %' THEN SUBSTRING(m.creason, 22) END, '-')";
        $productNameExpr = "COALESCE(p.cname, i.cname, '-')";

        // Rata-rata harga beli berbobot qty untuk item yang sama, dari seluruh stok masuk berharga sampai tanggal transaksi.
        $averageCostExpr = '(SELECT COALESCE(SUM(a.nsubtotal) / NULLIF(SUM(a.nqty), 0), m.ncost)
            FROM mpos_stock_mutations a
            WHERE a.ctype = \'IN\' AND a.cstatus = \'POSTED\'
              AND a.ncost > 0
              AND a.nid_outlet = m.nid_outlet
              AND a.nid_product <=> m.nid_product
              AND a.nid_ingredient <=> m.nid_ingredient
              AND a.dmutation <= m.dmutation)';

        $sortExpressions = [
            'cno_ref' => 'm.cno_ref',
            'dmutation' => 'm.dmutation',
            'product_name' => 'product_name',
            'supplier_name' => 'supplier_name',
            'ncost' => 'm.ncost',
            'nsubtotal' => 'm.nsubtotal',
            'nqty' => 'm.nqty',
        ];

        return (clone $baseQuery)
            ->select([
                'm.nid',
                'm.cno_ref',
                'm.dmutation',
                'm.dcreated',
                'm.nqty',
                'm.ncost',
                'm.nsubtotal',
                DB::raw("{$productNameExpr} as product_name"),
                DB::raw("{$supplierExpr} as supplier_name"),
                DB::raw('COALESCE(p.nprice, 0) as nprice'),
                DB::raw("{$averageCostExpr} as average_cost"),
            ])
            ->orderBy(DB::raw($sortExpressions[$sortCol]), $sortDir)
            ->orderByDesc('m.nid');
    }
}
