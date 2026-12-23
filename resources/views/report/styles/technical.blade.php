{{-- Detailed (technical) style: every number the report has, in dense tables. Traffic totals,
     severity, rule triggers with their ids, channels, IPs with first/last seen, targeted URLs,
     a daily breakdown and the recent log. Tables and inline styles only. --}}
@php
    $totals = $report['totals'] ?? [];
    $appName = $appName ?? config('app.name');
    $forPdf = $forPdf ?? false;
    $logoSrc = $logoSrc ?? '';
    $ruleLabels = $ruleLabels ?? [];
    $attacks = (int) ($totals['attacks'] ?? 0);
    $traffic = $report['traffic'] ?? ['tracking' => false];
    $byLevel = $report['by_level'] ?? [];
    $byDay = array_slice($report['by_day'] ?? [], -31);
    $period = (($report['from'] ?? null)?->format('M j, Y') ?? '—').' – '.(($report['to'] ?? null)?->format('M j, Y') ?? '—');
    $font = $forPdf ? 'DejaVu Sans, sans-serif' : "-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
    $mono = "Consolas,'DejaVu Sans Mono',monospace";
    $accent = '#6d28d9';
    $h2 = "margin:22px 0 8px;font-size:12px;font-weight:800;color:{$accent};text-transform:uppercase;letter-spacing:.08em;";
    $th = 'padding:6px 8px;background:#f5f3ff;color:#4c1d95;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;border-bottom:2px solid #ddd6fe;text-align:left;';
    $thr = $th.'text-align:right;';
    $td = 'padding:6px 8px;font-size:11px;border-bottom:1px solid #f1f0f7;color:#1f2937;';
    $tdr = $td."text-align:right;font-family:{$mono};";
    $pct = fn (int $n): string => $attacks > 0 ? number_format($n / $attacks * 100, 1).'%' : '0.0%';
    $bar = fn (int $n, string $color): string => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ede9fe;border-radius:3px;"><tr><td width="'.max(1, $attacks > 0 ? (int) round($n / $attacks * 100) : 0).'%" style="height:5px;background:'.$color.';border-radius:3px;font-size:1px;line-height:1px;">&nbsp;</td><td style="font-size:1px;line-height:1px;">&nbsp;</td></tr></table>';
    $table = 'width:100%;border:1px solid #ede9fe;border-radius:8px;';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ larafire_t('Detailed WAF report') }} — {{ $appName }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $forPdf ? '#ffffff' : '#f6f5fb' }};font-family:{{ $font }};color:#1f2937;">
{{-- In a PDF the sections stay top-level, so mPDF can break pages between them. --}}
@unless ($forPdf)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f5fb;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="680" cellpadding="0" cellspacing="0" style="width:100%;max-width:680px;background:#ffffff;border:1px solid #e9e5f5;border-radius:10px;">
<tr><td align="left" style="padding:22px 24px;">
@endunless

    {{-- Header --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
        <td valign="top">
            @if ($logoSrc !== '')<img src="{{ $logoSrc }}" alt="{{ larafire_t('LaraFire') }}" width="97" height="32" style="display:block;width:97px;height:32px;border:0;margin-bottom:12px;">@endif
            <div style="border-left:4px solid {{ $accent }};padding-left:10px;">
                <div style="font-size:22px;font-weight:800;color:#1e1b4b;line-height:1.2;">{{ larafire_t('Detailed WAF report') }}</div>
                <div style="font-size:11px;color:#6b7280;margin-top:3px;">{{ $appName }} · {{ $period }}</div>
            </div>
        </td>
        <td valign="top" align="right" style="font-family:{{ $mono }};font-size:10px;color:#6b7280;line-height:1.7;">
            {{ larafire_t('Generated :time', ['time' => ($report['generated_at'] ?? now())->format('Y-m-d H:i')]) }}<br>
            {{ larafire_t('Period :days days', ['days' => (int) ($report['period_days'] ?? 7)]) }}<br>
            {{ larafire_t('WAF status') }}: <strong style="color:{{ ! empty($totals['waf_enabled']) ? '#15803d' : '#b91c1c' }};">{{ ! empty($totals['waf_enabled']) ? 'ON' : 'OFF' }}</strong><br>
            {{ larafire_t('Channels') }}: {{ (int) ($totals['channels_enabled'] ?? 0) }}/3
        </td>
    </tr></table>

    {{-- Traffic overview --}}
    <div style="{{ $h2 }}">{{ larafire_t('Traffic overview') }}</div>
    @if (! empty($traffic['tracking']))
        <table role="presentation" cellpadding="0" cellspacing="0" style="{{ $table }}">
            <tr><td style="{{ $td }}">{{ larafire_t('Total requests') }}</td><td style="{{ $tdr }}font-weight:700;">{{ number_format((int) $traffic['requests']) }}</td><td style="{{ $tdr }}color:#9ca3af;">100%</td></tr>
            <tr><td style="{{ $td }}">{{ larafire_t('Blocked requests') }}</td><td style="{{ $tdr }}font-weight:700;color:#b91c1c;">{{ number_format((int) $traffic['blocked']) }}</td><td style="{{ $tdr }}color:#9ca3af;">{{ number_format((float) $traffic['blocked_pct'], 2) }}%</td></tr>
            <tr><td style="{{ $td }}border-bottom:0;">{{ larafire_t('Allowed requests') }}</td><td style="{{ $tdr }}font-weight:700;color:#15803d;border-bottom:0;">{{ number_format((int) $traffic['allowed']) }}</td><td style="{{ $tdr }}color:#9ca3af;border-bottom:0;">{{ number_format(100 - (float) $traffic['blocked_pct'], 2) }}%</td></tr>
        </table>
        @if (! empty($traffic['partial']))
            <div style="font-size:10px;color:#9ca3af;margin-top:4px;">{{ larafire_t('Traffic counts cover the last :days days.', ['days' => (int) $traffic['days']]) }}</div>
        @endif
    @else
        <div style="font-size:11px;color:#6b7280;background:#f9fafb;border:1px dashed #e5e7eb;border-radius:8px;padding:10px 12px;">{{ larafire_t('Traffic counting is off, so request totals are not available.') }}</div>
    @endif

    {{-- Severity --}}
    <div style="{{ $h2 }}">{{ larafire_t('Severity') }}</div>
    <table role="presentation" cellpadding="0" cellspacing="0" style="{{ $table }}">
        <tr><td style="{{ $th }}">{{ larafire_t('Level') }}</td><td style="{{ $thr }}">{{ larafire_t('Hits') }}</td><td style="{{ $thr }}">{{ larafire_t('Share') }}</td><td style="{{ $th }}" width="40%">&nbsp;</td></tr>
        @foreach (['high' => '#dc2626', 'medium' => '#f59e0b', 'low' => '#94a3b8'] as $level => $color)
            @php $n = (int) ($byLevel[$level] ?? 0); @endphp
            <tr>
                <td style="{{ $td }}"><span style="display:inline-block;width:8px;height:8px;border-radius:4px;background:{{ $color }};"></span> {{ larafire_t(ucfirst($level)) }}</td>
                <td style="{{ $tdr }}">{{ number_format($n) }}</td>
                <td style="{{ $tdr }}">{{ $pct($n) }}</td>
                <td style="{{ $td }}">{!! $bar($n, $color) !!}</td>
            </tr>
        @endforeach
    </table>

    {{-- Rule triggers --}}
    <div style="{{ $h2 }}">{{ larafire_t('Rule triggers') }}</div>
    <table role="presentation" cellpadding="0" cellspacing="0" style="{{ $table }}">
        <tr><td style="{{ $th }}">{{ larafire_t('Rule') }}</td><td style="{{ $th }}">ID</td><td style="{{ $thr }}">{{ larafire_t('Hits') }}</td><td style="{{ $thr }}">{{ larafire_t('Share') }}</td><td style="{{ $th }}" width="22%">&nbsp;</td></tr>
        @forelse (($report['by_middleware'] ?? []) as $row)
            <tr>
                <td style="{{ $td }}">{{ $row['label'] ?? $row['middleware'] }}</td>
                <td style="{{ $td }}font-family:{{ $mono }};color:{{ $accent }};font-size:10px;">{{ $row['middleware'] }}</td>
                <td style="{{ $tdr }}font-weight:700;">{{ number_format((int) $row['hits']) }}</td>
                <td style="{{ $tdr }}">{{ $pct((int) $row['hits']) }}</td>
                <td style="{{ $td }}">{!! $bar((int) $row['hits'], $accent) !!}</td>
            </tr>
        @empty
            <tr><td colspan="5" style="{{ $td }}color:#6b7280;">{{ larafire_t('No rule activity.') }}</td></tr>
        @endforelse
    </table>

    {{-- Channels --}}
    <div style="{{ $h2 }}">{{ larafire_t('Attacks by channel') }}</div>
    <table role="presentation" cellpadding="0" cellspacing="0" style="{{ $table }}">
        <tr><td style="{{ $th }}">{{ larafire_t('Channel') }}</td><td style="{{ $thr }}">{{ larafire_t('Hits') }}</td><td style="{{ $thr }}">{{ larafire_t('Share') }}</td></tr>
        @forelse (($report['by_channel'] ?? []) as $channel => $hits)
            <tr><td style="{{ $td }}font-family:{{ $mono }};">{{ strtoupper((string) $channel) }}</td><td style="{{ $tdr }}">{{ number_format((int) $hits) }}</td><td style="{{ $tdr }}">{{ $pct((int) $hits) }}</td></tr>
        @empty
            <tr><td colspan="3" style="{{ $td }}color:#6b7280;">{{ larafire_t('No channel data.') }}</td></tr>
        @endforelse
    </table>

    {{-- IPs --}}
    <div style="{{ $h2 }}">{{ larafire_t('Top attacking IPs') }}</div>
    <table role="presentation" cellpadding="0" cellspacing="0" style="{{ $table }}">
        <tr><td style="{{ $th }}">{{ larafire_t('IP') }}</td><td style="{{ $thr }}">{{ larafire_t('Hits') }}</td><td style="{{ $th }}">{{ larafire_t('First seen') }}</td><td style="{{ $th }}">{{ larafire_t('Last seen') }}</td><td style="{{ $th }}">{{ larafire_t('Status') }}</td></tr>
        @forelse (($report['top_ips'] ?? []) as $row)
            <tr>
                <td style="{{ $td }}font-family:{{ $mono }};">{{ $row['ip'] }}</td>
                <td style="{{ $tdr }}font-weight:700;">{{ number_format((int) $row['hits']) }}</td>
                <td style="{{ $td }}font-family:{{ $mono }};font-size:10px;color:#6b7280;">{{ ($row['first_seen'] ?? null)?->format('m-d H:i') ?? '—' }}</td>
                <td style="{{ $td }}font-family:{{ $mono }};font-size:10px;color:#6b7280;">{{ ($row['last_seen'] ?? null)?->format('m-d H:i') ?? '—' }}</td>
                <td style="{{ $td }}font-size:10px;font-weight:700;color:{{ ! empty($row['blocked']) ? '#15803d' : '#9ca3af' }};">{{ ! empty($row['blocked']) ? larafire_t('Blocked') : larafire_t('Not blocked') }}</td>
            </tr>
        @empty
            <tr><td colspan="5" style="{{ $td }}color:#6b7280;">{{ larafire_t('No attacking IPs.') }}</td></tr>
        @endforelse
    </table>

    {{-- URLs --}}
    <div style="{{ $h2 }}">{{ larafire_t('Most targeted URLs') }}</div>
    <table role="presentation" cellpadding="0" cellspacing="0" style="{{ $table }}">
        <tr><td style="{{ $th }}">{{ larafire_t('URL') }}</td><td style="{{ $thr }}">{{ larafire_t('Hits') }}</td></tr>
        @forelse (($report['top_urls'] ?? []) as $row)
            <tr><td style="{{ $td }}font-family:{{ $mono }};font-size:10px;word-break:break-all;">{{ \Illuminate\Support\Str::limit($row['url'], 80) }}</td><td style="{{ $tdr }}">{{ number_format((int) $row['hits']) }}</td></tr>
        @empty
            <tr><td colspan="2" style="{{ $td }}color:#6b7280;">{{ larafire_t('No attacks logged for this period.') }}</td></tr>
        @endforelse
    </table>

    {{-- Daily --}}
    <div style="{{ $h2 }}">{{ larafire_t('Daily breakdown') }}</div>
    <table role="presentation" cellpadding="0" cellspacing="0" style="{{ $table }}">
        <tr><td style="{{ $th }}">{{ larafire_t('Date') }}</td><td style="{{ $thr }}">{{ larafire_t('Attacks') }}</td><td style="{{ $thr }}">{{ larafire_t('High') }}</td><td style="{{ $thr }}">{{ larafire_t('Medium') }}</td><td style="{{ $thr }}">{{ larafire_t('Low') }}</td></tr>
        @foreach ($byDay as $day)
            <tr>
                <td style="{{ $td }}font-family:{{ $mono }};">{{ $day['date'] }}</td>
                <td style="{{ $tdr }}font-weight:700;">{{ number_format($day['hits']) }}</td>
                <td style="{{ $tdr }}color:{{ $day['high'] > 0 ? '#b91c1c' : '#9ca3af' }};">{{ number_format($day['high']) }}</td>
                <td style="{{ $tdr }}">{{ number_format($day['medium']) }}</td>
                <td style="{{ $tdr }}">{{ number_format($day['low']) }}</td>
            </tr>
        @endforeach
    </table>

    {{-- Recent log --}}
    <div style="{{ $h2 }}">{{ larafire_t('Recent attacks') }}</div>
    <table role="presentation" cellpadding="0" cellspacing="0" style="{{ $table }}">
        <tr><td style="{{ $th }}">{{ larafire_t('Time') }}</td><td style="{{ $th }}">{{ larafire_t('IP') }}</td><td style="{{ $th }}">{{ larafire_t('Method') }}</td><td style="{{ $th }}">{{ larafire_t('Rule') }}</td><td style="{{ $th }}">{{ larafire_t('Level') }}</td><td style="{{ $th }}">{{ larafire_t('URL') }}</td></tr>
        @forelse (($report['recent'] ?? []) as $log)
            @php $level = strtolower((string) ($log->level ?? 'medium')); @endphp
            <tr>
                <td style="{{ $td }}font-family:{{ $mono }};font-size:10px;white-space:nowrap;">{{ $log->created_at?->format('m-d H:i') }}</td>
                <td style="{{ $td }}font-family:{{ $mono }};font-size:10px;">{{ $log->ip }}</td>
                <td style="{{ $td }}font-family:{{ $mono }};font-size:10px;">{{ strtoupper((string) ($log->method ?: '—')) }}</td>
                <td style="{{ $td }}font-size:10px;">{{ $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware) }}</td>
                <td style="{{ $td }}font-size:10px;font-weight:700;color:{{ $level === 'high' ? '#b91c1c' : ($level === 'low' ? '#6b7280' : '#c2410c') }};">{{ larafire_t(ucfirst($level)) }}</td>
                <td style="{{ $td }}font-family:{{ $mono }};font-size:9px;word-break:break-all;">{{ \Illuminate\Support\Str::limit((string) $log->url, 48) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" style="{{ $td }}color:#6b7280;">{{ larafire_t('No attacks logged for this period.') }}</td></tr>
        @endforelse
    </table>

    <div style="margin-top:18px;padding-top:10px;border-top:1px solid #ede9fe;font-size:10px;color:#9ca3af;">
        {{ larafire_t('Confidential — generated by :app Firewall.', ['app' => $appName]) }}
        · {{ larafire_t('Whitelisted IPs') }}: {{ number_format((int) ($totals['whitelist'] ?? 0)) }}
    </div>
@unless ($forPdf)
</td></tr>
</table>
</td></tr>
</table>
@endunless
</body>
</html>
