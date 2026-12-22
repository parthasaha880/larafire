{{-- Fail mode and log retention (inside the settings form). --}}
<x-form-section :title="larafire_t('Reliability & retention')" :icon="larafire_icon('ph-lifebuoy')">
    <div class="fw-semibold fs-sm mb-1">{{ larafire_t('If a check itself fails') }}</div>
    <div class="form-text mt-0 mb-2">{{ larafire_t('An error inside LaraFire (database or cache unreachable, a broken setting) — not an attack.') }}</div>
    <div class="d-flex flex-column gap-1 mb-3">
        <div class="form-check">
            <input class="form-check-input" type="radio" name="fail_mode" id="lf_fail_open" value="open" @checked($failMode === 'open')>
            <label class="form-check-label fs-sm" for="lf_fail_open"><strong>{{ larafire_t('Fail open') }}</strong> — {{ larafire_t('let requests through without that check and log the error (recommended)') }}</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="radio" name="fail_mode" id="lf_fail_closed" value="closed" @checked($failMode === 'closed')>
            <label class="form-check-label fs-sm" for="lf_fail_closed"><strong>{{ larafire_t('Fail closed') }}</strong> — {{ larafire_t('refuse requests (503) until it is fixed; for sites where safety comes before uptime') }}</label>
        </div>
    </div>

    @php
        $lfProxy = $proxies ?? ['mode' => 'app', 'proxies' => [], 'header' => 'x-forwarded-for'];
        $lfCheck = $proxyCheck ?? null;
    @endphp
    <div class="fw-semibold fs-sm mb-1">{{ larafire_t('Trusted proxies') }}</div>
    <div class="form-text mt-0 mb-2">{{ larafire_t('Behind Cloudflare, a load balancer or nginx, every request comes from the proxy. Trust it so LaraFire sees the real visitor IP; a forwarded header is believed only when the request comes from a trusted proxy.') }}</div>
    <div class="{{ larafire_grid() }} mb-2">
        <div class="{{ larafire_col(6) }}">
            <select name="proxies[mode]" id="lf_proxy_mode" class="form-control form-control-sm select" aria-label="{{ larafire_t('Trusted proxies') }}">
                @foreach (['app' => larafire_t('Use the app\'s own trustProxies setting'), 'list' => larafire_t('Trust these proxies (IPs or ranges)'), 'cloudflare' => larafire_t('Cloudflare (its IP ranges and CF-Connecting-IP)'), 'all' => larafire_t('Trust whoever connects directly (only if the app is reachable solely through the proxy)')] as $lfValue => $lfLabel)
                    <option value="{{ $lfValue }}" @selected($lfProxy['mode'] === $lfValue)>{{ $lfLabel }}</option>
                @endforeach
            </select>
        </div>
        <div class="{{ larafire_col(6) }}">
            <select name="proxies[header]" class="form-control form-control-sm select" aria-label="{{ larafire_t('Header with the visitor IP') }}">
                @foreach (['x-forwarded-for' => 'X-Forwarded-For', 'x-real-ip' => 'X-Real-IP', 'true-client-ip' => 'True-Client-IP', 'cf-connecting-ip' => 'CF-Connecting-IP'] as $lfValue => $lfLabel)
                    <option value="{{ $lfValue }}" @selected($lfProxy['header'] === $lfValue)>{{ larafire_t('Header with the visitor IP') }}: {{ $lfLabel }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <textarea name="proxies[list]" rows="2" class="form-control form-control-sm font-monospace mb-1" placeholder="10.0.0.0/8, 192.168.1.10" aria-label="{{ larafire_t('Trust these proxies (IPs or ranges)') }}">{{ old('proxies.list', implode(', ', $lfProxy['proxies'])) }}</textarea>
    @if ($lfCheck)
        <div class="small border rounded p-2 mb-3 {{ $lfCheck['untrusted_proxy'] ? 'border-warning bg-warning-subtle' : 'bg-body-tertiary' }}">
            {{ larafire_t('This request: connected from :remote, LaraFire sees :ip.', ['remote' => $lfCheck['remote'] ?: '?', 'ip' => $lfCheck['ip'] ?: '?']) }}
            @foreach ($lfCheck['forwarded'] as $lfName => $lfValue)
                <br><code>{{ $lfName }}: {{ $lfValue }}</code>
            @endforeach
            @if ($lfCheck['untrusted_proxy'])
                <br><strong>{{ larafire_t('A proxy forwards your requests but is not trusted: every visitor looks like :remote, and one auto-block would lock everyone out.', ['remote' => $lfCheck['remote']]) }}</strong>
            @endif
        </div>
    @else
        <div class="mb-3"></div>
    @endif

    <label class="form-label fw-semibold fs-sm" for="lf_retention">{{ larafire_t('Keep attack logs for (days)') }}</label>
    <input type="number" min="0" max="3650" name="log_retention_days" id="lf_retention" class="form-control form-control-sm" style="max-width:10rem" value="{{ old('log_retention_days', $retentionDays) }}">
    <div class="form-text">{{ larafire_t('0 keeps every log. Older entries are deleted each night by the scheduler (php artisan larafire:prune); incidents marked Investigating are kept.') }}</div>
</x-form-section>
