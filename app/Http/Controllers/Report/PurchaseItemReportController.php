<?php

namespace App\Http\Controllers\Report;

use App\Exports\PurchaseItemReportExport;
use App\Http\Controllers\Controller;
use App\Models\MposPurchaseH;
use App\Traits\ResolvesOutletScope;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class PurchaseItemReportController extends Controller
{
    use ResolvesOutletScope;

    private const VALID_SORT_COLUMNS = [
        'cno_purchase', 'dpurchase', 'creator_name', 'supplier_name', 'item_name', 'nqty', 'ncost', 'nsubtotal',
    ];

    public function index(Request $request)
    {
        $filters = $this->resolveFilters($request);

        $baseQuery = $this->buildBaseQuery($filters);
        $summary = $this->buildSummaryQuery($baseQuery);
        $items = $this->buildItemsQuery($baseQuery, $filters['sortCol'], $filters['sortDir'])
            ->paginate($request->has('print') ? 1000 : 50)
            ->withQueryString();

        return view('reports.purchase_item.index', array_merge($filters, [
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
            new PurchaseItemReportExport($items, $summary, $startDate, $endDate, $outletName),
            "laporan_item_pembelian_{$dateSuffix}.xlsx"
        );
    }

    /**
     * @return array{startDate: string, endDate: string, outletScope: array<string, mixed>, outletIds: array<int, int>|null, search: string, sortCol: string, sortDir: string}
     */
    private function resolveFilters(Request $request): array
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        if ($startDate > $endDate) {
            $endDate = $startDate;
        }

        $outletScope = $this->resolveReportOutletScope($request);

        $sortCol = $request->input('sort_col', 'dpurchase');
        if (!in_array($sortCol, self::VALID_SORT_COLUMNS, true)) {
            $sortCol = 'dpurchase';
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
     * Item PO yang sudah dibuat (bukan retur dan bukan yang dibatalkan), per item.
     *
     * @param  array<string, mixed>  $filters
     */
    private function buildBaseQuery(array $filters): Builder
    {
        $query = DB::table('mpos_purchase_d as d')
            ->join('mpos_purchase_h as h', 'd.nid_purchase', '=', 'h.nid')
            ->where(function ($q) {
                $q->where('h.cdoc_type', MposPurchaseH::DOC_TYPE_PURCHASE)
                    ->orWhereNull('h.cdoc_type');
            })
            ->where('h.cstatus', '!=', MposPurchaseH::STATUS_CANCELLED)
            ->where('h.dpurchase', '>=', $filters['startDate'] . ' 00:00:00')
            ->where('h.dpurchase', '<=', $filters['endDate'] . ' 23:59:59');

        if ($filters['outletIds'] !== null) {
            $query->whereIn('h.nid_outlet', $filters['outletIds']);
        } elseif (!$this->isSuperAdminUser()) {
            $query->whereIn('h.nid_outlet', $this->getUserAllowedOutletIds());
        }

        $query
            ->leftJoin('mpos_product as p', 'd.nid_product', '=', 'p.nid')
            ->leftJoin('mpos_ingredients as i', 'd.nid_ingredient', '=', 'i.nid')
            ->leftJoin('mpos_supplier as s', 'h.nid_supplier', '=', 's.nid')
            ->leftJoin('muser as u', 'h.nid_user', '=', 'u.nid');

        if ($filters['search'] !== '') {
            $keyword = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('h.cno_purchase', 'like', $keyword)
                    ->orWhere('p.cname', 'like', $keyword)
                    ->orWhere('i.cname', 'like', $keyword)
                    ->orWhere('s.cname', 'like', $keyword)
                    ->orWhere('u.cname', 'like', $keyword);
            });
        }

        return $query;
    }

    private function buildSummaryQuery(Builder $baseQuery): object
    {
        return (clone $baseQuery)
            ->select([
                DB::raw('COALESCE(SUM(d.nqty), 0) as total_qty'),
                DB::raw('COALESCE(SUM(d.nsubtotal), 0) as total_amount'),
            ])
            ->first();
    }

    private function buildItemsQuery(Builder $baseQuery, string $sortCol, string $sortDir): Builder
    {
        $sortExpressions = [
            'cno_purchase' => 'h.cno_purchase',
            'dpurchase' => 'h.dpurchase',
            'creator_name' => 'creator_name',
            'supplier_name' => 'supplier_name',
            'item_name' => 'item_name',
            'nqty' => 'd.nqty',
            'ncost' => 'd.ncost',
            'nsubtotal' => 'd.nsubtotal',
        ];

        return (clone $baseQuery)
            ->select([
                'd.nid',
                'h.nid as purchase_id',
                'h.cno_purchase',
                'h.dpurchase',
                'h.dcreated',
                'h.cstatus',
                'd.nqty',
                'd.csatuan',
                'd.ncost',
                'd.nsubtotal',
                DB::raw("COALESCE(p.cname, i.cname, '-') as item_name"),
                DB::raw("COALESCE(s.cname, '-') as supplier_name"),
                DB::raw("COALESCE(u.cname, '-') as creator_name"),
            ])
            ->orderBy(DB::raw($sortExpressions[$sortCol]), $sortDir)
            ->orderByDesc('d.nid');
    }
}
