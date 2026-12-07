<?php

namespace App\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AttendanceReportMail extends Mailable
{
    /** @param array{total: int, completed: int, open: int, flagged: int, duration_minutes: int, driver_count?: int} $summary */
    public function __construct(
        private string $date,
        private array $summary,
        private string $filename,
        private ?string $filePath = null,
        private ?string $periodEnd = null,
        private bool $test = false,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->test ? '[Uji] ' : '').$this->title().' | '.$this->dateLabel(),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(view: 'mail.attendance-report', text: 'mail.attendance-report-text', with: [
            'reportTitle' => $this->title(),
            'reportDate' => $this->dateLabel(),
            'reportSummary' => $this->summary,
            'monthly' => $this->periodEnd !== null,
            'totalWork' => intdiv($this->summary['duration_minutes'], 60).' jam '.($this->summary['duration_minutes'] % 60).' menit',
            'filename' => $this->filename,
        ]);
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return $this->filePath === null ? [] : [
            Attachment::fromStorageDisk('local', $this->filePath)->as($this->filename)
                ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ];
    }

    private function title(): string
    {
        return $this->periodEnd === null ? 'Laporan Harian Absensi Driver' : 'Laporan Bulanan Absensi Driver';
    }

    private function dateLabel(): string
    {
        $start = CarbonImmutable::parse($this->date, 'Asia/Jakarta')->locale('id');
        if ($this->periodEnd === null) {
            return $start->translatedFormat('l, j F Y');
        }
        $end = CarbonImmutable::parse($this->periodEnd, 'Asia/Jakarta')->locale('id');
        if ($start->isSameDay($end)) {
            return $start->translatedFormat('j F Y');
        }

        return $start->translatedFormat($start->year === $end->year ? 'j F' : 'j F Y').' – '.$end->translatedFormat('j F Y');
    }
}
