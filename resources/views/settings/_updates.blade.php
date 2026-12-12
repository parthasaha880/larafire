@php
    $update = $update ?? [];
    $updatePlan = $updatePlan ?? [];
    $updateProgress = $updateProgress ?? ['status' => 'idle'];
    $checkedAt = ! empty($update['checked_at']) ? \Illuminate\Support\Carbon::parse($update['checked_at'])->diffForHumans() : null;
    $blockedReason = match (true) {
        ! empty($update['dev_install']) => 'LaraFire is installed from a local path or dev branch — update it with git.',
        empty($update['web_update']) => 'In-app updates are disabled (FIREWALL_WEB_UPDATE=false). Run php artisan larafire:update on the server.',
        ! empty($update['available']) && ! ($update['compatibility']['applicable'] ?? true)
            => 'v'.$update['latest'].' can\'t be installed on this project: '.($update['compatibility']['reason'] ?? ''),
        default => null,
    };
@endphp

<div id="larafire-updates" style="scroll-margin-top:80px">
<x-form-section title="Updates" :icon="larafire_icon('ph-arrow-circle-up')">
    <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="flex-grow-1 min-w-0">
            <div class="fw-semibold">
                LaraFire <span id="lf-up-current">v{{ $update['current'] ?? '' }}</span>
                <span id="lf-up-badge" class="badge ms-1 {{ ! empty($update['available']) ? 'bg-info' : 'bg-success' }} {{ empty($update['latest']) ? 'd-none' : '' }}">
                    {{ ! empty($update['available']) ? 'v'.$update['latest'].' available' : 'Up to date' }}
                </span>
            </div>
            <div class="fs-sm text-muted" id="lf-up-meta">
                @if (! empty($update['error']))
                    <span class="text-danger">{{ $update['error'] }}</span>
                @elseif ($checkedAt)
                    Last checked {{ $checkedAt }}.
                @else
                    Not checked yet.
                @endif
                @if (! empty($update['release_url']) && ! empty($update['available']))
                    <a href="{{ $update['release_url'] }}" target="_blank" rel="noopener" id="lf-up-notes">What's new</a>
                @endif
            </div>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-light" id="lf-up-check">
                <i class="{{ larafire_icon('ph-arrows-clockwise') }} me-1"></i> Check for updates
            </button>
            <button type="button" class="btn btn-sm btn-primary {{ ! empty($update['available']) ? '' : 'd-none' }}" id="lf-up-now"
                @disabled($blockedReason !== null)>
                <i class="{{ larafire_icon('ph-download-simple') }} me-1"></i> Update now
            </button>
        </div>
    </div>

    <div id="lf-up-blocked" class="alert alert-warning fs-sm py-2 mt-3 mb-0 {{ $blockedReason && ! empty($update['available']) ? '' : 'd-none' }}">{{ $blockedReason }}</div>

    {{-- Compatibility of the new release with this installation (filled by the script below) --}}
    <div id="lf-up-compat" class="mt-3 d-none"></div>

    <div id="lf-up-failed" class="alert alert-warning d-flex flex-wrap align-items-center gap-2 mt-3 mb-0 {{ ($updateProgress['status'] ?? '') === 'failed' ? '' : 'd-none' }}">
        <i class="{{ larafire_icon('ph-warning') }}"></i>
        <span class="flex-grow-1">The last update did not finish. Restore the previous version and settings from the backup.</span>
        <button type="button" class="btn btn-sm btn-warning" id="lf-up-restore">Restore now</button>
    </div>

    <div class="form-text mt-2">
        Checks Packagist automatically every {{ (int) config('firewall.updates.check_interval_hours', 12) }}h.
        Settings are backed up before every update and restored automatically if it fails.
        CLI: <code>php artisan larafire:update</code>
    </div>
</x-form-section>
</div>

