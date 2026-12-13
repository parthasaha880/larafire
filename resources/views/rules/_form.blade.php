@php
    $rule = $rule ?? null;
@endphp

<x-form-section :title="larafire_t('Rule details')" icon="ph ph-shield-checkered">
    <div class="{{ larafire_grid() }}">
        <div class="{{ larafire_col(6) }}">
            {!! \Larafire\Support\Form::label('group', larafire_t('Group').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::select('group', $ruleLabels, old('group', $rule->group ?? 'xss'), ['class' => 'form-control form-control-sm select', 'required']) !!}
            <div class="form-text">{{ larafire_t('Which WAF detector this pattern belongs to.') }}</div>
        </div>
        <div class="{{ larafire_col(6) }}">
            {!! \Larafire\Support\Form::label('name', larafire_t('Name').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::text('name', old('name', $rule->name ?? null), ['class' => 'form-control form-control-sm', 'placeholder' => larafire_t('e.g. Block script tags'), 'required']) !!}
        </div>
        <div class="{{ larafire_col(4) }}">
            {!! \Larafire\Support\Form::label('action', larafire_t('Action').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::select('action', ['block' => larafire_t('Block'), 'allow' => larafire_t('Allow')], old('action', $rule->action ?? 'block'), ['class' => 'form-control form-control-sm select', 'required']) !!}
        </div>
        <div class="{{ larafire_col(4) }}">
            {!! \Larafire\Support\Form::label('match_type', larafire_t('Match type').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::select('match_type', [
                'regex' => larafire_t('Regex (PCRE)'),
                'contains' => larafire_t('Contains (case-insensitive)'),
                'wildcard' => larafire_t('Wildcard (* and ?)'),
            ], old('match_type', $rule->match_type ?? 'regex'), ['class' => 'form-control form-control-sm select', 'required']) !!}
        </div>
        <div class="{{ larafire_col(4) }}">
            {!! \Larafire\Support\Form::label('sort_order', larafire_t('Sort order'), ['class' => 'form-label fw-semibold fs-sm']) !!}
            {!! \Larafire\Support\Form::number('sort_order', old('sort_order', $rule->sort_order ?? 0), ['class' => 'form-control form-control-sm', 'min' => 0]) !!}
        </div>
        <div class="{{ larafire_col(12) }}">
            {!! \Larafire\Support\Form::label('pattern', larafire_t('Pattern / value').' <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::textarea('pattern', old('pattern', $rule->pattern ?? null), ['class' => 'form-control form-control-sm font-monospace', 'rows' => 3, 'placeholder' => larafire_t('#<\\s*script\\b#i  or  wp-admin*'), 'required']) !!}
            <div class="form-text">
                {!! larafire_t('Regex examples: <code>#union\\s+select#i</code> · Contains: <code>HTTrack</code> · Wildcard: <code>wp-admin*</code>') !!}
            </div>
        </div>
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
        <script>
        (function () {
            const box = document.getElementById('lf-rule-channels');
            if (! box) { return; }
            const sync = function () {
                const selected = document.getElementById('channel_scope_selected').checked;
                box.querySelectorAll('input[name="channels[]"]').forEach(function (cb) { cb.disabled = ! selected; });
            };
            box.querySelectorAll('input[name="channel_scope"]').forEach(function (r) { r.addEventListener('change', sync); });
            sync();
        })();
        </script>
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
