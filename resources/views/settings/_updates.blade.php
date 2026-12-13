@php
    $update = $update ?? [];
    $updatePlan = $updatePlan ?? [];
    $updateProgress = $updateProgress ?? ['status' => 'idle'];
    $checkedAt = ! empty($update['checked_at']) ? \Illuminate\Support\Carbon::parse($update['checked_at'])->diffForHumans() : null;
    $blockedReason = match (true) {
        ! empty($update['dev_install']) => larafire_t('LaraFire is installed from a local path or dev branch — update it with git.'),
        empty($update['web_update']) => larafire_t('In-app updates are disabled (FIREWALL_WEB_UPDATE=false). Run php artisan larafire:update on the server.'),
        ! empty($update['available']) && ! ($update['compatibility']['applicable'] ?? true)
            => larafire_t('v:version can\'t be installed on this project: :reason', ['version' => $update['latest'], 'reason' => $update['compatibility']['reason'] ?? '']),
        default => null,
    };
@endphp

<div id="larafire-updates" style="scroll-margin-top:80px">
<x-form-section :title="larafire_t('Updates')" :icon="larafire_icon('ph-arrow-circle-up')">
    <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="flex-grow-1 min-w-0">
            <div class="fw-semibold">
                {{ larafire_t('LaraFire') }} <span id="lf-up-current">v{{ $update['current'] ?? '' }}</span>
                <span id="lf-up-badge" class="badge ms-1 {{ ! empty($update['available']) ? 'bg-info' : 'bg-success' }} {{ empty($update['latest']) ? 'd-none' : '' }}">
                    {{ ! empty($update['available']) ? larafire_t('v:version available', ['version' => $update['latest']]) : larafire_t('Up to date') }}
                </span>
            </div>
            <div class="fs-sm text-muted" id="lf-up-meta">
                @if (! empty($update['error']))
                    <span class="text-danger">{{ $update['error'] }}</span>
                @elseif ($checkedAt)
                    {{ larafire_t('Last checked :time.', ['time' => $checkedAt]) }}
                @else
                    {{ larafire_t('Not checked yet.') }}
                @endif
                @if (! empty($update['release_url']) && ! empty($update['available']))
                    <a href="{{ $update['release_url'] }}" target="_blank" rel="noopener" id="lf-up-notes" data-lf-release-notes data-bs-toggle="modal" data-bs-target="#lf-release-notes-modal">{{ larafire_t('What\'s new') }}</a>
                @endif
            </div>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-light" id="lf-up-check">
                <i class="{{ larafire_icon('ph-arrows-clockwise') }} me-1"></i> {{ larafire_t('Check for updates') }}
            </button>
            <button type="button" class="btn btn-sm btn-primary {{ ! empty($update['available']) ? '' : 'd-none' }}" id="lf-up-now"
                @disabled($blockedReason !== null)>
                <i class="{{ larafire_icon('ph-download-simple') }} me-1"></i> {{ larafire_t('Update now') }}
            </button>
        </div>
    </div>

    <div id="lf-up-blocked" class="alert alert-warning fs-sm py-2 mt-3 mb-0 {{ $blockedReason && ! empty($update['available']) ? '' : 'd-none' }}">{{ $blockedReason }}</div>

    {{-- Compatibility of the new release with this installation (filled by the script below) --}}
    <div id="lf-up-compat" class="mt-3 d-none"></div>

    <div id="lf-up-failed" class="alert alert-warning d-flex flex-wrap align-items-center gap-2 mt-3 mb-0 {{ ($updateProgress['status'] ?? '') === 'failed' ? '' : 'd-none' }}">
        <i class="{{ larafire_icon('ph-warning') }}"></i>
        <span class="flex-grow-1">{{ larafire_t('The last update did not finish. Restore the previous version and settings from the backup.') }}</span>
        <button type="button" class="btn btn-sm btn-warning" id="lf-up-restore">{{ larafire_t('Restore now') }}</button>
    </div>

    <div class="form-text mt-2">
        {{ larafire_t('Checks Packagist automatically every :hours h.', ['hours' => (int) config('firewall.updates.check_interval_hours', 12)]) }}
        {{ larafire_t('Settings are backed up before every update and restored automatically if it fails.') }}
        {{ larafire_t('CLI:') }} <code>php artisan larafire:update</code>
    </div>
