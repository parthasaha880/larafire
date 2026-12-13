{{-- "What's new": a link with data-lf-release-notes data-bs-toggle="modal" data-bs-target="#lf-release-notes-modal"
     opens this modal and loads the notes between the installed and the latest version. The link keeps
     its GitHub href, used when scripts are off. --}}
@once
@php
    $lfRnText = [
        'range' => larafire_t('Changes from v:from to v:to'),
        'empty' => larafire_t('No release notes were published for this version.'),
        'failed' => larafire_t('Release notes could not be loaded.'),
        'commits' => larafire_t('Commits in this release'),
    ];
@endphp
<div class="modal fade" id="lf-release-notes-modal" tabindex="-1" aria-labelledby="lf-release-notes-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content border-0 shadow-lg overflow-hidden">
            <div class="modal-header lf-rn-header">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <div class="lf-rn-icon flex-shrink-0"><i class="{{ larafire_icon('ph-sparkle') }}"></i></div>
                    <div class="min-w-0">
                        <h5 class="modal-title fw-bold mb-0" id="lf-release-notes-title">{{ larafire_t('What\'s new') }}</h5>
                        <div class="fs-sm text-muted" id="lf-rn-subtitle"></div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ larafire_t('Close') }}"></button>
            </div>
            <div class="modal-body">
                <div class="text-center text-muted py-5" id="lf-rn-loading">
                    <span class="spinner-border spinner-border-sm me-2" role="status"></span>{{ larafire_t('Loading release notes…') }}
                </div>
                <div class="d-none" id="lf-rn-entries"></div>
                <div class="alert alert-warning d-none mb-0" id="lf-rn-error"></div>
            </div>
            <div class="modal-footer">
                <a href="#" target="_blank" rel="noopener" class="btn btn-light border me-auto d-none" id="lf-rn-github">
                    <i class="{{ larafire_icon('ph-github-logo') }} me-1"></i>{{ larafire_t('View on GitHub') }}
                </a>
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">{{ larafire_t('Close') }}</button>
            </div>
        </div>
    </div>
</div>

<style>
    #lf-release-notes-modal .lf-rn-header { background: linear-gradient(135deg, rgba(99, 102, 241, .10), rgba(14, 165, 233, .05)); }
    #lf-release-notes-modal .lf-rn-icon { width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; background: rgba(99, 102, 241, .14); color: #4f46e5; }
    #lf-release-notes-modal .lf-rn-entry + .lf-rn-entry { margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px dashed rgba(100, 116, 139, .3); }
    #lf-release-notes-modal .lf-rn-version { display: inline-block; padding: .1rem .55rem; border-radius: 999px; font-size: .75rem; font-weight: 700; color: #4338ca; background: rgba(99, 102, 241, .12); border: 1px solid rgba(99, 102, 241, .25); }
    #lf-release-notes-modal .lf-rn-body { font-size: .9rem; line-height: 1.55; }
    #lf-release-notes-modal .lf-rn-body h1, #lf-release-notes-modal .lf-rn-body h2, #lf-release-notes-modal .lf-rn-body h3 { font-size: .95rem; font-weight: 700; margin: .9rem 0 .4rem; }
    #lf-release-notes-modal .lf-rn-body ul { padding-inline-start: 1.25rem; margin-bottom: .5rem; }
    #lf-release-notes-modal .lf-rn-body li { margin-bottom: .25rem; }
    #lf-release-notes-modal .lf-rn-body code { font-size: .8rem; padding: .05rem .3rem; border-radius: .25rem; background: rgba(100, 116, 139, .12); }
    #lf-release-notes-modal .lf-rn-body p:last-child { margin-bottom: 0; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('lf-release-notes-modal');
    if (! modalEl) { return; }

    const url = @json(route('admin.firewall.updates.notes'));
    const text = @json($lfRnText);
    const $ = (id) => document.getElementById(id);
    let loaded = false;

    function show(id, on) { $(id).classList.toggle('d-none', ! on); }

    function render(data) {
        show('lf-rn-loading', false);
        if (data.from && data.to) {
            $('lf-rn-subtitle').textContent = text.range.replace(':from', data.from).replace(':to', data.to);
        }
        if (data.url) { $('lf-rn-github').href = data.url; show('lf-rn-github', true); }

        const box = $('lf-rn-entries');
        box.replaceChildren();
        (data.entries || []).forEach((entry) => {
            const section = document.createElement('section');
            section.className = 'lf-rn-entry';
            const head = document.createElement('div');
            head.className = 'd-flex align-items-center gap-2 mb-2';
            const badge = document.createElement('span');
            badge.className = 'lf-rn-version';
            badge.textContent = 'v' + entry.version;
            head.appendChild(badge);
            if (data.source === 'commits') {
                const label = document.createElement('span');
                label.className = 'fs-sm fw-semibold';
                label.textContent = text.commits;
                head.appendChild(label);
            }
            if (entry.date) {
                const date = document.createElement('span');
                date.className = 'fs-xs text-muted';
                date.textContent = entry.date;
                head.appendChild(date);
            }
            const body = document.createElement('div');
            body.className = 'lf-rn-body';
            body.innerHTML = entry.html; // rendered server-side from Markdown with raw HTML stripped
            body.querySelectorAll('a[href]').forEach((a) => { a.target = '_blank'; a.rel = 'noopener'; });
            section.append(head, body);
            box.appendChild(section);
        });
        show('lf-rn-entries', (data.entries || []).length > 0);

        if (! (data.entries || []).length) {
            $('lf-rn-error').textContent = data.error ? text.failed : text.empty;
            show('lf-rn-error', true);
        }
    }

    async function load() {
        show('lf-rn-loading', true);
        show('lf-rn-entries', false);
        show('lf-rn-error', false);
        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (! res.ok) { throw new Error('HTTP ' + res.status); }
            const data = await res.json();
            render(data);
            loaded = ! data.error;
        } catch (e) {
            render({ entries: [], error: e.message });
        }
    }

    document.addEventListener('click', (ev) => {
        const link = ev.target.closest('[data-lf-release-notes]');
        if (! link) { return; }
        ev.preventDefault();
        if (link.href && link.href !== '#') { $('lf-rn-github').href = link.href; show('lf-rn-github', true); }
        // Opening is done by data-bs-toggle="modal" (Bootstrap, or LaraFire's stand-in); this loads the notes.
        if (! loaded) { load(); }
    });
});
</script>
@endonce
