<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MemberReportMail extends Mailable
{
    /**
     * @param  array{members: int, transactions: int, total: float, point: float}  $totals
     */
    public function __construct(
        public string $title,
        public string $periodLabel,
        public array $totals,
        public string $fileName,
        private string $binary,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->title} - Transaksi Member - {$this->periodLabel}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.member_report');
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->binary, $this->fileName)
                ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ];
    }
}
