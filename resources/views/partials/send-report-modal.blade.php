@php
    $recipients = $recipients ?? [];
    $defaultDays = $defaultDays ?? null;
    $reportMailer = app(\Larafire\Support\FirewallMailer::class);
    $mailReady = $reportMailer->canSend();
    $mailLogsOnly = $mailReady && $reportMailer->onlyLogs();
    $reportStyleKey = app(\Larafire\Services\FirewallReportService::class)->reportStyle();
    $reportStyleInfo = \Larafire\Services\FirewallReportService::styleOptions()[$reportStyleKey];
@endphp

<div class="modal fade" id="firewall-send-report-modal" tabindex="-1" aria-labelledby="firewall-send-report-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg overflow-hidden" style="border-radius:16px;">
            <div class="px-4 pt-4 pb-3" style="background:linear-gradient(135deg,rgba(3,105,161,.12),rgba(14,165,233,.05));">
                <div class="d-flex align-items-start gap-3">
                    <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0"
                        style="width:44px;height:44px;background:rgba(3,105,161,.12);color:#0369a1;">
                        <i class="{{ larafire_icon('ph-paper-plane-tilt') }} fs-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h5 class="modal-title fw-bold mb-1" id="firewall-send-report-title">{{ larafire_t('Send firewall report') }}</h5>
                        <div class="fs-sm text-muted">
                            {{ larafire_t('Choose how recipients should receive the security report.') }}
                        </div>
                    </div>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="{{ larafire_t('Close') }}"></button>
                </div>
            </div>

            <form action="{{ route('admin.firewall.report.send') }}" method="POST" id="firewall-send-report-modal-form">
                @csrf
                @if ($defaultDays)
                    <input type="hidden" name="days" value="{{ $defaultDays }}">
                @endif

                <div class="modal-body px-4 py-3">
                    <div class="fs-xs text-muted text-uppercase fw-semibold mb-2">{{ larafire_t('Delivery format') }}</div>
                    <div class="d-flex flex-column gap-2" id="firewall-report-format-options">
                            <label class="firewall-format-option active">
                                <input type="radio" name="format" value="both" class="d-none" checked>
                                <span class="firewall-format-option-icon"><i class="{{ larafire_icon('ph-files') }}"></i></span>
                                <span class="firewall-format-option-body">
                                    <span class="fw-semibold d-block">{{ larafire_t('HTML + PDF') }}</span>
                                    <span class="fs-xs text-muted">{{ larafire_t('Full report in the email body with a PDF attachment') }}</span>
                                </span>
                                <span class="firewall-format-option-check"><i class="{{ larafire_icon('ph-check-circle') }}"></i></span>
                            </label>
                            <label class="firewall-format-option">
                                <input type="radio" name="format" value="html" class="d-none">
                                <span class="firewall-format-option-icon"><i class="{{ larafire_icon('ph-code') }}"></i></span>
                                <span class="firewall-format-option-body">
                                    <span class="fw-semibold d-block">{{ larafire_t('HTML only') }}</span>
                                    <span class="fs-xs text-muted">{{ larafire_t('Formatted report in the email body, no attachment') }}</span>
                                </span>
                                <span class="firewall-format-option-check"><i class="{{ larafire_icon('ph-check-circle') }}"></i></span>
                            </label>
                            <label class="firewall-format-option">
                                <input type="radio" name="format" value="pdf" class="d-none">
                                <span class="firewall-format-option-icon"><i class="{{ larafire_icon('ph-file-pdf') }}"></i></span>
                                <span class="firewall-format-option-body">
                                    <span class="fw-semibold d-block">{{ larafire_t('PDF only') }}</span>
                                    <span class="fs-xs text-muted">{{ larafire_t('Short note in the email with the PDF attached') }}</span>
                                </span>
                                <span class="firewall-format-option-check"><i class="{{ larafire_icon('ph-check-circle') }}"></i></span>
                            </label>
                    </div>

                    <div class="mt-3 p-3 rounded-3 border d-flex align-items-center gap-2">
                        <i class="{{ larafire_icon($reportStyleInfo['icon']) }} fs-5 text-primary"></i>
                        <div class="min-w-0">
                            <div class="fs-xs text-muted text-uppercase fw-semibold">{{ larafire_t('Email report style') }}</div>
                            <div class="fs-sm fw-semibold">{{ $reportStyleInfo['label'] }}</div>
                            @if ($reportStyleKey === 'pdf')
                                <div class="fs-xs text-muted">{{ larafire_t('This style always sends a short email with the PDF attached.') }}</div>
                            @endif
                        </div>
                        <a href="{{ route('admin.firewall.report.preview', $reportStyleKey) }}" target="_blank" rel="noopener" class="btn btn-sm btn-light border py-0 ms-auto flex-shrink-0">{{ larafire_t('Preview') }}</a>
                    </div>

                    <div class="mt-3 p-3 rounded-3 border bg-body-tertiary">
                        <div class="fs-xs text-muted text-uppercase fw-semibold mb-1">{{ larafire_t('Recipients') }}</div>
                        @if ($recipients === [])
                            <div class="text-danger fs-sm">{{ larafire_t('No recipients configured. Add emails in Settings first.') }}</div>
                        @else
                            <div class="fs-sm">{{ implode(', ', $recipients) }}</div>
                        @endif
                    </div>

                    <div class="mt-2 fs-xs {{ ! $mailReady ? 'text-danger' : ($mailLogsOnly ? 'text-warning-emphasis' : 'text-muted') }}">
                        <i class="{{ larafire_icon($mailReady && ! $mailLogsOnly ? 'ph-envelope-simple' : 'ph-warning') }} me-1"></i>{{ larafire_t('Sent with') }}: {{ $reportMailer->describe() }}
                        @if ($mailLogsOnly)
                            <div class="mt-1">{{ larafire_t('This mailer writes to the log; nobody receives the email.') }}</div>
                        @endif
                    </div>
                </div>

                <div class="modal-footer border-0 px-4 pb-4 pt-0 gap-2">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">{{ larafire_t('Cancel') }}</button>
                    <button type="submit" class="btn btn-primary px-4" @disabled($recipients === [] || ! $mailReady)>
                        <i class="{{ larafire_icon('ph-paper-plane-tilt') }} me-1"></i> {{ larafire_t('Send report') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.firewall-format-option {
    display: flex;
    align-items: center;
    gap: .75rem;
    width: 100%;
    padding: .85rem .95rem;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
    cursor: pointer;
    transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
    margin: 0;
}
.firewall-format-option:hover {
    border-color: #7dd3fc;
    background: #f8fafc;
}
.firewall-format-option.active {
    border-color: #0ea5e9;
    background: linear-gradient(135deg, rgba(14,165,233,.08), rgba(3,105,161,.04));
    box-shadow: 0 0 0 .15rem rgba(14,165,233,.12);
}
.firewall-format-option-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #f1f5f9;
    color: #0369a1;
    flex-shrink: 0;
    font-size: 1.1rem;
}
.firewall-format-option.active .firewall-format-option-icon {
    background: rgba(14,165,233,.15);
    color: #0369a1;
}
.firewall-format-option-body { flex: 1; min-width: 0; }
.firewall-format-option-check {
    color: #94a3b8;
    font-size: 1.15rem;
    flex-shrink: 0;
}
.firewall-format-option.active .firewall-format-option-check {
    color: #0284c7;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('firewall-send-report-modal');
    if (! modalEl) {
        return;
    }

    const options = modalEl.querySelectorAll('.firewall-format-option');
    const syncActive = () => {
        options.forEach((option) => {
            const input = option.querySelector('input[type="radio"]');
            option.classList.toggle('active', Boolean(input?.checked));
        });
    };

    options.forEach((option) => {
        option.addEventListener('click', function () {
            const input = option.querySelector('input[type="radio"]');
            if (input) {
                input.checked = true;
            }
            syncActive();
        });
    });

    syncActive();
});
</script>
