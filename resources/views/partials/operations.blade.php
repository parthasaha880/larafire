{{-- Dashboard: lockdown, today's traffic split, check time, incidents and the rules that match most. --}}
@php
    $lfLockdown = $lockdown ?? ['active' => false];
    $lfPerf = $performance ?? ['samples' => 0, 'avg_ms' => 0, 'max_ms' => 0, 'avg_kb' => 0, 'failures' => 0, 'last_failure' => null];
    $lfRequests = (int) ($trafficSummary['requests'] ?? 0);
    $lfBlocked = (int) ($attacksToday ?? 0);
    $lfAllowed = max(0, $lfRequests - $lfBlocked);
@endphp

@if ($lfLockdown['active'])
    <div class="alert alert-danger d-flex flex-wrap align-items-center gap-3 mb-4" role="alert">
        <i class="{{ larafire_icon('ph-lock-key') }} fs-4"></i>
        <div class="flex-grow-1">
            <div class="fw-bold">{{ larafire_t('Emergency lockdown is on') }}</div>
            <div class="small">
                {{ larafire_t('Every check blocks, Monitor only is ignored and the Advanced profile applies.') }}
                @if ($lfLockdown['challenge']) {{ larafire_t('Every visitor gets the browser check.') }} @endif
                @if ($lfLockdown['until']) {{ larafire_t('Ends :time.', ['time' => date('Y-m-d H:i', $lfLockdown['until'])]) }} @endif
                @if ($lfLockdown['reason']) — {{ $lfLockdown['reason'] }} @endif
            </div>
        </div>
        @if ($canLockdown ?? false)
            <form method="POST" action="{{ route('admin.firewall.lockdown') }}" class="m-0">
                @csrf
                <input type="hidden" name="state" value="off">
                <button type="submit" class="btn btn-sm btn-light">{{ larafire_t('End lockdown') }}</button>
            </form>
        @endif
    </div>
@endif

@php
    $lfAllowedPct = $lfRequests > 0 ? round($lfAllowed / $lfRequests * 100, 1) : 0;
    $lfBlockedPct = $lfRequests > 0 ? round(100 - $lfAllowedPct, 1) : 0;
    $lfSpeed = $lfPerf['samples'] > 0
        ? ($lfPerf['avg_ms'] <= 100 ? ['success', larafire_t('Fast')] : ($lfPerf['avg_ms'] <= 300 ? ['warning', larafire_t('Normal')] : ['danger', larafire_t('Slow')]))
        : null;
    $lfFailMode = ($failMode ?? 'open') === 'closed' ? larafire_t('closed') : larafire_t('open');
    $lfLastFailure = $lfPerf['last_failure'] ?? null;
    $lfLastFailure = is_array($lfLastFailure) ? trim(($lfLastFailure['check'] ?? '').' · '.(isset($lfLastFailure['at']) ? date('H:i', (int) $lfLastFailure['at']) : ''), ' ·') : '';
    $lfSpeedRgb = $lfSpeed ? 'var(--lf-'.$lfSpeed[0].'-rgb)' : '148, 163, 184';
    $lfClear = $openIncidents !== null && (int) $openIncidents === 0;
    $lfIncRgb = $openIncidents === null ? '148, 163, 184' : ($lfClear ? 'var(--lf-success-rgb)' : 'var(--lf-danger-rgb)');
    $lfLockRgb = $lfLockdown['active'] ? 'var(--lf-danger-rgb)' : 'var(--lf-success-rgb)';
    $lfDurations = [60 => larafire_t('1 hour'), 240 => larafire_t('4 hours'), 1440 => larafire_t('24 hours'), 0 => larafire_t('Until I end it')];
@endphp

@once
<style>
    .lf-ops .lf-op { position: relative; border-radius: .9rem; overflow: hidden; transition: box-shadow .2s ease, transform .2s ease; }
    .lf-ops .lf-op:hover { transform: translateY(-2px); box-shadow: 0 12px 28px -14px rgba(15, 23, 42, .28); }
    .lf-ops .lf-op::before {
        content: ""; position: absolute; inset: 0 0 auto; height: 3px;
        background: linear-gradient(90deg, rgb(var(--lf-op-rgb)), rgba(var(--lf-op-rgb), .25));
    }
    .lf-ops .lf-op .card-body { display: flex; flex-direction: column; gap: .85rem; padding: 1.15rem 1.25rem; }
    .lf-ops .lf-op-head { display: flex; align-items: center; gap: .6rem; }
    .lf-ops .lf-op-label { font-size: .72rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; opacity: .65; line-height: 1.2; }
    .lf-ops .lf-op-pill {
        display: inline-flex; align-items: center; gap: .35rem; white-space: nowrap;
        padding: .15rem .55rem; border-radius: 999px; font-size: .72rem; font-weight: 600; line-height: 1.5;
        background: rgba(var(--lf-pill-rgb), .12); color: rgb(var(--lf-pill-rgb));
    }
    .lf-ops .lf-op-pill::before { content: ""; width: .4rem; height: .4rem; border-radius: 999px; background: currentColor; }
    .lf-ops .lf-op-pill.is-live::before { animation: lf-op-pulse 1.6s ease-out infinite; }
    @keyframes lf-op-pulse { 0% { box-shadow: 0 0 0 0 rgba(var(--lf-pill-rgb), .6); } 100% { box-shadow: 0 0 0 .45rem rgba(var(--lf-pill-rgb), 0); } }
    .lf-ops .lf-op-row { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem .75rem; }
    .lf-ops .lf-op-row .lf-op-pill { margin-inline-start: auto; }
    .lf-ops .lf-op-value { font-size: 2rem; font-weight: 700; letter-spacing: -.03em; line-height: 1; font-variant-numeric: tabular-nums; }
    .lf-ops .lf-op-value small { font-size: .9rem; font-weight: 500; letter-spacing: 0; opacity: .55; margin-inline-start: .2rem; }
    .lf-ops .lf-op-sub { font-size: .8rem; opacity: .7; }
    .lf-ops .lf-op-foot { margin-top: auto; }
    .lf-ops .lf-op-bar { display: flex; height: .45rem; border-radius: 999px; overflow: hidden; background: rgba(148, 163, 184, .2); gap: 2px; }
    .lf-ops .lf-op-bar > span { display: block; height: 100%; border-radius: 999px; }
    .lf-ops .lf-op-legend { display: flex; flex-wrap: wrap; gap: .25rem 1rem; margin-top: .55rem; font-size: .78rem; }
    .lf-ops .lf-op-legend span { display: inline-flex; align-items: center; gap: .35rem; }
    .lf-ops .lf-op-legend i.dot { width: .5rem; height: .5rem; border-radius: 2px; display: inline-block; }
    .lf-ops .lf-op-legend b { font-weight: 600; font-variant-numeric: tabular-nums; }
    .lf-ops .lf-op-note {
        display: flex; align-items: center; gap: .45rem; padding: .4rem .6rem; border-radius: .55rem; font-size: .78rem;
        background: rgba(var(--lf-danger-rgb), .08); color: rgb(var(--lf-danger-rgb));
    }
    .lf-ops .lf-op-link { display: inline-flex; align-items: center; gap: .3rem; font-size: .8rem; font-weight: 500; text-decoration: none; }
    .lf-ops .lf-op-link:hover { text-decoration: underline; }
    .lf-ops .lf-op-chips { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .25rem; padding: .2rem; border-radius: .6rem; background: rgba(148, 163, 184, .14); }
    .lf-ops .lf-op-chips input { position: absolute; opacity: 0; pointer-events: none; }
    .lf-ops .lf-op-chips label {
        margin: 0; text-align: center; padding: .3rem .2rem; border-radius: .45rem; cursor: pointer; font-size: .75rem; font-weight: 500;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis; opacity: .75; transition: background .15s ease, opacity .15s ease, box-shadow .15s ease;
    }
    .lf-ops .lf-op-chips input:checked + label { background: var(--card, var(--bs-body-bg, #fff)); opacity: 1; box-shadow: 0 1px 3px rgba(15, 23, 42, .15); }
    .lf-ops .lf-op-chips input:focus-visible + label { box-shadow: 0 0 0 2px rgba(var(--lf-danger-rgb), .45); }
    .lf-ops .lf-op-switch { display: flex; align-items: center; gap: .5rem; font-size: .8rem; cursor: pointer; margin: 0; user-select: none; }
    .lf-ops .lf-op-switch input { position: absolute; opacity: 0; pointer-events: none; }
    .lf-ops .lf-op-switch .track { position: relative; width: 2rem; height: 1.1rem; flex-shrink: 0; border-radius: 999px; background: rgba(148, 163, 184, .45); transition: background .15s ease; }
    .lf-ops .lf-op-switch .track::after { content: ""; position: absolute; top: .15rem; inset-inline-start: .15rem; width: .8rem; height: .8rem; border-radius: 999px; background: #fff; box-shadow: 0 1px 2px rgba(0, 0, 0, .25); transition: inset-inline-start .15s ease; }
    .lf-ops .lf-op-switch input:checked + .track { background: rgb(var(--lf-danger-rgb)); }
    .lf-ops .lf-op-switch input:checked + .track::after { inset-inline-start: 1.05rem; }
    .lf-ops .lf-op-switch input:focus-visible + .track { box-shadow: 0 0 0 2px rgba(var(--lf-danger-rgb), .4); }
    .lf-ops .lf-op-lock {
        width: 100%; display: inline-flex; align-items: center; justify-content: center; gap: .4rem; border: 0; cursor: pointer;
        padding: .5rem .75rem; border-radius: .6rem; font-size: .85rem; font-weight: 600; color: #fff;
        background: linear-gradient(180deg, rgba(var(--lf-danger-rgb), .92), rgb(var(--lf-danger-rgb)));
        box-shadow: 0 6px 16px -8px rgba(var(--lf-danger-rgb), .8); transition: filter .15s ease, transform .05s ease;
    }
    .lf-ops .lf-op-lock:hover { filter: brightness(1.06); }
    .lf-ops .lf-op-lock--off { background: transparent; color: rgb(var(--lf-danger-rgb)); box-shadow: inset 0 0 0 1px rgba(var(--lf-danger-rgb), .45); }
    .lf-ops .lf-op-lock--off:hover { background: rgba(var(--lf-danger-rgb), .08); filter: none; }
    .lf-ops .lf-op-lock:active { transform: translateY(1px); }
    .lf-ops .lf-op-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    @media (prefers-reduced-motion: reduce) { .lf-ops .lf-op, .lf-ops .lf-op-pill.is-live::before { transition: none; animation: none; } }
</style>
@endonce

<div class="{{ larafire_grid() }} mb-4 lf-ops"
     style="--lf-success-rgb: var(--fd-chart-3-rgb, var(--bs-success-rgb, 22, 163, 74)); --lf-warning-rgb: 217, 119, 6; --lf-danger-rgb: var(--fd-danger-rgb, var(--bs-danger-rgb, 220, 38, 38)); --lf-primary-rgb: var(--fd-accent-rgb, var(--bs-primary-rgb, 37, 99, 235));">

    {{-- Requests today --}}
    <div class="{{ larafire_col(6, 3) }}">
        <div class="card h-100 lf-op" style="--lf-op-rgb: var(--lf-primary-rgb)">
            <div class="card-body">
                <div class="lf-op-head">
                    <x-firewall::icon-tile icon="ph-activity" tone="primary" size="sm" />
                    <span class="lf-op-label">{{ larafire_t('Requests today') }}</span>
                </div>
                <div class="lf-op-value">{{ locale_number($lfRequests) }}</div>
                <div class="lf-op-foot">
                    <div class="lf-op-bar" role="img" aria-label="{{ larafire_t('Allowed / blocked') }}" title="{{ larafire_t('Allowed / blocked') }}">
                        @if ($lfRequests > 0)
                            @if ($lfAllowed > 0)<span style="width: {{ $lfAllowedPct }}%; background: rgb(var(--lf-success-rgb))"></span>@endif
                            @if ($lfBlocked > 0)<span style="width: {{ max(1.5, $lfBlockedPct) }}%; background: rgb(var(--lf-danger-rgb))"></span>@endif
                        @endif
                    </div>
                    <div class="lf-op-legend">
                        <span><i class="dot" style="background: rgb(var(--lf-success-rgb))"></i>{{ larafire_t('Allowed') }} <b>{{ locale_number($lfAllowed) }}</b></span>
                        <span><i class="dot" style="background: rgb(var(--lf-danger-rgb))"></i>{{ larafire_t('Blocked') }} <b>{{ locale_number($lfBlocked) }}</b>@if ($lfRequests > 0) <span style="opacity:.7">({{ $lfBlockedPct }}%)</span>@endif</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- WAF check time --}}
    <div class="{{ larafire_col(6, 3) }}">
        <div class="card h-100 lf-op" style="--lf-op-rgb: {{ $lfSpeedRgb }}">
            <div class="card-body">
                <div class="lf-op-head">
                    <x-firewall::icon-tile icon="ph-timer" :tone="$lfSpeed[0] ?? 'secondary'" size="sm" />
                    <span class="lf-op-label">{{ larafire_t('WAF check time') }}</span>
                </div>
                @if ($lfPerf['samples'] > 0)
                    <div>
                        <div class="lf-op-row">
                            <div class="lf-op-value">{{ locale_number($lfPerf['avg_ms']) }}<small>ms</small></div>
                            <span class="lf-op-pill" style="--lf-pill-rgb: {{ $lfSpeedRgb }}">{{ $lfSpeed[1] }}</span>
                        </div>
                        <div class="lf-op-sub mt-1">{{ larafire_t('Average per request; slowest :max ms', ['max' => locale_number($lfPerf['max_ms'])]) }}</div>
                    </div>
                @else
                    <div>
                        <div class="lf-op-value" style="opacity:.45">—</div>
                        <div class="lf-op-sub mt-1">{{ larafire_t('Measured on a sample of requests; none yet today.') }}</div>
                    </div>
                @endif
                @if ($lfPerf['failures'] > 0)
                    <div class="lf-op-foot lf-op-note" @if ($lfLastFailure !== '') title="{{ $lfLastFailure }}" @endif>
                        <i class="{{ larafire_icon('ph-warning') }}" aria-hidden="true"></i>
                        <span>{{ larafire_t(':count check failures today (fail :mode)', ['count' => locale_number($lfPerf['failures']), 'mode' => $lfFailMode]) }}</span>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Open incidents --}}
    <div class="{{ larafire_col(6, 3) }}">
        <div class="card h-100 lf-op" style="--lf-op-rgb: {{ $lfIncRgb }}">
            <div class="card-body">
                <div class="lf-op-head">
                    <x-firewall::icon-tile :icon="$lfClear ? 'ph-shield-check' : 'ph-bell-ringing'" :tone="$openIncidents === null ? 'secondary' : ($lfClear ? 'success' : 'danger')" size="sm" />
                    <span class="lf-op-label">{{ larafire_t('Open incidents (7 days)') }}</span>
                </div>
                @if ($openIncidents !== null)
                    <div class="lf-op-row">
                        <a href="{{ route('admin.firewall.logs.index', ['status' => 'open']) }}" class="lf-op-value text-reset text-decoration-none">{{ locale_number($openIncidents) }}</a>
                        <span class="lf-op-pill {{ $lfClear ? '' : 'is-live' }}" style="--lf-pill-rgb: {{ $lfIncRgb }}">{{ $lfClear ? larafire_t('All clear') : larafire_t('Needs review') }}</span>
                    </div>
                    <div class="lf-op-foot d-flex flex-wrap align-items-center gap-2 justify-content-between">
                        <a href="{{ route('admin.firewall.logs.index', ['status' => 'investigating']) }}" class="lf-op-link text-reset">
                            <i class="{{ larafire_icon('ph-magnifying-glass') }}" aria-hidden="true"></i>{{ larafire_t(':count investigating', ['count' => locale_number((int) $investigating)]) }}
                        </a>
                        <a href="{{ route('admin.firewall.logs.index', ['status' => 'open']) }}" class="lf-op-link">
                            {{ larafire_t('View all') }}<i class="{{ larafire_icon(larafire_rtl() ? 'ph-arrow-left' : 'ph-arrow-right') }}" aria-hidden="true"></i>
                        </a>
                    </div>
                @else
                    <div class="lf-op-sub">{{ larafire_t('Run php artisan migrate to track incidents.') }}</div>
                @endif
            </div>
        </div>
    </div>

    {{-- Emergency lockdown --}}
    <div class="{{ larafire_col(6, 3) }}">
        <div class="card h-100 lf-op" style="--lf-op-rgb: {{ $lfLockdown['active'] ? 'var(--lf-danger-rgb)' : '148, 163, 184' }}">
            <div class="card-body">
                <div class="lf-op-head">
                    <x-firewall::icon-tile :icon="$lfLockdown['active'] ? 'ph-lock-key' : 'ph-lock-key-open'" :tone="$lfLockdown['active'] ? 'danger' : 'secondary'" size="sm" />
                    <span class="lf-op-label">{{ larafire_t('Emergency lockdown') }}</span>
                    <span class="lf-op-pill {{ $lfLockdown['active'] ? 'is-live' : '' }}" style="--lf-pill-rgb: {{ $lfLockRgb }}; margin-inline-start: auto">{{ $lfLockdown['active'] ? larafire_t('On') : larafire_t('Off') }}</span>
                </div>
                @if ($lfLockdown['active'])
                    <div class="lf-op-sub d-flex flex-column gap-1">
                        <span>{{ larafire_t('Since :time by :user', ['time' => $lfLockdown['since'] ? date('H:i', $lfLockdown['since']) : '—', 'user' => $lfLockdown['by'] ?? '—']) }}</span>
                        @if (! empty($lfLockdown['until']))<span>{{ larafire_t('Ends :time.', ['time' => date('H:i', (int) $lfLockdown['until'])]) }}</span>@endif
                    </div>
                    @if ($canLockdown ?? false)
                        <form method="POST" action="{{ route('admin.firewall.lockdown') }}" class="lf-op-foot m-0">
                            @csrf
                            <input type="hidden" name="state" value="off">
                            <button type="submit" class="lf-op-lock lf-op-lock--off"><i class="{{ larafire_icon('ph-lock-key-open') }}" aria-hidden="true"></i>{{ larafire_t('End lockdown') }}</button>
                        </form>
                    @endif
                @elseif ($canLockdown ?? false)
                    <form method="POST" action="{{ route('admin.firewall.lockdown') }}" class="lf-op-foot d-flex flex-column gap-2 m-0"
                          data-lf-confirm="{{ larafire_t('Turn on the emergency lockdown? Every check will block, also those in Monitor only.') }}"
                          data-lf-confirm-title="{{ larafire_t('Emergency lockdown') }}" data-lf-confirm-ok="{{ larafire_t('Lock down') }}"
                          data-lf-confirm-tone="danger" data-lf-confirm-icon="ph-lock-key">
                        @csrf
                        <input type="hidden" name="state" value="on">
                        <div class="lf-op-chips" role="radiogroup" aria-label="{{ larafire_t('Duration') }}">
                            @foreach ($lfDurations as $lfMin => $lfMinLabel)
                                <input type="radio" name="minutes" value="{{ $lfMin }}" id="lf_lock_min_{{ $lfMin }}" @checked($lfMin === 60)>
                                <label for="lf_lock_min_{{ $lfMin }}" title="{{ $lfMinLabel }}">
                                    @if ($lfMin === 0)<i class="{{ larafire_icon('ph-infinity') }}" aria-hidden="true"></i><span class="lf-op-sr">{{ $lfMinLabel }}</span>@else{{ $lfMinLabel }}@endif
                                </label>
                            @endforeach
                        </div>
                        <input type="hidden" name="challenge" value="0">
                        <label class="lf-op-switch">
                            <input type="checkbox" name="challenge" value="1"><span class="track" aria-hidden="true"></span>
                            <span>{{ larafire_t('Browser check for every visitor') }}</span>
                        </label>
                        <button type="submit" class="lf-op-lock"><i class="{{ larafire_icon('ph-lock-key') }}" aria-hidden="true"></i>{{ larafire_t('Lock down') }}</button>
                    </form>
                @else
                    <div class="lf-op-sub">{{ larafire_t('Off') }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

@if (isset($topRules) && $topRules->isNotEmpty())
<div class="card mb-4">
    <div class="card-header d-flex align-items-center gap-2">
        <x-firewall::icon-tile icon="ph-target" size="sm" tone="warning" />
        <h2 class="card-title mb-0">{{ larafire_t('Rule effectiveness') }}</h2>
        <a href="{{ route('admin.firewall.rules.index', ['sort' => 'hits']) }}" class="btn btn-sm btn-light border ms-auto">{{ larafire_t('All rules') }}</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <tbody>
                @php $lfMaxHits = max(1, (int) $topRules->max('hits')); @endphp
                @foreach ($topRules as $lfRule)
                    <tr>
                        <td class="small"><a href="{{ route('admin.firewall.rules.edit', $lfRule) }}">{{ $lfRule->name }}</a> <span class="text-muted text-uppercase">{{ $lfRule->group }}</span></td>
                        <td style="width:40%">
                            <div class="progress" style="height:6px"><div class="progress-bar bg-warning" style="width: {{ round($lfRule->hits / $lfMaxHits * 100) }}%"></div></div>
                        </td>
                        <td class="small text-end text-nowrap">{{ larafire_t(':count hits', ['count' => locale_number((int) $lfRule->hits)]) }}</td>
                        <td class="small text-end text-muted text-nowrap">{{ $lfRule->last_hit_at?->diffForHumans() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
