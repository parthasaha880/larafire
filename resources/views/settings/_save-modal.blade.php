{{-- Save window: the settings form is sent in the background and each step follows a real
     answer from the server: saved, caches refreshed, then LaraFire read back with the new values. --}}
@php
    $saveSteps = [
        'check' => larafire_t('Checking your changes'),
        'save' => larafire_t('Saving settings'),
        'cache' => larafire_t('Refreshing caches'),
        'rules' => larafire_t('Loading the new rules'),
        'online' => larafire_t('LaraFire back online'),
    ];
    $saveText = [
        'applying' => larafire_t('Applying settings'),
        'keepOpen' => larafire_t('Please keep this page open.'),
        'applied' => larafire_t('Settings applied'),
        'online' => larafire_t('LaraFire is online: :profile profile, :count checks on.'),
        'offline' => larafire_t('LaraFire is online, but the firewall is turned off.'),
        'reloading' => larafire_t('Reloading the page…'),
        'invalid' => larafire_t('Some settings need attention'),
        'failed' => larafire_t('The settings were not saved'),
        'expired' => larafire_t('Your session has expired. Reload the page and try again.'),
        'network' => larafire_t('LaraFire could not be reached. Check your connection and try again.'),
        'noAnswer' => larafire_t('The settings were saved, but LaraFire did not answer yet. Reload the page to check.'),
        'savedWarn' => larafire_t('Saved, check needed'),
        'checks' => larafire_t(':profile profile · :count checks on'),
    ];
@endphp

<div class="lf-save" id="lf-save" role="dialog" aria-modal="true" aria-labelledby="lf-save-title" aria-describedby="lf-save-sub" hidden>
    <div class="lf-save-backdrop"></div>
    <div class="lf-save-card" tabindex="-1">
        <div class="lf-save-head">
            <div class="lf-save-meter" aria-hidden="true">
                <svg viewBox="0 0 120 120">
                    <circle class="lf-save-track" cx="60" cy="60" r="52"></circle>
                    <circle class="lf-save-bar" cx="60" cy="60" r="52"></circle>
                </svg>
                <div class="lf-save-pct"><span id="lf-save-pct">0</span><small>%</small></div>
                <i class="lf-save-done {{ larafire_icon('ph-check') }}"></i>
                <i class="lf-save-fail {{ larafire_icon('ph-warning') }}"></i>
            </div>
            <h5 class="lf-save-title" id="lf-save-title">{{ larafire_t('Applying settings') }}</h5>
            <p class="lf-save-sub" id="lf-save-sub">{{ larafire_t('Please keep this page open.') }}</p>
            <div class="progress lf-save-progress" role="progressbar" aria-label="{{ larafire_t('Applying settings') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <div class="progress-bar" id="lf-save-progress"></div>
            </div>
        </div>

        <ol class="lf-save-steps" aria-live="polite">
            @foreach ($saveSteps as $key => $label)
                <li class="lf-save-step" data-step="{{ $key }}">
                    <span class="lf-save-dot" aria-hidden="true"><span class="lf-save-spin"></span><i class="{{ larafire_icon('ph-check') }}"></i><i class="{{ larafire_icon('ph-x') }}"></i></span>
                    <span class="lf-save-label">{{ $label }}<small class="lf-save-note"></small></span>
                </li>
            @endforeach
        </ol>

        <div class="lf-save-errors" id="lf-save-errors" hidden></div>

        <div class="lf-save-foot" id="lf-save-foot" hidden>
            <button type="button" class="btn btn-light border" data-lf-save-close>{{ larafire_t('Back to settings') }}</button>
            <button type="button" class="btn btn-primary" data-lf-save-reload hidden>{{ larafire_t('Continue') }}</button>
        </div>
    </div>
</div>

