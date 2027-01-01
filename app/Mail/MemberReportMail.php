<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MemberReportMail extends Mailable
{
    /**
     * @param  array<string, int>  $categoryTotals  Jumlah member per kategori.
     */
    public function __construct(
        public string $title,
        public string $dateLabel,
        public array $categoryTotals,
        public string $fileName,
        private string $binary,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->title} - Data Member - {$this->dateLabel}");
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
