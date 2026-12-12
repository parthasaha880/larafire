@php
    $rule = $rule ?? null;
@endphp

<x-form-section title="Rule details" icon="ph ph-shield-checkered">
    <div class="{{ larafire_grid() }}">
        <div class="{{ larafire_col(6) }}">
            {!! \Larafire\Support\Form::label('group', 'Group <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::select('group', $ruleLabels, old('group', $rule->group ?? 'xss'), ['class' => 'form-control form-control-sm select', 'required']) !!}
            <div class="form-text">Which WAF detector this pattern belongs to.</div>
        </div>
        <div class="{{ larafire_col(6) }}">
            {!! \Larafire\Support\Form::label('name', 'Name <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::text('name', old('name', $rule->name ?? null), ['class' => 'form-control form-control-sm', 'placeholder' => 'e.g. Block script tags', 'required']) !!}
        </div>
        <div class="{{ larafire_col(4) }}">
            {!! \Larafire\Support\Form::label('action', 'Action <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::select('action', ['block' => 'Block', 'allow' => 'Allow'], old('action', $rule->action ?? 'block'), ['class' => 'form-control form-control-sm select', 'required']) !!}
        </div>
        <div class="{{ larafire_col(4) }}">
            {!! \Larafire\Support\Form::label('match_type', 'Match type <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::select('match_type', [
                'regex' => 'Regex (PCRE)',
                'contains' => 'Contains (case-insensitive)',
                'wildcard' => 'Wildcard (* and ?)',
            ], old('match_type', $rule->match_type ?? 'regex'), ['class' => 'form-control form-control-sm select', 'required']) !!}
        </div>
        <div class="{{ larafire_col(4) }}">
            {!! \Larafire\Support\Form::label('sort_order', 'Sort order', ['class' => 'form-label fw-semibold fs-sm']) !!}
            {!! \Larafire\Support\Form::number('sort_order', old('sort_order', $rule->sort_order ?? 0), ['class' => 'form-control form-control-sm', 'min' => 0]) !!}
        </div>
        <div class="{{ larafire_col(12) }}">
            {!! \Larafire\Support\Form::label('pattern', 'Pattern / value <span class="text-danger">*</span>', ['class' => 'form-label fw-semibold fs-sm'], false) !!}
            {!! \Larafire\Support\Form::textarea('pattern', old('pattern', $rule->pattern ?? null), ['class' => 'form-control form-control-sm font-monospace', 'rows' => 3, 'placeholder' => '#<\\s*script\\b#i  or  wp-admin*', 'required']) !!}
            <div class="form-text">
                Regex examples: <code>#union\s+select#i</code> · Contains: <code>HTTrack</code> · Wildcard: <code>wp-admin*</code>
            </div>
        </div>
        <div class="{{ larafire_col(12) }}">
            <div class="form-check form-switch">
                <input type="hidden" name="is_enabled" value="0">
                <input type="checkbox" class="form-check-input" name="is_enabled" id="is_enabled" value="1"
                    {{ old('is_enabled', $rule->is_enabled ?? true) ? 'checked' : '' }}>
                <label class="form-check-label fw-semibold" for="is_enabled">Rule enabled</label>
            </div>
        </div>
    </div>
</x-form-section>
