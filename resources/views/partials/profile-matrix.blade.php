@php
    // Shared by Settings → Protection profile and the Manual.
    $matrixRules = \Larafire\Support\ProtectionProfiles::MANAGED_RULES;
    $needsList = ['referrer' => 'needs allow/block list', 'swear' => 'needs word list'];
@endphp
<div class="table-responsive">
    <table class="table table-sm align-middle mb-0 lf-matrix">
        <thead>
            <tr>
                <th scope="col" class="fs-sm">Capability</th>
                @foreach ($profiles as $key => $meta)
                    <th scope="col" class="text-center fs-sm" data-profile-col="{{ $key }}">
                        {{ $meta['label'] }}
                        <div class="fs-xs text-muted fw-normal">{{ $meta['tagline'] }}</div>
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            <tr class="lf-matrix-group"><th colspan="{{ count($profiles) + 1 }}" class="fs-xs text-uppercase text-muted">Detection rules</th></tr>
            @foreach ($matrixRules as $rule)
                <tr>
                    <th scope="row" class="fw-normal fs-sm">
                        {{ $ruleLabels[$rule] ?? strtoupper($rule) }}
                        @isset($needsList[$rule])
                            <span class="fs-xs text-muted">({{ $needsList[$rule] }})</span>
                        @endisset
                    </th>
                    @foreach ($profiles as $key => $meta)
                        <td class="text-center" data-profile-col="{{ $key }}">
                            @if ($meta['rules'] === null)
                                <span class="fs-xs text-muted">Your choice</span>
                            @elseif ($meta['rules'][$rule] ?? false)
                                <i class="{{ larafire_icon('ph-check-circle') }} text-success" aria-hidden="true"></i>
                                <span class="visually-hidden">On</span>
                            @else
                                <i class="{{ larafire_icon('ph-minus') }} text-muted" aria-hidden="true"></i>
                                <span class="visually-hidden">Off</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach

            <tr class="lf-matrix-group"><th colspan="{{ count($profiles) + 1 }}" class="fs-xs text-uppercase text-muted">Auto-block (hits within window → block duration)</th></tr>
            @foreach (['sqli' => 'Attack detectors (SQLi, XSS, LFI, …)', 'url' => 'Suspicious path scanner', 'login' => 'Failed logins'] as $rule => $label)
                <tr>
                    <th scope="row" class="fw-normal fs-sm">{{ $label }}</th>
                    @foreach ($profiles as $key => $meta)
                        <td class="text-center fs-xs text-nowrap" data-profile-col="{{ $key }}">
                            @if ($meta['rules'] === null)
                                <span class="text-muted">From config</span>
                            @else
                                {{ \Larafire\Support\ProtectionProfiles::describeBlock(\Larafire\Support\ProtectionProfiles::autoBlockFor($key, $rule)) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach

            <tr class="lf-matrix-group"><th colspan="{{ count($profiles) + 1 }}" class="fs-xs text-uppercase text-muted">Fit</th></tr>
            <tr>
                <th scope="row" class="fw-normal fs-sm">Risk of blocking real visitors</th>
                @foreach ($profiles as $key => $meta)
                    <td class="text-center fs-xs" data-profile-col="{{ $key }}">{{ $meta['false_positive_risk'] }}</td>
                @endforeach
            </tr>
            <tr>
                <th scope="row" class="fw-normal fs-sm">Country / VPN restrictions</th>
                @foreach ($profiles as $key => $meta)
                    <td class="text-center fs-xs text-muted" data-profile-col="{{ $key }}">Your choice</td>
                @endforeach
            </tr>
            <tr>
                <th scope="row" class="fw-normal fs-sm">Best for</th>
                @foreach ($profiles as $key => $meta)
                    <td class="text-center fs-xs" data-profile-col="{{ $key }}">{{ $meta['best_for'] }}</td>
                @endforeach
            </tr>
        </tbody>
    </table>
</div>
