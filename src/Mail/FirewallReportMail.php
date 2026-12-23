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

    /** Content-ID of the embedded logo: the HTML refers to it as cid:larafire-logo. */
    public const LOGO_CID = 'larafire-logo';

    /** Report style (FirewallReportService::STYLES), fixed when the mail is made so a queued one keeps it. */
    public string $style;

    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(
        public array $report,
        public bool $manual = false,
        public string $format = self::FORMAT_BOTH,
        ?string $style = null,
    ) {
        $this->format = in_array($format, [self::FORMAT_HTML, self::FORMAT_PDF, self::FORMAT_BOTH], true)
            ? $format
            : self::FORMAT_BOTH;
        $this->style = FirewallReportService::normalizeStyle($style ?? app(FirewallReportService::class)->reportStyle());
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

        // The PDF summary style always sends a short card with the PDF attached.
        if ($this->style === 'pdf') {
            return new Content(htmlString: $reports->renderPdfSummaryEmail($this->report, $this->manual, $this->logoSrc()));
        }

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
                'logoSrc' => $this->logoSrc(),
            ])->render();

            return new Content(htmlString: $html);
        }

        return new Content(
            htmlString: $reports->renderHtml($this->report, forEmail: true, logoSrc: $this->logoSrc(), style: $this->style),
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if ($this->format === self::FORMAT_HTML && $this->style !== 'pdf') {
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
                fn (): string => $reports->renderPdf($this->report, $this->style),
                ($this->style === 'pdf' ? 'firewall-summary-' : 'firewall-report-').$range.'.pdf',
            )->withMime('application/pdf'),
        ];
    }

    /**
     * Gmail, Outlook and most other clients block data: images, so the logo travels as an
     * inline attachment that the HTML points at with cid:.
     */
    private function logoSrc(): string
    {
        return larafire_logo_png_path() !== null ? 'cid:'.self::LOGO_CID : '';
    }

    /**
     * Runs on every send. Embedding here rather than in a withSymfonyMessage() closure keeps the
     * mailable serializable when the host queues it.
     *
     * @param  \Illuminate\Mail\Message  $message
     * @return $this
     */
    protected function runCallbacks($message)
    {
        $logo = larafire_logo_png_path();

        if ($logo !== null) {
            $message->getSymfonyMessage()->embedFromPath($logo, self::LOGO_CID, 'image/png');
        }

        return parent::runCallbacks($message);
    }
}
