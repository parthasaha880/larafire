@php
    $fieldLabels = $fieldLabels ?? \Larafire\Support\RuleConditions::fieldLabels();
    $operatorLabels = $operatorLabels ?? \Larafire\Support\RuleConditions::operatorLabels();
@endphp
<div class="d-flex flex-wrap align-items-start gap-2 mb-2" data-lf-condition>
    <select name="conditions[items][{{ $i }}][field]" class="form-control form-control-sm select" style="max-width:11rem" data-lf-field aria-label="{{ larafire_t('Field') }}">
        @foreach ($fieldLabels as $value => $label)
            <option value="{{ $value }}" @selected(($item['field'] ?? '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <input type="text" name="conditions[items][{{ $i }}][key]" value="{{ $item['key'] ?? '' }}" class="form-control form-control-sm" style="max-width:10rem" placeholder="{{ larafire_t('Name') }}" data-lf-key aria-label="{{ larafire_t('Name') }}">
    <select name="conditions[items][{{ $i }}][operator]" class="form-control form-control-sm select" style="max-width:11rem" data-lf-op aria-label="{{ larafire_t('Operator') }}">
        @foreach ($operatorLabels as $value => $label)
            <option value="{{ $value }}" @selected(($item['operator'] ?? '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <input type="text" name="conditions[items][{{ $i }}][value]" value="{{ $item['value'] ?? '' }}" class="form-control form-control-sm font-monospace flex-grow-1" style="min-width:12rem;width:auto" placeholder="{{ larafire_t('Value') }}" data-lf-value aria-label="{{ larafire_t('Value') }}">
    @foreach ((array) ($item['transform'] ?? []) as $lfStep)
        <input type="hidden" name="conditions[items][{{ $i }}][transform][]" value="{{ $lfStep }}">
    @endforeach
    @if (! empty($item['transform']))
        <span class="badge bg-light text-muted border align-self-center" title="{{ larafire_t('The value is decoded first: :steps', ['steps' => implode(', ', (array) $item['transform'])]) }}"><i class="{{ larafire_icon('ph-funnel') }}"></i> {{ count((array) $item['transform']) }}</span>
    @endif
    <button type="button" class="btn btn-sm btn-light border" data-lf-remove title="{{ larafire_t('Remove') }}" aria-label="{{ larafire_t('Remove') }}">
        <i class="{{ larafire_icon('ph-x') }}"></i>
    </button>
</div>
