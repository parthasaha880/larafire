{{-- Report schedules: any number of daily / weekly sends, each with its own recipients and format.
     Rows are schedules[n][field]; the <template> below makes new ones. --}}
@php
    $lfWeekdays = [
        0 => larafire_t('Sunday'), 1 => larafire_t('Monday'), 2 => larafire_t('Tuesday'), 3 => larafire_t('Wednesday'),
        4 => larafire_t('Thursday'), 5 => larafire_t('Friday'), 6 => larafire_t('Saturday'),
    ];
    $lfFormats = ['both' => larafire_t('HTML + PDF'), 'html' => larafire_t('HTML only'), 'pdf' => larafire_t('PDF only')];

    // After a failed save, show what was typed; otherwise the stored schedules.
    $lfRows = old('schedules', $reportSchedules ?? []);
    $lfRows = is_array($lfRows) ? array_values($lfRows) : [];
@endphp

<input type="hidden" name="lf_schedules_present" value="1">

<div id="lf-schedules">
    @foreach ($lfRows as $i => $row)
        @include('firewall::settings._report-schedule-row', ['i' => $i, 'row' => $row, 'weekdays' => $lfWeekdays, 'formats' => $lfFormats])
    @endforeach
</div>

<div class="text-center text-muted fs-sm py-3 {{ $lfRows === [] ? '' : 'd-none' }}" id="lf-schedules-empty">
    {{ larafire_t('No schedules yet. Add one to send reports automatically.') }}
</div>

<button type="button" class="btn btn-sm btn-light border w-100 lf-schedule-add" id="lf-schedule-add">
    <i class="{{ larafire_icon('ph-plus') }} me-1"></i>{{ larafire_t('Add schedule') }}
</button>

<template id="lf-schedule-template">
    @include('firewall::settings._report-schedule-row', ['i' => '__INDEX__', 'row' => [], 'weekdays' => $lfWeekdays, 'formats' => $lfFormats])
</template>

@once
<style>
    .lf-schedule { background: var(--bs-body-bg, #fff); border: 1px solid rgba(100, 116, 139, .25); border-radius: .75rem; padding: .875rem 1rem; margin-bottom: .75rem; }
    .lf-schedule.is-paused { opacity: .65; }
    .lf-schedule-num { display: inline-flex; align-items: center; justify-content: center; min-width: 1.6rem; height: 1.6rem; padding: 0 .4rem; border-radius: 999px; font-size: .75rem; font-weight: 700; color: #4338ca; background: rgba(99, 102, 241, .12); }
    .lf-schedule-remove { color: #dc2626; }
    .lf-schedule-add { border-style: dashed !important; }
</style>
@endonce

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const list = document.getElementById('lf-schedules');
    const template = document.getElementById('lf-schedule-template');
    const empty = document.getElementById('lf-schedules-empty');
    const addBtn = document.getElementById('lf-schedule-add');
    if (! list || ! template) { return; }
    const max = @json(\Larafire\Services\FirewallReportService::MAX_SCHEDULES);
    let next = list.children.length;

    function sync(row) {
        const weekly = row.querySelector('[data-lf-frequency]').value === 'weekly';
        row.querySelector('[data-lf-weekday]').classList.toggle('d-none', ! weekly);
        row.classList.toggle('is-paused', ! row.querySelector('[data-lf-enabled]').checked);
    }

    function renumber() {
        [...list.children].forEach((row, i) => { row.querySelector('.lf-schedule-num').textContent = i + 1; });
        empty.classList.toggle('d-none', list.children.length > 0);
        addBtn.disabled = list.children.length >= max;
    }

    function wire(row) {
        row.querySelector('[data-lf-frequency]').addEventListener('change', () => sync(row));
        row.querySelector('[data-lf-enabled]').addEventListener('change', () => sync(row));
        row.querySelector('.lf-schedule-remove').addEventListener('click', () => { row.remove(); renumber(); });
        sync(row);
    }

    [...list.children].forEach(wire);
    renumber();

    addBtn.addEventListener('click', () => {
        if (list.children.length >= max) { return; }
        const html = template.innerHTML.replaceAll('__INDEX__', 'n' + (next++));
        const holder = document.createElement('div');
        holder.innerHTML = html.trim();
        const row = holder.firstElementChild;
        row.querySelector('[data-lf-id]').value = 's' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
        list.appendChild(row);
        wire(row);
        renumber();
        row.querySelector('input[type=text]')?.focus();
    });
});
</script>
@endpush
