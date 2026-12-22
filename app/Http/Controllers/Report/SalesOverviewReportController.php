<?php

namespace App\Http\Controllers\Report;

use App\Exports\SalesOverviewExport;
use App\Http\Controllers\Controller;
use App\Services\SalesOverviewReportService;
use App\Traits\ResolvesOutletScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SalesOverviewReportController extends Controller
{
    use ResolvesOutletScope;

    public function index(Request $request): View
    {
        $filters = $this->resolveFilters($request);

        return view('reports.sales_overview.index', array_merge($filters, $this->buildReportData($filters)));
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $filters = $this->resolveFilters($request);
        $data = $this->buildReportData($filters);

        $startDate = $filters['startDate'];
        $endDate = $filters['endDate'];
        $dateSuffix = $startDate === $endDate
            ? Carbon::parse($startDate)->format('d-m-Y')
            : Carbon::parse($startDate)->format('d-m-Y').'_sd_'.Carbon::parse($endDate)->format('d-m-Y');

        return Excel::download(
            new SalesOverviewExport(
                $data['discount'],
                $data['cancelled'],
                $data['payment'],
                $startDate,
                $endDate,
                $filters['outletScope']['label']
            ),
            "laporan_keseluruhan_penjualan_{$dateSuffix}.xlsx"
        );
    }

    /**
     * @return array{startDate: string, endDate: string, endDateParsed: Carbon, outletScope: array<string, mixed>, outletIds: array<int, int>|null}
     */
    private function resolveFilters(Request $request): array
    {
        $startDate = $request->input('start_date', Carbon::now()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->format('Y-m-d'));
        if ($startDate > $endDate) {
            $endDate = $startDate;
        }

        $outletScope = $this->resolveReportOutletScope($request);

        return [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'endDateParsed' => Carbon::parse($endDate)->endOfDay(),
            'outletScope' => $outletScope,
            'outletIds' => $outletScope['outletIds'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{discount: array<string, mixed>, cancelled: array<string, mixed>, payment: array<string, mixed>}
     */
    private function buildReportData(array $filters): array
    {
        $service = app(SalesOverviewReportService::class)->restrictToOutlets(
            $this->isSuperAdminUser() ? null : $this->getUserAllowedOutletIds()
        );

        return [
            'discount' => $service->discountSummary($filters['startDate'], $filters['endDateParsed'], $filters['outletIds']),
            'cancelled' => $service->cancelledOrders($filters['startDate'], $filters['endDateParsed'], $filters['outletIds']),
            'payment' => $service->paymentSummary($filters['startDate'], $filters['endDateParsed'], $filters['outletIds']),
        ];
    }
}
