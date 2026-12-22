@extends('firewall::layouts.master')

@section('breadcrumb')
<a href="{{ route('admin.firewall.settings.index') }}" class="breadcrumb-item">{{ larafire_t('Settings') }}</a>
<span class="breadcrumb-item active">{{ larafire_t('Protection') }}</span>
@endsection

@section('content')
<x-page-header
    :title="larafire_t('Protection')"
    :subtitle="larafire_t('Request checks, rate limits, bots, threat feeds and security headers')"
    icon="ph ph-shield-plus" />

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        @foreach ($errors->all() as $message)
            <div>{{ $message }}</div>
        @endforeach
    </div>
@endif

@if ($isPreset)
    <div class="alert alert-info fs-sm">
        <i class="{{ larafire_icon('ph-info') }} me-1"></i>
        {!! larafire_t('The :profile profile decides which of these checks are on and, for attack checks, when an IP gets blocked. The other options here apply in every profile. Choose :custom under Settings to switch each check yourself.', ['profile' => '<strong>'.e($profileLabel).'</strong>', 'custom' => '<strong>'.e(larafire_t('Custom')).'</strong>']) !!}
    </div>
@endif

<nav class="d-flex flex-wrap gap-2 mb-4" aria-label="{{ larafire_t('Sections') }}">
    @foreach ($schema as $key => $section)
        <a href="#section-{{ $key }}" class="btn btn-sm btn-outline-secondary">
            <i class="{{ larafire_icon($section['icon']) }} me-1"></i>{{ larafire_t($section['title']) }}
        </a>
    @endforeach
    <a href="#section-insights" class="btn btn-sm btn-outline-secondary">
        <i class="{{ larafire_icon('ph-chart-line-up') }} me-1"></i>{{ larafire_t('Live threats') }}
    </a>
</nav>