</x-form-section>
</div>

{{-- Update modal: plan → progress → result --}}
<div class="modal fade" id="lf-update-modal" tabindex="-1" aria-labelledby="lf-update-title" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="lf-update-title">
                    {{ larafire_t('Update LaraFire') }} <span id="lf-up-title-versions"></span>
                </h5>
                <button type="button" class="btn-close" id="lf-up-close" aria-label="{{ larafire_t('Close') }}"></button>
            </div>

            <div class="modal-body">
                {{-- 1. What will be updated --}}
                <div id="lf-up-plan">
                    <div id="lf-up-plan-compat" class="mb-3"></div>
                    <p class="fs-sm text-muted mb-3">{{ larafire_t('Here\'s what will happen. Your site keeps running during the update.') }}</p>
                    <ul class="list-unstyled mb-0" id="lf-up-plan-list">
                        @foreach ($updatePlan as $item)
                            <li class="d-flex gap-2 mb-2">
                                <i class="{{ larafire_icon($item['icon']) }} text-primary mt-1"></i>
                                <div><div class="fw-semibold fs-sm">{{ $item['title'] }}</div><div class="fs-xs text-muted">{{ $item['detail'] }}</div></div>
                            </li>
                        @endforeach
                    </ul>
                </div>

                {{-- 2. Progress --}}
                <div id="lf-up-progress" class="d-none">
                    <div class="d-flex justify-content-between fs-sm mb-1">
                        <span id="lf-up-current-step">{{ larafire_t('Starting…') }}</span>
                        <span id="lf-up-percent">0%</span>
                    </div>
                    <div class="progress mb-3" style="height:8px;" role="progressbar" aria-label="{{ larafire_t('Update progress') }}">
                        <div class="progress-bar progress-bar-striped progress-bar-animated" id="lf-up-bar" style="width:0%"></div>
                    </div>
                    <ol class="list-unstyled mb-3" id="lf-up-steps"></ol>
                    <details>
                        <summary class="fs-sm" style="cursor:pointer">{{ larafire_t('Show details') }}</summary>
                        <pre id="lf-up-log" class="bg-body-tertiary border rounded p-2 mt-2 mb-0 fs-xs" style="max-height:220px;overflow:auto;white-space:pre-wrap;"></pre>
                    </details>
                </div>

                {{-- 3. Result --}}
                <div id="lf-up-result" class="alert d-none mt-3 mb-0" role="alert"></div>
            </div>

            <div class="modal-footer">
                <span class="fs-xs text-muted me-auto" id="lf-up-hint">{{ larafire_t('Please keep this window open until the update finishes.') }}</span>
                <button type="button" class="btn btn-light" id="lf-up-cancel">{{ larafire_t('Cancel') }}</button>
                <button type="button" class="btn btn-primary" id="lf-up-confirm">
                    <i class="{{ larafire_icon('ph-download-simple') }} me-1"></i> {{ larafire_t('Start update') }}
                </button>
                <button type="button" class="btn btn-primary d-none" id="lf-up-reload">{{ larafire_t('Reload page') }}</button>
            </div>
        </div>
    </div>
</div>

