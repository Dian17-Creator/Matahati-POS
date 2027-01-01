<?php

namespace App\Services;

use App\Exports\SalesDetailExport;
use App\Exports\SalesItemExport;
use App\Mail\SalesDetailReportMail;
use App\Models\MposOutlet;
use App\Models\MposReportEmailSetting;
use Carbon\Carbon;
use Illuminate\Support\Collection;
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
     * Kirim laporan penjualan harian. Satu email dikirim untuk setiap unit laporan:
     * satu outlet (mode per outlet) atau satu departemen yang menggabungkan outletnya.
     * Jika $outletId diisi, hanya unit yang memuat outlet tersebut yang dikirim.
     *
     * @return array{sent: int, failed: int}
     */
    public function sendDaily(?Carbon $date = null, ?int $outletId = null): array
    {
        $date ??= now()->subDay();

        $sent = 0;
        $failed = 0;

        foreach (MposReportEmailSetting::activeUnits(MposReportEmailSetting::TYPE_SALES, $outletId) as $unit) {
            try {
                $this->sendUnit($unit, $date);
                $sent++;
            } catch (Throwable $e) {
                $failed++;
                Log::error("Laporan penjualan {$unit['title']} gagal dikirim: ".$e->getMessage(), [
                    'exception' => $e,
                ]);
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * @param  array{title: string, outlets: Collection<int, MposOutlet>, recipients: array<int, string>}  $unit
     */
    private function sendUnit(array $unit, Carbon $date): void
    {
        $title = $unit['title'];
        $outlets = $unit['outlets'];
        $isGroup = $outlets->count() > 1;

        $startDate = $date->copy()->startOfDay();
        $endDate = $date->copy()->endOfDay();
        $dateLabel = $date->format('d-m-Y');

        $detailService = $this->reportService->restrictToOutlets(null);
        $itemService = $this->itemReportService->restrictToOutlets(null);

        $transactions = collect();
        $items = collect();
        $detailSummaries = [];
        $itemSummaries = [];
        $outletSummaries = [];

        foreach ($outlets as $outlet) {
            $outletId = (int) $outlet->nid;

            $outletTransactions = $detailService
                ->buildTransactionsQuery($startDate, $endDate, '', $outletId, '', 'dtransaction', 'asc', '')
                ->get();
            $outletTransactions->each(function (object $row) use ($outlet): void {
                $row->outlet_name = $outlet->cname;
            });
            $detailSummary = $detailService
                ->buildSummaryQuery($startDate, $endDate, $outletId, '', '', '')
                ->first();

            $itemBaseQuery = $itemService->buildBaseQuery($startDate, $endDate, $outletId, '', '');
            $outletItems = $itemService->buildItemsQuery($itemBaseQuery, 'dtransaction', 'asc')->get();
            $itemSummary = $itemService->buildSummaryQuery($itemBaseQuery)->first();

            $transactions = $transactions->merge($outletTransactions);
            $items = $items->merge($outletItems);
            $detailSummaries[] = $detailSummary;
            $itemSummaries[] = $itemSummary;

            if ($isGroup) {
                $outletSummaries[] = $this->summaryService->build(
                    (string) $outlet->cname,
                    collect([$outlet]),
                    $date,
                    $outletTransactions,
                    $detailSummary
                );
            }
        }

        $transactions = $transactions->sortBy('dtransaction')->values();
        $items = $items->sortBy('dtransaction')->values();
        $detailSummary = $isGroup ? $this->mergeSummaries($detailSummaries) : $detailSummaries[0];
        $itemSummary = $isGroup ? $this->mergeSummaries($itemSummaries) : $itemSummaries[0];

        $detailBinary = Excel::raw(
            new SalesDetailExport($transactions, $detailSummary, $startDate->toDateString(), $endDate->toDateString(), $title, $isGroup),
            ExcelType::XLSX
        );
        $itemBinary = Excel::raw(
            new SalesItemExport($items, $itemSummary, $startDate->toDateString(), $endDate->toDateString(), $title, $isGroup),
            ExcelType::XLSX
        );

        $slug = str($title)->slug('_');

        $reports = [
            [
                'fileName' => "laporan_rincian_penjualan_{$slug}_{$dateLabel}.xlsx",
                'binary' => $detailBinary,
            ],
            [
                'fileName' => "laporan_item_penjualan_{$slug}_{$dateLabel}.xlsx",
                'binary' => $itemBinary,
            ],
        ];

        $closingSummary = $this->summaryService->build($title, $outlets, $date, $transactions, $detailSummary);
        $closingSummary['isGroup'] = $isGroup;
        $closingSummary['outlets'] = $outletSummaries;

        Mail::to($unit['recipients'])->send(new SalesDetailReportMail($closingSummary, $reports));
    }

    /**
     * Jumlahkan seluruh kolom ringkasan dari beberapa outlet.
     *
     * @param  array<int, object|null>  $summaries
     */
    private function mergeSummaries(array $summaries): object
    {
        $merged = [];

        foreach ($summaries as $summary) {
            foreach ((array) $summary as $column => $value) {
                $merged[$column] = ($merged[$column] ?? 0) + (float) $value;
            }
        }

        return (object) $merged;
    }
}
