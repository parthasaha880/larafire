{{-- Executive style: a briefing for management. Navy hero with the risk level, four headline numbers,
     the attack trend as a bar chart, the top rules as bars, and a plain-language summary.
     Tables and inline styles only, so mail clients and mPDF draw it the same. --}}
@php
    $totals = $report['totals'] ?? [];
    $appName = $appName ?? config('app.name');
    $forPdf = $forPdf ?? false;
    $logoSrc = $logoSrc ?? '';
    $attacks = (int) ($totals['attacks'] ?? 0);
    $high = (int) ($totals['high'] ?? 0);
    $highShare = (int) ($totals['high_share'] ?? 0);
    $coverage = ! empty($totals['waf_enabled']) ? (int) round(((int) ($totals['channels_enabled'] ?? 0) / 3) * 100) : 0;
    $threat = $report['threat'] ?? ['level' => 'low', 'label' => larafire_t('Low')];
    $threatColor = ['critical' => '#dc2626', 'elevated' => '#ea580c', 'guarded' => '#ca8a04', 'low' => '#16a34a'][$threat['level']] ?? '#16a34a';
    $trend = $report['trend'] ?? [];
    $rules = array_slice($report['by_middleware'] ?? [], 0, 5);
    $ruleMax = max(1, (int) ($rules[0]['hits'] ?? 1));
    $ips = array_slice($report['top_ips'] ?? [], 0, 5);
    $period = (($report['from'] ?? null)?->format('M j, Y') ?? '—').' – '.(($report['to'] ?? null)?->format('M j, Y') ?? '—');
    $font = $forPdf ? 'DejaVu Sans, sans-serif' : "-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
    $card = 'background:#ffffff;border:1px solid #e5e9f2;border-radius:12px;';
    $h2 = 'margin:0 0 12px;font-size:13px;font-weight:700;color:#0b1f3a;letter-spacing:.02em;';
    $chartHeight = 90;
    $colWidth = $trend !== [] ? round(100 / count($trend), 2) : 100;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ larafire_t('Executive security report') }} — {{ $appName }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $forPdf ? '#ffffff' : '#eef2f7' }};font-family:{{ $font }};color:#1e293b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $forPdf ? '#ffffff' : '#eef2f7' }};">