@php
    $lfText = [
        'compatPassed' => larafire_t('Compatibility check passed: v:version can be installed on this project.'),
        'compatFailed' => larafire_t('Compatibility check failed: v:version can\'t be installed on this project.'),
        'devInstall' => larafire_t('LaraFire is installed from a local path or dev branch — update it with git.'),
        'webDisabled' => larafire_t('In-app updates are disabled (FIREWALL_WEB_UPDATE=false). Run php artisan larafire:update on the server.'),
        'cantInstall' => larafire_t('v:version can\'t be installed on this project: :reason'),
        'serverError' => larafire_t('Server error (HTTP :status)'),
        'succeeded' => larafire_t('Update complete'),
        'rolledBack' => larafire_t('Restored previous version'),
        'failed' => larafire_t('Update failed'),
        'blocked' => larafire_t('Update not applicable — nothing changed'),
        'working' => larafire_t('Working…'),
        'failedDot' => larafire_t('Update failed.'),
        'successful' => larafire_t('Update successful.'),
        'carriedOver' => larafire_t('Your settings were carried over to the new version.'),
        'restoring' => larafire_t('Restoring previous version & settings…'),
        'reason' => larafire_t('Reason: :reason'),
        'notApplicable' => larafire_t('This update can\'t be applied to your project.'),
        'nothingChanged' => larafire_t('Nothing was changed.'),
        'nothingLost' => larafire_t('Update failed — nothing was lost.'),
        'restoreIncomplete' => larafire_t('Update failed and automatic restore did not complete.'),
        'runRollback' => larafire_t('Run on the server: php artisan larafire:update --rollback'),
        'checking' => larafire_t('Checking…'),
        'available' => larafire_t('v:version available'),
        'upToDate' => larafire_t('Up to date'),
        'newVersion' => larafire_t('A new version is ready.'),
        'whatsNew' => larafire_t('What\'s new'),
        'latest' => larafire_t('You have the latest version. Checked just now.'),
        'couldNotStart' => larafire_t('Could not start the update.'),
        'close' => larafire_t('Close'),
        'reloadPage' => larafire_t('Reload page'),
    ];
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const lfText = @json($lfText);
    const urls = {
        check: @json(route('admin.firewall.updates.check')),
        start: @json(route('admin.firewall.updates.start')),
        step: @json(route('admin.firewall.updates.step', ['step' => '__STEP__'])),
        progress: @json(route('admin.firewall.updates.progress')),
        rollback: @json(route('admin.firewall.updates.rollback')),
        dismiss: @json(route('admin.firewall.updates.dismiss')),
    };
    const csrf = @json(csrf_token());
    const icons = {
        pending: @json(larafire_icon('ph-circle')) + ' text-muted',
        done: @json(larafire_icon('ph-check-circle')) + ' text-success',
        failed: @json(larafire_icon('ph-x-circle')) + ' text-danger',
        planItem: @json(larafire_icon('ph-dot-outline')),
    };
    const $ = (id) => document.getElementById(id);
    const compatIcons = {
        ok: @json(larafire_icon('ph-check-circle')) + ' text-success',
        warn: @json(larafire_icon('ph-info')) + ' text-warning',
        error: @json(larafire_icon('ph-x-circle')) + ' text-danger',
    };

    // Is the new release applicable here? Locks "Update now"/"Start update" when it isn't.
    function renderCompat(status) {
        const compat = status && status.available ? status.compatibility : null;
        ['lf-up-compat', 'lf-up-plan-compat'].forEach((id) => {
            const box = $(id);
            if (! box) { return; }
            box.innerHTML = '';
            box.classList.toggle('d-none', ! compat);
            if (! compat) { return; }

            const head = document.createElement('div');
            head.className = 'fw-semibold fs-sm mb-2 ' + (compat.applicable ? 'text-success' : 'text-danger');
            head.textContent = compat.applicable
                ? lfText.compatPassed.replace(':version', status.latest)
                : lfText.compatFailed.replace(':version', status.latest);
            box.appendChild(head);

            const ul = document.createElement('ul');
            ul.className = 'list-unstyled mb-0';
            (compat.checks || []).forEach((c) => {
                const li = document.createElement('li');
                li.className = 'd-flex gap-2 mb-1 fs-sm';
                li.innerHTML = '<i class="' + (compatIcons[c.level] || compatIcons.ok) + ' mt-1 flex-shrink-0"></i><div><span class="fw-semibold"></span> <span class="text-muted"></span></div>';
                li.querySelector('.fw-semibold').textContent = c.label + ':';
                li.querySelector('.text-muted').textContent = c.detail;
                ul.appendChild(li);
            });
            box.appendChild(ul);
        });

        const blocked = !! (status && status.available && (status.dev_install || ! status.web_update || (compat && ! compat.applicable)));
        $('lf-up-now').disabled = blocked;
        $('lf-up-confirm').disabled = blocked;
        const note = $('lf-up-blocked');
        note.classList.toggle('d-none', ! blocked);
        if (blocked) {
            note.textContent = status.dev_install
                ? lfText.devInstall
                : (! status.web_update
                    ? lfText.webDisabled
                    : lfText.cantInstall.replace(':version', status.latest).replace(':reason', compat.reason || ''));
        }
    }
    const modalEl = $('lf-update-modal');
    let busy = false;
    let reloadOnClose = false;
    let poller = null;

    /* ---------- modal (Bootstrap if present, plain fallback otherwise) ---------- */
    const modal = {
        show() {
            if (window.bootstrap?.Modal) { window.bootstrap.Modal.getOrCreateInstance(modalEl).show(); return; }
            modalEl.style.display = 'block'; modalEl.classList.add('show'); document.body.classList.add('modal-open');
        },
        hide() {
            if (window.bootstrap?.Modal) { window.bootstrap.Modal.getOrCreateInstance(modalEl).hide(); return; }
            modalEl.style.display = 'none'; modalEl.classList.remove('show'); document.body.classList.remove('modal-open');
        },
    };

    async function call(url, method = 'POST') {
        const res = await fetch(url, {
            method,
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        let data = null;
        try { data = await res.json(); } catch (e) { /* non-JSON (e.g. PHP fatal) */ }
        if (! res.ok || ! data) {
            const err = new Error((data && (data.error || data.message)) || lfText.serverError.replace(':status', res.status));
            err.status = res.status;
            err.progress = data && data.progress;
            // No JSON answer, or a gateway/server error: while Composer swaps vendor/ the app
            // can't boot for a moment. That says nothing about the update itself.
            err.transient = ! data || res.status >= 500;
            throw err;
        }
        return data;
    }

    function isTransient(e) {
        return !! (e && (e.transient || /Failed to fetch|NetworkError|Load failed/i.test(e.message || '')));
    }

    // Progress, retried through the moments the app can't answer (vendor/ being replaced).
    async function fetchProgress(deadline) {
        while (true) {
            try {
                return await call(urls.progress, 'GET');
            } catch (e) {
                if (! isTransient(e) || Date.now() > deadline) { throw e; }
                await new Promise((resolve) => setTimeout(resolve, 2000));
            }
        }
    }

    function stepRunning(p) {
        return !! (p && p.status === 'running' && (p.steps || []).some((s) => s.status === 'running'));
    }

    /* ---------- rendering ---------- */
    function setMode(mode) {
        $('lf-up-plan').classList.toggle('d-none', mode !== 'plan');
        $('lf-up-progress').classList.toggle('d-none', mode === 'plan');
        $('lf-up-confirm').classList.toggle('d-none', mode !== 'plan');
        $('lf-up-cancel').classList.toggle('d-none', mode !== 'plan');
        $('lf-up-reload').classList.toggle('d-none', mode !== 'done');
        $('lf-up-close').classList.toggle('d-none', mode === 'running');
        $('lf-up-hint').classList.toggle('d-none', mode !== 'running');
        if (mode !== 'done') { $('lf-up-result').className = 'alert d-none mt-3 mb-0'; }
    }

    function render(p) {
        if (! p || ! p.steps) { return; }
        if (p.from && p.to) { $('lf-up-title-versions').textContent = 'v' + p.from + ' → v' + p.to; }

        const list = $('lf-up-steps');
        list.innerHTML = '';
        let current = null;
        p.steps.forEach((s) => {
            const li = document.createElement('li');
            li.className = 'd-flex align-items-start gap-2 mb-2';
            const ico = document.createElement('span');
            ico.className = 'mt-1 flex-shrink-0';
            if (s.status === 'running') {
                ico.innerHTML = '<span class="spinner-border spinner-border-sm text-primary" role="status"></span>';
                current = s.label;
            } else {
                ico.innerHTML = '<i class="' + (icons[s.status] || icons.pending) + '"></i>';
            }
            const body = document.createElement('div');
            const title = document.createElement('div');
            title.className = 'fs-sm' + (s.status === 'running' ? ' fw-semibold' : '') + (s.status === 'pending' ? ' text-muted' : '');
            title.textContent = s.label;
            body.appendChild(title);
            if (s.message) {
                const msg = document.createElement('div');
                msg.className = 'fs-xs ' + (s.status === 'failed' ? 'text-danger' : 'text-muted');
                msg.textContent = s.message;
                body.appendChild(msg);
            }
            li.append(ico, body);
            list.appendChild(li);
        });

        $('lf-up-current-step').textContent = current || ({
            succeeded: lfText.succeeded, rolled_back: lfText.rolledBack, failed: lfText.failed,
            blocked: lfText.blocked,
        }[p.status] || lfText.working);
        $('lf-up-percent').textContent = (p.percent || 0) + '%';
        const bar = $('lf-up-bar');
        bar.style.width = (p.percent || 0) + '%';
        bar.classList.toggle('bg-success', p.status === 'succeeded');
        bar.classList.toggle('bg-danger', p.status === 'failed' || p.status === 'rolled_back');
        bar.classList.toggle('bg-warning', p.status === 'blocked');
        bar.classList.toggle('progress-bar-animated', p.status === 'running');

        const log = $('lf-up-log');
        const atBottom = log.scrollTop + log.clientHeight >= log.scrollHeight - 8;
        log.textContent = (p.log || []).join('\n');
        if (atBottom) { log.scrollTop = log.scrollHeight; }
    }

    function result(kind, html) {
        const box = $('lf-up-result');
        box.className = 'alert alert-' + kind + ' mt-3 mb-0';
        box.innerHTML = html;
        setMode('done');
        // After a successful update the page still shows the old version: closing reloads it.
        reloadOnClose = kind === 'success';
        const reload = $('lf-up-reload');
        reload.innerHTML = reloadOnClose
            ? '<i class="' + icons.done.replace(' text-success', '') + ' me-1"></i>' + escapeHtml(lfText.close)
            : escapeHtml(lfText.reloadPage);
    }

    function escapeHtml(s) {
        const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML;
    }

    function startPolling() {
        stopPolling();
        poller = setInterval(async () => {
            try { render(await call(urls.progress, 'GET')); } catch (e) { /* step request reports errors */ }
        }, 1500);
    }
    function stopPolling() { if (poller) { clearInterval(poller); poller = null; } }

    /* ---------- update flow ---------- */
    async function waitForStep(stepKey, progress, finishesRun) {
        const started = Date.now();
        while (true) {
            render(progress);
            const current = (progress.steps || []).find((s) => s.key === stepKey);
            const settled = finishesRun
                ? progress.status !== 'running'
                : progress.status !== 'running' || (current && current.status !== 'running' && current.status !== 'pending');
            if (settled) { return progress; }
            if (Date.now() - started > 15 * 60 * 1000) {
                throw new Error(lfText.failedDot);
            }
            await new Promise((resolve) => setTimeout(resolve, 1500));
            progress = await fetchProgress(started + 15 * 60 * 1000);
        }
    }

    async function runSteps(progress) {
        busy = true;
        setMode('running');
        render(progress);
        startPolling();

        try {
            for (const step of progress.steps) {
                if (step.status === 'done') { continue; }
                // The "download" worker finishes every remaining step on the server and
                // restores automatically if one fails (the new version may lack this updater).
                const finishesRun = step.key === 'download';
                try {
                    progress = await call(urls.step.replace('__STEP__', step.key));
                } catch (e) {
                    // A timeout or an unreadable answer does not mean the step stopped. Keep watching progress.
                    if (! isTransient(e)) { throw e; }
                    progress = await fetchProgress(Date.now() + 15 * 60 * 1000);
                }
                progress = await waitForStep(step.key, progress, finishesRun);
                render(progress);
                if (finishesRun || progress.status !== 'running') {
                    if (progress.status === 'succeeded') { break; }
                    if (progress.status === 'blocked') { stopPolling(); busy = false; return outcome(progress, null); }
                    if (progress.status === 'rolled_back' || finishesRun) { stopPolling(); busy = false; return outcome(progress, null); }
                    throw new Error(progress.message || lfText.failedDot);
                }
                const finished = (progress.steps || []).find((s) => s.key === step.key);
                if (finished && finished.status === 'failed') {
                    throw new Error(finished.message || progress.message || lfText.failedDot);
                }
            }

            stopPolling();
            busy = false;
            result('success', '<strong>' + escapeHtml(lfText.successful) + '</strong> ' + escapeHtml(progress.message || '')
                + ' ' + escapeHtml(lfText.carriedOver));
        } catch (e) {
            if (e.progress) { render(e.progress); }
            await restore(e.message);
        }
    }

    async function restore(reason) {
        busy = true;
        setMode('running');
        $('lf-up-current-step').textContent = lfText.restoring;
        startPolling();
        let p = null;
        try {
            const deadline = Date.now() + 15 * 60 * 1000;
            // Never restore over a step that is still working on the server: wait for it first.
            // It may well finish (the browser only lost sight of it), or restore by itself.
            p = await fetchProgress(deadline);
            while (stepRunning(p) && Date.now() < deadline) {
                render(p);
                await new Promise((resolve) => setTimeout(resolve, 2000));
                p = await fetchProgress(deadline);
            }
            if (p && (p.status === 'succeeded' || p.status === 'rolled_back' || p.status === 'blocked')) {
                render(p);
                stopPolling();
                busy = false;
                if (p.status === 'succeeded') {
                    result('success', '<strong>' + escapeHtml(lfText.successful) + '</strong> ' + escapeHtml(p.message || '')
                        + ' ' + escapeHtml(lfText.carriedOver));
                } else {
                    outcome(p, null);
                }
                return;
            }

            try {
                p = await call(urls.rollback);
            } catch (e) {
                if (! isTransient(e)) { throw e; }
                p = await fetchProgress(deadline);
            }
            while (p && p.status === 'running') {
                render(p);
                if (Date.now() > deadline) { break; }
                await new Promise((resolve) => setTimeout(resolve, 1500));
                p = await fetchProgress(deadline);
            }
            render(p);
        } catch (e) {
            p = e.progress || null;
            if (p) { render(p); }
        }
        stopPolling();
        busy = false;
        outcome(p, reason);
    }

    function outcome(p, reason) {
        $('lf-up-failed').classList.toggle('d-none', p?.status !== 'failed');
        const failedStep = (p?.steps || []).find((s) => s.status === 'failed');
        reason = reason || (failedStep ? failedStep.label + ': ' + (failedStep.message || '') : null);
        const why = reason ? '<div class="fs-sm mt-1">' + escapeHtml(lfText.reason.replace(':reason', reason)) + '</div>' : '';
        if (p && p.status === 'blocked') {
            result('warning', '<strong>' + escapeHtml(lfText.notApplicable) + '</strong> ' + escapeHtml(lfText.nothingChanged)
                + '<div class="fs-sm mt-1">' + escapeHtml((failedStep && failedStep.message) || p.message || '') + '</div>');
            return;
        }
        if (p && p.status === 'rolled_back') {
            result('warning', '<strong>' + escapeHtml(lfText.nothingLost) + '</strong> ' + escapeHtml(p.message) + why);
        } else {
            result('danger', '<strong>' + escapeHtml(lfText.restoreIncomplete) + '</strong>'
                + '<div class="fs-sm mt-1">' + escapeHtml(p?.message || lfText.runRollback) + '</div>' + why);
        }
    }

    $('lf-up-check')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        btn.disabled = true;
        const original = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> ' + escapeHtml(lfText.checking);
        try {
            const s = await call(urls.check);
            const badge = $('lf-up-badge');
            badge.classList.toggle('d-none', ! s.latest);
            badge.className = 'badge ms-1 ' + (s.available ? 'bg-info' : 'bg-success') + (s.latest ? '' : ' d-none');
            badge.textContent = s.available ? lfText.available.replace(':version', s.latest) : lfText.upToDate;
            $('lf-up-meta').innerHTML = s.error
                ? '<span class="text-danger">' + escapeHtml(s.error) + '</span>'
                : (s.available
                    ? escapeHtml(lfText.newVersion) + ' <a href="' + escapeHtml(s.release_url) + '" target="_blank" rel="noopener" data-lf-release-notes data-bs-toggle="modal" data-bs-target="#lf-release-notes-modal">' + escapeHtml(lfText.whatsNew) + '</a>'
                    : escapeHtml(lfText.latest));
            $('lf-up-now').classList.toggle('d-none', ! s.available);
            renderCompat(s);

            const list = $('lf-up-plan-list');
            list.innerHTML = '';
            (s.plan || []).forEach((item) => {
                const li = document.createElement('li');
                li.className = 'd-flex gap-2 mb-2';
                li.innerHTML = '<i class="' + icons.planItem + ' text-primary mt-1"></i><div><div class="fw-semibold fs-sm"></div><div class="fs-xs text-muted"></div></div>';
                li.querySelector('.fw-semibold').textContent = item.title;
                li.querySelector('.text-muted').textContent = item.detail;
                list.appendChild(li);
            });
        } catch (e) {
            $('lf-up-meta').innerHTML = '<span class="text-danger">' + escapeHtml(e.message) + '</span>';
        } finally {
            btn.disabled = false;
            btn.innerHTML = original;
        }
    });

    $('lf-up-now')?.addEventListener('click', () => {
        setMode('plan');
        modal.show();
    });

    $('lf-up-confirm')?.addEventListener('click', async () => {
        try {
            await runSteps(await call(urls.start));
        } catch (e) {
            busy = false;
            setMode('done');
            result('danger', '<strong>' + escapeHtml(lfText.couldNotStart) + '</strong> ' + escapeHtml(e.message));
        }
    });

    $('lf-up-restore')?.addEventListener('click', async () => {
        modal.show();
        await restore(null);
    });

    const close = () => {
        if (busy) { return; }
        if (reloadOnClose) { window.location.reload(); return; }
        modal.hide();
    };
    $('lf-up-cancel')?.addEventListener('click', close);
    $('lf-up-close')?.addEventListener('click', close);
    $('lf-up-reload')?.addEventListener('click', () => window.location.reload());

    window.addEventListener('beforeunload', (ev) => {
        if (busy) { ev.preventDefault(); ev.returnValue = ''; }
    });

    renderCompat(@json($update));

    // Resume after a page reload in the middle of an update.
    const initial = @json($updateProgress);
    if (initial && initial.status === 'running') {
        modal.show();
        const stepActive = (initial.steps || []).some((s) => s.status === 'running');
        if (stepActive) {
            // A step is still executing server-side: watch it, then continue.
            busy = true; setMode('running'); render(initial); startPolling();
            const wait = setInterval(async () => {
                const p = await call(urls.progress, 'GET').catch(() => null);
                if (p && ! p.steps.some((s) => s.status === 'running')) {
                    clearInterval(wait);
                    p.status === 'failed' ? restore(p.message) : runSteps(p);
                }
            }, 2000);
        } else {
            runSteps(initial);
        }
    } else if (window.location.hash === '#larafire-updates') {
        $('larafire-updates')?.scrollIntoView({ behavior: 'smooth' });
    }
});
</script>

@include('firewall::partials.release-notes-modal')
