{{-- Incident style: what needs attention now. Red alert header, the threat level, the high-severity
     attacks one by one, attacking IPs with whether they are blocked yet, and what to do next.
     Tables and inline styles only, so mail clients and mPDF draw it the same. --}}
@php
    $totals = $report['totals'] ?? [];
    $appName = $appName ?? config('app.name');
    $forPdf = $forPdf ?? false;
    $logoSrc = $logoSrc ?? '';
    $ruleLabels = $ruleLabels ?? [];
    $attacks = (int) ($totals['attacks'] ?? 0);
    $high = (int) ($totals['high'] ?? 0);
    $threat = $report['threat'] ?? ['level' => 'low', 'label' => larafire_t('Low')];
    $tone = [
        'critical' => ['#b91c1c', '#fef2f2', '#fecaca'],
        'elevated' => ['#c2410c', '#fff7ed', '#fed7aa'],
        'guarded' => ['#a16207', '#fefce8', '#fde68a'],
        'low' => ['#15803d', '#f0fdf4', '#bbf7d0'],
    ][$threat['level']] ?? ['#15803d', '#f0fdf4', '#bbf7d0'];
    $highRecent = collect($report['high_recent'] ?? [])->take(6);
    $ips = array_slice($report['top_ips'] ?? [], 0, 8);
    $unblocked = array_values(array_filter($ips, fn (array $ip): bool => empty($ip['blocked']) && (int) $ip['hits'] >= 5));
    $period = (($report['from'] ?? null)?->format('M j, Y') ?? '—').' – '.(($report['to'] ?? null)?->format('M j, Y') ?? '—');
    $font = $forPdf ? 'DejaVu Sans, sans-serif' : "-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
    $mono = "Consolas,'DejaVu Sans Mono',monospace";
    $card = 'background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;';
    $h2 = 'margin:0 0 12px;font-size:13px;font-weight:800;color:#7f1d1d;text-transform:uppercase;letter-spacing:.06em;';
    $logsUrl = \Illuminate\Support\Facades\Route::has('admin.firewall.logs.index') ? route('admin.firewall.logs.index', ['level' => 'high']) : null;

    $actions = [];
    if (empty($totals['waf_enabled'])) {
        $actions[] = larafire_t('Turn the firewall back on: it is disabled.');
    }
    if ($unblocked !== []) {
        $actions[] = larafire_t('Block :count source IPs that keep attacking and are not blocked yet.', ['count' => count($unblocked)]);
    }
    if ($high > 0) {
        $actions[] = larafire_t('Review the high-severity attacks above and the rules that caught them.');
    }
    if ((int) ($totals['channels_enabled'] ?? 0) < 3) {
        $actions[] = larafire_t('Turn on protection for every channel.');
    }
    if ($actions === []) {
        $actions[] = larafire_t('No action needed. Keep detectors enabled.');
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ larafire_t('Security incident report') }} — {{ $appName }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $forPdf ? '#ffffff' : '#f1f5f9' }};font-family:{{ $font }};color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $forPdf ? '#ffffff' : '#f1f5f9' }};">
<tr><td align="{{ $forPdf ? 'left' : 'center' }}" style="padding:{{ $forPdf ? '0' : '24px 12px' }};">
<table role="presentation" width="{{ $forPdf ? '100%' : '640' }}" cellpadding="0" cellspacing="0" style="width:100%;max-width:{{ $forPdf ? 'none' : '640px' }};background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;">

    {{-- Logo bar --}}
    <tr><td style="padding:14px 20px;border-bottom:1px solid #f1f5f9;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            <td>@if ($logoSrc !== '')<img src="{{ $logoSrc }}" alt="{{ larafire_t('LaraFire') }}" width="97" height="32" style="display:block;width:97px;height:32px;border:0;">@endif</td>
            <td align="right" style="font-size:11px;color:#64748b;">{{ $appName }}</td>
        </tr></table>
    </td></tr>

    {{-- Alert header --}}
    <tr><td bgcolor="#991b1b" style="background:#991b1b;background-image:linear-gradient(90deg,#7f1d1d 0%,#dc2626 100%);padding:20px;color:#ffffff;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            <td width="46" valign="middle">
                <table role="presentation" cellpadding="0" cellspacing="0"><tr><td align="center" valign="middle" width="38" height="38" style="width:38px;height:38px;background:#ffffff;border-radius:19px;color:#dc2626;font-size:20px;font-weight:800;line-height:38px;">!</td></tr></table>
            </td>
            <td valign="middle">
                <div style="font-size:21px;font-weight:800;line-height:1.2;color:#ffffff;">{{ larafire_t('Security incident report') }}</div>
                <div style="font-size:12px;color:#fecaca;margin-top:3px;">{{ $period }}</div>
            </td>
        </tr></table>
    </td></tr>

    {{-- Threat level --}}
    <tr><td bgcolor="{{ $tone[1] }}" style="background:{{ $tone[1] }};border-bottom:1px solid {{ $tone[2] }};padding:12px 20px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            <td style="font-size:13px;font-weight:800;color:{{ $tone[0] }};">
                <span style="display:inline-block;width:10px;height:10px;border-radius:5px;background:{{ $tone[0] }};"></span>
                &nbsp;{{ larafire_t('Threat level: :level', ['level' => $threat['label']]) }}
            </td>
            <td align="right" style="font-size:11px;color:#475569;">{{ larafire_t('Generated :time', ['time' => ($report['generated_at'] ?? now())->format('M j, Y g:i A')]) }}</td>
        </tr></table>
    </td></tr>

    <tr><td style="padding:20px;">

        {{-- Incident summary --}}
        <div style="{{ $h2 }}">{{ larafire_t('Incident summary') }}</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            @foreach ([
                [number_format($attacks), larafire_t('Total attacks'), '#0f172a', '#e2e8f0'],
                [number_format($high), larafire_t('High severity'), '#dc2626', '#fecaca'],
                [number_format((int) ($totals['medium'] ?? 0)), larafire_t('Medium'), '#c2410c', '#fed7aa'],
                [number_format((int) ($totals['blacklist'] ?? 0)), larafire_t('Blocked IPs'), '#0f172a', '#e2e8f0'],
            ] as $i => [$value, $label, $color, $border])
                @if ($i > 0)<td width="2%" style="width:2%;font-size:0;">&nbsp;</td>@endif
                <td width="23.5%" align="center" style="border:1px solid {{ $border }};border-top:4px solid {{ $color }};border-radius:8px;padding:12px 4px;">
                    <div style="font-size:22px;font-weight:800;line-height:1.1;color:{{ $color }};">{{ $value }}</div>
                    <div style="font-size:10px;color:#64748b;margin-top:4px;font-weight:600;">{{ $label }}</div>
                </td>
            @endforeach
        </tr></table>

        {{-- High-risk activity --}}
        <div style="{{ $h2 }}margin-top:22px;">{{ larafire_t('Recent high-risk activity') }}</div>
        @if ($highRecent->isEmpty())
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                <td bgcolor="#f0fdf4" style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:12px 14px;font-size:12px;color:#166534;font-weight:600;">
                    &#10003;&nbsp; {{ larafire_t('No high-severity attacks detected.') }}
                </td>
            </tr></table>
        @else
            @foreach ($highRecent as $log)
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:8px;"><tr>
                    <td bgcolor="#fff5f5" style="background:#fff5f5;border:1px solid #fecaca;border-left:4px solid #dc2626;border-radius:8px;padding:10px 12px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                            <td style="font-size:12px;font-weight:700;color:#7f1d1d;">{{ $ruleLabels[$log->middleware] ?? strtoupper((string) $log->middleware) }}</td>
                            <td align="right" style="font-size:11px;color:#64748b;">{{ $log->created_at?->format('M j, g:i A') }}</td>
                        </tr><tr>
                            <td colspan="2" style="font-size:11px;color:#475569;padding-top:3px;">
                                <span style="font-family:{{ $mono }};color:#0f172a;">{{ $log->ip }}</span>
                                @if ($log->channel) · {{ strtoupper($log->channel) }} @endif
                                @if ($log->method) · {{ strtoupper((string) $log->method) }} @endif
                                · {{ \Illuminate\Support\Str::limit((string) $log->url, 60) }}
                            </td>
                        </tr></table>
                    </td>
                </tr></table>
            @endforeach
        @endif

        {{-- Attacking IPs --}}
        <div style="{{ $h2 }}margin-top:22px;">{{ larafire_t('Top attacking IPs') }}</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="{{ $card }}">
            <tr>
                <td style="padding:8px 12px;font-size:10px;font-weight:700;color:#64748b;text-transform:uppercase;border-bottom:1px solid #e2e8f0;">{{ larafire_t('IP') }}</td>
                <td align="right" style="padding:8px 12px;font-size:10px;font-weight:700;color:#64748b;text-transform:uppercase;border-bottom:1px solid #e2e8f0;">{{ larafire_t('Hits') }}</td>
                <td style="padding:8px 12px;font-size:10px;font-weight:700;color:#64748b;text-transform:uppercase;border-bottom:1px solid #e2e8f0;">{{ larafire_t('Last seen') }}</td>
                <td align="right" style="padding:8px 12px;font-size:10px;font-weight:700;color:#64748b;text-transform:uppercase;border-bottom:1px solid #e2e8f0;">{{ larafire_t('Status') }}</td>
            </tr>
            @forelse ($ips as $row)
                <tr>
                    <td style="padding:8px 12px;font-family:{{ $mono }};font-size:12px;border-bottom:1px solid #f1f5f9;">{{ $row['ip'] }}</td>
                    <td align="right" style="padding:8px 12px;font-size:12px;font-weight:800;border-bottom:1px solid #f1f5f9;">{{ number_format((int) $row['hits']) }}</td>
                    <td style="padding:8px 12px;font-size:11px;color:#64748b;border-bottom:1px solid #f1f5f9;">{{ ($row['last_seen'] ?? null)?->format('M j, g:i A') ?? '—' }}</td>
                    <td align="right" style="padding:8px 12px;border-bottom:1px solid #f1f5f9;">
                        @if (! empty($row['blocked']))
                            <span style="display:inline-block;padding:2px 8px;border-radius:10px;background:#dcfce7;color:#166534;font-size:10px;font-weight:700;">{{ larafire_t('Blocked') }}</span>
                        @else
                            <span style="display:inline-block;padding:2px 8px;border-radius:10px;background:#fee2e2;color:#991b1b;font-size:10px;font-weight:700;">{{ larafire_t('Not blocked') }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" style="padding:10px 12px;font-size:12px;color:#64748b;">{{ larafire_t('No attacking IPs.') }}</td></tr>
            @endforelse
        </table>

        {{-- Recommended actions --}}
        <div style="{{ $h2 }}margin-top:22px;">{{ larafire_t('Recommended actions') }}</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            @foreach ($actions as $i => $action)
                <tr>
                    <td width="30" valign="top" style="padding:4px 0;">
                        <table role="presentation" cellpadding="0" cellspacing="0"><tr><td align="center" width="22" height="22" style="width:22px;height:22px;border-radius:11px;background:#0f172a;color:#ffffff;font-size:11px;font-weight:700;line-height:22px;">{{ $i + 1 }}</td></tr></table>
                    </td>
                    <td valign="middle" style="padding:4px 0;font-size:12px;color:#1e293b;">{{ $action }}</td>
                </tr>
            @endforeach
        </table>

        @if ($logsUrl && ! $forPdf)
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:18px;"><tr>
                <td bgcolor="#dc2626" style="background:#dc2626;border-radius:8px;">
                    <a href="{{ $logsUrl }}" style="display:inline-block;padding:10px 18px;color:#ffffff;font-size:13px;font-weight:700;text-decoration:none;">{{ larafire_t('View attack logs') }} &rarr;</a>
                </td>
            </tr></table>
        @endif
    </td></tr>

    <tr><td style="padding:12px 20px;border-top:1px solid #f1f5f9;font-size:10px;color:#94a3b8;">
        {{ larafire_t('Confidential — generated by :app Firewall.', ['app' => $appName]) }}
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
