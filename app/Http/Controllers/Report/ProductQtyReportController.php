<?php

namespace App\Http\Controllers\Report;

use App\Exports\ProductQtyExport;
use App\Http\Controllers\Controller;
use App\Models\MposOutlet;
use App\Services\SalesItemReportService;
use App\Traits\ResolvesOutletScope;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ProductQtyReportController extends Controller
{
    use ResolvesOutletScope;

    private const VALID_SORT_COLUMNS = [
        'item_name', 'category_name', 'total_qty',
    ];

    public function index(Request $request)
    {
        $filters = $this->resolveFilters($request);

        $expandedQuery = $this->buildExpandedQuery($filters);
        $summary = $this->buildSummaryQuery($expandedQuery);
        $items = $this->buildProductsQuery($expandedQuery, $filters['sortCol'], $filters['sortDir'])
            ->paginate($request->has('print') ? 1000 : 50)
            ->withQueryString();

        return view('reports.product_qty.index', array_merge($filters, [
            'items' => $items,
            'summary' => $summary,
        ]));
    }

    public function exportExcel(Request $request)
    {
        $filters = $this->resolveFilters($request);

        $outletName = 'Semua Outlet';
        if (!empty($filters['outletId'])) {
            $outletName = MposOutlet::find($filters['outletId'])?->cname ?? $outletName;
        }

        $expandedQuery = $this->buildExpandedQuery($filters);
        $summary = $this->buildSummaryQuery($expandedQuery);
        $items = $this->buildProductsQuery($expandedQuery, $filters['sortCol'], $filters['sortDir'])->get();

        $startDate = $filters['startDate'];
        $endDate = $filters['endDate'];
        $dateSuffix = $startDate === $endDate
            ? Carbon::parse($startDate)->format('d-m-Y')
            : Carbon::parse($startDate)->format('d-m-Y') . '_sd_' . Carbon::parse($endDate)->format('d-m-Y');

        return Excel::download(
            new ProductQtyExport($items, $summary, $startDate, $endDate, $outletName),
            "laporan_qty_produk_terjual_{$dateSuffix}.xlsx"
        );
    }

    /**
     * @return array{startDate: string, endDate: string, endDateParsed: Carbon, outletId: mixed, search: string, sortCol: string, sortDir: string}
     */
    private function resolveFilters(Request $request): array
    {
        $startDate = $request->input('start_date', Carbon::now()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        if ($startDate > $endDate) {
            $endDate = $startDate;
        }

        $sortCol = $request->input('sort_col', 'total_qty');
        if (!in_array($sortCol, self::VALID_SORT_COLUMNS, true)) {
            $sortCol = 'total_qty';
        }
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        return [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'endDateParsed' => Carbon::parse($endDate)->endOfDay(),
            'outletId' => $this->resolveOutletIdFromRequest($request, 'outlet_id'),
            'search' => trim((string) $request->input('search', '')),
            'sortCol' => $sortCol,
            'sortDir' => $sortDir,
        ];
    }

    private function reportService(): SalesItemReportService
    {
        return app(SalesItemReportService::class)->restrictToOutlets(
            $this->isSuperAdminUser() ? null : $this->getUserAllowedOutletIds()
        );
    }

    /**
     * Item penjualan dengan paket (combo) dipecah menjadi produk isinya, seperti Olsera.
     * Produk non-paket dihitung apa adanya; paket dihitung sebagai isinya x qty paket.
     *
     * @param  array<string, mixed>  $filters
     */
    private function buildExpandedQuery(array $filters): Builder
    {
        $baseQuery = $this->reportService()->buildBaseQuery(
            $filters['startDate'],
            $filters['endDateParsed'],
            $filters['outletId'],
            '',
            ''
        );

        $directItems = (clone $baseQuery)
            ->leftJoin('mpos_combo as cb', 'combined_items.nid_product', '=', 'cb.nid_combo_product')
            ->whereNull('cb.nid')
            ->select([
                'combined_items.nid_product as product_id',
                'combined_items.item_name as product_name',
                'combined_items.net_qty as qty',
            ]);

        $comboComponents = (clone $baseQuery)
            ->join('mpos_combo as cb', 'combined_items.nid_product', '=', 'cb.nid_combo_product')
            ->join('mpos_product as cp', 'cb.nid_product', '=', 'cp.nid')
            ->select([
                'cp.nid as product_id',
                'cp.cname as product_name',
                DB::raw('combined_items.net_qty * cb.nqty as qty'),
            ]);

        $expanded = DB::query()->fromSub($directItems->unionAll($comboComponents), 'expanded_items');

        if ($filters['search'] !== '') {
            $expanded->where('expanded_items.product_name', 'like', '%' . $filters['search'] . '%');
        }

        return $expanded;
    }

    private function buildSummaryQuery(Builder $expandedQuery): object
    {
        return (clone $expandedQuery)
            ->select(DB::raw('COALESCE(SUM(expanded_items.qty), 0) as total_qty'))
            ->first();
    }

    private function buildProductsQuery(Builder $expandedQuery, string $sortCol, string $sortDir): Builder
    {
        return (clone $expandedQuery)
            ->leftJoin('mpos_product as p', 'expanded_items.product_id', '=', 'p.nid')
            ->leftJoin('mpos_grp_product as g', 'p.nid_category', '=', 'g.nid')
            ->select([
                'expanded_items.product_id as nid_product',
                'expanded_items.product_name as item_name',
                DB::raw("COALESCE(g.cname, '-') as category_name"),
                DB::raw('SUM(expanded_items.qty) as total_qty'),
            ])
            ->groupBy('expanded_items.product_id', 'expanded_items.product_name', 'g.cname')
            ->orderBy($sortCol, $sortDir)
            ->orderBy('expanded_items.product_name');
    }
}
