{{-- Alert channels: Slack, Teams, Telegram, webhook (inside the settings form). --}}
@php
    $lfCh = $alerts['channels'];
    $lfSaved = fn (string $name, string $field): bool => (string) ($lfCh[$name][$field] ?? '') !== '';
    $lfChannelMeta = [
        'slack' => ['Slack', 'ph-slack-logo', [['url', larafire_t('Incoming webhook URL'), 'https://hooks.slack.com/services/…']]],
        'teams' => ['Microsoft Teams', 'ph-microsoft-teams-logo', [['url', larafire_t('Webhook URL (Workflows or incoming webhook)'), 'https://…']]],
        'telegram' => ['Telegram', 'ph-telegram-logo', [['token', larafire_t('Bot token'), '123456:ABC…'], ['chat_id', larafire_t('Chat ID'), '-1001234567890']]],
        'webhook' => [larafire_t('Webhook'), 'ph-plugs-connected', [['url', larafire_t('URL (receives JSON)'), 'https://…'], ['secret', larafire_t('Signing secret (optional)'), '']]],
    ];
@endphp
<x-form-section :title="larafire_t('Alert channels')" :icon="larafire_icon('ph-bell-ringing')">
    <input type="hidden" name="alerts[present]" value="1">
    <p class="form-text mt-0">{{ larafire_t('Alerts go to every channel that is on, and to the email recipients when "Notify on attack" is on.') }}</p>

    <div class="{{ larafire_grid() }} mb-3">
        <div class="{{ larafire_col(4) }}">
            <label class="form-label fs-sm fw-semibold" for="lf_alert_level">{{ larafire_t('Attacks from level') }}</label>
            <select name="alerts[min_level]" id="lf_alert_level" class="form-control form-control-sm select">
                @foreach (['low' => larafire_t('Low and up'), 'medium' => larafire_t('Medium and up'), 'high' => larafire_t('High only')] as $lfValue => $lfLabel)
                    <option value="{{ $lfValue }}" @selected($alerts['min_level'] === $lfValue)>{{ $lfLabel }}</option>
                @endforeach
            </select>
        </div>
        <div class="{{ larafire_col(4) }}">
            <label class="form-label fs-sm fw-semibold" for="lf_alert_throttle">{{ larafire_t('Same alert at most every (minutes)') }}</label>
            <input type="number" min="0" max="1440" name="alerts[throttle_minutes]" id="lf_alert_throttle" class="form-control form-control-sm" value="{{ $alerts['throttle_minutes'] }}">
        </div>
        <div class="{{ larafire_col(4) }}">
            <label class="form-label fs-sm fw-semibold" for="lf_alert_max">{{ larafire_t('Alerts per hour, at most') }}</label>
            <input type="number" min="1" max="1000" name="alerts[max_per_hour]" id="lf_alert_max" class="form-control form-control-sm" value="{{ $alerts['max_per_hour'] }}">
        </div>
    </div>

    @php
        $lfDelivery = $alertDelivery ?? ['mode' => 'after_response', 'connection' => 'sync', 'queue' => null, 'driver' => 'sync'];
    @endphp
    <div class="mb-3">
        <label class="form-label fs-sm fw-semibold" for="lf_alert_delivery">{{ larafire_t('Send alerts') }}</label>
        <select name="alerts[delivery]" id="lf_alert_delivery" class="form-control form-control-sm select" style="max-width:28rem">
            @foreach (['auto' => larafire_t('Automatic: through the queue when the app has a queue worker'), 'queue' => larafire_t('Through the queue (retried if a channel is down)'), 'after_response' => larafire_t('Right after the response (no queue worker needed)')] as $lfValue => $lfLabel)
                <option value="{{ $lfValue }}" @selected(($alerts['delivery'] ?? 'auto') === $lfValue)>{{ $lfLabel }}</option>
            @endforeach
        </select>
        <div class="form-text">
            @if ($lfDelivery['mode'] === 'queue')
                {{ larafire_t('Now: queue connection :connection (:driver), queue :queue. A queue worker must run: php artisan queue:work', ['connection' => $lfDelivery['connection'], 'driver' => $lfDelivery['driver'], 'queue' => $lfDelivery['queue'] ?? 'default']) }}
            @elseif (($lfDelivery['chosen'] ?? 'auto') === 'after_response')
                {{ larafire_t('Now: right after the response.') }}
            @else
                {{ larafire_t('Now: right after the response. Your queue connection is :driver, so there is no worker to send them.', ['driver' => $lfDelivery['driver']]) }}
            @endif
        </div>
    </div>

    <div class="fw-semibold fs-sm mb-1">{{ larafire_t('Send an alert for') }}</div>
    <div class="d-flex flex-wrap gap-3 mb-3">
        @foreach (['attack' => larafire_t('Attacks'), 'ban' => larafire_t('Automatic IP bans'), 'failure' => larafire_t('Check failures'), 'lockdown' => larafire_t('Lockdown on / off')] as $lfEvent => $lfLabel)
            <div class="form-check">
                <input type="hidden" name="alerts[events][{{ $lfEvent }}]" value="0">
                <input class="form-check-input" type="checkbox" name="alerts[events][{{ $lfEvent }}]" value="1" id="lf_alert_ev_{{ $lfEvent }}" @checked($alerts['events'][$lfEvent] ?? true)>
                <label class="form-check-label fs-sm" for="lf_alert_ev_{{ $lfEvent }}">{{ $lfLabel }}</label>
            </div>
        @endforeach
    </div>

    @foreach ($lfChannelMeta as $lfName => [$lfTitle, $lfIcon, $lfFields])
        <div class="border rounded p-2 mb-2">
            <div class="form-check form-switch mb-0">
                <input type="hidden" name="alerts[channels][{{ $lfName }}][enabled]" value="0">
                <input class="form-check-input" type="checkbox" name="alerts[channels][{{ $lfName }}][enabled]" value="1" id="lf_alert_{{ $lfName }}"
                    @checked(! empty($lfCh[$lfName]['enabled'])) data-bs-toggle="collapse" data-bs-target="#lf_alert_{{ $lfName }}_fields">
                <label class="form-check-label fw-semibold fs-sm" for="lf_alert_{{ $lfName }}"><i class="{{ larafire_icon($lfIcon) }} me-1"></i>{{ $lfTitle }}</label>
            </div>
            <div class="collapse {{ ! empty($lfCh[$lfName]['enabled']) ? 'show' : '' }}" id="lf_alert_{{ $lfName }}_fields">
                <div class="{{ larafire_grid() }} mt-2">
                    @foreach ($lfFields as [$lfField, $lfLabel, $lfPlaceholder])
                        <div class="{{ larafire_col(count($lfFields) > 1 ? 6 : 12) }}">
                            <label class="form-label fs-sm mb-1" for="lf_alert_{{ $lfName }}_{{ $lfField }}">{{ $lfLabel }}</label>
                            @if ($lfField === 'chat_id')
                                <input type="text" name="alerts[channels][{{ $lfName }}][{{ $lfField }}]" id="lf_alert_{{ $lfName }}_{{ $lfField }}" class="form-control form-control-sm" value="{{ $lfCh[$lfName]['chat_id'] ?? '' }}" placeholder="{{ $lfPlaceholder }}" autocomplete="off">
                            @else
                                <input type="password" name="alerts[channels][{{ $lfName }}][{{ $lfField }}]" id="lf_alert_{{ $lfName }}_{{ $lfField }}" class="form-control form-control-sm @error('alerts.channels.'.$lfName.'.'.$lfField) is-invalid @enderror" value=""
                                    placeholder="{{ $lfSaved($lfName, $lfField) ? larafire_t('Saved; leave empty to keep') : $lfPlaceholder }}" autocomplete="new-password">
                                @error('alerts.channels.'.$lfName.'.'.$lfField)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @endif
                        </div>
                    @endforeach
                </div>
                @if ($lfName === 'webhook')
                    <div class="form-text">{!! larafire_t('JSON with the event and its details. With a secret, the header <code>X-Larafire-Signature: sha256=…</code> is the HMAC of the body.') !!}</div>
                @endif
            </div>
        </div>
    @endforeach
    <div class="form-text mb-2">{{ larafire_t('URLs, tokens and secrets are stored encrypted with your app key.') }}</div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <button type="submit" class="btn btn-sm btn-light border py-0" formaction="{{ route('admin.firewall.settings.test-alert') }}" formnovalidate>
            <i class="{{ larafire_icon('ph-paper-plane-tilt') }} me-1"></i> {{ larafire_t('Send test alert') }}
        </button>
        <span class="fs-xs text-muted">{{ larafire_t('Uses the saved settings: save first.') }}</span>
    </div>
</x-form-section>
