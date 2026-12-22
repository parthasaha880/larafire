@php
    $rule = $rule ?? null;
    $engineReady = $engineReady ?? false;
    $lfGroup = old('group', $rule->group ?? ($engineReady ? 'custom' : 'xss'));
    $lfAction = old('action', $rule->action ?? 'block');
    $lfConditions = \Larafire\Support\RuleConditions::normalize(old('conditions', $rule?->conditions ?? ['match' => 'all', 'items' => [['field' => 'path', 'operator' => 'wildcard', 'value' => '']]]));
    if ($lfConditions['items'] === []) {
        $lfConditions['items'][] = ['field' => 'path', 'key' => null, 'operator' => 'wildcard', 'value' => ''];
    }
    $lfOptions = (array) old('options', $rule?->options ?? []);
    $lfSkip = (array) ($lfOptions['skip'] ?? ['*']);
    $lfSkipInputs = is_array($lfOptions['skip_inputs'] ?? null) ? implode(', ', $lfOptions['skip_inputs']) : (string) ($lfOptions['skip_inputs'] ?? '');
    $lfDate = static fn ($value): string => $value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i') : (string) ($value ?? '');
    $actionLabels = $actionLabels ?? ['block' => larafire_t('Block'), 'allow' => larafire_t('Allow')];
    $customOnly = ['log', 'challenge', 'captcha', 'rate_limit', 'ban', 'score'];
@endphp