<style>
    .lf-save { position: fixed; inset: 0; z-index: 2000; display: grid; place-items: center; padding: 1rem; }
    .lf-save[hidden] { display: none; }
    .lf-save-backdrop { position: absolute; inset: 0; background: rgba(15, 23, 42, .45); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); animation: lf-save-fade .2s ease-out; }
    .lf-save-card {
        position: relative; width: min(420px, 100%); outline: 0;
        background: var(--bs-body-bg, #fff); color: var(--bs-body-color, #1e293b);
        border: 1px solid var(--bs-border-color-translucent, rgba(0,0,0,.08)); border-radius: 20px;
        box-shadow: 0 24px 60px -12px rgba(15, 23, 42, .35); padding: 1.75rem 1.75rem 1.5rem;
        animation: lf-save-pop .28s cubic-bezier(.2, .9, .3, 1.2);
    }
    .lf-save-head { text-align: center; }
    .lf-save-meter { --lf-save-c: var(--bs-primary, #0d6efd); position: relative; width: 112px; height: 112px; margin: 0 auto .9rem; }
    .lf-save-meter svg { width: 100%; height: 100%; transform: rotate(-90deg); }
    .lf-save-track, .lf-save-bar { fill: none; stroke-width: 8; }
    .lf-save-track { stroke: var(--bs-secondary-bg, #e9ecef); }
    .lf-save-bar { stroke: var(--lf-save-c); stroke-linecap: round; stroke-dasharray: 326.73; stroke-dashoffset: 326.73; transition: stroke-dashoffset .45s ease, stroke .3s; filter: drop-shadow(0 0 6px color-mix(in srgb, var(--lf-save-c) 45%, transparent)); }
    .lf-save-pct { position: absolute; inset: 0; display: grid; place-content: center; grid-auto-flow: column; align-items: baseline; font-size: 1.75rem; font-weight: 700; font-variant-numeric: tabular-nums; letter-spacing: -.02em; }
    .lf-save-pct small { font-size: .9rem; font-weight: 600; opacity: .6; margin-left: 1px; }
    .lf-save-done, .lf-save-fail { position: absolute; inset: 0; display: none; place-content: center; font-size: 2.6rem; color: var(--lf-save-c); }
    .lf-save.is-done .lf-save-meter { --lf-save-c: var(--bs-success, #198754); }
    .lf-save.is-failed .lf-save-meter { --lf-save-c: var(--bs-danger, #dc3545); }
    .lf-save.is-warn .lf-save-meter { --lf-save-c: var(--bs-warning, #ffc107); }
    .lf-save.is-done .lf-save-pct, .lf-save.is-failed .lf-save-pct, .lf-save.is-warn .lf-save-pct { display: none; }
    .lf-save.is-done .lf-save-done { display: grid; animation: lf-save-pop .35s cubic-bezier(.2, .9, .3, 1.4); }
    .lf-save.is-failed .lf-save-fail, .lf-save.is-warn .lf-save-fail { display: grid; animation: lf-save-pop .35s ease; }
    .lf-save-title { font-weight: 700; margin: 0 0 .25rem; }
    .lf-save-sub { color: var(--bs-secondary-color, #6c757d); font-size: .875rem; margin: 0 0 1rem; }
    .lf-save-progress { height: 4px; border-radius: 99px; margin-bottom: 1.25rem; }
    .lf-save-progress .progress-bar { width: 0; background: var(--bs-primary, #0d6efd); transition: width .45s ease, background-color .3s; }
    .lf-save.is-done .lf-save-progress .progress-bar { background: var(--bs-success, #198754); }
    .lf-save.is-failed .lf-save-progress .progress-bar { background: var(--bs-danger, #dc3545); }
    .lf-save.is-warn .lf-save-progress .progress-bar { background: var(--bs-warning, #ffc107); }
    .lf-save-steps { list-style: none; margin: 0; padding: 0; display: grid; gap: .15rem; }
    .lf-save-step { display: flex; align-items: flex-start; gap: .75rem; padding: .5rem .6rem; border-radius: 12px; font-size: .925rem; color: var(--bs-secondary-color, #6c757d); transition: background-color .25s, color .25s; }
    .lf-save-step.is-active { background: var(--bs-tertiary-bg, #f8f9fa); color: var(--bs-body-color, #1e293b); font-weight: 600; }
    .lf-save-step.is-done { color: var(--bs-body-color, #1e293b); }
    .lf-save-step.is-failed { color: var(--bs-danger, #dc3545); font-weight: 600; }
    .lf-save-label { display: flex; flex-direction: column; line-height: 1.35; padding-top: 1px; }
    .lf-save-note { font-weight: 400; font-size: .8rem; color: var(--bs-secondary-color, #6c757d); }
    .lf-save-note:empty { display: none; }
    .lf-save-dot { flex: 0 0 22px; width: 22px; height: 22px; border-radius: 50%; display: grid; place-items: center; border: 2px solid var(--bs-border-color, #dee2e6); font-size: .75rem; transition: all .25s; }
    .lf-save-dot > * { display: none; }
    .lf-save-step.is-active .lf-save-dot { border-color: transparent; }
    .lf-save-step.is-active .lf-save-spin { display: block; width: 22px; height: 22px; border-radius: 50%; border: 2px solid color-mix(in srgb, var(--bs-primary, #0d6efd) 25%, transparent); border-top-color: var(--bs-primary, #0d6efd); animation: lf-save-rot .7s linear infinite; }
    .lf-save-step.is-done .lf-save-dot { background: var(--bs-success, #198754); border-color: var(--bs-success, #198754); color: #fff; animation: lf-save-pop .3s ease; }
    .lf-save-step.is-done .lf-save-dot > i:first-of-type { display: block; }
    .lf-save-step.is-failed .lf-save-dot { background: var(--bs-danger, #dc3545); border-color: var(--bs-danger, #dc3545); color: #fff; }
    .lf-save-step.is-failed .lf-save-dot > i:last-of-type { display: block; }
    .lf-save-errors { margin-top: 1rem; padding: .75rem 1rem; border-radius: 12px; font-size: .85rem; background: var(--bs-danger-bg-subtle, #f8d7da); color: var(--bs-danger-text-emphasis, #58151c); }
    .lf-save-errors ul { margin: 0; padding-left: 1.1rem; }
    .lf-save-foot { display: flex; justify-content: flex-end; gap: .5rem; margin-top: 1.25rem; }
    .lf-save-foot[hidden], .lf-save-foot [hidden], .lf-save-errors[hidden] { display: none; }
    @keyframes lf-save-rot { to { transform: rotate(360deg); } }
    @keyframes lf-save-fade { from { opacity: 0; } }
    @keyframes lf-save-pop { from { opacity: 0; transform: scale(.92); } }
    @media (prefers-reduced-motion: reduce) {
        .lf-save *, .lf-save-backdrop, .lf-save-card { animation: none !important; transition: none !important; }
        .lf-save-step.is-active .lf-save-spin { border-top-color: var(--bs-primary, #0d6efd); }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('lf-settings-form');
    const box = document.getElementById('lf-save');
    if (! form || ! box || ! window.fetch || ! window.FormData) {
        return; // Old browsers: the form posts the usual way.
    }

    const text = @json($saveText);

    const $ = (sel) => box.querySelector(sel);
    const ring = $('.lf-save-bar');
    const RING = 326.73;
    const steps = [...box.querySelectorAll('.lf-save-step')];
    const targets = { check: 12, save: 45, cache: 62, rules: 84, online: 100 };
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let shown = 0;
    let goal = 0;
    let timer = null;
    let lastFocus = null;
    let busy = false;

    const paint = () => {
        const pct = Math.round(shown);
        ring.style.strokeDashoffset = String(RING * (1 - pct / 100));
        $('#lf-save-pct').textContent = pct;
        $('#lf-save-progress').style.width = pct + '%';
        $('.lf-save-progress').setAttribute('aria-valuenow', String(pct));
    };
    // The meter eases towards the current step's target and creeps while a step is waiting.
    const tick = () => {
        const ceiling = goal >= 100 ? 100 : goal - 2;
        if (shown < ceiling) {
            shown = Math.min(ceiling, shown + Math.max(0.35, (ceiling - shown) * 0.12));
            paint();
        }
    };
    const setGoal = (value, jump) => {
        goal = value;
        if (jump || reduced) {
            shown = value;
            paint();
        }
    };

    const step = (key) => steps.find((li) => li.dataset.step === key);
    const note = (key, value) => { step(key).querySelector('.lf-save-note').textContent = value || ''; };
    const start = (key) => {
        step(key).classList.add('is-active');
        const index = Object.keys(targets).indexOf(key);
        setGoal(targets[key], false);
        if (index > 0) {
            shown = Math.max(shown, targets[Object.keys(targets)[index - 1]]);
            paint();
        }
    };
    const done = (key) => {
        const li = step(key);
        li.classList.remove('is-active');
        li.classList.add('is-done');
        shown = Math.max(shown, targets[key]);
        paint();
    };
    const fail = (key) => {
        const li = step(key);
        li.classList.remove('is-active');
        li.classList.add('is-failed');
    };
    // Each step stays on screen long enough to be read, even when the server is instant.
    const pause = (ms) => new Promise((resolve) => setTimeout(resolve, reduced ? 0 : ms));
    const heading = (title, sub) => {
        $('#lf-save-title').textContent = title;
        $('#lf-save-sub').textContent = sub;
    };
    const finish = (state) => {
        clearInterval(timer);
        box.classList.add(state);
        busy = false;
    };

    const open = () => {
        lastFocus = document.activeElement;
        box.className = 'lf-save';
        steps.forEach((li) => { li.className = 'lf-save-step'; note(li.dataset.step, ''); });
        $('#lf-save-errors').hidden = true;
        $('#lf-save-errors').innerHTML = '';
        $('#lf-save-foot').hidden = true;
        $('[data-lf-save-reload]').hidden = true;
        heading(text.applying, text.keepOpen);
        shown = 0;
        goal = 0;
        paint();
        box.hidden = false;
        document.body.style.overflow = 'hidden';
        $('.lf-save-card').focus();
        clearInterval(timer);
        timer = setInterval(tick, 60);
    };
    const close = () => {
        if (busy) {
            return;
        }
        box.hidden = true;
        document.body.style.overflow = '';
        lastFocus?.focus?.();
    };
    const showErrors = (messages) => {
        const list = document.createElement('ul');
        messages.slice(0, 6).forEach((message) => {
            const item = document.createElement('li');
            item.textContent = message;
            list.appendChild(item);
        });
        $('#lf-save-errors').replaceChildren(list);
        $('#lf-save-errors').hidden = false;
        $('#lf-save-foot').hidden = false;
    };
    const reload = () => { window.location.assign(form.dataset.after || window.location.pathname); };

    box.querySelector('[data-lf-save-close]').addEventListener('click', close);
    box.querySelector('[data-lf-save-reload]').addEventListener('click', reload);
    box.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            close();
        }
        if (event.key === 'Tab') {
            event.preventDefault(); // Keep focus inside the window.
            const buttons = [...box.querySelectorAll('.lf-save-foot:not([hidden]) button:not([hidden])')];
            (buttons[(buttons.indexOf(document.activeElement) + 1) % (buttons.length || 1)] || $('.lf-save-card')).focus();
        }
    });

    const readHealth = async (url) => {
        for (let attempt = 0; attempt < 8; attempt++) {
            try {
                const response = await fetch(url + (url.includes('?') ? '&' : '?') + 't=' + Date.now(), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (response.ok) {
                    return await response.json();
                }
            } catch (error) {
                // Not answering yet: try again.
            }
            await pause(700);
        }
        return null;
    };

    form.addEventListener('submit', async (event) => {
        // "Send test email" and other buttons with their own target post the usual way.
        if (event.submitter && event.submitter.hasAttribute('formaction')) {
            return;
        }
        if (event.defaultPrevented || busy) {
            event.preventDefault();
            return;
        }
        event.preventDefault();
        busy = true;
        open();

        start('check');
        const data = new FormData(form);
        await pause(350);
        done('check');

        start('save');
        let response;
        try {
            response = await fetch(form.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
        } catch (error) {
            fail('save');
            heading(text.failed, text.network);
            finish('is-failed');
            $('#lf-save-foot').hidden = false;
            return;
        }

        if (! response.ok) {
            fail('save');
            let messages = [];
            if (response.status === 422) {
                const body = await response.json().catch(() => ({}));
                messages = Object.values(body.errors || {}).flat();
                heading(text.invalid, body.message || '');
            } else {
                heading(text.failed, response.status === 419 ? text.expired : 'HTTP ' + response.status);
            }
            finish('is-failed');
            messages.length ? showErrors(messages) : ($('#lf-save-foot').hidden = false);
            return;
        }

        const saved = await response.json().catch(() => ({}));
        await pause(250);
        done('save');

        start('cache');
        await pause(450);
        done('cache');

        start('rules');
        const health = saved.health ? await readHealth(saved.health) : null;
        if (! health) {
            fail('rules');
            heading(text.savedWarn, text.noAnswer);
            finish('is-warn');
            $('#lf-save-foot').hidden = false;
            $('[data-lf-save-reload]').hidden = false;
            return;
        }
        note('rules', text.checks.replace(':profile', health.profile).replace(':count', health.checks));
        done('rules');

        start('online');
        await pause(400);
        if (! health.online) {
            fail('online');
            heading(text.savedWarn, text.noAnswer);
            finish('is-warn');
            $('#lf-save-foot').hidden = false;
            $('[data-lf-save-reload]').hidden = false;
            return;
        }
        note('online', 'v' + health.version);
        done('online');
        setGoal(100, true);
        heading(text.applied, health.enabled
            ? text.online.replace(':profile', health.profile).replace(':count', health.checks)
            : text.offline);
        finish('is-done');

        await pause(1400);
        heading(text.applied, text.reloading);
        reload();
    });
});
</script>
