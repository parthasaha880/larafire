<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;
use Larafire\Mail\FirewallReportMail;
use Larafire\Notifications\FirewallReportNotification;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallReportService;
use Larafire\Support\FirewallAccess;
use Larafire\Support\FirewallMailer;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class FirewallReportController extends Controller
{
    public function show(Request $request, FirewallReportService $reports, FirewallConfig $config): View
    {
        $this->authorizeView();

        $days = max(1, min(90, (int) $request->input('days', $reports->reportSettings()['period_days'])));
        $report = $reports->build($days);

        return view('firewall::report', [
            'report' => $report,
            'ruleLabels' => $config->ruleLabels(),
            'reportSettings' => $reports->reportSettings(),
            'recipients' => $reports->recipients(),
        ]);
    }

    public function print(Request $request, FirewallReportService $reports): HttpResponse
    {
        $this->authorizeView();

        $report = $reports->build($this->signedDays($request, $reports));

        return response($reports->renderHtml($report, forPrint: true))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /**
     * How a report email looks in a style, with the current data: the HTML body, or the PDF for
     * the PDF summary style. Settings links here from each style card.
     */
    public function preview(string $style, FirewallReportService $reports): Response
    {
        $this->authorizeView();
        abort_unless(in_array($style, FirewallReportService::STYLES, true), 404);

        $report = $reports->build();

        if ($style === 'pdf') {
            return response($reports->renderPdf($report, 'pdf'), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="firewall-summary-preview.pdf"',
            ]);
        }

        return response($reports->renderHtml($report, forEmail: true, logoSrc: larafire_logo_png_src(), style: $style))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function pdf(Request $request, FirewallReportService $reports): Response
    {
        $this->authorizeView();

        $report = $reports->build($this->signedDays($request, $reports));

        return $reports->downloadPdf($report);
    }

    public function send(Request $request, FirewallReportService $reports): RedirectResponse
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'format' => ['nullable', 'in:html,pdf,both'],
        ], [
            'format.in' => 'Choose HTML, PDF, or HTML + PDF.',
        ]);

        $recipients = $reports->recipients();

        if ($recipients === []) {
            return redirect()
                ->route('admin.firewall.settings.index')
                ->with('error', larafire_t('Add at least one recipient before sending a report.'));
        }

        $mailer = app(FirewallMailer::class);

        if (! $mailer->canSend()) {
            return redirect()
                ->back()
                ->with('error', $mailer->describe());
        }

        $days = isset($validated['days']) ? (int) $validated['days'] : null;
        $format = (string) ($validated['format'] ?? FirewallReportMail::FORMAT_BOTH);
        $report = $reports->build($days);

        try {
            Notification::route('mail', $recipients)
                ->notifyNow(new FirewallReportNotification($report, manual: true, format: $format));
        } catch (Throwable $exception) {
            Log::error('Firewall report email failed: '.$exception->getMessage());

            return redirect()
                ->back()
                ->with('error', larafire_t('Failed to send firewall report: :error', ['error' => $exception->getMessage()]));
        }

        $reports->markSent();

        $formatLabel = $reports->reportStyle() === 'pdf' ? 'PDF' : match ($format) {
            FirewallReportMail::FORMAT_HTML => 'HTML',
            FirewallReportMail::FORMAT_PDF => 'PDF',
            default => 'HTML + PDF',
        };

        if ($mailer->onlyLogs()) {
            return redirect()
                ->back()
                ->with('success', larafire_t('Firewall report written to the mail log, not emailed: the mailer is :mailer. Choose another under Settings → Email delivery.', ['mailer' => (string) $mailer->resolve()['mailer']]));
        }

        return redirect()
            ->back()
            ->with('success', larafire_t('Firewall report emailed (:format) to :recipients.', ['format' => $formatLabel, 'recipients' => implode(', ', $recipients)]));
    }

    /**
     * Signed print / PDF link for a period, as the report page offers it. Editing the period in the
     * address bar breaks the signature, so the link only ever gives the report it was made for.
     */
    public static function signedUrl(string $route, int $days): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute(
            $route,
            now()->addHours(12),
            ['days' => max(1, min(90, $days))],
            absolute: false, // proxies and alternate hostnames must not break the signature
        );
    }

    /**
     * The period of a print / PDF request: the signed one, or the default period without one.
     */
    private function signedDays(Request $request, FirewallReportService $reports): int
    {
        if (! $request->has('days')) {
            return $reports->reportSettings()['period_days'];
        }

        abort_unless($request->hasValidSignature(absolute: false), 403, larafire_t('This report link was changed or has expired. Open the report again.'));

        return max(1, min(90, (int) $request->query('days')));
    }

    private function authorizeView(): void
    {
        abort_unless(FirewallAccess::checkAny(auth()->user(), [
            'View Firewall Dashboard',
            'Edit Firewall Settings',
            'View Firewall Logs',
        ]), 403);
    }
}
