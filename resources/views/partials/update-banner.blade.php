@php
    $update = $update ?? [];
    $canUpdate = \Larafire\Support\FirewallAccess::check(auth()->user(), 'Edit Firewall Settings');
@endphp

@if (! empty($update['available']))
    <div class="alert alert-info d-flex flex-wrap align-items-center gap-3 mb-4 larafire-update-banner" role="status">
        <i class="{{ larafire_icon('ph-arrow-circle-up') }} fs-4 flex-shrink-0"></i>
        <div class="flex-grow-1 min-w-0">
            <div class="fw-semibold">{{ larafire_t('LaraFire v:version is available', ['version' => $update['latest']]) }}</div>
            <div class="fs-sm">
                {{ larafire_t('You\'re on v:version.', ['version' => $update['current']]) }}
                @if (! ($update['compatibility']['applicable'] ?? true))
                    <strong>{{ larafire_t('Not compatible with this project:') }}</strong> {{ $update['compatibility']['reason'] ?? '' }}
                @endif
                @if (! empty($update['release_url']))
                    <a href="{{ $update['release_url'] }}" target="_blank" rel="noopener" data-lf-release-notes data-bs-toggle="modal" data-bs-target="#lf-release-notes-modal">{{ larafire_t('What\'s new') }}</a>
                @endif
            </div>
        </div>
        @if ($canUpdate)
            <a href="{{ route('admin.firewall.settings.index') }}#larafire-updates" class="btn btn-sm btn-primary">
                <i class="{{ larafire_icon('ph-download-simple') }} me-1"></i> {{ larafire_t('View update') }}
            </a>
        @endif
    </div>
@endif

@if (! empty($update['available']))
    @include('firewall::partials.release-notes-modal')
@endif
