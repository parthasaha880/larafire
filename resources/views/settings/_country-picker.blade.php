{{-- Country restriction helpers: a checkbox picker (one modal shared by the Block / Allow fields)
     and suggestions while typing a comma-separated list. The fields still hold ISO codes. --}}
@php
    $lfCountries = \Larafire\Support\Countries::all();
    $lfCountriesEn = \Larafire\Support\Countries::all('en');
@endphp

<div class="modal fade" id="lf-country-modal" tabindex="-1" aria-labelledby="lf-country-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="lf-country-title"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ larafire_t('Close') }}"></button>
            </div>
            <div class="px-3 pt-3 pb-2 border-bottom">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <input type="search" class="form-control form-control-sm flex-grow-1 lf-country-search" id="lf-country-search"
                        placeholder="{{ larafire_t('Search countries…') }}" autocomplete="off" aria-label="{{ larafire_t('Search countries…') }}">
                    <button type="button" class="btn btn-sm btn-light border text-nowrap" id="lf-country-all">{{ larafire_t('Select all shown') }}</button>
                    <button type="button" class="btn btn-sm btn-light border text-nowrap" id="lf-country-clear">{{ larafire_t('Clear') }}</button>
                </div>
                <div class="d-flex flex-wrap gap-1 mt-2" id="lf-country-chips"></div>
            </div>
            <div class="modal-body">
                <div class="lf-country-grid" id="lf-country-list">
                    @foreach ($lfCountries as $code => $name)
                        <label class="lf-country-option" data-search="{{ mb_strtolower($name.' '.$code.' '.$lfCountriesEn[$code]) }}">
                            <input type="checkbox" class="form-check-input mt-0" value="{{ $code }}">
                            <span class="lf-country-code">{{ $code }}</span>
                            <span class="lf-country-name">{{ $name }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="text-center text-muted fs-sm py-4 d-none" id="lf-country-empty">{{ larafire_t('No countries match.') }}</div>
            </div>
            <div class="modal-footer">
                <span class="fs-sm text-muted me-auto" id="lf-country-count"></span>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ larafire_t('Cancel') }}</button>
                <button type="button" class="btn btn-primary" id="lf-country-apply" data-bs-dismiss="modal">
                    <i class="{{ larafire_icon('ph-check') }} me-1"></i>{{ larafire_t('Apply') }}
                </button>
            </div>
        </div>
    </div>
</div>

