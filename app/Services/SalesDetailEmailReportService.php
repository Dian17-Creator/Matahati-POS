<?php

namespace App\Services;

use App\Exports\SalesDetailExport;
use App\Exports\SalesItemExport;
use App\Mail\SalesDetailReportMail;
use App\Models\MposReportEmailSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class SalesDetailEmailReportService
{
    public function __construct(
        private SalesDetailReportService $reportService,
        private SalesItemReportService $itemReportService,
        private SalesClosingSummaryService $summaryService,
    ) {
    }

    /**
     * Kirim laporan rincian penjualan (Excel) untuk setiap outlet yang pengaturannya aktif dan punya penerima.
     *
     * @return array{sent: int, failed: int}
     */
    public function sendDaily(?Carbon $date = null): array
    {
        $date ??= now()->subDay();

        $settings = MposReportEmailSetting::with('outlet')
            ->where('bactive', true)
            ->get();

        $sent = 0;
        $failed = 0;

        foreach ($settings as $setting) {
            $recipients = $setting->recipientList();

            if ($recipients === [] || $setting->outlet === null) {
                continue;
            }

            try {
                $this->sendForOutlet($setting, $recipients, $date);
                $sent++;
            } catch (Throwable $e) {
                $failed++;
                Log::error("Laporan penjualan outlet {$setting->nid_outlet} gagal dikirim: ".$e->getMessage(), [
                    'exception' => $e,
                ]);
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * @param  array<int, string>  $recipients
     */
    private function sendForOutlet(MposReportEmailSetting $setting, array $recipients, Carbon $date): void
    {
        $outlet = $setting->outlet;
        $outletId = (int) $setting->nid_outlet;
        $startDate = $date->copy()->startOfDay();
        $endDate = $date->copy()->endOfDay();
        $dateLabel = $date->format('d-m-Y');

        $service = $this->reportService->restrictToOutlets(null);

        $transactions = $service
            ->buildTransactionsQuery($startDate, $endDate, '', $outletId, '', 'dtransaction', 'asc', '')
            ->get();
        $summary = $service
            ->buildSummaryQuery($startDate, $endDate, $outletId, '', '', '')
            ->first();

        $binary = Excel::raw(
            new SalesDetailExport($transactions, $summary, $startDate->toDateString(), $endDate->toDateString(), $outlet->cname),
            ExcelType::XLSX
        );

        $itemBaseQuery = $this->itemReportService
            ->restrictToOutlets(null)
            ->buildBaseQuery($startDate, $endDate, $outletId, '', '');
        $items = $this->itemReportService->buildItemsQuery($itemBaseQuery, 'dtransaction', 'asc')->get();
        $itemSummary = $this->itemReportService->buildSummaryQuery($itemBaseQuery)->first();

        $itemBinary = Excel::raw(
            new SalesItemExport($items, $itemSummary, $startDate->toDateString(), $endDate->toDateString(), $outlet->cname),
            ExcelType::XLSX
        );

        $outletSlug = str($outlet->cname)->slug('_');

        $reports = [
            [
                'fileName' => "laporan_rincian_penjualan_{$outletSlug}_{$dateLabel}.xlsx",
                'binary' => $binary,
            ],
            [
                'fileName' => "laporan_item_penjualan_{$outletSlug}_{$dateLabel}.xlsx",
                'binary' => $itemBinary,
            ],
        ];

        $closingSummary = $this->summaryService->build($outlet, $date, $transactions, $summary);

        Mail::to($recipients)->send(new SalesDetailReportMail($closingSummary, $reports));
    }
}
