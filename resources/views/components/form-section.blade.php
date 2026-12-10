@props(['title' => '', 'icon' => 'ph-shield-checkered'])

<div class="card mb-3">
    <div class="card-header">
        <div class="card-title d-flex align-items-center gap-2 mb-0 h6">
            @if (larafire_ui()->usesHostChrome())
                <span class="fd-icon-tile fd-icon-tile-sm"><i class="{{ larafire_icon($icon) }}"></i></span>
            @else
                <span class="rounded d-inline-flex align-items-center justify-content-center text-primary bg-primary bg-opacity-10" style="width:2rem;height:2rem;">
                    <i class="{{ larafire_icon($icon) }}"></i>
                </span>
            @endif
            {{ $title }}
        </div>
    </div>
    <div class="card-body">
        {{ $slot }}
    </div>
</div>