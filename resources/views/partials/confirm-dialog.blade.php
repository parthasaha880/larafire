{{--
    LaraFire's confirm dialog, in place of the browser's confirm(). Self-contained (no Bootstrap or
    jQuery), so it works in the standalone shell and inside any host layout.

    On a form:   data-lf-confirm="Message"            (required)
                 data-lf-confirm-title="Title"        (default: "Are you sure?")
                 data-lf-confirm-ok="Button text"     (default: "Confirm")
                 data-lf-confirm-tone="danger|warning|primary"   (default: danger)
                 data-lf-confirm-icon="ph-trash"      (default: by tone)

    Delete buttons with class "swal-delete" (data-url, data-text) use it too when the host has no
    SweetAlert handler of its own.
--}}
@once
<style id="lf-confirm-css">
    .lf-confirm { position: fixed; inset: 0; z-index: 2000; display: none; align-items: center; justify-content: center; padding: 1rem; }
    .lf-confirm.is-open { display: flex; }
    .lf-confirm__backdrop {
        position: absolute; inset: 0; background: rgba(15, 23, 42, .45);
        -webkit-backdrop-filter: blur(4px); backdrop-filter: blur(4px);
        opacity: 0; transition: opacity .18s ease;
    }
    .lf-confirm__card {
        position: relative; width: 100%; max-width: 26rem; border-radius: 1rem;
        background: var(--card, #fff); color: var(--card-foreground, #0f172a);
        border: 1px solid var(--border, rgba(148, 163, 184, .25));
        box-shadow: 0 24px 60px -12px rgba(15, 23, 42, .35), 0 2px 6px rgba(15, 23, 42, .08);
        padding: 1.5rem 1.5rem 1.25rem; text-align: start;
        font-family: inherit; line-height: 1.5;
        opacity: 0; transform: translateY(8px) scale(.97);
        transition: opacity .18s ease, transform .18s cubic-bezier(.2, .9, .3, 1.2);
    }
    .lf-confirm.is-visible .lf-confirm__backdrop { opacity: 1; }
    .lf-confirm.is-visible .lf-confirm__card { opacity: 1; transform: none; }
    .lf-confirm__head { display: flex; align-items: flex-start; gap: .9rem; }
    .lf-confirm__icon {
        flex-shrink: 0; width: 2.75rem; height: 2.75rem; border-radius: 999px;
        display: grid; place-items: center; font-size: 1.35rem;
        background: rgba(220, 38, 38, .1); color: #dc2626;
        box-shadow: 0 0 0 6px rgba(220, 38, 38, .05);
    }
    .lf-confirm[data-tone="warning"] .lf-confirm__icon { background: rgba(217, 119, 6, .12); color: #d97706; box-shadow: 0 0 0 6px rgba(217, 119, 6, .05); }
    .lf-confirm[data-tone="primary"] .lf-confirm__icon { background: rgba(37, 99, 235, .1); color: #2563eb; box-shadow: 0 0 0 6px rgba(37, 99, 235, .05); }
    .lf-confirm__title { margin: .15rem 0 .3rem; font-size: 1.05rem; font-weight: 600; letter-spacing: -.01em; color: inherit; }
    .lf-confirm__text { margin: 0; font-size: .9rem; color: var(--muted-foreground, #64748b); overflow-wrap: anywhere; }
    .lf-confirm__actions { display: flex; justify-content: flex-end; gap: .5rem; margin-top: 1.5rem; }
    .lf-confirm__btn {
        appearance: none; border: 1px solid transparent; border-radius: .6rem; cursor: pointer;
        padding: .5rem 1rem; font: inherit; font-size: .875rem; font-weight: 500; line-height: 1.25;
        display: inline-flex; align-items: center; gap: .4rem;
        transition: background-color .15s ease, border-color .15s ease, box-shadow .15s ease, transform .05s ease;
    }
    .lf-confirm__btn:active { transform: translateY(1px); }
    .lf-confirm__btn:focus-visible { outline: none; box-shadow: 0 0 0 3px rgba(59, 130, 246, .35); }
    .lf-confirm__btn--cancel {
        background: transparent; color: inherit; border-color: var(--border, rgba(148, 163, 184, .45));
    }
    .lf-confirm__btn--cancel:hover { background: rgba(148, 163, 184, .12); }
    .lf-confirm__btn--ok { background: #dc2626; color: #fff; box-shadow: 0 1px 2px rgba(220, 38, 38, .3); }
    .lf-confirm__btn--ok:hover { background: #b91c1c; }
    .lf-confirm[data-tone="warning"] .lf-confirm__btn--ok { background: #d97706; box-shadow: 0 1px 2px rgba(217, 119, 6, .3); }
    .lf-confirm[data-tone="warning"] .lf-confirm__btn--ok:hover { background: #b45309; }
    .lf-confirm[data-tone="primary"] .lf-confirm__btn--ok { background: #2563eb; box-shadow: 0 1px 2px rgba(37, 99, 235, .3); }
    .lf-confirm[data-tone="primary"] .lf-confirm__btn--ok:hover { background: #1d4ed8; }
    .lf-confirm__btn[disabled] { opacity: .7; cursor: progress; }
    .lf-confirm__spin {
        width: .9rem; height: .9rem; border-radius: 999px; border: 2px solid currentColor; border-right-color: transparent;
        animation: lf-confirm-spin .7s linear infinite; display: none;
    }
    .lf-confirm__btn.is-busy .lf-confirm__spin { display: inline-block; }
    @keyframes lf-confirm-spin { to { transform: rotate(360deg); } }
    /* Dark pages: host dark class, data-bs-theme or the starter kits' .dark */
    html.dark .lf-confirm__card, [data-bs-theme="dark"] .lf-confirm__card, [data-color-theme="dark"] .lf-confirm__card {
        background: var(--card, #111827); color: var(--card-foreground, #f1f5f9); border-color: var(--border, rgba(148, 163, 184, .18));
    }
    html.dark .lf-confirm__text, [data-bs-theme="dark"] .lf-confirm__text, [data-color-theme="dark"] .lf-confirm__text { color: var(--muted-foreground, #94a3b8); }
    html.dark .lf-confirm__backdrop, [data-bs-theme="dark"] .lf-confirm__backdrop { background: rgba(2, 6, 23, .6); }
    @media (max-width: 479.98px) {
        .lf-confirm { align-items: flex-end; padding: .75rem; }
        .lf-confirm__actions { flex-direction: column-reverse; }
        .lf-confirm__btn { justify-content: center; width: 100%; padding: .65rem 1rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .lf-confirm__backdrop, .lf-confirm__card { transition: none; }
    }
</style>

<div class="lf-confirm" id="lf-confirm" data-tone="danger" aria-hidden="true">
    <div class="lf-confirm__backdrop" data-lf-dialog-cancel></div>
    <div class="lf-confirm__card" role="alertdialog" aria-modal="true" aria-labelledby="lf-confirm-title" aria-describedby="lf-confirm-text">
        <div class="lf-confirm__head">
            <span class="lf-confirm__icon"><i class="{{ larafire_icon('ph-warning') }}" aria-hidden="true"></i></span>
            <div>
                <h2 class="lf-confirm__title" id="lf-confirm-title">{{ larafire_t('Are you sure?') }}</h2>
                <p class="lf-confirm__text" id="lf-confirm-text"></p>
            </div>
        </div>
        <div class="lf-confirm__actions">
            <button type="button" class="lf-confirm__btn lf-confirm__btn--cancel" data-lf-dialog-cancel>{{ larafire_t('Cancel') }}</button>
            <button type="button" class="lf-confirm__btn lf-confirm__btn--ok">
                <span class="lf-confirm__spin" aria-hidden="true"></span><span class="lf-confirm__ok-label">{{ larafire_t('Confirm') }}</span>
            </button>
        </div>
    </div>
</div>

<script id="lf-confirm-js">
(function () {
    'use strict';
    if (window.__larafireConfirm) { return; }
    window.__larafireConfirm = true;

    var root = document.getElementById('lf-confirm');
    if (!root) { return; }
    // Out of any transformed/overflow container, so position: fixed covers the whole window.
    document.body.appendChild(root);

    var defaults = {
        title: @json(larafire_t('Are you sure?')),
        ok: @json(larafire_t('Confirm')),
        deleteOk: @json(larafire_t('Delete')),
    };
    var icons = { danger: @json(larafire_icon('ph-warning')), warning: @json(larafire_icon('ph-warning-circle')), primary: @json(larafire_icon('ph-question')) };
    var titleEl = root.querySelector('.lf-confirm__title');
    var textEl = root.querySelector('.lf-confirm__text');
    var iconEl = root.querySelector('.lf-confirm__icon i');
    var okBtn = root.querySelector('.lf-confirm__btn--ok');
    var okLabel = root.querySelector('.lf-confirm__ok-label');
    var cancelBtn = root.querySelector('.lf-confirm__btn--cancel');
    var onConfirm = null;
    var lastFocus = null;

    function iconClass(name) {
        return name.indexOf(' ') > -1 ? name : 'ph ' + name;
    }

    function open(options, confirmed) {
        var tone = ['danger', 'warning', 'primary'].indexOf(options.tone) > -1 ? options.tone : 'danger';
        root.setAttribute('data-tone', tone);
        titleEl.textContent = options.title || defaults.title;
        textEl.textContent = options.text || '';
        textEl.style.display = options.text ? '' : 'none';
        okLabel.textContent = options.ok || defaults.ok;
        iconEl.className = options.icon ? iconClass(options.icon) : icons[tone];
        okBtn.disabled = false;
        okBtn.classList.remove('is-busy');
        onConfirm = confirmed;
        lastFocus = document.activeElement;

        root.classList.add('is-open');
        root.removeAttribute('aria-hidden');
        document.documentElement.style.overflow = 'hidden';
        requestAnimationFrame(function () { if (onConfirm) { root.classList.add('is-visible'); } });
        // Harmful actions start on Cancel, so Enter does not confirm by accident.
        (tone === 'danger' ? cancelBtn : okBtn).focus();
    }

    function close() {
        root.classList.remove('is-visible');
        root.setAttribute('aria-hidden', 'true');
        document.documentElement.style.overflow = '';
        onConfirm = null;
        setTimeout(function () { if (!onConfirm) { root.classList.remove('is-open'); } }, 180);
        if (lastFocus && lastFocus.focus) { try { lastFocus.focus(); } catch (e) {} }
    }

    okBtn.addEventListener('click', function () {
        if (!onConfirm || okBtn.disabled) { return; }
        var run = onConfirm;
        okBtn.disabled = true;
        okBtn.classList.add('is-busy');
        // Keep the dialog up with a spinner while the page submits; close if nothing navigates.
        run();
        setTimeout(function () { if (okBtn.disabled) { close(); } }, 4000);
    });
    root.querySelectorAll('[data-lf-dialog-cancel]').forEach(function (el) { el.addEventListener('click', close); });
    document.addEventListener('keydown', function (e) {
        if (!root.classList.contains('is-open')) { return; }
        if (e.key === 'Escape') { e.preventDefault(); close(); }
        if (e.key === 'Tab') {
            // Keep focus inside the dialog.
            var first = cancelBtn, last = okBtn;
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    });

    // Forms with data-lf-confirm: ask first, then submit for real (with the button that was used).
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.hasAttribute || !form.hasAttribute('data-lf-confirm')) { return; }
        if (form.__lfConfirmed) { form.__lfConfirmed = false; return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        var submitter = e.submitter || null;
        open({
            title: form.getAttribute('data-lf-confirm-title'),
            text: form.getAttribute('data-lf-confirm'),
            ok: form.getAttribute('data-lf-confirm-ok'),
            tone: form.getAttribute('data-lf-confirm-tone'),
            icon: form.getAttribute('data-lf-confirm-icon'),
        }, function () {
            form.__lfConfirmed = true;
            if (typeof form.requestSubmit === 'function') {
                submitter && submitter.form === form ? form.requestSubmit(submitter) : form.requestSubmit();
            } else {
                form.submit();
            }
        });
    }, true);

    // Delete buttons (.swal-delete) when the host has no SweetAlert handler for them.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.larafire-ui .swal-delete') : null;
        if (!btn || window.Swal || window.swal) { return; }
        var url = btn.getAttribute('data-url') || btn.getAttribute('href');
        if (!url) { return; }
        e.preventDefault();
        open({
            title: btn.getAttribute('data-title'),
            text: btn.getAttribute('data-text'),
            ok: btn.getAttribute('data-confirm') || defaults.deleteOk,
            tone: 'danger',
            icon: 'ph-trash',
        }, function () {
            var token = document.querySelector('meta[name="csrf-token"]');
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = url;
            form.style.display = 'none';
            form.innerHTML = '<input type="hidden" name="_method" value="DELETE">'
                + '<input type="hidden" name="_token" value="' + (token ? token.getAttribute('content') : @json(csrf_token())).replace(/"/g, '&quot;') + '">';
            document.body.appendChild(form);
            form.submit();
        });
    });
})();
</script>
@endonce
