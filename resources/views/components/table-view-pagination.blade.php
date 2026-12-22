@props([
    'title' => '',
    'data' => null,
    'emptyMessage' => null,
    'emptyIcon' => 'ph ph-tray',
])

@php
    $emptyMessage = $emptyMessage ?? larafire_t('No records found.');
    $isPaginator = isset($data) && method_exists($data, 'total');
    $hasRows = isset($data) && ($isPaginator ? $data->total() > 0 : count($data) > 0);
    $totalCount = isset($data) ? ($isPaginator ? $data->total() : count($data)) : 0;
@endphp

{{-- Universal list card: same structure Foundation hosts expect. --}}
<div class="card">
    <div class="card-header">
        <h2 class="card-title">{{ $title }}</h2>
        @if ($hasRows)
            <span class="badge badge-secondary text-muted">{{ number_format($totalCount) }}</span>
        @endif
        <div class="d-flex align-items-center gap-2 flex-wrap ms-auto">
            @isset($actions)
                {{ $actions }}
            @endisset
        </div>
    </div>
    <div class="card-body p-0">
        @if ($hasRows)
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    {{ $slot }}
                </table>
            </div>
            @if ($isPaginator)
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-top">
                    <span class="small text-muted">
                        {{ $data->firstItem() }}–{{ $data->lastItem() }} / {{ number_format($data->total()) }}
                    </span>
                    <div>{{ $data->withQueryString()->links('firewall::partials.pagination') }}</div>
                </div>
            @endif
        @else
            <div class="text-center text-muted py-5">
                <i class="{{ larafire_icon($emptyIcon) }} d-block mb-2" style="font-size:1.75rem;"></i>
                <div>{{ $emptyMessage }}</div>
                @isset($emptyAction)
                    <div class="mt-3">{{ $emptyAction }}</div>
                @endisset
            </div>
        @endif
    </div>
</div>
