<?php

namespace Larafire\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Larafire\Services\FirewallReportService;

class FirewallReportMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public const FORMAT_HTML = 'html';

    public const FORMAT_PDF = 'pdf';

    public const FORMAT_BOTH = 'both';

    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(
        public array $report,
        public bool $manual = false,
        public string $format = self::FORMAT_BOTH,
    ) {
        $this->format = in_array($format, [self::FORMAT_HTML, self::FORMAT_PDF, self::FORMAT_BOTH], true)
            ? $format
            : self::FORMAT_BOTH;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->manual
                ? '[Firewall] Instant security report'
                : '[Firewall] Scheduled security report',
        );
    }

    public function content(): Content
    {
        /** @var FirewallReportService $reports */
        $reports = app(FirewallReportService::class);

        if ($this->format === self::FORMAT_PDF) {
            $period = (int) ($this->report['period_days'] ?? 7);
            $from = $this->report['from'] ?? null;
            $to = $this->report['to'] ?? null;
            $range = ($from && $to)
                ? $from->format('M j, Y').' – '.$to->format('M j, Y')
                : "Last {$period} days";

            $html = view('firewall::emails.report-pdf-only', [
                'manual' => $this->manual,
                'range' => $range,
                'appName' => (string) config('app.name'),
                'totals' => (array) ($this->report['totals'] ?? []),
            ])->render();

            return new Content(htmlString: $html);
        }

        return new Content(
            htmlString: $reports->renderHtml($this->report, forEmail: true),
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if ($this->format === self::FORMAT_HTML) {
            return [];
        }

        /** @var FirewallReportService $reports */
        $reports = app(FirewallReportService::class);

        $period = (int) ($this->report['period_days'] ?? 7);
        $from = $this->report['from'] ?? null;
        $to = $this->report['to'] ?? null;
        $range = ($from && $to)
            ? $from->format('Y-m-d').'_'.$to->format('Y-m-d')
            : "{$period}d";

        return [
            Attachment::fromData(
                fn (): string => $reports->renderPdf($this->report),
                'firewall-report-'.$range.'.pdf',
            )->withMime('application/pdf'),
        ];
    }
}
