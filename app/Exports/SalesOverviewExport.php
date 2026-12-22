<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class SalesOverviewExport implements FromView, ShouldAutoSize, WithTitle
{
    /**
     * @param  array<string, mixed>  $discount
     * @param  array<string, mixed>  $cancelled
     * @param  array<string, mixed>  $payment
     */
    public function __construct(
        protected array $discount,
        protected array $cancelled,
        protected array $payment,
        protected string $startDate,
        protected string $endDate,
        protected string $outletName = 'Semua Outlet'
    ) {
    }

    public function view(): View
    {
        return view('reports.sales_overview.excel', [
            'discount' => $this->discount,
            'cancelled' => $this->cancelled,
            'payment' => $this->payment,
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
            'outletName' => $this->outletName,
        ]);
    }

    public function title(): string
    {
        return 'Keseluruhan Penjualan';
    }
}
