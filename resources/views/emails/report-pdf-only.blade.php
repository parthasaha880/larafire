<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ larafire_t('Firewall report') }}</title>
</head>
<body style="font-family:Arial,Helvetica,sans-serif;color:#0f172a;font-size:14px;line-height:1.5;margin:0;padding:24px;background:#f8fafc;">
    <div style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;">
        @if (! empty($logoSrc))
            <img src="{{ $logoSrc }}" alt="{{ larafire_t('LaraFire') }}" width="121" height="40" style="display:block;width:121px;height:40px;border:0;margin:0 0 14px;">
        @endif
        <div style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#0369a1;font-weight:700;margin-bottom:8px;">
            {{ larafire_t(':app Firewall', ['app' => $appName]) }}
        </div>
        <h1 style="margin:0 0 8px;font-size:20px;">
            {{ $manual ? larafire_t('Instant security report') : larafire_t('Scheduled security report') }}
        </h1>
        <p style="margin:0 0 16px;color:#64748b;">
            {{ larafire_t('Period:') }} <strong style="color:#0f172a;">{{ $range }}</strong>
        </p>
        <p style="margin:0 0 12px;">
            {{ larafire_t('The full firewall security report is attached as a PDF.') }}
        </p>
        <table style="width:100%;border-collapse:collapse;margin:16px 0;">
            <tr>
                <td style="padding:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;text-align:center;">
                    <div style="font-size:18px;font-weight:700;">{{ number_format((int) ($totals['attacks'] ?? 0)) }}</div>
                    <div style="font-size:11px;color:#64748b;text-transform:uppercase;">{{ larafire_t('Attacks') }}</div>
                </td>
                <td style="width:8px;"></td>
                <td style="padding:10px;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;text-align:center;">
                    <div style="font-size:18px;font-weight:700;color:#b91c1c;">{{ number_format((int) ($totals['high'] ?? 0)) }}</div>
                    <div style="font-size:11px;color:#64748b;text-transform:uppercase;">{{ larafire_t('High') }}</div>
                </td>
                <td style="width:8px;"></td>
                <td style="padding:10px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;text-align:center;">
                    <div style="font-size:18px;font-weight:700;">{{ number_format((int) ($totals['blacklist'] ?? 0)) }}</div>
                    <div style="font-size:11px;color:#64748b;text-transform:uppercase;">{{ larafire_t('Blocked IPs') }}</div>
                </td>
            </tr>
        </table>
        <p style="margin:0;color:#94a3b8;font-size:12px;">
            {{ larafire_t('Open the attached PDF for the full executive report.') }}
        </p>
    </div>
</body>
</html>
