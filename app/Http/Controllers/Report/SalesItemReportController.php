<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Exports\SalesItemExport;
use App\Imports\OlseraItemSalesImport;
use App\Models\MposOutlet;
use App\Models\MposProduct;
use App\Models\MposSalesH;
use App\Models\MposUser;
use App\Services\SalesItemReportService;
use App\Traits\ResolvesOutletScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class SalesItemReportController extends Controller
{
    use ResolvesOutletScope;

    public function index(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));

        // If start date is after end date, synchronize them safely
        if ($startDate > $endDate) {
            $endDate = $startDate;
        }

        $endDateParsed = Carbon::parse($endDate)->endOfDay();

        $outletScope = $this->resolveReportOutletScope($request);
        $outletId = $outletScope['selectedOutletId'];
        $queryOutlets = $outletScope['outletIds'];
        $productId = $request->input('product_id', '');
        $search = trim($request->input('search', ''));
        $sortCol = $request->input('sort_col', 'dtransaction');
        $sortDir = $request->input('sort_dir', 'desc');
        $validSortCols = [
            'cnotransaction', 'dtransaction', 'cashier_name', 'item_name',
            'customer_name', 'net_qty', 'total_penjualan', 'total_modal', 'laba',
        ];
        if (!in_array($sortCol, $validSortCols, true)) {
            $sortCol = 'dtransaction';
        }
        $sortDir = strtolower((string) $sortDir) === 'asc' ? 'asc' : 'desc';

        $isCashierOnly = $this->isCashierOnlyUser();
        $isSuperAdmin = $this->isSuperAdminUser();
        $isOutletLocked = $this->isOutletLocked();
        $outlets = $this->getAvailableOutlets();
        $allowedOutletIds = $this->getUserAllowedOutletIds();

        $productsQuery = MposProduct::select('nid', 'cname')->whereNotNull('cname');
        if (!empty($queryOutlets)) {
            $productsQuery->whereIn('nid_outlet', $queryOutlets);
        } elseif (!$this->isSuperAdminUser()) {
            $productsQuery->whereIn('nid_outlet', $allowedOutletIds);
        }
        $products = $productsQuery->distinct()->orderBy('cname')->get();

        $baseQuery = $this->buildBaseQuery($startDate, $endDateParsed, $queryOutlets, $productId, $search);
        $summary = $this->buildSummaryQuery($baseQuery)->first();
        $items = $this->buildItemsQuery($baseQuery, $sortCol, $sortDir)->paginate(15)->withQueryString();

        $productIdsOnPage = $items->getCollection()->pluck('nid_product')->filter()->unique()->values()->all();
        $comboItemsByProduct = collect();
        if (! empty($productIdsOnPage)) {
            $comboItemsByProduct = \App\Models\MposCombo::with('product')
                ->whereIn('nid_combo_product', $productIdsOnPage)
                ->get()
                ->groupBy('nid_combo_product');
        }

        return view('reports.sales_item.index', compact(
            'items',
            'comboItemsByProduct',
            'startDate',
            'endDate',
            'outletId',
            'outletScope',
            'productId',
            'search',
            'outlets',
            'products',
            'isCashierOnly',
            'isSuperAdmin',
            'isOutletLocked',
            'allowedOutletIds',
            'summary',
            'sortCol',
            'sortDir'
        ));
    }

    public function exportExcel(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));

        if ($startDate > $endDate) {
            $endDate = $startDate;
        }

        $endDateParsed = Carbon::parse($endDate)->endOfDay();
        $outletScope = $this->resolveReportOutletScope($request);
        $queryOutlets = $outletScope['outletIds'];
        $productId = $request->input('product_id', '');
        $search = trim($request->input('search', ''));
        $sortCol = $request->input('sort_col', 'dtransaction');
        $sortDir = $request->input('sort_dir', 'desc');
        $validSortCols = [
            'cnotransaction', 'dtransaction', 'cashier_name', 'item_name',
            'customer_name', 'net_qty', 'total_penjualan', 'total_modal', 'laba',
        ];
        if (!in_array($sortCol, $validSortCols, true)) {
            $sortCol = 'dtransaction';
        }
        $sortDir = strtolower((string) $sortDir) === 'asc' ? 'asc' : 'desc';

        $outletName = $outletScope['label'];

        $baseQuery = $this->buildBaseQuery($startDate, $endDateParsed, $queryOutlets, $productId, $search);
        $summary = $this->buildSummaryQuery($baseQuery)->first();
        $items = $this->buildItemsQuery($baseQuery, $sortCol, $sortDir)->get();
        $dateSuffix = $startDate === $endDate
            ? Carbon::parse($startDate)->format('d-m-Y')
            : Carbon::parse($startDate)->format('d-m-Y') . '_sd_' . Carbon::parse($endDate)->format('d-m-Y');

        return Excel::download(new SalesItemExport($items, $summary, $startDate, $endDate, $outletName), "laporan_item_penjualan_{$dateSuffix}.xlsx");
    }

    private function reportService(): SalesItemReportService
    {
        return app(SalesItemReportService::class)->restrictToOutlets(
            $this->isSuperAdminUser() ? null : $this->getUserAllowedOutletIds()
        );
    }

    private function buildBaseQuery($startDate, $endDateParsed, $outletId, $productId, $search)
    {
        return $this->reportService()->buildBaseQuery($startDate, $endDateParsed, $outletId, $productId, $search);
    }

    private function buildSummaryQuery($baseQuery)
    {
        return $this->reportService()->buildSummaryQuery($baseQuery);
    }

    private function buildItemsQuery($baseQuery, string $sortCol = 'dtransaction', string $sortDir = 'desc')
    {
        return $this->reportService()->buildItemsQuery($baseQuery, $sortCol, $sortDir);
    }

    /**
     * Import Detail Item Transaksi Olsera (1-Step Direct Import)
     */
    public function import(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $request->validate([
            'outlet_id' => 'required|exists:mpos_outlet,nid',
            'file' => 'required|file|mimes:xlsx,xls,csv|max:20480',
        ]);

        $user = Auth::user();
        $mposUser = null;
        if ($user) {
            $mposUser = MposUser::where('nid_user', $user->id ?? $user->nid)->first();
            if ($mposUser && !$mposUser->fowner && !$mposUser->fspv && ($mposUser->fcashier || $mposUser->fcaptain)) {
                if ((int)$request->outlet_id !== (int)$mposUser->nid_outlet) {
                    return redirect()->back()->with('error', 'Anda hanya memiliki hak akses untuk mengimpor transaksi ke outlet Anda sendiri.');
                }
            }
        }

        $mposUserId = $mposUser?->nid 
            ?? MposUser::where('nid_outlet', $request->outlet_id)->first()?->nid 
            ?? MposUser::first()?->nid;

        DB::beginTransaction();
        try {
            $outletName = MposOutlet::find($request->outlet_id)?->cname ?? 'Outlet #' . $request->outlet_id;
            $replaceExisting = $request->boolean('replace_existing');
            $importer = new OlseraItemSalesImport((int)$request->outlet_id, $mposUserId, false, $replaceExisting);
            Excel::import($importer, $request->file('file'));

            DB::commit();

            $savedOrders = $importer->results['saved_orders_count'];
            $savedItems = $importer->results['saved_items_count'];
            $headerNew = $importer->results['header_new_count'];
            $headerAttach = $importer->results['header_attach_count'];
            $replacedOrders = $importer->results['replaced_orders_count'];
            $dupOrders = $importer->results['duplicate_orders_count'];
            $unmatchedProducts = $importer->results['unmatched_products_count'];
            $confOrders = $importer->results['conflict_orders_count'];
            $invRows = $importer->results['invalid_rows_count'];
            $totalAmountFormatted = number_format($importer->results['valid_total_amount'], 0, ',', '.');

            $msg = "Import Detail Item Olsera Berhasil! Tersimpan {$savedItems} item ({$savedOrders} transaksi, Header baru: {$headerNew}, Header ditautkan: {$headerAttach}, Diperbarui: {$replacedOrders}, Total: Rp {$totalAmountFormatted}) untuk outlet {$outletName}.";
            if ($dupOrders > 0 || $unmatchedProducts > 0 || $confOrders > 0 || $invRows > 0) {
                $msg .= " Dilewati: {$dupOrders} duplikat, {$unmatchedProducts} produk tidak cocok, {$confOrders} konflik, {$invRows} baris tidak valid.";
            }

            $nonDuplicateIssues = collect($importer->results['issues'] ?? [])
                ->reject(fn ($issue) => ($issue['type'] ?? '') === 'DUPLICATE')
                ->values()
                ->all();

            return redirect()->route('reports.sales-item')
                ->with('success', $msg)
                ->with('import_issues', $nonDuplicateIssues);

        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('SalesItemReportController::import failed: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            return redirect()->route('reports.sales-item')->with('error', 'Gagal mengimpor detail item transaksi: ' . $e->getMessage());
        }
    }
}
