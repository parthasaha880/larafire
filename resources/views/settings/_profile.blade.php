@php
    

    $activeProfile = old('profile', $profile);


@endphp

<x-form-section :title="larafire_t('Protection profile')" :icon="larafire_icon('ph-shield-checkered')">
    <p class="text-muted fs-sm mb-3">{{ larafire_t('Choose a protection profile for your application.') }}</p>

    <div class="{{ larafire_grid() }} lf-profiles" role="radiogroup" aria-label="{{ larafire_t('Protection profile') }}">
        @foreach ($profiles as $key => $meta)
            <div class="{{ larafire_col(3) }}">
                <label class="lf-profile border rounded p-3 h-100 w-100 d-block mb-0 {{ $activeProfile === $key ? 'is-active' : '' }}"
                    for="profile_{{ $key }}">
                    <div class="d-flex align-items-start gap-2">
                        <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="profile"
                            id="profile_{{ $key }}" value="{{ $key }}" @checked($activeProfile === $key)>
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center gap-1 fw-semibold">
                                <i class="{{ larafire_icon($meta['icon']) }}"></i>
                                {{ $meta['label'] }}
                                @if ($key === \Larafire\Support\ProtectionProfiles::DEFAULT)
                                    <span class="badge bg-secondary-subtle text-secondary-emphasis ms-auto fw-normal">{{ larafire_t('Default') }}</span>
                                @endif
                            </div>
                            <div class="fs-sm">{{ $meta['tagline'] }}</div>
                            <div class="fs-xs text-muted mt-1">{{ $meta['description'] }}</div>
                        </div>
                    </div>
                </label>
            </div>
        @endforeach
    </div>
    @error('profile')
        <div class="text-danger fs-sm mt-2">{{ $message }}</div>
    @enderror

    <details class="mt-3">
        <summary class="fw-semibold fs-sm" style="cursor:pointer">
            <i class="{{ larafire_icon('ph-table') }} me-1"></i> {{ larafire_t('Compare profiles') }}
        </summary>

        <div class="mt-2">
            @include('firewall::partials.profile-matrix', ['profiles' => $profiles, 'ruleLabels' => $ruleLabels])
        </div>
    </details>
</x-form-section>

<style>
    .lf-profile { cursor: pointer; transition: border-color .15s, box-shadow .15s; }
    .lf-profile:hover { border-color: var(--bs-primary, #0d6efd) !important; }
    .lf-profile.is-active { border-color: var(--bs-primary, #0d6efd) !important; box-shadow: 0 0 0 1px var(--bs-primary, #0d6efd); }
    .lf-matrix [data-profile-col].is-active { background: rgba(var(--bs-primary-rgb, 13, 110, 253), .08); }
    .lf-matrix thead th[data-profile-col].is-active { color: var(--bs-primary, #0d6efd); }
    .lf-matrix .lf-matrix-group th { background: transparent; padding-top: .75rem; border-bottom-width: 1px; }
</style>