<tr><td align="{{ $forPdf ? 'left' : 'center' }}" style="padding:{{ $forPdf ? '0' : '24px 12px' }};">
<table role="presentation" width="{{ $forPdf ? '100%' : '640' }}" cellpadding="0" cellspacing="0" style="width:100%;max-width:{{ $forPdf ? 'none' : '640px' }};">

    {{-- Logo --}}
    <tr><td style="padding:0 4px 12px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            <td>@if ($logoSrc !== '')<img src="{{ $logoSrc }}" alt="{{ larafire_t('LaraFire') }}" width="109" height="36" style="display:block;width:109px;height:36px;border:0;">@endif</td>
            <td align="right" style="font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:#64748b;">{{ larafire_t('Web Application Firewall') }}</td>
        </tr></table>
    </td></tr>

    {{-- Hero --}}
    <tr><td bgcolor="#0b1f3a" style="background:#0b1f3a;background-image:linear-gradient(135deg,#0b1f3a 0%,#1e3a8a 100%);border-radius:14px;padding:26px 26px 24px;color:#ffffff;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            <td valign="top">
                <div style="font-size:10px;letter-spacing:.14em;text-transform:uppercase;color:#93c5fd;font-weight:700;">{{ $appName }} · {{ larafire_t('Security operations') }}</div>
                <div style="font-size:24px;font-weight:800;line-height:1.2;margin:6px 0 8px;color:#ffffff;">{{ larafire_t('Executive security report') }}</div>
                <div style="font-size:12px;color:#cbd5e1;">{{ larafire_t('Reporting window: :window', ['window' => $period]) }}</div>
            </td>
            <td valign="top" align="right" width="130">
                <table role="presentation" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:10px;"><tr><td align="center" style="padding:10px 14px;">
                    <div style="font-size:9px;letter-spacing:.1em;text-transform:uppercase;color:#64748b;font-weight:700;">{{ larafire_t('Risk level') }}</div>
                    <div style="font-size:16px;font-weight:800;color:{{ $threatColor }};margin-top:2px;">{{ $threat['label'] }}</div>
                </td></tr></table>
            </td>
        </tr></table>
    </td></tr>

    <tr><td style="height:16px;line-height:16px;font-size:0;">&nbsp;</td></tr>

    {{-- Key highlights --}}
    <tr><td style="{{ $card }}padding:20px;">
        <div style="{{ $h2 }}">{{ larafire_t('Key highlights') }}</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            @foreach ([
                [number_format($attacks), larafire_t('Attacks blocked'), '#1d4ed8', '#eff6ff'],
                [number_format($high), larafire_t('High severity'), '#dc2626', '#fef2f2'],
                [number_format((int) ($totals['blacklist'] ?? 0)), larafire_t('Blocked IPs'), '#b45309', '#fffbeb'],
                [$coverage.'%', larafire_t('Protection'), '#15803d', '#f0fdf4'],
            ] as $i => [$value, $label, $color, $bg])
                @if ($i > 0)<td width="2%" style="width:2%;font-size:0;">&nbsp;</td>@endif
                <td width="23.5%" align="center" bgcolor="{{ $bg }}" style="background:{{ $bg }};border-radius:10px;padding:14px 6px;">
                    <div style="font-size:24px;font-weight:800;line-height:1.1;color:{{ $color }};">{{ $value }}</div>
                    <div style="font-size:10px;color:#475569;margin-top:4px;font-weight:600;">{{ $label }}</div>
                </td>
            @endforeach
        </tr></table>
    </td></tr>

    <tr><td style="height:16px;line-height:16px;font-size:0;">&nbsp;</td></tr>

    {{-- Threat trend --}}
    <tr><td style="{{ $card }}padding:20px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            <td style="{{ $h2 }}">{{ larafire_t('Threat trend') }}</td>
            <td align="right" style="font-size:10px;color:#64748b;padding-bottom:12px;">
                <span style="display:inline-block;width:8px;height:8px;border-radius:2px;background:#3b82f6;"></span> {{ larafire_t('Attacks') }}
                &nbsp; <span style="display:inline-block;width:8px;height:8px;border-radius:2px;background:#ef4444;"></span> {{ larafire_t('High') }}
            </td>
        </tr></table>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-bottom:1px solid #cbd5e1;"><tr>
            @foreach ($trend as $bar)
                @php
                    $h = (int) round($bar['pct'] / 100 * $chartHeight);
                    $hh = $bar['hits'] > 0 ? (int) round($h * $bar['high'] / $bar['hits']) : 0;
                @endphp
                <td width="{{ $colWidth }}%" valign="bottom" style="width:{{ $colWidth }}%;padding:0 {{ count($trend) > 10 ? 2 : 8 }}px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                        <tr><td valign="bottom" align="center" style="height:{{ $chartHeight - $h + 14 }}px;font-size:9px;color:#475569;font-weight:700;">{{ $bar['hits'] > 0 ? number_format($bar['hits']) : '' }}</td></tr>
                        @if ($h - $hh > 0)<tr><td style="height:{{ $h - $hh }}px;background:#3b82f6;border-radius:3px 3px 0 0;font-size:1px;line-height:1px;">&nbsp;</td></tr>@endif
                        @if ($hh > 0)<tr><td style="height:{{ $hh }}px;background:#ef4444;{{ $h - $hh > 0 ? '' : 'border-radius:3px 3px 0 0;' }}font-size:1px;line-height:1px;">&nbsp;</td></tr>@endif
                        @if ($h === 0)<tr><td style="height:2px;background:#e2e8f0;font-size:1px;line-height:1px;">&nbsp;</td></tr>@endif
                    </table>
                </td>
            @endforeach
        </tr></table>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            @foreach ($trend as $bar)
                <td width="{{ $colWidth }}%" align="center" style="width:{{ $colWidth }}%;font-size:8px;color:#94a3b8;padding-top:4px;">{{ $bar['label'] }}</td>
            @endforeach
        </tr></table>
    </td></tr>

    <tr><td style="height:16px;line-height:16px;font-size:0;">&nbsp;</td></tr>

    {{-- Top rules + top IPs --}}
    <tr><td style="{{ $card }}padding:20px;">
        <div style="{{ $h2 }}">{{ larafire_t('Top rules') }}</div>
        @forelse ($rules as $row)
            @php $w = max(3, (int) round(((int) $row['hits'] / $ruleMax) * 100)); @endphp
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:9px;"><tr>
                <td style="font-size:12px;color:#1e293b;padding-bottom:4px;">{{ $row['label'] ?? $row['middleware'] }}</td>
                <td align="right" style="font-size:12px;font-weight:800;color:#0b1f3a;padding-bottom:4px;">{{ number_format((int) $row['hits']) }}</td>
            </tr><tr><td colspan="2">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e8edf5;border-radius:4px;"><tr>
                    <td width="{{ $w }}%" style="height:6px;background:#2563eb;border-radius:4px;font-size:0;line-height:0;">&nbsp;</td>
                    @if ($w < 100)<td style="font-size:0;line-height:0;">&nbsp;</td>@endif
                </tr></table>
            </td></tr></table>
        @empty
            <div style="font-size:12px;color:#64748b;">{{ larafire_t('No rule activity.') }}</div>
        @endforelse

        <div style="{{ $h2 }}margin-top:18px;">{{ larafire_t('Top attacking IPs') }}</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            @forelse ($ips as $row)
                <tr>
                    <td style="padding:7px 0;border-top:1px solid #eef2f7;font-family:Consolas,'DejaVu Sans Mono',monospace;font-size:12px;color:#1e293b;">{{ $row['ip'] }}</td>
                    <td align="right" style="padding:7px 0;border-top:1px solid #eef2f7;font-size:12px;color:#475569;">{{ larafire_t(':count hits', ['count' => number_format((int) $row['hits'])]) }}</td>
                </tr>
            @empty
                <tr><td style="font-size:12px;color:#64748b;">{{ larafire_t('No attacking IPs.') }}</td></tr>
            @endforelse
        </table>
    </td></tr>

    <tr><td style="height:16px;line-height:16px;font-size:0;">&nbsp;</td></tr>

    {{-- Summary --}}
    <tr><td bgcolor="#f8fafc" style="background:#f8fafc;border:1px solid #e5e9f2;border-left:4px solid #1e3a8a;border-radius:12px;padding:16px 18px;font-size:12px;line-height:1.6;color:#334155;">
        <div style="font-size:13px;font-weight:700;color:#0b1f3a;margin-bottom:4px;">{{ larafire_t('Executive summary') }}</div>
        @if ($attacks === 0)
            {{ larafire_t('No blocked attacks in this window. Keep detectors enabled and review schedule/alert settings.') }}
        @elseif ($highShare >= 40)
            {{ larafire_t('High-severity traffic is elevated at :percent%. Prioritize blocking the top source IP and reviewing SQLi/XSS rules.', ['percent' => $highShare]) }}
        @elseif (! empty($ips[0]) && (int) $ips[0]['hits'] >= 5)
            {!! larafire_t('Source :ip accounts for the highest volume — consider a quick blacklist if still active.', ['ip' => '<strong>'.e($ips[0]['ip']).'</strong>']) !!}
        @else
            {!! larafire_t('Attack volume is moderate. Top detector: :detector with :count hits.', ['detector' => '<strong>'.e($rules[0]['label'] ?? 'n/a').'</strong>', 'count' => number_format((int) ($rules[0]['hits'] ?? 0))]) !!}
        @endif
    </td></tr>

    <tr><td style="padding:16px 4px 0;font-size:10px;color:#94a3b8;text-align:center;">
        {{ larafire_t('Confidential — generated by :app Firewall.', ['app' => $appName]) }}
        {{ larafire_t('Generated :time', ['time' => ($report['generated_at'] ?? now())->format('M j, Y g:i A')]) }}
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
