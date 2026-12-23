{{-- Risky IPs (reputation) and attack campaigns (same attack from many IPs). Shared by the dashboard and the Protection page. --}}
<div class="{{ larafire_grid() }}">
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card border-0 shadow-sm h-100 mb-4">
            <div class="card-header bg-transparent d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-gauge" size="sm" tone="danger" />
                <h2 class="card-title h6 mb-0">{{ larafire_t('Riskiest IPs') }}</h2>
            </div>
            <div class="card-body pt-2">
                @if ($riskyIps === [])
                    <p class="text-muted fs-sm mb-0">{{ larafire_t('No IP has a risk score right now.') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr class="fs-xs text-muted">
                                    <th>{{ larafire_t('IP') }}</th>
                                    <th class="text-end">{{ larafire_t('Score') }}</th>
                                    <th class="text-end">{{ larafire_t('Attacks') }}</th>
                                    <th>{{ larafire_t('Stages') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($riskyIps as $row)
                                    <tr class="fs-sm">
                                        <td class="font-monospace">
                                            <a href="{{ route('admin.firewall.logs.index', ['ip' => $row['ip']]) }}">{{ $row['ip'] }}</a>
                                            @if ($row['banned'])
                                                <span class="badge bg-danger-subtle text-danger ms-1">{{ larafire_t('Banned') }}</span>
                                            @endif
                                        </td>
                                        <td class="text-end fw-semibold">{{ number_format($row['score'], 0) }}</td>
                                        <td class="text-end">{{ $row['attacks'] }}</td>
                                        <td class="fs-xs text-muted">{{ implode(', ', $row['stages']) ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="{{ larafire_col(12, 6) }}">
        <div class="card border-0 shadow-sm h-100 mb-4">
            <div class="card-header bg-transparent d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-users-three" size="sm" tone="warning" />
                <h2 class="card-title h6 mb-0">{{ larafire_t('Attack campaigns (24 hours)') }}</h2>
            </div>
            <div class="card-body pt-2">
                @if ($campaigns === [])
                    <p class="text-muted fs-sm mb-0">{{ larafire_t('No attack came from several IPs at once.') }}</p>
                @else
                    <div class="d-flex flex-column gap-2">
                        @foreach ($campaigns as $campaign)
                            <div class="border rounded p-2 fs-sm">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="fw-semibold">{{ larafire_t(':ips IPs · :hits attacks', ['ips' => $campaign['ips'], 'hits' => $campaign['hits']]) }}</span>
                                    <span class="fs-xs text-muted">{{ implode(', ', array_map(fn ($rule) => $ruleLabels[$rule] ?? strtoupper($rule), $campaign['rules'])) }}</span>
                                    @if ($canBlock ?? false)
                                        <form method="POST" action="{{ route('admin.firewall.campaigns.block') }}" class="ms-auto"
                                            data-lf-confirm="{{ larafire_t('Block these :count IPs for 24 hours?', ['count' => $campaign['ips']]) }}"
                                            data-lf-confirm-title="{{ larafire_t('Block campaign') }}" data-lf-confirm-ok="{{ larafire_t('Block') }}"
                                            data-lf-confirm-tone="danger" data-lf-confirm-icon="ph-prohibit">
                                            @csrf
                                            <input type="hidden" name="fingerprint" value="{{ $campaign['fingerprint'] }}">
                                            <input type="hidden" name="hours" value="24">
                                            <button type="submit" class="btn btn-sm btn-outline-danger py-0">{{ larafire_t('Block all') }}</button>
                                        </form>
                                    @endif
                                </div>
                                @if ($campaign['sample_url'])
                                    <div class="fs-xs text-muted text-truncate font-monospace" title="{{ $campaign['sample_url'] }}">{{ $campaign['sample_url'] }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
