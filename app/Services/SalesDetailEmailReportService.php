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

        foreach ($this->resolveUnits($outletId) as $unit) {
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
     * Susun unit laporan dari pengaturan. Pengaturan departemen (gabungan) dan pengaturan
     * per outlet berdiri sendiri: masing-masing punya penerima sendiri dan keduanya
     * dikirim terpisah bila aktif. Jika $outletId diisi, hanya unit yang memuat outlet itu yang dikembalikan.
     *
     * @return array<int, array{title: string, outlets: Collection<int, MposOutlet>, recipients: array<int, string>}>
     */
    private function resolveUnits(?int $outletId = null): array
    {
        $settings = MposReportEmailSetting::with(['outlet', 'department'])->get();

        $departmentRows = $settings->where('cscope', MposReportEmailSetting::SCOPE_DEPARTMENT);

        $units = [];

        foreach ($departmentRows->where('bactive', true) as $row) {
            $recipients = $row->recipientList();
            $outlets = MposOutlet::where('nid_dept', $row->nid_dept)->orderBy('cname')->get();

            if ($recipients === [] || $outlets->isEmpty()) {
                continue;
            }

            $units[] = [
                'title' => $row->department?->cname ?? "Departemen #{$row->nid_dept}",
                'outlets' => $outlets,
                'recipients' => $recipients,
            ];
        }

        foreach ($settings->where('cscope', MposReportEmailSetting::SCOPE_OUTLET)->where('bactive', true) as $row) {
            $outlet = $row->outlet;
            $recipients = $row->recipientList();

            if ($outlet === null || $recipients === []) {
                continue;
            }

            $units[] = [
                'title' => (string) $outlet->cname,
                'outlets' => collect([$outlet]),
                'recipients' => $recipients,
            ];
        }

        if ($outletId !== null) {
            $units = array_values(array_filter(
                $units,
                fn (array $unit): bool => $unit['outlets']->contains(fn (MposOutlet $outlet): bool => (int) $outlet->nid === $outletId)
            ));
        }

        return $units;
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
