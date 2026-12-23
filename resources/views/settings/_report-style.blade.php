{{-- Email report style: five cards, each a small sketch of its layout. The radio is report_style;
     "Current" marks the saved style, Preview opens it with today's data. --}}
@php
    $lfStyles = \Larafire\Services\FirewallReportService::styleOptions();
    $lfSaved = $reportStyle ?? 'default';
    $lfChosen = old('report_style', $lfSaved);
@endphp

@once
<style>
    .lf-rs { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .875rem; }
    @media (max-width: 1399.98px) { .lf-rs { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 767.98px) { .lf-rs { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 479.98px) { .lf-rs { grid-template-columns: minmax(0, 1fr); } }
    .lf-rs-item { display: flex; min-width: 0; }
    .lf-rs-card { position: relative; flex: 1; min-width: 0; display: flex; flex-direction: column; margin: 0; cursor: pointer; border: 1.5px solid rgba(100,116,139,.25); border-radius: .875rem; background: var(--bs-body-bg, #fff); transition: border-color .15s, box-shadow .15s, transform .15s; overflow: hidden; }
    .lf-rs-card:hover { border-color: rgba(37,99,235,.5); transform: translateY(-2px); box-shadow: 0 8px 22px rgba(15,23,42,.08); }
    .lf-rs-input { position: absolute; opacity: 0; pointer-events: none; }
    .lf-rs-input:checked + .lf-rs-card { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.18); }
    .lf-rs-input:focus-visible + .lf-rs-card { outline: 2px solid #2563eb; outline-offset: 2px; }
    .lf-rs-thumb { height: 150px; padding: .6rem; background: #f1f5f9; border-bottom: 1px solid rgba(100,116,139,.18); }
    .lf-rs-page { height: 100%; border-radius: .4rem; background: #fff; box-shadow: 0 1px 3px rgba(15,23,42,.12); overflow: hidden; padding: .4rem; display: flex; flex-direction: column; gap: .3rem; }
    .lf-rs-row { display: flex; gap: .25rem; }
    .lf-rs-row > * { flex: 1; }
    .lf-rs-b { border-radius: .2rem; }
    .lf-rs-line { height: .25rem; border-radius: .2rem; background: #e2e8f0; }
    .lf-rs-body { padding: .7rem .8rem .8rem; display: flex; flex-direction: column; gap: .3rem; flex: 1; }
    .lf-rs-title { display: flex; align-items: center; gap: .5rem; font-weight: 650; font-size: .9rem; }
    .lf-rs-dot { width: 1rem; height: 1rem; border-radius: 50%; border: 2px solid rgba(100,116,139,.5); flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; }
    .lf-rs-input:checked + .lf-rs-card .lf-rs-dot { border-color: #2563eb; }
    .lf-rs-input:checked + .lf-rs-card .lf-rs-dot::after { content: ""; width: .45rem; height: .45rem; border-radius: 50%; background: #2563eb; }
    .lf-rs-current { margin-inline-start: auto; font-size: .68rem; font-weight: 700; padding: .1rem .45rem; border-radius: 999px; color: #1d4ed8; background: rgba(37,99,235,.12); }
    .lf-rs-desc { font-size: .78rem; color: var(--bs-secondary-color, #64748b); line-height: 1.35; }
    .lf-rs-preview { margin-top: auto; padding-top: .35rem; font-size: .78rem; font-weight: 600; text-decoration: none; }
    .lf-rs-preview:hover { text-decoration: underline; }
    html.dark .lf-rs-thumb, [data-bs-theme=dark] .lf-rs-thumb, [data-color-theme=dark] .lf-rs-thumb { background: rgba(148,163,184,.12); }
    @media (prefers-reduced-motion: reduce) { .lf-rs-card { transition: none; } .lf-rs-card:hover { transform: none; } }
</style>
@endonce

<x-form-section :title="larafire_t('Email report style')" :icon="larafire_icon('ph-envelope-simple')">
    <div class="form-text mt-0 mb-3">{{ larafire_t('Choose a layout for report emails, scheduled and sent now. Each style presents the report differently.') }}</div>

    <div class="lf-rs" role="radiogroup" aria-label="{{ larafire_t('Email report style') }}">
        @foreach ($lfStyles as $key => $style)
            <div class="lf-rs-item">
                <input type="radio" class="lf-rs-input" name="report_style" value="{{ $key }}" id="lf_rs_{{ $key }}" @checked($lfChosen === $key)>
                <label class="lf-rs-card" for="lf_rs_{{ $key }}">
                    <div class="lf-rs-thumb" aria-hidden="true">
                        <div class="lf-rs-page">
                            @switch($key)
                                @case('default')
                                    <div class="lf-rs-b" style="height:1.4rem;background:#0c4a6e;"></div>
                                    <div class="lf-rs-row">
                                        <div class="lf-rs-b" style="height:1.1rem;background:#eff6ff;border-top:2px solid #0369a1;"></div>
                                        <div class="lf-rs-b" style="height:1.1rem;background:#fef2f2;border-top:2px solid #dc2626;"></div>
                                        <div class="lf-rs-b" style="height:1.1rem;background:#fffbeb;border-top:2px solid #d97706;"></div>
                                    </div>
                                    <div class="lf-rs-b" style="height:.3rem;background:#f59e0b;"></div>
                                    <div class="lf-rs-row"><div class="lf-rs-b" style="height:1rem;background:#f0fdf4;border-left:2px solid #16a34a;"></div><div class="lf-rs-b" style="height:1rem;background:#f0f9ff;border-left:2px solid #0369a1;"></div></div>
                                    <div class="lf-rs-b" style="height:.35rem;background:#0c4a6e;"></div>
                                    <div class="lf-rs-line"></div><div class="lf-rs-line"></div>
                                    @break
                                @case('executive')
                                    <div class="lf-rs-b" style="height:1.7rem;background:linear-gradient(135deg,#0b1f3a,#1e3a8a);position:relative;"><span class="lf-rs-b" style="position:absolute;right:.25rem;top:.3rem;width:1.3rem;height:1rem;background:#fff;"></span></div>
                                    <div class="lf-rs-row">
                                        <div class="lf-rs-b" style="height:1rem;background:#eff6ff;"></div><div class="lf-rs-b" style="height:1rem;background:#fef2f2;"></div><div class="lf-rs-b" style="height:1rem;background:#fffbeb;"></div><div class="lf-rs-b" style="height:1rem;background:#f0fdf4;"></div>
                                    </div>
                                    <div style="display:flex;align-items:flex-end;gap:.18rem;height:2.4rem;border-bottom:1px solid #cbd5e1;">
                                        @foreach ([30, 45, 25, 60, 50, 80, 70] as $h)<div style="flex:1;height:{{ $h }}%;background:#3b82f6;border-radius:2px 2px 0 0;"></div>@endforeach
                                    </div>
                                    <div class="lf-rs-b" style="height:.3rem;width:85%;background:#2563eb;"></div>
                                    <div class="lf-rs-b" style="height:.3rem;width:55%;background:#2563eb;"></div>
                                    @break
                                @case('incident')
                                    <div class="lf-rs-b" style="height:1.5rem;background:linear-gradient(90deg,#7f1d1d,#dc2626);display:flex;align-items:center;padding-left:.25rem;"><span style="width:.8rem;height:.8rem;border-radius:50%;background:#fff;"></span></div>
                                    <div class="lf-rs-b" style="height:.5rem;background:#fff7ed;border:1px solid #fed7aa;"></div>
                                    <div class="lf-rs-row">
                                        <div class="lf-rs-b" style="height:1rem;border:1px solid #e2e8f0;border-top:2px solid #0f172a;"></div><div class="lf-rs-b" style="height:1rem;border:1px solid #fecaca;border-top:2px solid #dc2626;"></div><div class="lf-rs-b" style="height:1rem;border:1px solid #fed7aa;border-top:2px solid #c2410c;"></div>
                                    </div>
                                    <div class="lf-rs-b" style="height:.75rem;background:#fff5f5;border-left:2px solid #dc2626;"></div>
                                    <div class="lf-rs-b" style="height:.75rem;background:#fff5f5;border-left:2px solid #dc2626;"></div>
                                    <div class="lf-rs-line" style="width:70%;"></div>
                                    @break
                                @case('technical')
                                    <div style="border-left:3px solid #6d28d9;padding-left:.25rem;"><div class="lf-rs-line" style="width:70%;background:#1e1b4b;height:.35rem;"></div><div class="lf-rs-line" style="width:45%;margin-top:.15rem;"></div></div>
                                    @foreach (range(1, 3) as $t)
                                        <div>
                                            <div class="lf-rs-b" style="height:.3rem;background:#ddd6fe;"></div>
                                            @foreach (range(1, 2) as $r)<div class="lf-rs-row" style="margin-top:.12rem;"><div class="lf-rs-line" style="flex:3;"></div><div class="lf-rs-line" style="background:#c4b5fd;"></div></div>@endforeach
                                        </div>
                                    @endforeach
                                    @break
                                @case('pdf')
                                    <div class="lf-rs-row" style="align-items:center;border-bottom:2px solid #dc2626;padding-bottom:.2rem;">
                                        <div class="lf-rs-line" style="max-width:35%;background:#f97316;height:.4rem;"></div>
                                        <div style="flex:0 0 auto;font-size:.5rem;font-weight:800;color:#fff;background:#dc2626;border-radius:.15rem;padding:0 .2rem;">PDF</div>
                                    </div>
                                    <div class="lf-rs-row">
                                        <div class="lf-rs-b" style="height:.95rem;background:#f3f4f6;border-top:2px solid #111827;"></div><div class="lf-rs-b" style="height:.95rem;background:#fef2f2;border-top:2px solid #dc2626;"></div><div class="lf-rs-b" style="height:.95rem;background:#fffbeb;border-top:2px solid #b45309;"></div><div class="lf-rs-b" style="height:.95rem;background:#f0fdf4;border-top:2px solid #16a34a;"></div>
                                    </div>
                                    <div style="display:flex;align-items:flex-end;justify-content:center;gap:.6rem;height:2.2rem;border-bottom:1px solid #9ca3af;">
                                        <div style="width:1rem;height:40%;background:#ef4444;"></div><div style="width:1rem;height:95%;background:#ef4444;"></div>
                                    </div>
                                    <div class="lf-rs-b" style="height:.3rem;background:#111827;"></div>
                                    <div class="lf-rs-line"></div><div class="lf-rs-line"></div>
                                    @break
                            @endswitch
                        </div>
                    </div>
                    <div class="lf-rs-body">
                        <div class="lf-rs-title">
                            <span class="lf-rs-dot"></span>
                            <span>{{ $style['label'] }}</span>
                            @if ($lfSaved === $key)
                                <span class="lf-rs-current">{{ larafire_t('Current') }}</span>
                            @endif
                        </div>
                        <div class="lf-rs-desc">{{ $style['description'] }}</div>
                        <a href="{{ route('admin.firewall.report.preview', $key) }}" target="_blank" rel="noopener" class="lf-rs-preview" onclick="event.stopPropagation();">
                            <i class="{{ larafire_icon($key === 'pdf' ? 'ph-file-pdf' : 'ph-eye') }} me-1"></i>{{ larafire_t('Preview') }}
                        </a>
                    </div>
                </label>
            </div>
        @endforeach
    </div>
</x-form-section>
