{{-- One report schedule. $i is its index ("__INDEX__" in the template), $row its values. --}}
@php
    $p = "schedules[{$i}]";
    $uid = 'lf-s-'.$i;
    $recipients = $row['recipients'] ?? '';
    $recipients = is_array($recipients) ? implode(', ', $recipients) : (string) $recipients;
    $enabled = filter_var($row['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $frequency = (string) ($row['frequency'] ?? 'daily');
    $status = $row['status'] ?? null;
    $err = fn (string $field): ?string => is_int($i) ? ($errors->first("schedules.{$i}.{$field}") ?: null) : null;
@endphp
<div class="lf-schedule" data-lf-schedule>
    <input type="hidden" name="{{ $p }}[id]" value="{{ $row['id'] ?? '' }}" data-lf-id>

    <div class="d-flex align-items-center gap-2 mb-2">
        <span class="lf-schedule-num">{{ is_int($i) ? $i + 1 : '' }}</span>
        <input type="text" name="{{ $p }}[name]" value="{{ $row['name'] ?? '' }}" maxlength="60"
            class="form-control form-control-sm flex-grow-1" style="min-width:0"
            placeholder="{{ larafire_t('Name (optional), e.g. Weekly summary for managers') }}"
            aria-label="{{ larafire_t('Name') }}">
        <div class="form-check form-switch mb-0 flex-shrink-0" title="{{ larafire_t('Enabled') }}">
            <input type="hidden" name="{{ $p }}[enabled]" value="0">
            <input type="checkbox" class="form-check-input" name="{{ $p }}[enabled]" value="1" id="{{ $uid }}-enabled"
                data-lf-enabled {{ $enabled ? 'checked' : '' }} aria-label="{{ larafire_t('Enabled') }}">
        </div>
        <button type="button" class="btn btn-sm btn-light border lf-schedule-remove flex-shrink-0"
            title="{{ larafire_t('Delete') }}" aria-label="{{ larafire_t('Delete') }}">
            <i class="{{ larafire_icon('ph-trash') }}"></i>
        </button>
    </div>

    <div class="{{ larafire_grid() }}">
        <div class="{{ larafire_col(6) }}">
            <label class="form-label fs-sm" for="{{ $uid }}-frequency">{{ larafire_t('Frequency') }}</label>
            <select name="{{ $p }}[frequency]" id="{{ $uid }}-frequency" class="form-control form-control-sm" data-lf-frequency>
                <option value="daily" @selected($frequency === 'daily')>{{ larafire_t('Daily') }}</option>
                <option value="weekly" @selected($frequency === 'weekly')>{{ larafire_t('Weekly') }}</option>
            </select>
        </div>
        <div class="{{ larafire_col(6) }}" data-lf-weekday>
            <label class="form-label fs-sm" for="{{ $uid }}-day">{{ larafire_t('Weekday') }}</label>
            <select name="{{ $p }}[day_of_week]" id="{{ $uid }}-day" class="form-control form-control-sm">
                @foreach ($weekdays as $value => $label)
                    <option value="{{ $value }}" @selected((int) ($row['day_of_week'] ?? 1) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="{{ larafire_col(6) }}">
            <label class="form-label fs-sm" for="{{ $uid }}-time">{{ larafire_t('Send at') }}</label>
            <input type="time" name="{{ $p }}[time]" id="{{ $uid }}-time" value="{{ $row['time'] ?? '09:00' }}" class="form-control form-control-sm">
        </div>
        <div class="{{ larafire_col(6) }}">
            <label class="form-label fs-sm" for="{{ $uid }}-days">{{ larafire_t('Report covers (days)') }}</label>
            <input type="number" name="{{ $p }}[period_days]" id="{{ $uid }}-days" value="{{ $row['period_days'] ?? 7 }}" min="1" max="90" class="form-control form-control-sm">
        </div>
        <div class="{{ larafire_col(6) }}">
            <label class="form-label fs-sm" for="{{ $uid }}-format">{{ larafire_t('Delivery format') }}</label>
            <select name="{{ $p }}[format]" id="{{ $uid }}-format" class="form-control form-control-sm">
                @foreach ($formats as $value => $label)
                    <option value="{{ $value }}" @selected(($row['format'] ?? 'both') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="{{ larafire_col(12) }}">
            <label class="form-label fs-sm" for="{{ $uid }}-to">{{ larafire_t('Recipients') }}</label>
            <input type="text" name="{{ $p }}[recipients]" id="{{ $uid }}-to" value="{{ $recipients }}" maxlength="1000"
                class="form-control form-control-sm {{ $err('recipients') ? 'is-invalid' : '' }}"
                placeholder="{{ ($notifyMailTo ?? '') !== '' ? $notifyMailTo : larafire_t('security@example.com') }}" autocomplete="off">
            @if ($err('recipients'))
                <div class="invalid-feedback d-block">{{ $err('recipients') }}</div>
            @else
                <div class="form-text">{{ larafire_t('Comma-separated. Leave empty to send to the recipients above.') }}</div>
            @endif
        </div>
    </div>

    @if ($status && (! empty($status['next_at']) || ! empty($row['last_sent_at'])))
        <div class="fs-xs text-muted mt-2">
            @if (! empty($status['next_at']))
                {{ larafire_t('Next auto-send: :time', ['time' => $status['next_at']]) }}
            @endif
            @if (! empty($row['last_sent_at']))
                · {{ larafire_t('Last sent: :time', ['time' => \Illuminate\Support\Carbon::parse($row['last_sent_at'])->diffForHumans()]) }}
            @endif
        </div>
    @endif
</div>
