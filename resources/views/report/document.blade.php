@php
    $totals = $report['totals'] ?? [];
    $highlights = $report['highlights'] ?? [];
    $byLevel = $report['by_level'] ?? [];
    $appName = $appName ?? config('app.name');
    $forEmail = $forEmail ?? false;
    $forPrint = $forPrint ?? false;
    // Email passes "cid:larafire-logo" (embedded file); print and PDF use the PNG data URI.
    $logoSrc = $logoSrc ?? larafire_logo_png_src();
    $attacks = (int) ($totals['attacks'] ?? 0);
    $high = (int) ($totals['high'] ?? 0);
    $medium = (int) ($totals['medium'] ?? 0);
    $low = (int) ($totals['low'] ?? 0);
    $highShare = (int) ($totals['high_share'] ?? ($attacks > 0 ? round(($high / $attacks) * 100) : 0));
    $postureOk = ! empty($totals['waf_enabled']);
    $periodLabel = (($report['from'] ?? null)?->format('M j, Y') ?? '—')
        .' – '
        .(($report['to'] ?? null)?->format('M j, Y') ?? '—');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ larafire_t('Firewall Security Report — :app', ['app' => $appName]) }}</title>
    <style>
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            color: #0f172a;
            font-size: 11px;
            line-height: 1.4;
            margin: 0;
            padding: {{ $forEmail ? '0' : '18px' }};
            background: #fff;
        }
        .brand {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .brand td { padding: 0; vertical-align: middle; }
        .brand-tag {
            text-align: right;
            color: #64748b;
            font-size: 9px;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .banner {
            background: #0c4a6e;
            color: #fff;
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 14px;
        }
        .banner-kicker {
            font-size: 9px;
            letter-spacing: .08em;
            text-transform: uppercase;
            opacity: .85;
            margin-bottom: 4px;
        }
        .banner h1 {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
        }
        .banner-meta {
            margin-top: 6px;
            font-size: 10px;
            opacity: .9;
        }
        .status-pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            margin-left: 8px;
            vertical-align: middle;
        }
        .status-ok { background: #bbf7d0; color: #166534; }
        .status-critical { background: #fecaca; color: #991b1b; }
        .section-title {
            font-size: 12px;
            font-weight: 700;
            color: #0c4a6e;
            margin: 16px 0 8px;
            padding-bottom: 4px;
            border-bottom: 2px solid #e0f2fe;
        }
        .facts {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px;
            margin: 0 -6px 10px;
        }
        .fact {
            border: 1px solid #e2e8f0;
            border-left-width: 4px;
            border-radius: 6px;
            padding: 8px 10px;
            background: #fff;
            vertical-align: top;
        }
        .fact-ok { border-left-color: #16a34a; background: #f0fdf4; }
        .fact-warn { border-left-color: #d97706; background: #fffbeb; }
        .fact-critical { border-left-color: #dc2626; background: #fef2f2; }
        .fact-info { border-left-color: #0369a1; background: #f0f9ff; }
        .fact-label {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: #64748b;
            font-weight: 700;
            margin-bottom: 2px;
        }
        .fact-value {
            font-size: 13px;
            font-weight: 750;
            color: #0f172a;
            word-break: break-word;
        }
        .fact-detail { font-size: 9px; color: #64748b; margin-top: 2px; }
        .kpis {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px;
            margin: 0 -6px 8px;
        }
        .kpi {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 8px 8px 7px;
            text-align: center;
            background: #f8fafc;
        }
        .kpi-attacks { border-top: 3px solid #0369a1; }
        .kpi-high { border-top: 3px solid #dc2626; background: #fef2f2; }
        .kpi-blocked { border-top: 3px solid #d97706; background: #fffbeb; }
        .kpi-status { border-top: 3px solid {{ $postureOk ? '#16a34a' : '#dc2626' }}; background: {{ $postureOk ? '#f0fdf4' : '#fef2f2' }}; }
        .kpi .value { font-size: 17px; font-weight: 750; line-height: 1.1; }
        .kpi .label {
            margin-top: 3px;
            color: #64748b;
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: .05em;
            font-weight: 700;
        }
        .severity-bar {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 4px;
        }
        .severity-bar td { height: 10px; }
        .sev-high { background: #dc2626; }
        .sev-medium { background: #f59e0b; }
        .sev-low { background: #94a3b8; }
        .sev-empty { background: #e2e8f0; }
        .sev-legend {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }
        .sev-legend td { font-size: 9px; color: #475569; padding: 2px 0; }
        .dot {
            display: inline-block;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            margin-right: 4px;
            vertical-align: middle;
        }
        .callout {
            border: 1px solid #bae6fd;
            background: #f0f9ff;
            border-radius: 6px;
            padding: 8px 10px;
            margin-bottom: 10px;
            font-size: 10px;
            color: #0c4a6e;
        }
        .callout strong { color: #0f172a; }
        .two-col { width: 100%; border-collapse: separate; border-spacing: 8px; margin: 0 -8px; }
        .two-col > td { width: 50%; vertical-align: top; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td {
            border: 1px solid #e2e8f0;
            padding: 5px 7px;
            text-align: left;
            font-size: 10px;
        }
        table.data th {
            background: #0c4a6e;
            color: #fff;
            font-weight: 650;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: .03em;
        }
        table.data tr:nth-child(even) td { background: #f8fafc; }
        table.data td.num, table.data th.num { text-align: right; }
        table.data tr.hot td { background: #fef2f2; }
        .mono { font-family: DejaVu Sans Mono, Consolas, monospace; font-size: 9px; }
        .badge {
            display: inline-block;
            padding: 1px 6px;
            border-radius: 3px;
            font-size: 9px;
            font-weight: 700;
        }
        .badge-high { background: #fee2e2; color: #991b1b; }
        .badge-medium { background: #ffedd5; color: #9a3412; }
        .badge-low { background: #e2e8f0; color: #475569; }
        .footer {
            margin-top: 14px;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
            color: #94a3b8;
            font-size: 9px;
        }
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
            .banner { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            table.data th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .fact, .kpi, .callout, .badge, .sev-high, .sev-medium, .sev-low {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    @if ($forPrint)
        <div class="no-print" style="margin-bottom:12px;">
            <button type="button" onclick="window.print()" style="padding:7px 12px;border:0;border-radius:6px;background:#0369a1;color:#fff;font-weight:600;cursor:pointer;">{{ larafire_t('Print') }}</button>
            <a href="{{ route('admin.firewall.report.show', ['days' => $report['period_days'] ?? 7]) }}" style="margin-left:6px;padding:7px 12px;border:1px solid #cbd5e1;border-radius:6px;color:#334155;text-decoration:none;font-weight:600;">{{ larafire_t('Back to report') }}</a>
        </div>
        <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script>
    @endif

    @if ($logoSrc !== '')
        <table class="brand" role="presentation">
            <tr>
                <td><img src="{{ $logoSrc }}" alt="{{ larafire_t('LaraFire') }}" width="121" height="40" style="display:block;width:121px;height:40px;border:0;"></td>
                <td class="brand-tag">{{ larafire_t('Web Application Firewall') }}</td>
            </tr>
        </table>
    @endif

    <div class="banner">
        <div class="banner-kicker">{{ $appName }} · {{ larafire_t('Security operations') }}</div>
        <h1>
            {{ larafire_t('Firewall security report') }}
            <span class="status-pill {{ $postureOk ? 'status-ok' : 'status-critical' }}">
                {{ $postureOk ? larafire_t('Protected') : larafire_t('At risk') }}
            </span>
        </h1>
        <div class="banner-meta">
            {{ larafire_t('Reporting window: :window', ['window' => $periodLabel]) }}
            · {{ larafire_t('Generated :time', ['time' => ($report['generated_at'] ?? now())->format('M j, Y g:i A')]) }}
            · {{ larafire_t('Period :days days', ['days' => (int) ($report['period_days'] ?? 7)]) }}
        </div>
    </div>

    <div class="section-title">{{ larafire_t('Executive snapshot') }}</div>
    <table class="kpis" role="presentation">
        <tr>
            <td class="kpi kpi-attacks" width="25%">
                <div class="value">{{ number_format($attacks) }}</div>
                <div class="label">{{ larafire_t('Attacks blocked') }}</div>
            </td>
            <td class="kpi kpi-high" width="25%">
                <div class="value">{{ number_format($high) }}</div>
                <div class="label">{{ larafire_t('High severity') }}</div>
            </td>
            <td class="kpi kpi-blocked" width="25%">
                <div class="value">{{ number_format((int) ($totals['blacklist'] ?? 0)) }}</div>
                <div class="label">{{ larafire_t('Blocked IPs') }}</div>
            </td>
            <td class="kpi kpi-status" width="25%">
                <div class="value">{{ $postureOk ? 'On' : 'Off' }}</div>
                <div class="label">{{ larafire_t('WAF status') }}</div>
            </td>
        </tr>
    </table>

    @php
        $highPct = $attacks > 0 ? max(1, (int) round(($high / $attacks) * 100)) : 0;
        $medPct = $attacks > 0 ? max(0, (int) round(($medium / $attacks) * 100)) : 0;
        $lowPct = $attacks > 0 ? max(0, 100 - $highPct - $medPct) : 0;
        if ($attacks === 0) {
            $highPct = $medPct = 0;
            $lowPct = 100;
        }
    @endphp
    <table class="severity-bar" role="presentation">
        <tr>
            @if ($attacks === 0)
                <td class="sev-empty" width="100%"></td>
            @else
                @if ($high > 0)<td class="sev-high" width="{{ $highPct }}%"></td>@endif
                @if ($medium > 0)<td class="sev-medium" width="{{ $medPct }}%"></td>@endif
                @if ($low > 0)<td class="sev-low" width="{{ $lowPct }}%"></td>@endif
            @endif
        </tr>
    </table>
    <table class="sev-legend" role="presentation">
        <tr>
            <td width="33%"><span class="dot" style="background:#dc2626;"></span>{{ larafire_t('High :count (:percent%)', ['count' => number_format($high), 'percent' => $highShare]) }}</td>
            <td width="33%"><span class="dot" style="background:#f59e0b;"></span>{{ larafire_t('Medium :count', ['count' => number_format($medium)]) }}</td>
            <td width="34%"><span class="dot" style="background:#94a3b8;"></span>{{ larafire_t('Low :count', ['count' => number_format($low)]) }}</td>
        </tr>
    </table>

    <div class="section-title">{{ larafire_t('Highlighted facts') }}</div>
    <table class="facts" role="presentation">
        @foreach (array_chunk($highlights, 2) as $row)
            <tr>
                @foreach ($row as $fact)
                    <td class="fact fact-{{ $fact['tone'] ?? 'info' }}" width="50%">
                        <div class="fact-label">{{ $fact['label'] }}</div>
                        <div class="fact-value">{{ $fact['value'] }}</div>
                        <div class="fact-detail">{{ $fact['detail'] }}</div>
                    </td>
                @endforeach
                @if (count($row) === 1)
                    <td width="50%"></td>
                @endif
            </tr>
        @endforeach
    </table>

    <div class="callout">
        <strong>{{ larafire_t('Key takeaway:') }}</strong>
        @if ($attacks === 0)
            {{ larafire_t('No blocked attacks in this window. Keep detectors enabled and review schedule/alert settings.') }}
        @elseif ($highShare >= 40)
            {{ larafire_t('High-severity traffic is elevated at :percent%. Prioritize blocking the top source IP and reviewing SQLi/XSS rules.', ['percent' => $highShare]) }}
        @elseif (! empty($report['top_ips'][0]) && (int) $report['top_ips'][0]['hits'] >= 5)
            {!! larafire_t('Source :ip accounts for the highest volume — consider a quick blacklist if still active.', ['ip' => '<strong class="mono">'.e($report['top_ips'][0]['ip']).'</strong>']) !!}
        @else
            {!! larafire_t('Attack volume is moderate. Top detector: :detector with :count hits.', ['detector' => '<strong>'.e(larafire_t($report['by_middleware'][0]['label'] ?? 'n/a')).'</strong>', 'count' => number_format((int) ($report['by_middleware'][0]['hits'] ?? 0))]) !!}
        @endif
    </div>

    <table class="two-col" role="presentation">
        <tr>
            <td>
                <div class="section-title" style="margin-top:0;">{{ larafire_t('Top rules') }}</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ larafire_t('Rule') }}</th>
                            <th class="num">{{ larafire_t('Hits') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse (($report['by_middleware'] ?? []) as $index => $row)
                            <tr class="{{ $index === 0 ? 'hot' : '' }}">
                                <td>{{ $index + 1 }}</td>
                                <td>{{ $row['label'] ?? $row['middleware'] }}</td>
                                <td class="num"><strong>{{ number_format((int) ($row['hits'] ?? 0)) }}</strong></td>
                            </tr>
                        @empty
                            <tr><td colspan="3">{{ larafire_t('No rule activity.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
            <td>
                <div class="section-title" style="margin-top:0;">{{ larafire_t('Top attacking IPs') }}</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ larafire_t('IP') }}</th>
                            <th class="num">{{ larafire_t('Hits') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse (($report['top_ips'] ?? []) as $index => $row)
                            <tr class="{{ $index === 0 ? 'hot' : '' }}">
                                <td>{{ $index + 1 }}</td>
                                <td class="mono">{{ $row['ip'] }}</td>
                                <td class="num"><strong>{{ number_format((int) ($row['hits'] ?? 0)) }}</strong></td>
                            </tr>
                        @empty
                            <tr><td colspan="3">{{ larafire_t('No attacking IPs.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <div class="section-title">{{ larafire_t('Attacks by channel') }}</div>
    <table class="data">
        <thead>
            <tr>
                <th>{{ larafire_t('Channel') }}</th>
                <th class="num">{{ larafire_t('Hits') }}</th>
                <th class="num">{{ larafire_t('Share') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse (($report['by_channel'] ?? []) as $channel => $hits)
                @php $share = $attacks > 0 ? (int) round(((int) $hits / $attacks) * 100) : 0; @endphp
                <tr>
                    <td><strong>{{ strtoupper((string) $channel) }}</strong></td>
                    <td class="num">{{ number_format((int) $hits) }}</td>
                    <td class="num">{{ $share }}%</td>
                </tr>
            @empty
                <tr><td colspan="3">{{ larafire_t('No channel data.') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">{{ larafire_t('Recent attacks') }}</div>
    <table class="data">
        <thead>
            <tr>
                <th>{{ larafire_t('Time') }}</th>
                <th>{{ larafire_t('IP') }}</th>
                <th>{{ larafire_t('Channel') }}</th>
                <th>{{ larafire_t('Rule') }}</th>
                <th>{{ larafire_t('Level') }}</th>
                <th>{{ larafire_t('URL') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse (($report['recent'] ?? []) as $log)
                @php
                    $level = strtolower((string) ($log->level ?? 'medium'));
                    $badge = $level === 'high' ? 'badge-high' : ($level === 'low' ? 'badge-low' : 'badge-medium');
                    $ruleLabels = $ruleLabels ?? [];
                @endphp
                <tr class="{{ $level === 'high' ? 'hot' : '' }}">
                    <td>{{ $log->created_at?->format('M j, g:i A') }}</td>
                    <td class="mono">{{ $log->ip }}</td>
                    <td>{{ $log->channel ? strtoupper($log->channel) : '—' }}</td>
                    <td>{{ $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware) }}</td>
                    <td><span class="badge {{ $badge }}">{{ larafire_t(ucfirst($level)) }}</span></td>
                    <td>{{ \Illuminate\Support\Str::limit((string) $log->url, 42) }}</td>
                </tr>
            @empty
                <tr><td colspan="6">{{ larafire_t('No attacks logged for this period.') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        {{ larafire_t('Confidential — generated by :app Firewall.', ['app' => $appName]) }}
        @if (! $forEmail)
            {{ larafire_t('Do not distribute outside your security team without approval.') }}
        @endif
        Whitelisted IPs: {{ number_format((int) ($totals['whitelist'] ?? 0)) }}
        · Channels enabled: {{ (int) ($totals['channels_enabled'] ?? 0) }}/3
    </div>
</body>
</html>
