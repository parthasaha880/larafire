@props(['resetRoute' => null])

@php
    $reset = $resetRoute ?? url()->current();
@endphp

<div class="card border-0 shadow-sm mb-3">
    <form method="GET" action="{{ url()->current() }}">
        <div class="card-body">
            <div class="{{ larafire_grid() }} align-items-end">
                {{ $slot }}
            </div>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="{{ $reset }}" class="btn btn-sm btn-light border">{{ larafire_t('Reset') }}</a>
                <button type="submit" class="btn btn-sm btn-primary">{{ larafire_t('Filter') }}</button>
            </div>
        </div>
    </form>
</div>