{{-- Update modal: plan → progress → result --}}
<div class="modal fade" id="lf-update-modal" tabindex="-1" aria-labelledby="lf-update-title" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="lf-update-title">
                    Update LaraFire <span id="lf-up-title-versions"></span>
                </h5>
                <button type="button" class="btn-close" id="lf-up-close" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                {{-- 1. What will be updated --}}
                <div id="lf-up-plan">
                    <div id="lf-up-plan-compat" class="mb-3"></div>
                    <p class="fs-sm text-muted mb-3">Here's what will happen. Your site keeps running during the update.</p>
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
                        <span id="lf-up-current-step">Starting…</span>
                        <span id="lf-up-percent">0%</span>
                    </div>
                    <div class="progress mb-3" style="height:8px;" role="progressbar" aria-label="Update progress">
                        <div class="progress-bar progress-bar-striped progress-bar-animated" id="lf-up-bar" style="width:0%"></div>
                    </div>
                    <ol class="list-unstyled mb-3" id="lf-up-steps"></ol>
                    <details>
                        <summary class="fs-sm" style="cursor:pointer">Show details</summary>
                        <pre id="lf-up-log" class="bg-body-tertiary border rounded p-2 mt-2 mb-0 fs-xs" style="max-height:220px;overflow:auto;white-space:pre-wrap;"></pre>
                    </details>
                </div>

                {{-- 3. Result --}}
                <div id="lf-up-result" class="alert d-none mt-3 mb-0" role="alert"></div>
            </div>

            <div class="modal-footer">
                <span class="fs-xs text-muted me-auto" id="lf-up-hint">Please keep this window open until the update finishes.</span>
                <button type="button" class="btn btn-light" id="lf-up-cancel">Cancel</button>
                <button type="button" class="btn btn-primary" id="lf-up-confirm">
                    <i class="{{ larafire_icon('ph-download-simple') }} me-1"></i> Start update
                </button>
                <button type="button" class="btn btn-primary d-none" id="lf-up-reload">Reload page</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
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
                ? 'Compatibility check passed: v' + status.latest + ' can be installed on this project.'
                : 'Compatibility check failed: v' + status.latest + ' can\'t be installed on this project.';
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
                ? 'LaraFire is installed from a local path or dev branch — update it with git.'
                : (! status.web_update
                    ? 'In-app updates are disabled (FIREWALL_WEB_UPDATE=false). Run php artisan larafire:update on the server.'
                    : 'v' + status.latest + ' can\'t be installed on this project: ' + (compat.reason || ''));
        }
    }
    const modalEl = $('lf-update-modal');
    let busy = false;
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
            const err = new Error((data && (data.error || data.message)) || ('Server error (HTTP ' + res.status + ')'));
            err.progress = data && data.progress;
            throw err;
        }
        return data;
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
            succeeded: 'Update complete', rolled_back: 'Restored previous version', failed: 'Update failed',
            blocked: 'Update not applicable — nothing changed',
        }[p.status] || 'Working…');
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
    async function runSteps(progress) {
        busy = true;
        setMode('running');
        render(progress);
        startPolling();

        try {
            for (const step of progress.steps) {
                if (step.status === 'done') { continue; }
                // The "download" request finishes every remaining step on the server and
                // restores automatically if one fails (the new version may lack this updater).
                const finishesRun = step.key === 'download';
                progress = await call(urls.step.replace('__STEP__', step.key));
                render(progress);
                if (finishesRun || progress.status !== 'running') {
                    if (progress.status === 'succeeded') { break; }
                    if (progress.status === 'blocked') { stopPolling(); busy = false; return outcome(progress, null); }
                    if (progress.status === 'rolled_back' || finishesRun) { stopPolling(); busy = false; return outcome(progress, null); }
                    throw new Error(progress.message || 'Update failed.');
                }
            }

            stopPolling();
            busy = false;
            result('success', '<strong>Update successful.</strong> ' + escapeHtml(progress.message || '')
                + ' Your settings were carried over to the new version.');
        } catch (e) {
            if (e.progress) { render(e.progress); }
            await restore(e.message);
        }
    }

    async function restore(reason) {
        busy = true;
        setMode('running');
        $('lf-up-current-step').textContent = 'Restoring previous version & settings…';
        startPolling();
        let p = null;
        try {
            p = await call(urls.rollback);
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
        const why = reason ? '<div class="fs-sm mt-1">Reason: ' + escapeHtml(reason) + '</div>' : '';
        if (p && p.status === 'blocked') {
            result('warning', '<strong>This update can\'t be applied to your project.</strong> Nothing was changed.'
                + '<div class="fs-sm mt-1">' + escapeHtml((failedStep && failedStep.message) || p.message || '') + '</div>');
            return;
        }
        if (p && p.status === 'rolled_back') {
            result('warning', '<strong>Update failed — nothing was lost.</strong> ' + escapeHtml(p.message) + why);
        } else {
            result('danger', '<strong>Update failed and automatic restore did not complete.</strong>'
                + '<div class="fs-sm mt-1">' + escapeHtml(p?.message || 'Run on the server: php artisan larafire:update --rollback') + '</div>' + why);
        }
    }

    $('lf-up-check')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        btn.disabled = true;
        const original = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Checking…';
        try {
            const s = await call(urls.check);
            const badge = $('lf-up-badge');
            badge.classList.toggle('d-none', ! s.latest);
            badge.className = 'badge ms-1 ' + (s.available ? 'bg-info' : 'bg-success') + (s.latest ? '' : ' d-none');
            badge.textContent = s.available ? 'v' + s.latest + ' available' : 'Up to date';
            $('lf-up-meta').innerHTML = s.error
                ? '<span class="text-danger">' + escapeHtml(s.error) + '</span>'
                : (s.available
                    ? 'A new version is ready. <a href="' + escapeHtml(s.release_url) + '" target="_blank" rel="noopener">What\'s new</a>'
                    : 'You have the latest version. Checked just now.');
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
            result('danger', '<strong>Could not start the update.</strong> ' + escapeHtml(e.message));
        }
    });

    $('lf-up-restore')?.addEventListener('click', async () => {
        modal.show();
        await restore(null);
    });

    const close = () => { if (! busy) { modal.hide(); } };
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
        const stepRunning = (initial.steps || []).some((s) => s.status === 'running');
        if (stepRunning) {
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
