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

<div class="{{ larafire_grid() }} mb-4">
    <div class="{{ larafire_col(6, 3) }}">
        <div class="card h-100">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-semibold mb-1">{{ larafire_t('Requests today') }}</div>
                <div class="fs-4 fw-bold">{{ locale_number($lfRequests) }}</div>
                <div class="small">
                    <span class="text-success">{{ larafire_t(':count allowed', ['count' => locale_number($lfAllowed)]) }}</span>
                    · <span class="text-danger">{{ larafire_t(':count blocked', ['count' => locale_number($lfBlocked)]) }}</span>
                </div>
                @if ($lfRequests > 0)
                    <div class="progress mt-2" style="height:6px" title="{{ larafire_t('Allowed / blocked') }}">
                        <div class="progress-bar bg-success" style="width: {{ round($lfAllowed / max(1, $lfRequests) * 100, 1) }}%"></div>
                        <div class="progress-bar bg-danger" style="width: {{ round($lfBlocked / max(1, $lfRequests) * 100, 1) }}%"></div>
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="{{ larafire_col(6, 3) }}">
        <div class="card h-100">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-semibold mb-1">{{ larafire_t('WAF check time') }}</div>
                @if ($lfPerf['samples'] > 0)
                    <div class="fs-4 fw-bold">{{ locale_number($lfPerf['avg_ms']) }} <span class="fs-6 fw-normal text-muted">ms</span></div>
                    <div class="small text-muted">{{ larafire_t('Average per request; slowest :max ms', ['max' => locale_number($lfPerf['max_ms'])]) }}</div>
                @else
                    <div class="fs-4 fw-bold text-muted">—</div>
                    <div class="small text-muted">{{ larafire_t('Measured on a sample of requests; none yet today.') }}</div>
                @endif
                @if ($lfPerf['failures'] > 0)
                    <div class="small text-danger mt-1">
                        <i class="{{ larafire_icon('ph-warning') }}"></i>
                        {{ larafire_t(':count check failures today (fail :mode)', ['count' => locale_number($lfPerf['failures']), 'mode' => ($failMode ?? 'open') === 'closed' ? larafire_t('closed') : larafire_t('open')]) }}
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="{{ larafire_col(6, 3) }}">
        <div class="card h-100">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-semibold mb-1">{{ larafire_t('Open incidents (7 days)') }}</div>
                @if ($openIncidents !== null)
                    <div class="fs-4 fw-bold">
                        <a href="{{ route('admin.firewall.logs.index', ['status' => 'open']) }}" class="text-reset text-decoration-none">{{ locale_number($openIncidents) }}</a>
                    </div>
                    <div class="small text-muted">
                        <a href="{{ route('admin.firewall.logs.index', ['status' => 'investigating']) }}" class="text-reset">{{ larafire_t(':count investigating', ['count' => locale_number((int) $investigating)]) }}</a>
                    </div>
                @else
                    <div class="small text-muted">{{ larafire_t('Run php artisan migrate to track incidents.') }}</div>
                @endif
            </div>
        </div>
    </div>
    <div class="{{ larafire_col(6, 3) }}">
        <div class="card h-100">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-semibold mb-1">{{ larafire_t('Emergency lockdown') }}</div>
                @if ($lfLockdown['active'])
                    <div class="fs-6 fw-bold text-danger mb-1">{{ larafire_t('On') }}</div>
                    <div class="small text-muted">{{ larafire_t('Since :time by :user', ['time' => $lfLockdown['since'] ? date('H:i', $lfLockdown['since']) : '—', 'user' => $lfLockdown['by'] ?? '—']) }}</div>
                @elseif ($canLockdown ?? false)
                    <form method="POST" action="{{ route('admin.firewall.lockdown') }}" class="d-flex flex-column gap-2"
                          onsubmit="return confirm(@js(larafire_t('Turn on the emergency lockdown? Every check will block, also those in Monitor only.')))">
                        @csrf
                        <input type="hidden" name="state" value="on">
                        <div class="d-flex gap-2">
                            <select name="minutes" class="form-control form-control-sm select" aria-label="{{ larafire_t('Duration') }}">
                                <option value="60">{{ larafire_t('1 hour') }}</option>
                                <option value="240">{{ larafire_t('4 hours') }}</option>
                                <option value="1440">{{ larafire_t('24 hours') }}</option>
                                <option value="0">{{ larafire_t('Until I end it') }}</option>
                            </select>
                            <button type="submit" class="btn btn-sm btn-danger text-nowrap"><i class="{{ larafire_icon('ph-lock-key') }} me-1"></i>{{ larafire_t('Lock down') }}</button>
                        </div>
                        <div class="form-check mb-0">
                            <input type="hidden" name="challenge" value="0">
                            <input class="form-check-input" type="checkbox" name="challenge" value="1" id="lf_lock_challenge">
                            <label class="form-check-label small" for="lf_lock_challenge">{{ larafire_t('Browser check for every visitor') }}</label>
                        </div>
                    </form>
                @else
                    <div class="small text-muted">{{ larafire_t('Off') }}</div>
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
