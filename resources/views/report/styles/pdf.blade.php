{{-- PDF summary style: a print-ready, branded A4 summary, sent as the attachment of a short email
     (report/styles/pdf-email). Written for mPDF: tables, simple CSS, DejaVu fonts. The page
     footer with page numbers is set in FirewallReportService::renderPdf(). --}}
@php
    $totals = $report['totals'] ?? [];
    $appName = $appName ?? config('app.name');
    $forPdf = $forPdf ?? false;
    $logoSrc = $logoSrc ?? '';
    $attacks = (int) ($totals['attacks'] ?? 0);
    $high = (int) ($totals['high'] ?? 0);
    $highShare = (int) ($totals['high_share'] ?? 0);
    $postureOk = ! empty($totals['waf_enabled']);
    $trend = $report['trend'] ?? [];
    $threat = $report['threat'] ?? ['level' => 'low', 'label' => larafire_t('Low')];
    $threatColor = ['critical' => '#dc2626', 'elevated' => '#ea580c', 'guarded' => '#ca8a04', 'low' => '#16a34a'][$threat['level']] ?? '#16a34a';
    $period = (($report['from'] ?? null)?->format('M j, Y') ?? '—').' – '.(($report['to'] ?? null)?->format('M j, Y') ?? '—');
    $chartHeight = 120;
    $colWidth = $trend !== [] ? round(100 / count($trend), 2) : 100;
    $brand = '#dc2626';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ larafire_t('WAF security report') }} — {{ $appName }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; color: #111827; font-size: 10px; margin: 0; padding: {{ $forPdf ? '0' : '24px' }}; background: #fff; }
        .sheet { max-width: {{ $forPdf ? 'none' : '794px' }}; margin: 0 auto; }
        .h2 { font-size: 11px; font-weight: bold; color: #111827; text-transform: uppercase; letter-spacing: 1px; margin: 18px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #e5e7eb; }
        .h2 span { color: {{ $brand }}; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th { background: #111827; color: #fff; font-size: 8px; text-transform: uppercase; letter-spacing: .5px; padding: 5px 7px; text-align: left; }
        table.grid td { padding: 5px 7px; border-bottom: 1px solid #f1f5f9; font-size: 9.5px; }
        table.grid .num { text-align: right; }
        .mono { font-family: DejaVu Sans Mono, Consolas, monospace; }
    </style>
</head>
<body>
<div class="sheet">

    {{-- Letterhead --}}
    <table width="100%" cellpadding="0" cellspacing="0" style="border-bottom:3px solid {{ $brand }};">
        <tr>
            <td style="padding-bottom:10px;" valign="bottom">
                @if ($logoSrc !== '')<img src="{{ $logoSrc }}" alt="LaraFire" width="121" height="40" style="width:121px;height:40px;">@endif
            </td>
            <td style="padding-bottom:10px;text-align:right;" valign="bottom">
                <div style="font-size:20px;font-weight:bold;color:#111827;">{{ larafire_t('WAF security report') }}</div>
                <div style="font-size:9.5px;color:#6b7280;margin-top:2px;">{{ $appName }} · {{ $period }}</div>
            </td>
        </tr>
    </table>

    <table width="100%" cellpadding="0" cellspacing="0" style="margin-top:8px;">
        <tr>
            <td style="font-size:9px;color:#6b7280;">{{ larafire_t('Generated :time', ['time' => ($report['generated_at'] ?? now())->format('M j, Y g:i A')]) }}</td>
            <td style="text-align:right;font-size:9px;">
                <span style="color:#6b7280;">{{ larafire_t('Risk level') }}:</span>
                <strong style="color:{{ $threatColor }};">{{ $threat['label'] }}</strong>
                &nbsp;·&nbsp;
                <span style="color:#6b7280;">{{ larafire_t('WAF status') }}:</span>
                <strong style="color:{{ $postureOk ? '#16a34a' : '#dc2626' }};">{{ $postureOk ? larafire_t('Protected') : larafire_t('At risk') }}</strong>
            </td>
        </tr>
    </table>

    {{-- Summary numbers --}}
    <div class="h2"><span>■</span> {{ larafire_t('Executive summary') }}</div>
    <table width="100%" cellpadding="0" cellspacing="6" style="margin:0 -6px;">
        <tr>
            @foreach ([
                [number_format($attacks), larafire_t('Attacks'), '#111827', '#f3f4f6'],
                [number_format($high), larafire_t('High'), '#dc2626', '#fef2f2'],
                [number_format((int) ($totals['blacklist'] ?? 0)), larafire_t('Blocked IPs'), '#b45309', '#fffbeb'],
                [$postureOk ? 'On' : 'Off', larafire_t('WAF status'), $postureOk ? '#16a34a' : '#dc2626', $postureOk ? '#f0fdf4' : '#fef2f2'],
            ] as [$value, $label, $color, $bg])
                <td width="25%" style="background:{{ $bg }};border:1px solid #e5e7eb;border-top:3px solid {{ $color }};text-align:center;padding:10px 4px;">
                    <div style="font-size:20px;font-weight:bold;color:{{ $color }};">{{ $value }}</div>
                    <div style="font-size:8px;color:#6b7280;text-transform:uppercase;letter-spacing:.5px;margin-top:2px;">{{ $label }}</div>
                </td>
            @endforeach
        </tr>
    </table>

    {{-- Attacks by day --}}
    <div class="h2"><span>■</span> {{ larafire_t('Attacks by day') }}</div>
    <table width="100%" cellpadding="0" cellspacing="0" style="border-bottom:1px solid #9ca3af;">
        <tr>
            @foreach ($trend as $bar)
                @php $h = (int) round($bar['pct'] / 100 * $chartHeight); @endphp
                <td width="{{ $colWidth }}%" style="width:{{ $colWidth }}%;vertical-align:bottom;padding:0 10px;">
                    <table width="100%" cellpadding="0" cellspacing="0">
                        <tr><td style="height:{{ $chartHeight - $h + 12 }}px;vertical-align:bottom;text-align:center;font-size:8px;font-weight:bold;color:#374151;">{{ $bar['hits'] > 0 ? number_format($bar['hits']) : '' }}</td></tr>
                        @if ($h > 0)
                            <tr><td style="height:{{ $h }}px;background:{{ $bar['high'] > 0 ? '#b91c1c' : '#ef4444' }};font-size:1px;">&nbsp;</td></tr>
                        @endif
                    </table>
                </td>
            @endforeach
        </tr>
    </table>
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:6px;">
        <tr>
            @foreach ($trend as $bar)
                <td width="{{ $colWidth }}%" style="width:{{ $colWidth }}%;text-align:center;font-size:7.5px;color:#6b7280;padding-top:3px;">{{ $bar['label'] }}</td>
            @endforeach
        </tr>
    </table>

    {{-- IPs and rules side by side --}}
    <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td width="49%" valign="top" style="padding-top:8px;">
                <div class="h2"><span>■</span> {{ larafire_t('Top attacking IPs') }}</div>
                <table class="grid">
                    <tr><th>#</th><th>{{ larafire_t('IP') }}</th><th class="num">{{ larafire_t('Hits') }}</th></tr>
                    @forelse (array_slice($report['top_ips'] ?? [], 0, 8) as $i => $row)
                        <tr><td>{{ $i + 1 }}</td><td class="mono">{{ $row['ip'] }}</td><td class="num"><strong>{{ number_format((int) $row['hits']) }}</strong></td></tr>
                    @empty
                        <tr><td colspan="3">{{ larafire_t('No attacking IPs.') }}</td></tr>
                    @endforelse
                </table>
            </td>
            <td width="2%"></td>
            <td width="49%" valign="top" style="padding-top:8px;">
                <div class="h2"><span>■</span> {{ larafire_t('Top rules') }}</div>
                <table class="grid">
                    <tr><th>{{ larafire_t('Rule') }}</th><th class="num">{{ larafire_t('Hits') }}</th></tr>
                    @forelse (array_slice($report['by_middleware'] ?? [], 0, 8) as $row)
                        <tr><td>{{ $row['label'] ?? $row['middleware'] }}</td><td class="num"><strong>{{ number_format((int) $row['hits']) }}</strong></td></tr>
                    @empty
                        <tr><td colspan="2">{{ larafire_t('No rule activity.') }}</td></tr>
                    @endforelse
                </table>
            </td>
        </tr>
    </table>

    {{-- Takeaway --}}
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-top:16px;">
        <tr><td style="background:#f9fafb;border-left:3px solid {{ $brand }};padding:9px 12px;font-size:9.5px;color:#374151;">
            <strong>{{ larafire_t('Key takeaway:') }}</strong>
            @if ($attacks === 0)
                {{ larafire_t('No blocked attacks in this window. Keep detectors enabled and review schedule/alert settings.') }}
            @elseif ($highShare >= 40)
                {{ larafire_t('High-severity traffic is elevated at :percent%. Prioritize blocking the top source IP and reviewing SQLi/XSS rules.', ['percent' => $highShare]) }}
            @elseif (! empty($report['top_ips'][0]) && (int) $report['top_ips'][0]['hits'] >= 5)
                {!! larafire_t('Source :ip accounts for the highest volume — consider a quick blacklist if still active.', ['ip' => '<strong class="mono">'.e($report['top_ips'][0]['ip']).'</strong>']) !!}
            @else
                {!! larafire_t('Attack volume is moderate. Top detector: :detector with :count hits.', ['detector' => '<strong>'.e($report['by_middleware'][0]['label'] ?? 'n/a').'</strong>', 'count' => number_format((int) ($report['by_middleware'][0]['hits'] ?? 0))]) !!}
            @endif
        </td></tr>
    </table>
</div>
</body>
</html>