@foreach ($schema as $sectionKey => $section)
    <h2 class="h6 text-uppercase text-muted fs-xs mt-2 mb-3" id="section-{{ $sectionKey }}">
        <i class="{{ larafire_icon($section['icon']) }} me-1"></i>{{ larafire_t($section['title']) }}
    </h2>

    @if ($sectionKey === 'headers' && $headersMinimal)
        <div class="alert alert-warning fs-sm">
            {{ larafire_t('Only the headers that cannot break a page are sent now: nosniff, Referrer-Policy and the removal of server headers. Save this card to send the full set, after checking that no other site embeds your pages in a frame.') }}
        </div>
    @endif

    <div class="{{ larafire_grid() }}">
        @foreach ($section['rules'] as $rule => $fields)
            @php
                $settings = $rules[$rule] ?? [];
                $managed = $isPreset && in_array($rule, $managedRules, true);
                $showAutoBlock = isset($settings['auto_block']) && ! ($managed && ! in_array($rule, $ownAutoBlock, true));
                $isOld = session('lf_rule') === $rule;
                $value = function (string $path) use ($settings, $isOld) {
                    $field = 'f.'.str_replace('.', '__', $path);

                    return $isOld && old($field) !== null ? old($field) : data_get($settings, $path);
                };
            @endphp
            <div class="{{ larafire_col(12, 6) }}" id="rule-{{ $rule }}">
                <form method="POST" action="{{ route('admin.firewall.protection.update') }}" class="card mb-4">
                    @csrf
                    <input type="hidden" name="rule" value="{{ $rule }}">

                    <div class="card-header d-flex flex-wrap align-items-center gap-2">
                        <div class="form-check form-switch mb-0 flex-grow-1">
                            <input type="hidden" name="enabled" value="0">
                            <input type="checkbox" class="form-check-input" name="enabled" value="1" id="pr_{{ $rule }}"
                                @checked($settings['enabled'] ?? false) @disabled($managed)>
                            <label class="form-check-label fw-semibold" for="pr_{{ $rule }}">{{ $ruleLabels[$rule] ?? strtoupper($rule) }}</label>
                            @if ($managed)
                                <span class="badge bg-secondary-subtle text-secondary-emphasis fw-normal ms-1">{{ $profileLabel }}</span>
                            @endif
                        </div>
                        @if (array_key_exists('mode', $settings))
                            <select name="mode" class="form-select form-select-sm w-auto" aria-label="{{ larafire_t('Mode') }}">
                                <option value="block" @selected(($settings['mode'] ?? 'block') === 'block')>{{ larafire_t('Block') }}</option>
                                <option value="monitor" @selected(($settings['mode'] ?? 'block') === 'monitor')>{{ larafire_t('Monitor only') }}</option>
                            </select>
                        @endif
                    </div>

                    <div class="card-body">
                        <p class="text-muted fs-sm">{{ larafire_t(\Larafire\Support\RuleDescriptions::for($rule)) }}</p>

                        <div class="{{ larafire_grid() }}">
                            @foreach ($fields as $path => $field)
                                @php
                                    [$type, $label] = $field;
                                    $help = $field[2] ?? null;
                                    $name = 'f['.str_replace('.', '__', $path).']';
                                    $id = 'pf_'.$rule.'_'.str_replace('.', '_', $path);
                                    $errorKey = 'f.'.str_replace('.', '__', $path);
                                    $current = $value($path);
                                @endphp

                                @if ($type === 'bool')
                                    <div class="{{ larafire_col(12) }}">
                                        <div class="form-check form-switch mb-2">
                                            <input type="hidden" name="{{ $name }}" value="0">
                                            <input type="checkbox" class="form-check-input" name="{{ $name }}" value="1" id="{{ $id }}" @checked((bool) $current)>
                                            <label class="form-check-label fs-sm" for="{{ $id }}">{{ larafire_t($label) }}</label>
                                        </div>
                                    </div>
                                @elseif ($type === 'routes')
                                    <div class="{{ larafire_col(12) }} mb-2">
                                        <div class="fw-semibold fs-sm mb-1">{{ larafire_t($label) }}</div>
                                        <table class="table table-sm align-middle mb-0">
                                            <thead>
                                                <tr class="fs-xs text-muted">
                                                    <th>{{ larafire_t('Pages') }}</th>
                                                    <th style="width:6rem">{{ larafire_t('Requests') }}</th>
                                                    <th style="width:6rem">{{ larafire_t('Seconds') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ((array) $current as $i => $route)
                                                    <tr class="fs-sm">
                                                        <td>
                                                            <div>{{ larafire_t(\Larafire\Support\RuleDescriptions::route((string) ($route['name'] ?? ''))) }}</div>
                                                            <div class="fs-xs text-muted font-monospace text-truncate" style="max-width:16rem" title="{{ implode(', ', (array) ($route['paths'] ?? [])) }}">{{ implode(', ', (array) ($route['paths'] ?? [])) }}</div>
                                                        </td>
                                                        <td><input type="number" min="0" class="form-control form-control-sm" name="routes[{{ $i }}][limit]" value="{{ (int) ($route['limit'] ?? 0) }}" aria-label="{{ larafire_t('Requests') }}"></td>
                                                        <td><input type="number" min="1" class="form-control form-control-sm" name="routes[{{ $i }}][window]" value="{{ (int) ($route['window'] ?? 60) }}" aria-label="{{ larafire_t('Seconds') }}"></td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                        <div class="form-text">{{ larafire_t('0 turns a limit off. Paths are set in config/firewall.php.') }}</div>
                                    </div>
                                @elseif ($type === 'feeds')
                                    <div class="{{ larafire_col(12) }} mb-2">
                                        <div class="fw-semibold fs-sm mb-1">{{ larafire_t($label) }}</div>
                                        @foreach ((array) $current as $feed)
                                            @php $status = $feedStatus[$feed['key']] ?? null; @endphp
                                            <div class="form-check form-switch mb-1">
                                                <input type="hidden" name="feeds[{{ $feed['key'] }}]" value="0">
                                                <input type="checkbox" class="form-check-input" name="feeds[{{ $feed['key'] }}]" value="1" id="feed_{{ $feed['key'] }}" @checked($feed['enabled'] ?? false)>
                                                <label class="form-check-label fs-sm" for="feed_{{ $feed['key'] }}">
                                                    {{ $feed['name'] }}
                                                    @if ($status && empty($status['error']))
                                                        <span class="fs-xs text-muted">· {{ larafire_t(':count entries', ['count' => number_format($status['entries'])]) }}</span>
                                                    @elseif ($status)
                                                        <span class="fs-xs text-danger">· {{ $status['error'] }}</span>
                                                    @endif
                                                </label>
                                            </div>
                                        @endforeach
                                        <div class="form-text">
                                            {{ $feedsUpdated
                                                ? larafire_t('Last updated :time. Feeds update every night.', ['time' => \Illuminate\Support\Carbon::parse($feedsUpdated)->diffForHumans()])
                                                : larafire_t('Not downloaded yet.') }}
                                        </div>
                                    </div>
                                @else
                                    <div class="{{ larafire_col(in_array($type, ['list', 'text'], true) || $path === 'provider' ? 12 : 6) }} mb-2">
                                        <label for="{{ $id }}" class="form-label fs-sm mb-1">{{ larafire_t($label) }}</label>
                                        @if (str_starts_with($type, 'select:'))
                                            <select name="{{ $name }}" id="{{ $id }}" class="form-select form-select-sm">
                                                @foreach (explode('|', substr($type, 7)) as $option)
                                                    <option value="{{ $option }}" @selected((string) $current === $option)>{{ $option === '' ? larafire_t('Not sent') : larafire_t(\Larafire\Support\RuleDescriptions::option($option)) }}</option>
                                                @endforeach
                                            </select>
                                        @elseif ($type === 'list')
                                            <textarea name="{{ $name }}" id="{{ $id }}" rows="2" class="form-control form-control-sm font-monospace @error($errorKey) is-invalid @enderror">{{ is_array($current) ? implode(', ', $current) : $current }}</textarea>
                                        @elseif ($type === 'secret')
                                            <input type="password" name="{{ $name }}" id="{{ $id }}" class="form-control form-control-sm" autocomplete="new-password"
                                                placeholder="{{ ! empty($settings[$path] ?? null) ? larafire_t('Saved. Leave blank to keep it.') : '' }}">
                                        @else
                                            <input type="{{ in_array($type, ['int', 'float'], true) ? 'number' : 'text' }}" @if ($type === 'float') step="0.05" min="0" max="1" @elseif ($type === 'int') min="0" @endif
                                                name="{{ $name }}" id="{{ $id }}" value="{{ is_array($current) ? '' : $current }}"
                                                class="form-control form-control-sm @error($errorKey) is-invalid @enderror">
                                        @endif
                                        @error($errorKey)
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                        @if ($help)
                                            <div class="form-text">{{ larafire_t($help) }}</div>
                                        @endif
                                    </div>
                                @endif
                            @endforeach
                        </div>

                        @if ($showAutoBlock)
                            <div class="border-top pt-2 mt-1">
                                <div class="fw-semibold fs-sm mb-1">{{ larafire_t('Auto-block') }}</div>
                                <div class="{{ larafire_grid() }}">
                                    @foreach (['attempts' => larafire_t('Detections'), 'frequency' => larafire_t('Within seconds'), 'period' => larafire_t('Block for seconds')] as $key => $label)
                                        <div class="{{ larafire_col(4) }}">
                                            <label class="form-label fs-xs mb-1" for="ab_{{ $rule }}_{{ $key }}">{{ $label }}</label>
                                            <input type="number" min="{{ $key === 'attempts' ? 0 : 1 }}" class="form-control form-control-sm @error('auto_block.'.$key) is-invalid @enderror"
                                                id="ab_{{ $rule }}_{{ $key }}" name="auto_block[{{ $key }}]" value="{{ (int) ($settings['auto_block'][$key] ?? 0) }}">
                                        </div>
                                    @endforeach
                                </div>
                                <div class="form-text">{{ larafire_t('0 detections: never block the IP, only refuse the request.') }}</div>
                            </div>
                        @endif
                    </div>

                    <div class="card-footer bg-transparent d-flex justify-content-end gap-2">
                        @if ($rule === 'threat')
                            <button type="submit" form="lf_feeds_update" class="btn btn-sm btn-outline-secondary">
                                <i class="{{ larafire_icon('ph-arrows-clockwise') }} me-1"></i>{{ larafire_t('Update feeds') }}
                            </button>
                        @endif
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i>{{ larafire_t('Save') }}
                        </button>
                    </div>
                </form>
            </div>
        @endforeach
    </div>
@endforeach

<form method="POST" action="{{ route('admin.firewall.protection.feeds') }}" id="lf_feeds_update" class="d-none">
    @csrf
</form>

<h2 class="h6 text-uppercase text-muted fs-xs mt-2 mb-3" id="section-insights">
    <i class="{{ larafire_icon('ph-chart-line-up') }} me-1"></i>{{ larafire_t('Live threats') }}
</h2>
@include('firewall::partials.threat-insights', ['canBlock' => true])
@endsection
