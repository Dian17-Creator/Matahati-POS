<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductQtyExport implements FromView, ShouldAutoSize, WithStyles, WithTitle
{
    public function __construct(
        protected $items,
        protected $summary,
        protected string $startDate,
        protected string $endDate,
        protected string $outletName = 'Semua Outlet'
    ) {
    }

    public function view(): View
    {
        return view('reports.product_qty.excel', [
            'items' => $this->items,
            'summary' => $this->summary,
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
            'outletName' => $this->outletName,
        ]);
    }

    /**
     * @return array<int, array<string, array<string, bool>>>
     */
    public function styles(Worksheet $sheet): array
    {
        $sheet->setAutoFilter('A3:G3');

        return [
            1 => ['font' => ['bold' => true]],
            2 => ['font' => ['bold' => true]],
            3 => ['font' => ['bold' => true]],
        ];
    }

    public function title(): string
    {
        return 'Qty Produk Terjual';
    }
}
