<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Exports\SalesDetailExport;
use App\Imports\OlseraSalesImport;
use App\Models\MposOutlet;
use App\Models\MposPayment;
use App\Models\MposSalesH;
use App\Models\MposUser;
use App\Services\SalesDetailReportService;
use App\Traits\ResolvesOutletScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class SalesDetailReportController extends Controller
{
    use ResolvesOutletScope;

    public function index(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $endDateParsed = Carbon::parse($endDate)->endOfDay();
        
        $status = $request->input('status', '');
        $paymentId = $request->input('payment_id', '');
        $category = strtoupper(trim((string) $request->input('category', '')));
        if (!in_array($category, ['ONLINE', 'OFFLINE'], true)) {
            $category = '';
        }
        $sortCol = $request->input('sort_col', 'dtransaction');
        $sortDir = $request->input('sort_dir', 'desc');
        $validSortCols = [
            'dtransaction', 'cnotransaction', 'payment_name', 'display_status',
            'cashier_name', 'final_customer_name', 'gross_sales', 'total_void_refund',
            'ndiscount', 'ntax', 'nservice_charge', 'nrounding', 'nshipping_cost', 'net_sales',
            'total_cost', 'laba', 'nvisitor',
        ];
        if (!in_array($sortCol, $validSortCols, true)) {
            $sortCol = 'dtransaction';
        }
        $sortDir = strtolower((string) $sortDir) === 'asc' ? 'asc' : 'desc';

        $outletScope = $this->resolveReportOutletScope($request);
        $outletId = $outletScope['selectedOutletId'];
        $queryOutlets = $outletScope['outletIds'];
        $isCashierOnly = $this->isCashierOnlyUser();
        $isSuperAdmin = $this->isSuperAdminUser();
        $isOutletLocked = $this->isOutletLocked();
        $outlets = $this->getAvailableOutlets();
        $allowedOutletIds = $this->getUserAllowedOutletIds();
        $paymentsQuery = MposPayment::orderBy('cname');
        if (!empty($queryOutlets)) {
            $paymentsQuery->where(function ($q) use ($queryOutlets): void {
                $q->whereNull('nid_outlet')
                    ->orWhereIn('nid_outlet', $queryOutlets);
            });
        } elseif (! $isSuperAdmin) {
            $paymentsQuery->where(function ($q) use ($allowedOutletIds): void {
                $q->whereNull('nid_outlet');
                if (! empty($allowedOutletIds)) {
                    $q->orWhereIn('nid_outlet', $allowedOutletIds);
                }
            });
        }
        $payments = $paymentsQuery->get();

        $query = $this->buildTransactionsQuery($startDate, $endDateParsed, $status, $queryOutlets, $paymentId, $sortCol, $sortDir, $category);
        $transactions = $query->paginate(10)->withQueryString();

        $summary = $this->buildSummaryQuery($startDate, $endDateParsed, $queryOutlets, $status, $paymentId, $category)->first();
        $netSales = $summary->net_sales ?? 0;

        return view('reports.sales_detail.index', compact(
            'transactions',
            'startDate',
            'endDate',
            'status',
            'paymentId',
            'category',
            'payments',
            'outletId',
            'outletScope',
            'outlets',
            'isCashierOnly',
            'isSuperAdmin',
            'isOutletLocked',
            'allowedOutletIds',
            'summary',
            'netSales',
            'sortCol',
            'sortDir'
        ));
    }

    public function exportExcel(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        $endDateParsed = Carbon::parse($endDate)->endOfDay();
        
        $status = $request->input('status', '');
        $paymentId = $request->input('payment_id', '');
        $category = strtoupper(trim((string) $request->input('category', '')));
        if (!in_array($category, ['ONLINE', 'OFFLINE'], true)) {
            $category = '';
        }
        $sortCol = $request->input('sort_col', 'dtransaction');
        $sortDir = $request->input('sort_dir', 'desc');
        $validSortCols = [
            'dtransaction', 'cnotransaction', 'payment_name', 'display_status',
            'cashier_name', 'final_customer_name', 'gross_sales', 'total_void_refund',
            'ndiscount', 'ntax', 'nservice_charge', 'nrounding', 'nshipping_cost', 'net_sales',
            'total_cost', 'laba', 'nvisitor',
        ];
        if (!in_array($sortCol, $validSortCols, true)) {
            $sortCol = 'dtransaction';
        }
        $sortDir = strtolower((string) $sortDir) === 'asc' ? 'asc' : 'desc';

        $outletScope = $this->resolveReportOutletScope($request);
        $queryOutlets = $outletScope['outletIds'];
        $outletName = $outletScope['label'];

        $transactions = $this->buildTransactionsQuery($startDate, $endDateParsed, $status, $queryOutlets, $paymentId, $sortCol, $sortDir, $category)->get();
        $summary = $this->buildSummaryQuery($startDate, $endDateParsed, $queryOutlets, $status, $paymentId, $category)->first();
        $dateSuffix = $startDate === $endDate
            ? Carbon::parse($startDate)->format('d-m-Y')
            : Carbon::parse($startDate)->format('d-m-Y') . '_sd_' . Carbon::parse($endDate)->format('d-m-Y');

        return Excel::download(new SalesDetailExport($transactions, $summary, $startDate, $endDate, $outletName), "laporan_penjualan_{$dateSuffix}.xlsx");
    }

    private function reportService(): SalesDetailReportService
    {
        return app(SalesDetailReportService::class)->restrictToOutlets(
            $this->isSuperAdminUser() ? null : $this->getUserAllowedOutletIds()
        );
    }

    private function buildTransactionsQuery($startDate, $endDateParsed, $status, $outletId, $paymentId = '', string $sortCol = 'dtransaction', string $sortDir = 'desc', string $category = '')
    {
        return $this->reportService()->buildTransactionsQuery($startDate, $endDateParsed, $status, $outletId, $paymentId, $sortCol, $sortDir, $category);
    }

    private function buildSummaryQuery($startDate, $endDateParsed, $outletId, $status = '', $paymentId = '', string $category = '')
    {
        return $this->reportService()->buildSummaryQuery($startDate, $endDateParsed, $outletId, $status, $paymentId, $category);
    }

    /**
     * Import Transaksi Olsera (1-Step Direct Import)
     */
    public function import(Request $request)
    {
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
            $importer = new OlseraSalesImport((int)$request->outlet_id, $mposUserId, false, $request->boolean('replace_existing'));
            Excel::import($importer, $request->file('file'));

            DB::commit();

            $saved = $importer->results['saved_count'];
            $dup = $importer->results['duplicate_skipped'];
            $conf = $importer->results['conflict_skipped'];
            $netFormatted = number_format($importer->results['valid_net_amount'], 0, ',', '.');

            $msg = "Import Transaksi Olsera Berhasil! Tersimpan {$saved} transaksi (Nett: Rp {$netFormatted}) untuk outlet {$outletName}.";
            $newMembers = $importer->results['new_customer_count'];
            $linked = $importer->results['linked_order_count'];
            if ($newMembers > 0) {
                $msg .= " Member baru: {$newMembers}.";
            }
            if ($linked > 0) {
                $msg .= " {$linked} transaksi lama ditautkan ke member.";
            }
            if ($importer->results['updated_count'] > 0) {
                $msg .= " {$importer->results['updated_count']} transaksi lama ditimpa.";
            }
            $invalid = $importer->results['invalid_rows'];
            if ($dup > 0 || $conf > 0 || $invalid > 0) {
                $msg .= " Dilewati: {$dup} duplikat, {$conf} konflik data, {$invalid} baris bermasalah.";
            }

            return redirect()->route('reports.sales-detail')->with('success', $msg);

        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->route('reports.sales-detail')->with('error', 'Gagal mengimpor transaksi: ' . $e->getMessage());
        }
    }
}
