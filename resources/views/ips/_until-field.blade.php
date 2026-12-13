@php
    $lfWhitelist = ($type ?? 'blacklist') === \Larafire\Models\FirewallIp::TYPE_WHITELIST;
    $lfUntilText = [
        'blacklist' => [
            'label' => larafire_t('Blocked until'),
            'help' => larafire_t('Optional. Leave empty to block permanently.'),
        ],
        'whitelist' => [
            'label' => larafire_t('Whitelisted until'),
            'help' => larafire_t('Optional. Leave empty to whitelist permanently. After this date the IP is no longer whitelisted and is checked like any visitor.'),
        ],
    ];
    $lfText = $lfUntilText[$lfWhitelist ? 'whitelist' : 'blacklist'];
@endphp

{{-- One expiry date for both lists (stored as blocked_until): its label follows the Type select. --}}
<div class="{{ larafire_col(6) }}">
    <label for="blocked_until" class="form-label fw-semibold fs-sm" id="lf-until-label">{{ $lfText['label'] }}</label>
    {!! \Larafire\Support\Form::datetimeLocal('blocked_until', $value ?? null, ['class' => 'form-control form-control-sm']) !!}
    <div class="form-text" id="lf-until-help">{{ $lfText['help'] }}</div>
</div>

<script>
(function () {
    const text = @json($lfUntilText);

    function init() {
        const type = document.getElementById('type');
        const until = document.getElementById('blocked_until');
        const label = document.getElementById('lf-until-label');
        const help = document.getElementById('lf-until-help');

        if (! type || ! until || ! label || ! help) {
            return;
        }

        let current = type.value;

        const sync = function () {
            if (type.value === current) {
                return;
            }

            current = type.value;
            const t = text[current] || text.blacklist;
            label.textContent = t.label;
            help.textContent = t.help;
            // A date picked for the other list means something else here: start empty.
            until.value = '';
        };

        type.addEventListener('change', sync);
        type.addEventListener('input', sync);

        // Select plugins (select2, choices…) fire jQuery events, not native ones.
        if (window.jQuery) {
            window.jQuery(type).on('change', sync);
        }
    }

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
})();
</script>
