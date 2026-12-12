@php
    $update = $update ?? [];
    $canUpdate = \Larafire\Support\FirewallAccess::check(auth()->user(), 'Edit Firewall Settings');
@endphp

@if (! empty($update['available']))
    <div class="alert alert-info d-flex flex-wrap align-items-center gap-3 mb-4 larafire-update-banner" role="status">
        <i class="{{ larafire_icon('ph-arrow-circle-up') }} fs-4 flex-shrink-0"></i>
        <div class="flex-grow-1 min-w-0">
            <div class="fw-semibold">LaraFire v{{ $update['latest'] }} is available</div>
            <div class="fs-sm">
                You're on v{{ $update['current'] }}.
                @if (! ($update['compatibility']['applicable'] ?? true))
                    <strong>Not compatible with this project:</strong> {{ $update['compatibility']['reason'] ?? '' }}
                @endif
                @if (! empty($update['release_url']))
                    <a href="{{ $update['release_url'] }}" target="_blank" rel="noopener">What's new</a>
                @endif
            </div>
        </div>
        @if ($canUpdate)
            <a href="{{ route('admin.firewall.settings.index') }}#larafire-updates" class="btn btn-sm btn-primary">
                <i class="{{ larafire_icon('ph-download-simple') }} me-1"></i> View update
            </a>
        @endif
    </div>
@endif
