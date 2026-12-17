<?php

namespace App\Http\Controllers\Report;

use App\Exports\ProductQtyExport;
use App\Http\Controllers\Controller;
use App\Models\MposCombo;
use App\Models\MposOutlet;
use App\Services\SalesItemReportService;
use App\Traits\ResolvesOutletScope;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ProductQtyReportController extends Controller
{
    use ResolvesOutletScope;

    private const VALID_SORT_COLUMNS = [
        'item_name', 'category_name', 'total_qty', 'total_modal', 'total_online', 'total_toko',
    ];

    public function index(Request $request)
    {
        $filters = $this->resolveFilters($request);

        $baseQuery = $this->buildBaseQuery($filters);
        $summary = $this->buildSummaryQuery($baseQuery);
        $items = $this->buildProductsQuery($baseQuery, $filters['sortCol'], $filters['sortDir'])
            ->paginate($request->has('print') ? 1000 : 50)
            ->withQueryString();

        return view('reports.product_qty.index', array_merge($filters, [
            'items' => $items,
            'comboItemsByProduct' => $this->loadComboItems($items->getCollection()->pluck('nid_product')),
            'summary' => $summary,
            'outlets' => $this->getAvailableOutlets(),
            'isOutletLocked' => $this->isOutletLocked(),
        ]));
    }

    public function exportExcel(Request $request)
    {
        $filters = $this->resolveFilters($request);

        $outletName = 'Semua Outlet';
        if (!empty($filters['outletId'])) {
            $outletName = MposOutlet::find($filters['outletId'])?->cname ?? $outletName;
        }

        $baseQuery = $this->buildBaseQuery($filters);
        $summary = $this->buildSummaryQuery($baseQuery);
        $items = $this->buildProductsQuery($baseQuery, $filters['sortCol'], $filters['sortDir'])->get();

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
     * @param  array<string, mixed>  $filters
     */
    private function buildBaseQuery(array $filters): Builder
    {
        $query = $this->reportService()->buildBaseQuery(
            $filters['startDate'],
            $filters['endDateParsed'],
            $filters['outletId'],
            '',
            ''
        );

        if ($filters['search'] !== '') {
            $query->where('combined_items.item_name', 'like', '%' . $filters['search'] . '%');
        }

        return $query;
    }

    private function buildSummaryQuery(Builder $baseQuery): object
    {
        $summary = $this->withProductPricing(clone $baseQuery)
            ->select([
                DB::raw('COALESCE(SUM(combined_items.net_qty), 0) as total_qty'),
                DB::raw('COALESCE(SUM(combined_items.total_modal), 0) as total_modal'),
                DB::raw('COALESCE(SUM(combined_items.net_qty * COALESCE(p.nprice_online, 0)), 0) as total_online'),
                DB::raw('COALESCE(SUM(combined_items.total_penjualan), 0) as total_toko'),
            ])
            ->first();

        return $summary;
    }

    private function buildProductsQuery(Builder $baseQuery, string $sortCol, string $sortDir): Builder
    {
        return $this->withProductPricing(clone $baseQuery)
            ->select([
                'combined_items.nid_product',
                'combined_items.item_name',
                DB::raw("COALESCE(g.cname, '-') as category_name"),
                DB::raw('SUM(combined_items.net_qty) as total_qty'),
                DB::raw('CASE WHEN SUM(combined_items.net_qty) > 0 THEN SUM(combined_items.total_modal) / SUM(combined_items.net_qty) ELSE 0 END as harga_beli'),
                DB::raw('SUM(combined_items.total_modal) as total_modal'),
                DB::raw('SUM(combined_items.net_qty * COALESCE(p.nprice_online, 0)) as total_online'),
                DB::raw('SUM(combined_items.total_penjualan) as total_toko'),
            ])
            ->groupBy('combined_items.nid_product', 'combined_items.item_name', 'g.cname')
            ->orderBy($sortCol, $sortDir)
            ->orderBy('combined_items.item_name');
    }

    /**
     * Isi paket (combo) per produk, dikelompokkan berdasarkan id produk paket.
     */
    private function loadComboItems(Collection $productIds): Collection
    {
        $productIds = $productIds->filter()->unique()->values();
        if ($productIds->isEmpty()) {
            return collect();
        }

        return MposCombo::with('product')
            ->whereIn('nid_combo_product', $productIds)
            ->get()
            ->groupBy('nid_combo_product');
    }

    private function withProductPricing(Builder $query): Builder
    {
        return $query
            ->leftJoin('mpos_product as p', 'combined_items.nid_product', '=', 'p.nid')
            ->leftJoin('mpos_grp_product as g', 'p.nid_category', '=', 'g.nid');
    }
}
