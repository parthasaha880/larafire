{{-- Backup / restore and the management API (outside the settings form). --}}
<div class="{{ larafire_grid() }} mt-4">
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-archive" size="sm" tone="info" />
                <h2 class="card-title mb-0">{{ larafire_t('Backup & restore') }}</h2>
            </div>
            <div class="card-body">
                <p class="small text-muted">{{ larafire_t('One JSON file with your settings, rules and IP lists (not the logs). Restoring replaces the settings and adds rules and IPs that are missing.') }}</p>
                <a href="{{ route('admin.firewall.settings.backup') }}" class="btn btn-sm btn-light border mb-3">
                    <i class="{{ larafire_icon('ph-download-simple') }} me-1"></i>{{ larafire_t('Download backup') }}
                </a>
                <form method="POST" action="{{ route('admin.firewall.settings.restore') }}" enctype="multipart/form-data" class="d-flex flex-wrap align-items-end gap-2"
                      data-lf-confirm="{{ larafire_t('Restore this backup? Your current settings are replaced.') }}"
                      data-lf-confirm-title="{{ larafire_t('Restore backup') }}" data-lf-confirm-ok="{{ larafire_t('Restore') }}"
                      data-lf-confirm-tone="warning" data-lf-confirm-icon="ph-arrow-counter-clockwise">
                    @csrf
                    <div>
                        <label class="form-label fs-sm mb-1" for="lf_backup_file">{{ larafire_t('Restore from file') }}</label>
                        <input type="file" name="backup" id="lf_backup_file" accept=".json,application/json" class="form-control form-control-sm @error('backup') is-invalid @enderror" required>
                        @error('backup')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="{{ larafire_icon('ph-upload-simple') }} me-1"></i>{{ larafire_t('Restore') }}</button>
                </form>
                <div class="form-text">{{ larafire_t('Saved passwords and secrets are encrypted with this app\'s key: they work after a restore only on an app with the same APP_KEY.') }}</div>
            </div>
        </div>
    </div>
    <div class="{{ larafire_col(12, 6) }}">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center gap-2">
                <x-firewall::icon-tile icon="ph-plugs-connected" size="sm" tone="primary" />
                <h2 class="card-title mb-0">{{ larafire_t('Management API') }}</h2>
                @php($apiHostOn = ($apiHostGuards ?? []) !== [] && ($apiHostNarrowed ?? false))
                @php($apiOn = $apiEnabled && ($apiInfo || $apiHostOn))
                <span @class(['badge ms-auto border', 'bg-success-subtle text-success border-success-subtle' => $apiOn, 'bg-secondary-subtle text-secondary' => ! $apiOn])>
                    {{ $apiOn ? larafire_t('On') : larafire_t('Off') }}
                </span>
            </div>
            <div class="card-body">
                <p class="small text-muted">{!! larafire_t('REST endpoints for scripts and other systems: status, logs, block and unblock IPs, lockdown. Send the token as <code>Authorization: Bearer …</code>.') !!}</p>
                <div class="small mb-2"><code>{{ url(trim((string) config('firewall.api.prefix', 'api/firewall'), '/')) }}/status</code></div>
                <div class="small mb-2 d-flex gap-2 align-items-start">
                    <i class="{{ larafire_icon($apiHostOn ? 'ph-check-circle' : 'ph-info') }} {{ $apiHostOn ? 'text-success' : 'text-muted' }} mt-1"></i>
                    <div>
                        @if ($apiHostOn)
                            {!! larafire_t('Your app’s own API tokens (:guards) are checked first: an account that may manage the firewall can use its token. Other scripts use the LaraFire token below.', ['guards' => '<code>'.e(implode(', ', $apiHostGuards)).'</code>']) !!}
                        @elseif (($apiHostGuards ?? []) !== [])
                            {!! larafire_t('Your app’s own API tokens (:guards) work here once firewall access is limited to chosen accounts (Firewall permissions or <code>FIREWALL_ADMINS</code>). Until then, use the LaraFire token below.', ['guards' => '<code>'.e(implode(', ', $apiHostGuards)).'</code>']) !!}
                        @else
                            {{ larafire_t('No app API tokens found (Sanctum, Passport or JWT), so the API uses the LaraFire token below.') }}
                        @endif
                    </div>
                </div>
                @if ($apiToken)
                    <div class="alert alert-warning small">
                        <div class="fw-semibold mb-1">{{ larafire_t('Your new token (shown once):') }}</div>
                        <input type="text" readonly class="form-control form-control-sm font-monospace" value="{{ $apiToken }}" onclick="this.select()">
                    </div>
                @elseif ($apiInfo)
                    <div class="small mb-2">{{ larafire_t('Token') }}: <code>{{ $apiInfo['hint'] ?? '…' }}</code>@if (! empty($apiInfo['created_at'])) · {{ \Illuminate\Support\Carbon::parse($apiInfo['created_at'])->format('Y-m-d') }}@endif</div>
                @endif
                @unless ($apiEnabled)
                    <div class="small text-warning mb-2">{{ larafire_t('FIREWALL_API=false in .env turns the API off.') }}</div>
                @endunless
                @unless ($apiInfo['env'] ?? false)
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.firewall.settings.api-token') }}" @if ($apiInfo) data-lf-confirm="{{ larafire_t('Replace the token? Scripts using the old one stop working.') }}"
                              data-lf-confirm-title="{{ larafire_t('New token') }}" data-lf-confirm-ok="{{ larafire_t('Replace') }}"
                              data-lf-confirm-tone="warning" data-lf-confirm-icon="ph-key" @endif>
                            @csrf
                            <button type="submit" class="btn btn-sm btn-light border"><i class="{{ larafire_icon('ph-key') }} me-1"></i>{{ $apiInfo ? larafire_t('New token') : larafire_t('Create token') }}</button>
                        </form>
                        @if ($apiInfo)
                            <form method="POST" action="{{ route('admin.firewall.settings.api-token') }}">
                                @csrf
                                <input type="hidden" name="action" value="revoke">
                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ larafire_t('Revoke') }}</button>
                            </form>
                        @endif
                    </div>
                @endunless
            </div>
        </div>
    </div>
</div>
