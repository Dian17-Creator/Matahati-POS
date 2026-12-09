<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SalesDetailReportMail extends Mailable
{
    /**
     * @param  string  $outletName  Nama outlet.
     * @param  string  $reportDate  Tanggal laporan (d-m-Y).
     * @param  array<int, array{label: string, fileName: string, binary: string, totalTransaksi: int, netSales: float}>  $reports
     */
    public function __construct(
        public string $outletName,
        public string $reportDate,
        public array $reports,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Laporan Rincian Penjualan {$this->outletName} {$this->reportDate}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.sales_detail_report');
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return array_map(
            fn (array $report): Attachment => Attachment::fromData(
                fn (): string => $report['binary'],
                $report['fileName']
            )->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            $this->reports
        );
    }
}
