@props(['title' => '', 'icon' => 'ph-shield-checkered'])
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-transparent border-0 pt-3 pb-0">
        <div class="d-flex align-items-center gap-2">
            <i class="{{ $icon }} text-primary"></i>
            <h2 class="h6 mb-0">{{ $title }}</h2>
        </div>
    </div>
    <div class="card-body">
        {{ $slot }}
    </div>
</div>