@once
<style>
    .lf-country-search { width: auto; flex: 1 1 14rem; min-width: 0; }
    .lf-country-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr)); gap: .25rem .75rem; }
    .lf-country-option { display: flex; align-items: center; gap: .5rem; padding: .35rem .5rem; border-radius: .5rem; cursor: pointer; margin: 0; min-width: 0; }
    .lf-country-option:hover { background: rgba(99, 102, 241, .07); }
    .lf-country-option:has(input:checked) { background: rgba(99, 102, 241, .12); }
    .lf-country-code { font-family: var(--bs-font-monospace, ui-monospace, monospace); font-size: .7rem; font-weight: 600; padding: .05rem .35rem; border-radius: .3rem; background: rgba(100, 116, 139, .12); flex-shrink: 0; }
    .lf-country-name { font-size: .85rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .lf-country-chip { display: inline-flex; align-items: center; gap: .25rem; padding: .1rem .5rem; font-size: .72rem; font-weight: 600; border-radius: 999px; border: 1px solid rgba(99, 102, 241, .3); background: rgba(99, 102, 241, .1); color: inherit; cursor: pointer; }
    .lf-country-chip:hover { background: rgba(99, 102, 241, .2); }
</style>
@endonce

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const names = @json($lfCountries);
    const byName = {};
    // Names are recognised in English and in the LaraFire language.
    [@json($lfCountriesEn), names].forEach((list) => {
        Object.entries(list).forEach(([code, name]) => { byName[name.toLocaleLowerCase()] = code; });
    });
    const countText = @json(larafire_t(':count selected'));

    // One entry of a field: "BD", "bd", "Bangladesh", "Bangladesh (BD)". Unknown text is kept as typed.
    function toCode(token) {
        const t = token.trim();
        if (t === '') { return ''; }
        const tagged = t.match(/\(([A-Za-z]{2})\)\s*$/);
        if (tagged) { return tagged[1].toUpperCase(); }
        if (/^[A-Za-z]{2}$/.test(t)) { return t.toUpperCase(); }
        return byName[t.toLocaleLowerCase()] || t;
    }
    function tokens(value) {
        return [...new Set(value.split(/[,;]+/).map(toCode).filter(Boolean))];
    }

    /* ---------- typing: suggestions for the entry after the last comma ---------- */
    document.querySelectorAll('[data-lf-country-input]').forEach((input) => {
        const list = document.getElementById(input.getAttribute('list'));
        let builtFor = null;

        const build = () => {
            const cut = input.value.lastIndexOf(',');
            const prefix = cut === -1 ? '' : input.value.slice(0, cut + 1).replace(/\s*$/, ' ');
            if (prefix === builtFor) { return; }
            builtFor = prefix;
            const used = new Set(tokens(prefix));
            const frag = document.createDocumentFragment();
            Object.entries(names).forEach(([code, name]) => {
                if (used.has(code)) { return; }
                const option = document.createElement('option');
                option.value = prefix + name + ' (' + code + ')';
                frag.appendChild(option);
            });
            list.replaceChildren(frag);
        };

        input.addEventListener('focus', build);
        input.addEventListener('input', build);
        // Leaving the field turns names into codes: "CN, Bangladesh (BD)" → "CN, BD".
        input.addEventListener('change', () => {
            const codes = tokens(input.value);
            input.value = codes.join(', ');
            builtFor = null;
        });
    });

    /* ---------- picker modal ---------- */
    const modal = document.getElementById('lf-country-modal');
    if (! modal) { return; }
    const title = document.getElementById('lf-country-title');
    const search = document.getElementById('lf-country-search');
    const chips = document.getElementById('lf-country-chips');
    const count = document.getElementById('lf-country-count');
    const empty = document.getElementById('lf-country-empty');
    const options = [...modal.querySelectorAll('.lf-country-option')];
    const boxes = options.map((o) => o.querySelector('input'));
    let target = null;
    let extra = [];

    function refresh() {
        const picked = boxes.filter((b) => b.checked).map((b) => b.value);
        count.textContent = countText.replace(':count', picked.length);
        chips.replaceChildren(...picked.map((code) => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'lf-country-chip';
            chip.title = names[code] || code;
            chip.innerHTML = '<span></span><span aria-hidden="true">×</span>';
            chip.firstChild.textContent = code;
            chip.addEventListener('click', () => {
                const box = boxes.find((b) => b.value === code);
                if (box) { box.checked = false; refresh(); }
            });
            return chip;
        }));
    }

    function filter() {
        const q = search.value.trim().toLocaleLowerCase();
        let shown = 0;
        options.forEach((o) => {
            const hit = q === '' || o.dataset.search.includes(q);
            o.classList.toggle('d-none', ! hit);
            if (hit) { shown++; }
        });
        empty.classList.toggle('d-none', shown > 0);
    }

    document.querySelectorAll('[data-lf-country-for]').forEach((btn) => {
        btn.addEventListener('click', () => {
            target = document.getElementById(btn.dataset.lfCountryFor);
            title.textContent = btn.dataset.lfCountryTitle || '';
            const current = target ? tokens(target.value) : [];
            // Codes LaraFire has no name for (or typos) are kept, so Apply never loses them.
            extra = current.filter((c) => ! names[c]);
            boxes.forEach((b) => { b.checked = current.includes(b.value); });
            search.value = '';
            filter();
            refresh();
            setTimeout(() => search.focus(), 200);
        });
    });

    boxes.forEach((b) => b.addEventListener('change', refresh));
    search.addEventListener('input', filter);
    document.getElementById('lf-country-all').addEventListener('click', () => {
        options.forEach((o, i) => { if (! o.classList.contains('d-none')) { boxes[i].checked = true; } });
        refresh();
    });
    document.getElementById('lf-country-clear').addEventListener('click', () => {
        boxes.forEach((b) => { b.checked = false; });
        extra = [];
        refresh();
    });
    document.getElementById('lf-country-apply').addEventListener('click', () => {
        if (! target) { return; }
        target.value = [...extra, ...boxes.filter((b) => b.checked).map((b) => b.value)].join(', ');
        target.dispatchEvent(new Event('input', { bubbles: true }));
    });
});
</script>
@endpush
