@php
    $lfTone = match ($status) {
        'open' => 'danger',
        'investigating' => 'warning',
        'resolved' => 'success',
        'false_positive' => 'secondary',
        default => null,
    };
@endphp
@if ($lfTone)
    <span class="badge bg-{{ $lfTone }}-subtle text-{{ $lfTone }} border border-{{ $lfTone }}-subtle">{{ \Larafire\Models\FirewallLog::statusLabels()[$status] ?? $status }}</span>
@else
    <span class="text-muted small">—</span>
@endif
