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

        $days = max(1, min(90, (int) $request->input('days', $reports->reportSettings()['period_days'])));
        $report = $reports->build($days);

        return response($reports->renderHtml($report, forPrint: true))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function pdf(Request $request, FirewallReportService $reports): Response
    {
        $this->authorizeView();

        $days = max(1, min(90, (int) $request->input('days', $reports->reportSettings()['period_days'])));
        $report = $reports->build($days);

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

        if (config('mail.default') === 'log' && ! app()->environment('local')) {
            return redirect()
                ->back()
                ->with('error', larafire_t('Mailer is set to "log". Configure MAIL_MAILER/SMTP in your .env before sending reports.'));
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

        $formatLabel = match ($format) {
            FirewallReportMail::FORMAT_HTML => 'HTML',
            FirewallReportMail::FORMAT_PDF => 'PDF',
            default => 'HTML + PDF',
        };

        return redirect()
            ->back()
            ->with('success', larafire_t('Firewall report emailed (:format) to :recipients.', ['format' => $formatLabel, 'recipients' => implode(', ', $recipients)]));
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
