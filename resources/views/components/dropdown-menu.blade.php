@props(['label' => null])

<div class="dropdown d-inline-flex">
    <button type="button"
            class="btn btn-sm btn-light border"
            data-bs-toggle="dropdown"
            aria-expanded="false"
            title="{{ $label ?? __('firewall::ui.actions') }}">
        <i class="{{ larafire_icon('ph-dots-three-vertical') }}"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-end">
        {{ $slot }}
    </div>
</div>