<x-form-section :title="larafire_t('Rule details')" icon="ph ph-shield-checkered">
    <div class="{{ larafire_grid() }}" id="lf-rule-form" data-group="{{ $lfGroup }}">
        <div class="{{ larafire_col(6) }}">
            {!! \Larafire\Support\Form::label('group', larafire_t('Group').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::select('group', $ruleLabels, $lfGroup, ['class' => 'form-control form-control-sm select', 'required', 'id' => 'lf_rule_group']) !!}
            <div class="form-text">{{ larafire_t('Custom rules use your own conditions. The other groups add a pattern to one of the built-in checks.') }}</div>
            @unless ($engineReady)
                <div class="text-warning fs-sm mt-1">{{ larafire_t('Run php artisan migrate first: custom rules need the new database columns.') }}</div>
            @endunless
        </div>
        <div class="{{ larafire_col(6) }}">
            {!! \Larafire\Support\Form::label('name', larafire_t('Name').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::text('name', old('name', $rule->name ?? null), ['class' => 'form-control form-control-sm', 'placeholder' => larafire_t('e.g. Block script tags'), 'required']) !!}
        </div>
        <div class="{{ larafire_col(4) }}">
            <label for="lf_rule_action" class="form-label fw-semibold fs-sm">{{ larafire_t('Action') }} <span class="text-danger">*</span></label>
            <select name="action" id="lf_rule_action" class="form-control form-control-sm select" required>
                @foreach ($actionLabels as $value => $label)
                    <option value="{{ $value }}" @selected($lfAction === $value) @if (in_array($value, $customOnly, true)) data-custom-only="1" @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="{{ larafire_col(4) }}">
            {!! \Larafire\Support\Form::label('sort_order', larafire_t('Priority'), ['class' => 'form-label fw-semibold fs-sm']) !!}
            {!! \Larafire\Support\Form::number('sort_order', old('sort_order', $rule->sort_order ?? 0), ['class' => 'form-control form-control-sm', 'min' => 0, 'max' => 9999]) !!}
            <div class="form-text">{{ larafire_t('Lower numbers are checked first.') }}</div>
        </div>
        @if ($engineReady)
            <div class="{{ larafire_col(4) }}">
                <label for="lf_rule_severity" class="form-label fw-semibold fs-sm">{{ larafire_t('Severity') }}</label>
                <select name="severity" id="lf_rule_severity" class="form-control form-control-sm select">
                    <option value="">{{ larafire_t('Default') }}</option>
                    @foreach (['low' => larafire_t('Low'), 'medium' => larafire_t('Medium'), 'high' => larafire_t('High')] as $value => $label)
                        <option value="{{ $value }}" @selected(old('severity', $rule->severity ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="form-text">{{ larafire_t('The level its log entries get.') }}</div>
            </div>
        @endif

        {{-- Pattern rules (built-in check groups) --}}
        <div class="{{ larafire_col(12) }}" data-lf-show="pattern">
            <div class="{{ larafire_grid() }}">
                <div class="{{ larafire_col(4) }}">
                    {!! \Larafire\Support\Form::label('match_type', larafire_t('Match type').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
                    {!! \Larafire\Support\Form::select('match_type', [
                        'regex' => larafire_t('Regex (PCRE)'),
                        'contains' => larafire_t('Contains (case-insensitive)'),
                        'wildcard' => larafire_t('Wildcard (* and ?)'),
                    ], old('match_type', in_array($rule->match_type ?? '', ['regex', 'contains', 'wildcard'], true) ? $rule->match_type : 'regex'), ['class' => 'form-control form-control-sm select']) !!}
                </div>
                <div class="{{ larafire_col(12) }}">
                    {!! \Larafire\Support\Form::label('pattern', larafire_t('Pattern / value').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
                    {!! \Larafire\Support\Form::textarea('pattern', old('pattern', ($rule?->isCustom() ? null : $rule?->pattern)), ['class' => 'form-control form-control-sm font-monospace', 'rows' => 3, 'placeholder' => larafire_t('#<\\s*script\\b#i  or  wp-admin*')]) !!}
                    <div class="form-text">
                        {!! larafire_t('Regex examples: <code>#union\\s+select#i</code> · Contains: <code>HTTrack</code> · Wildcard: <code>wp-admin*</code>') !!}
                    </div>
                </div>
            </div>
        </div>

        {{-- Custom rules: conditions --}}
        @if ($engineReady)
        <div class="{{ larafire_col(12) }}" data-lf-show="custom">
            <div class="border rounded p-3">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="fw-semibold fs-sm">{{ larafire_t('When the request matches') }}</span>
                    <select name="conditions[match]" class="form-control form-control-sm select w-auto" aria-label="{{ larafire_t('Match') }}">
                        <option value="all" @selected($lfConditions['match'] === 'all')>{{ larafire_t('all conditions') }}</option>
                        <option value="any" @selected($lfConditions['match'] === 'any')>{{ larafire_t('any condition') }}</option>
                    </select>
                </div>
                <div id="lf-conditions" data-keyed='@json($keyedFields ?? [])'>
                    @foreach ($lfConditions['items'] as $i => $item)
                        @include('firewall::rules._condition', ['i' => $i, 'item' => $item])
                    @endforeach
                </div>
                <template id="lf-condition-template">
                    @include('firewall::rules._condition', ['i' => '__I__', 'item' => ['field' => 'path', 'key' => null, 'operator' => 'equals', 'value' => '']])
                </template>
                <button type="button" class="btn btn-sm btn-light border mt-1" id="lf-add-condition">
                    <i class="{{ larafire_icon('ph-plus') }} me-1"></i>{{ larafire_t('Add condition') }}
                </button>
                @error('conditions')<div class="text-danger fs-sm mt-2">{{ $message }}</div>@enderror
                @foreach ($errors->get('conditions') as $conditionError)
                    @if (! $loop->first)<div class="text-danger fs-sm">{{ $conditionError }}</div>@endif
                @endforeach
                <div class="form-text mt-2">
                    {{ larafire_t('Lists take commas or new lines. IP lists take ranges such as 203.0.113.0/24. Country takes two-letter codes such as US, DE. Path wildcards: admin/* .') }}
                </div>
            </div>
        </div>

        {{-- Action options --}}
        <div class="{{ larafire_col(12) }}" data-lf-action="rate_limit">
            <div class="{{ larafire_grid() }}">
                <div class="{{ larafire_col(3) }}">
                    <label class="form-label fw-semibold fs-sm" for="lf_opt_limit">{{ larafire_t('Requests allowed') }}</label>
                    <input type="number" min="1" name="options[limit]" id="lf_opt_limit" class="form-control form-control-sm" value="{{ $lfOptions['limit'] ?? 60 }}">
                </div>
                <div class="{{ larafire_col(3) }}">
                    <label class="form-label fw-semibold fs-sm" for="lf_opt_window">{{ larafire_t('Per seconds') }}</label>
                    <input type="number" min="1" max="86400" name="options[window]" id="lf_opt_window" class="form-control form-control-sm" value="{{ $lfOptions['window'] ?? 60 }}">
                </div>
                <div class="{{ larafire_col(6) }} d-flex align-items-end">
                    <div class="form-text">{{ larafire_t('Per IP. Over the limit the request gets 429 Too Many Requests.') }}</div>
                </div>
            </div>
        </div>
        <div class="{{ larafire_col(4) }}" data-lf-action="ban">
            <label class="form-label fw-semibold fs-sm" for="lf_opt_ban">{{ larafire_t('Ban for (minutes)') }}</label>
            <input type="number" min="1" max="525600" name="options[ban_minutes]" id="lf_opt_ban" class="form-control form-control-sm" value="{{ $lfOptions['ban_minutes'] ?? 60 }}">
        </div>
        <div class="{{ larafire_col(12) }}" data-lf-action="score">
            <div class="{{ larafire_grid() }}">
                <div class="{{ larafire_col(3) }}">
                    <label class="form-label fw-semibold fs-sm" for="lf_opt_score">{{ larafire_t('Points') }}</label>
                    <input type="number" min="1" max="100" name="options[score]" id="lf_opt_score" class="form-control form-control-sm" value="{{ $lfOptions['score'] ?? 5 }}">
                </div>
                <div class="{{ larafire_col(9) }} d-flex align-items-end">
                    <div class="form-text">{{ larafire_t('Matching rules add their points to the request. Once the total reaches the anomaly threshold (:threshold), the request is blocked. OWASP CRS scores: critical 5, error 4, warning 3, notice 2.', ['threshold' => app(\Larafire\Services\FirewallConfig::class)->anomalyThreshold()]) }}</div>
                </div>
            </div>
        </div>
        <div class="{{ larafire_col(12) }}" data-lf-action="allow">
            <div class="border rounded p-3">
                <div class="fw-semibold fs-sm mb-1">{{ larafire_t('Skip these checks') }}</div>
                <div class="d-flex flex-wrap gap-3 mb-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="options[skip][]" value="*" id="lf_skip_all" @checked(in_array('*', $lfSkip, true))>
                        <label class="form-check-label" for="lf_skip_all">{{ larafire_t('All checks (not the IP block list)') }}</label>
                    </div>
                    @foreach ($checkLabels ?? [] as $check => $label)
                        <div class="form-check" data-lf-skip-one>
                            <input class="form-check-input" type="checkbox" name="options[skip][]" value="{{ $check }}" id="lf_skip_{{ $check }}" @checked(in_array($check, $lfSkip, true))>
                            <label class="form-check-label" for="lf_skip_{{ $check }}">{{ $label }}</label>
                        </div>
                    @endforeach
                </div>
                <label class="form-label fs-sm mb-1" for="lf_opt_skip_inputs">{{ larafire_t('Only these inputs (optional)') }}</label>
                <input type="text" name="options[skip_inputs]" id="lf_opt_skip_inputs" class="form-control form-control-sm" value="{{ $lfSkipInputs }}" placeholder="content, body">
                <div class="form-text">{{ larafire_t('Empty: the checks above do not run on matching requests. With input names: the checks still run but leave those inputs out (for a rich-text field, for example).') }}</div>
            </div>
        </div>

        {{-- Schedule --}}
        <div class="{{ larafire_col(6) }}">
            <label class="form-label fw-semibold fs-sm" for="lf_starts_at">{{ larafire_t('Active from') }}</label>
            <input type="datetime-local" name="starts_at" id="lf_starts_at" class="form-control form-control-sm @error('starts_at') is-invalid @enderror" value="{{ old('starts_at', $lfDate($rule?->starts_at)) }}">
            @error('starts_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="{{ larafire_col(6) }}">
            <label class="form-label fw-semibold fs-sm" for="lf_expires_at">{{ larafire_t('Expires at') }}</label>
            <input type="datetime-local" name="expires_at" id="lf_expires_at" class="form-control form-control-sm @error('expires_at') is-invalid @enderror" value="{{ old('expires_at', $lfDate($rule?->expires_at)) }}">
            @error('expires_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text">{{ larafire_t('Both optional. Server time:') }} {{ now()->format('Y-m-d H:i') }}</div>
        </div>
        <div class="{{ larafire_col(12) }}">
            <label class="form-label fw-semibold fs-sm" for="lf_description">{{ larafire_t('Notes') }}</label>
            <textarea name="description" id="lf_description" rows="2" class="form-control form-control-sm" placeholder="{{ larafire_t('Why this rule exists, ticket number…') }}">{{ old('description', $rule->description ?? '') }}</textarea>
        </div>
        @endif

        @php
            $lfChannels = old('channels', $rule?->channelList() ?? []);
            $lfScope = old('channel_scope', $lfChannels ? 'selected' : 'all');
            $channelOptions = $channelOptions ?? [];
        @endphp
        <div class="{{ larafire_col(12) }}" id="lf-rule-channels">
            <div class="form-label fw-semibold fs-sm mb-1">{{ larafire_t('Channels') }}</div>
            <div class="d-flex flex-wrap gap-3 mb-2">
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="channel_scope" id="channel_scope_all" value="all" @checked($lfScope === 'all')>
                    <label class="form-check-label" for="channel_scope_all">{{ larafire_t('All channels') }} <span class="text-muted">{{ larafire_t('(common rule)') }}</span></label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="channel_scope" id="channel_scope_selected" value="selected" @checked($lfScope === 'selected')>
                    <label class="form-check-label" for="channel_scope_selected">{{ larafire_t('Only selected channels') }}</label>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-3 ps-1" id="lf-rule-channel-list">
                @foreach ($channelOptions as $name => $option)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="channels[]" id="channel_{{ $name }}" value="{{ $name }}"
                            @checked(in_array($name, (array) $lfChannels, true)) @disabled($lfScope === 'all')>
                        <label class="form-check-label" for="channel_{{ $name }}">
                            {{ $option['label'] }}@unless ($option['on'])<span class="text-muted"> {{ larafire_t('(off)') }}</span>@endunless
                        </label>
                    </div>
                @endforeach
            </div>
            @error('channels')<div class="text-danger fs-sm mt-1">{{ $message }}</div>@enderror
            @error('channels.*')<div class="text-danger fs-sm mt-1">{{ $message }}</div>@enderror
            <div class="form-text">
                {{ larafire_t('A common rule checks every channel. A rule limited to channels only checks requests on those channels. If a channel has no rules of this group at all, the built-in patterns protect it.') }}
            </div>
        </div>
        <div class="{{ larafire_col(12) }}">
            <div class="form-check form-switch">
                <input type="hidden" name="is_enabled" value="0">
                <input type="checkbox" class="form-check-input" name="is_enabled" id="is_enabled" value="1"
                    {{ old('is_enabled', $rule->is_enabled ?? true) ? 'checked' : '' }}>
                <label class="form-check-label fw-semibold" for="is_enabled">{{ larafire_t('Rule enabled') }}</label>
            </div>
        </div>
    </div>
</x-form-section>

<script>
(function () {
    const form = document.getElementById('lf-rule-form');
    if (! form) { return; }
    const group = document.getElementById('lf_rule_group');
    const action = document.getElementById('lf_rule_action');
    const show = function (el, on) {
        el.style.display = on ? '' : 'none';
        el.querySelectorAll('input, select, textarea').forEach(function (input) {
            if (input.closest('[data-lf-show], [data-lf-action]') === el || ! on) { input.disabled = ! on; }
        });
    };
    const sync = function () {
        const custom = group.value === 'custom';
        form.querySelectorAll('[data-lf-show]').forEach(function (el) { show(el, el.dataset.lfShow === (custom ? 'custom' : 'pattern')); });
        action.querySelectorAll('option[data-custom-only]').forEach(function (o) { o.hidden = ! custom; o.disabled = ! custom; });
        if (! custom && action.selectedOptions[0] && action.selectedOptions[0].disabled) { action.value = 'block'; }
        form.querySelectorAll('[data-lf-action]').forEach(function (el) { show(el, custom && el.dataset.lfAction === action.value); });
        const all = document.getElementById('lf_skip_all');
        if (all) { form.querySelectorAll('[data-lf-skip-one] input').forEach(function (cb) { cb.disabled = all.disabled || all.checked; }); }
        document.querySelectorAll('textarea[name="pattern"]').forEach(function (t) { t.required = ! custom; });
    };
    group.addEventListener('change', sync);
    action.addEventListener('change', sync);
    form.addEventListener('change', function (e) { if (e.target && e.target.id === 'lf_skip_all') { sync(); } });

    // Condition rows.
    const list = document.getElementById('lf-conditions');
    const template = document.getElementById('lf-condition-template');
    if (list && template) {
        const keyed = JSON.parse(list.dataset.keyed || '[]');
        let next = list.children.length;
        const syncRow = function (row) {
            const field = row.querySelector('[data-lf-field]').value;
            const op = row.querySelector('[data-lf-op]').value;
            const key = row.querySelector('[data-lf-key]');
            key.style.display = keyed.indexOf(field) >= 0 ? '' : 'none';
            key.disabled = keyed.indexOf(field) < 0;
            row.querySelector('[data-lf-value]').style.visibility = (op === 'exists' || op === 'not_exists') ? 'hidden' : 'visible';
        };
        list.querySelectorAll('[data-lf-condition]').forEach(syncRow);
        list.addEventListener('change', function (e) { const row = e.target.closest('[data-lf-condition]'); if (row) { syncRow(row); } });
        list.addEventListener('click', function (e) {
            const remove = e.target.closest('[data-lf-remove]');
            if (remove && list.children.length > 1) { remove.closest('[data-lf-condition]').remove(); }
        });
        document.getElementById('lf-add-condition').addEventListener('click', function () {
            const html = template.innerHTML.replace(/__I__/g, String(next++));
            list.insertAdjacentHTML('beforeend', html);
            syncRow(list.lastElementChild);
        });
    }

    const box = document.getElementById('lf-rule-channels');
    if (box) {
        const syncChannels = function () {
            const selected = document.getElementById('channel_scope_selected').checked;
            box.querySelectorAll('input[name="channels[]"]').forEach(function (cb) { cb.disabled = ! selected; });
        };
        box.querySelectorAll('input[name="channel_scope"]').forEach(function (r) { r.addEventListener('change', syncChannels); });
        syncChannels();
    }
    sync();
})();
</script>
