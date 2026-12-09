<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SalesDetailReportMail extends Mailable
{
    /**
     * @param  array<string, mixed>  $summary  Hasil SalesClosingSummaryService::build().
     * @param  array<int, array{fileName: string, binary: string}>  $reports  Lampiran Excel.
     */
    public function __construct(
        public array $summary,
        public array $reports,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Ringkasan Penjualan Harian {$this->summary['outletName']} - {$this->summary['dateLabel']}");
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
