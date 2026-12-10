@props(['title' => '', 'data' => null])
<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent border-0 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 class="h6 mb-0">{{ $title }}</h2>
        @isset($actions)
            <div>{{ $actions }}</div>
        @endisset
    </div>
    <div class="card-body pt-0">
        {{ $slot }}
        @if ($data)
            <div class="mt-3">{{ $data->links() }}</div>
        @endif
    </div>
</div>
