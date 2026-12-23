{{-- OWASP Core Rule Set and automatic rule updates (Rules page). Needs $crs, $ruleUpdates, $anomalyThreshold. --}}
@php
    $lfCrsOpen = request('tab') === 'crs' || $errors->has('crs') || $errors->has('feed');
    $lfStatus = $crs['status'];
    $lfSkipped = array_sum($crs['skipped']);
    $lfLast = $ruleUpdates['last'];
    $lfParanoia = [
        1 => larafire_t('1 — basic: few false positives (recommended)'),
        2 => larafire_t('2 — more rules: some tuning needed'),
        3 => larafire_t('3 — strict: for sensitive apps'),
        4 => larafire_t('4 — paranoid: many false positives'),
    ];
    $lfModes = [
        'score' => larafire_t('Anomaly score: block when the score reaches the threshold'),
        'log' => larafire_t('Log only: record matches, block nothing'),
        'block' => larafire_t('Block on any match'),
    ];
@endphp
<div @class(['card mb-4', 'd-none' => ! $lfCrsOpen]) id="lf-rule-sources">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <x-firewall::icon-tile icon="ph-shield-star" size="sm" />
        <h2 class="card-title mb-0">{{ larafire_t('OWASP Core Rule Set and rule updates') }}</h2>
        @if ($lfStatus['total'] > 0)
            <span class="badge bg-success-subtle text-success border border-success-subtle ms-auto">
                CRS {{ $crs['version'] }} · {{ larafire_t(':enabled of :total on', ['enabled' => locale_number($lfStatus['enabled']), 'total' => locale_number($lfStatus['total'])]) }}
            </span>
        @endif
    </div>
    <div class="card-body">
        @foreach (['crs', 'feed'] as $lfKey)
            @if ($errors->has($lfKey))
                <div class="alert alert-danger py-2 small">{{ $errors->first($lfKey) }}</div>
            @endif
        @endforeach
        <div class="{{ larafire_grid() }}">
            <div class="{{ larafire_col(12, 7) }}">
                <p class="small text-muted">{{ larafire_t('The OWASP Core Rule Set is the community rule set used by ModSecurity and Coraza. LaraFire turns its request rules into custom rules; rules that need ModSecurity internals are left out. Imported rules run after your own rules, so an Allow rule can still make an exception.') }}</p>

                @if ($lfStatus['total'] > 0)
                    <div class="d-flex flex-wrap gap-2 mb-3 small">
                        @foreach ($lfStatus['levels'] as $lfLevel => $lfCount)
                            <span @class(['badge border', 'bg-primary-subtle text-primary border-primary-subtle' => $lfLevel <= $crs['paranoia'], 'bg-light text-muted' => $lfLevel > $crs['paranoia']])>
                                {{ larafire_t('Level :level: :enabled / :total on', ['level' => $lfLevel, 'enabled' => locale_number($lfCount['enabled']), 'total' => locale_number($lfCount['total'])]) }}
                            </span>
                        @endforeach
                        @if ($lfStatus['removed'] > 0)
                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle">{{ larafire_t(':count dropped by the new release (off)', ['count' => locale_number($lfStatus['removed'])]) }}</span>
                        @endif
                        @if ($lfSkipped > 0)
                            <span class="badge bg-light text-muted border" title="{{ collect($crs['skipped'])->map(fn ($n, $why) => $why.': '.$n)->implode("\n") }}">{{ larafire_t(':count not usable here', ['count' => locale_number($lfSkipped)]) }}</span>
                        @endif
                        @if ($crs['imported_at'])
                            <span class="text-muted align-self-center">{{ larafire_t('Imported :time', ['time' => \Illuminate\Support\Carbon::parse($crs['imported_at'])->diffForHumans()]) }}</span>
                        @endif
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.firewall.rules.crs.import') }}" enctype="multipart/form-data" class="d-flex flex-wrap align-items-end gap-2 mb-3" onsubmit="this.setAttribute('aria-busy', 'true'); this.querySelectorAll('button').forEach(function (b) { b.classList.add('disabled'); }); this.querySelector('[data-lf-wait]').classList.remove('d-none');">
                    @csrf
                    <div class="flex-grow-1">
                        <label class="form-label fw-semibold fs-sm" for="lf_crs_files">{{ larafire_t('CRS files') }}</label>
                        <input type="file" name="files[]" id="lf_crs_files" multiple accept=".conf,.data,.zip,.gz,.tgz" class="form-control form-control-sm">
                    </div>
                    <button type="submit" class="btn btn-sm btn-light border"><i class="{{ larafire_icon('ph-upload-simple') }} me-1"></i>{{ larafire_t('Import files') }}</button>
                    <button type="submit" name="download" value="1" class="btn btn-sm btn-primary"><i class="{{ larafire_icon('ph-cloud-arrow-down') }} me-1"></i>{{ $lfStatus['total'] > 0 ? larafire_t('Update from GitHub') : larafire_t('Download from GitHub') }}</button>
                    <span class="small text-muted d-none align-self-center" data-lf-wait><i class="{{ larafire_icon('ph-spinner') }} me-1"></i>{{ larafire_t('Importing… this can take a minute.') }}</span>
                    <div class="form-text w-100 mb-0">{{ larafire_t('Upload the rules folder (REQUEST-*.conf with the .data files) or a CRS release .zip / .tar.gz, or let LaraFire download the newest release. Importing again updates the rules and keeps the ones you turned off.') }}</div>
                </form>

                @if ($lfStatus['total'] > 0)
                    <form method="POST" action="{{ route('admin.firewall.rules.crs.settings') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label fw-semibold fs-sm" for="lf_crs_paranoia">{{ larafire_t('Paranoia level') }}</label>
                            <select name="paranoia" id="lf_crs_paranoia" class="form-control form-control-sm select">
                                @foreach ($lfParanoia as $lfValue => $lfLabel)
                                    <option value="{{ $lfValue }}" @selected($crs['paranoia'] === $lfValue)>{{ $lfLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold fs-sm" for="lf_crs_mode">{{ larafire_t('When a rule matches') }}</label>
                            <select name="mode" id="lf_crs_mode" class="form-control form-control-sm select">
                                @foreach ($lfModes as $lfValue => $lfLabel)
                                    <option value="{{ $lfValue }}" @selected($crs['mode'] === $lfValue)>{{ $lfLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold fs-sm" for="lf_crs_threshold">{{ larafire_t('Anomaly threshold') }}</label>
                            <input type="number" name="threshold" id="lf_crs_threshold" min="1" max="1000" value="{{ $anomalyThreshold }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-8">
                            <div class="form-check mb-1">
                                <input type="hidden" name="auto_update" value="0">
                                <input class="form-check-input" type="checkbox" name="auto_update" value="1" id="lf_crs_auto" @checked($ruleUpdates['crs'])>
                                <label class="form-check-label fs-sm" for="lf_crs_auto">{{ larafire_t('Install new CRS releases automatically') }}</label>
                            </div>
                        </div>
                        <div class="col-12 form-text mt-0">{{ larafire_t('Each matching rule adds its points (critical 5, error 4, warning 3, notice 2); at the threshold the request is blocked. 5 blocks on one critical match, as CRS does. Changing the level turns the rules of the levels in between on or off; the rest keep their state.') }}</div>
                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i>{{ larafire_t('Save') }}</button>
                            <a href="{{ route('admin.firewall.rules.index', ['source' => 'crs']) }}" class="btn btn-sm btn-light border"><i class="{{ larafire_icon('ph-magnifying-glass') }} me-1"></i>{{ larafire_t('Show CRS rules') }}</a>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('admin.firewall.rules.crs.remove') }}" class="mt-2" data-lf-confirm="{{ larafire_t('Delete every Core Rule Set rule?') }}"
                          data-lf-confirm-title="{{ larafire_t('Remove the Core Rule Set') }}" data-lf-confirm-ok="{{ larafire_t('Delete') }}"
                          data-lf-confirm-tone="danger" data-lf-confirm-icon="ph-trash">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-link text-danger px-0"><i class="{{ larafire_icon('ph-trash') }} me-1"></i>{{ larafire_t('Remove the Core Rule Set') }}</button>
                    </form>
                @endif
            </div>

            <div class="{{ larafire_col(12, 5) }}">
                <h3 class="h6 fw-semibold">{{ larafire_t('Rule feed') }}</h3>
                <p class="small text-muted">{{ larafire_t('A URL that serves a LaraFire rules export (Export on this page), e.g. from the site where you keep your rules. New rules are added, changed ones updated, dropped ones turned off.') }}</p>
                <form method="POST" action="{{ route('admin.firewall.rules.feed.save') }}" class="d-flex flex-column gap-2">
                    @csrf
                    <div>
                        <label class="form-label fw-semibold fs-sm" for="lf_feed_url">{{ larafire_t('Feed URL') }}</label>
                        <input type="url" name="feed_url" id="lf_feed_url" value="{{ $ruleUpdates['feed_url'] }}" class="form-control form-control-sm" placeholder="https://">
                    </div>
                    <div>
                        <label class="form-label fw-semibold fs-sm" for="lf_feed_secret">{{ larafire_t('Signing secret (optional)') }}</label>
                        <input type="password" name="feed_secret" id="lf_feed_secret" autocomplete="new-password" class="form-control form-control-sm" placeholder="{{ $ruleUpdates['has_secret'] ? larafire_t('Saved — leave empty to keep') : '' }}">
                        <div class="form-text">{{ larafire_t('With a secret, the feed must send X-Larafire-Signature: sha256=HMAC of the body, or nothing changes.') }}</div>
                        @if ($ruleUpdates['has_secret'])
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="remove_secret" value="1" id="lf_feed_nosecret">
                                <label class="form-check-label fs-sm" for="lf_feed_nosecret">{{ larafire_t('Remove the secret') }}</label>
                            </div>
                        @endif
                    </div>
                    <div>
                        <label class="form-label fw-semibold fs-sm" for="lf_feed_frequency">{{ larafire_t('Check for updates') }}</label>
                        <select name="frequency" id="lf_feed_frequency" class="form-control form-control-sm select">
                            <option value="daily" @selected($ruleUpdates['frequency'] === 'daily')>{{ larafire_t('Daily') }}</option>
                            <option value="weekly" @selected($ruleUpdates['frequency'] === 'weekly')>{{ larafire_t('Weekly') }}</option>
                        </select>
                        <div class="form-text">{{ larafire_t('Runs with the Laravel scheduler (php artisan larafire:rules update), for the CRS and the feed.') }}</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-sm btn-primary"><i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i>{{ larafire_t('Save') }}</button>
                        <button type="submit" name="pull" value="1" class="btn btn-sm btn-light border"><i class="{{ larafire_icon('ph-arrows-clockwise') }} me-1"></i>{{ larafire_t('Save and update now') }}</button>
                    </div>
                    @if ($feedSourceCount > 0)
                        <div class="small text-muted"><a href="{{ route('admin.firewall.rules.index', ['source' => 'feed']) }}">{{ larafire_t(':count rules from the feed', ['count' => locale_number($feedSourceCount)]) }}</a></div>
                    @endif
                </form>
                @if (! empty($lfLast['at']))
                    <div class="border rounded p-2 mt-3 small">
                        <div class="text-muted mb-1">{{ larafire_t('Last automatic update: :time', ['time' => \Illuminate\Support\Carbon::parse($lfLast['at'])->diffForHumans()]) }}</div>
                        @foreach ((array) ($lfLast['results'] ?? []) as $lfResult)
                            <div @class(['text-danger' => ! ($lfResult['ok'] ?? false)])><i class="{{ larafire_icon(($lfResult['ok'] ?? false) ? 'ph-check' : 'ph-warning') }} me-1"></i>{{ $lfResult['message'] ?? '' }}</div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
