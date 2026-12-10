@props([
    'title' => '',
    'subtitle' => null,
    'icon' => 'ph-shield-checkered',
    'backUrl' => null,
    'backLabel' => null,
])

<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
    <div class="d-flex align-items-start gap-3">
        <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0"
             style="width:42px;height:42px;background:var(--lf-accent-soft);color:var(--lf-accent);">
            <i class="{{ $icon }} fs-4"></i>
        </div>
        <div>
            <h1 class="h4 mb-1 fw-semibold">{{ $title }}</h1>
            @if ($subtitle)
                <p class="text-muted mb-0 small">{{ $subtitle }}</p>
            @endif
            @if ($backUrl)
                <a href="{{ $backUrl }}" class="small text-decoration-none mt-1 d-inline-block">
                    ← {{ $backLabel ?? __('firewall::ui.back_to_list') }}
                </a>
            @endif
        </div>
    </div>
    @isset($actions)
        <div>{{ $actions }}</div>
    @endisset
</div>
