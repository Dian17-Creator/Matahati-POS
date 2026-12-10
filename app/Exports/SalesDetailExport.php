<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SalesDetailExport implements FromView, ShouldAutoSize, WithStyles, WithTitle
{
    protected $transactions;
    protected $summary;
    protected $startDate;
    protected $endDate;
    protected $outletName;
    protected bool $showOutlet;

    public function __construct($transactions, $summary, $startDate, $endDate, $outletName = 'Semua Outlet', bool $showOutlet = false)
    {
        $this->showOutlet = $showOutlet;
        $this->transactions = $transactions;
        $this->summary = $summary;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->outletName = $outletName;
    }

    public function view(): View
    {
        return view('reports.sales_detail.excel', [
            'transactions' => $this->transactions,
            'summary' => $this->summary,
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
            'outletName' => $this->outletName,
            'showOutlet' => $this->showOutlet,
        ]);
    }

    public function styles(Worksheet $sheet): array
    {
        // Filter otomatis pada baris header (Baris ke-3, kolom A sampai S, atau T bila ada kolom Outlet)
        $sheet->setAutoFilter($this->showOutlet ? 'A3:T3' : 'A3:S3');

        return [
            1 => ['font' => ['bold' => true]],
            2 => ['font' => ['bold' => true]],
            3 => ['font' => ['bold' => true]],
        ];
    }

    public function title(): string
    {
        return 'Rincian Penjualan';
    }
}
