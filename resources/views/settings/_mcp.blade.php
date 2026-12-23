{{-- MCP server for AI assistants (outside the settings form). --}}
@php
    $mcpUrl = \Larafire\Support\LarafireMcp::url();
    $mcpState = \Larafire\Support\LarafireMcp::state();
    $mcpEnabled = \Larafire\Support\LarafireMcp::enabled();
    $mcpReadOnly = \Larafire\Support\LarafireMcp::readOnly();
    $mcpSwitches = \Larafire\Support\LarafireMcp::values();
    $mcpWaf = \Larafire\Support\LarafireMcp::wafChannel();
    $mcpActivity = \Larafire\Mcp\McpMonitor::summary(15);
    $mcpApiOn = (bool) config('firewall.api.enabled', true);
    $mcpTools = \Larafire\Mcp\McpTools::all();
    $mcpRead = array_keys(array_filter($mcpTools, fn ($t) => ! $t['write']));
    $mcpWrite = array_keys(array_filter($mcpTools, fn ($t) => $t['write']));
    $mcpPrompts = \Larafire\Mcp\McpPrompts::all();
    $mcpDisabled = \Larafire\Support\LarafireMcp::disabledTools();
    $mcpPresets = \Larafire\Support\LarafireMcp::presets();
    $mcpOn = array_values(array_diff(array_keys($mcpTools), $mcpDisabled));
    $mcpPresetNow = collect($mcpPresets)->search(fn (array $set): bool => count($set) === count($mcpOn) && array_diff($set, $mcpOn) === []) ?: null;
    $mcpToken = ($apiToken ?? null) ?: 'YOUR_LARAFIRE_TOKEN';
    $mcpArtisan = base_path('artisan');
    $mcpJson = static fn (array $v): string => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $mcpClients = [
        'claude-code' => [
            'label' => 'Claude Code',
            'hint' => larafire_t('Run in your terminal:'),
            'code' => 'claude mcp add --transport http larafire '.$mcpUrl.' \\'."\n".'  --header "Authorization: Bearer '.$mcpToken.'"',
        ],
        'claude-desktop' => [
            'label' => 'Claude Desktop',
            'hint' => larafire_t('Add to claude_desktop_config.json (Settings → Developer → Edit config). Needs Node.js:'),
            'code' => $mcpJson(['mcpServers' => ['larafire' => [
                'command' => 'npx',
                'args' => ['-y', 'mcp-remote', $mcpUrl, '--header', 'Authorization:${LARAFIRE_AUTH}'],
                'env' => ['LARAFIRE_AUTH' => 'Bearer '.$mcpToken],
            ]]]),
        ],
        'cursor' => [
            'label' => 'Cursor',
            'hint' => larafire_t('Add to ~/.cursor/mcp.json, or .cursor/mcp.json in a project:'),
            'code' => $mcpJson(['mcpServers' => ['larafire' => ['url' => $mcpUrl, 'headers' => ['Authorization' => 'Bearer '.$mcpToken]]]]),
        ],
        'vscode' => [
            'label' => 'VS Code',
            'hint' => larafire_t('Add to .vscode/mcp.json (GitHub Copilot agent mode):'),
            'code' => $mcpJson(['servers' => ['larafire' => ['type' => 'http', 'url' => $mcpUrl, 'headers' => ['Authorization' => 'Bearer '.$mcpToken]]]]),
        ],
        'windsurf' => [
            'label' => 'Windsurf',
            'hint' => larafire_t('Add to ~/.codeium/windsurf/mcp_config.json:'),
            'code' => $mcpJson(['mcpServers' => ['larafire' => ['serverUrl' => $mcpUrl, 'headers' => ['Authorization' => 'Bearer '.$mcpToken]]]]),
        ],
        'local' => [
            'label' => larafire_t('This server (stdio)'),
            'hint' => larafire_t('For an assistant running on this server: no token, it starts artisan itself. Needs CLI mode.'),
            'code' => 'claude mcp add larafire -- php '.$mcpArtisan.' larafire:mcp'."\n\n".'# '.larafire_t('or in any client\'s JSON config:')."\n"
                .$mcpJson(['mcpServers' => ['larafire' => ['command' => 'php', 'args' => [$mcpArtisan, 'larafire:mcp']]]]),
        ],
    ];
@endphp

<div class="card lf-mcp" id="lf-mcp">
    <div class="card-header d-flex align-items-center gap-2">
        <x-firewall::icon-tile icon="ph-sparkle" size="sm" tone="primary" />
        <div>
            <h2 class="card-title mb-0">{{ larafire_t('MCP server for AI assistants') }}</h2>
            <div class="fs-xs text-muted">{{ larafire_t('Let Claude, Cursor, VS Code and other AI assistants check and manage this firewall.') }}</div>
        </div>
        <span @class([
            'badge ms-auto border',
            'bg-success-subtle text-success border-success-subtle' => $mcpState === 'on',
            'bg-info-subtle text-info border-info-subtle' => $mcpState === 'read_only',
            'bg-secondary-subtle text-secondary' => $mcpState === 'off',
        ])>
            {{ match ($mcpState) { 'on' => larafire_t('On'), 'read_only' => larafire_t('Read-only'), default => larafire_t('Off') } }}
        </span>
    </div>
    <div class="card-body">
        <div class="{{ larafire_grid() }}">
            {{-- Left: endpoint, numbers, switches --}}
            <div class="{{ larafire_col(12, 5) }}">
                <label class="form-label fs-sm fw-semibold mb-1" for="lf-mcp-url">{{ larafire_t('Endpoint') }} <span class="text-muted fw-normal">· Streamable HTTP</span></label>
                <div class="lf-mcp-url mb-3">
                    <input type="text" readonly id="lf-mcp-url" class="form-control form-control-sm font-monospace" value="{{ $mcpUrl }}" onclick="this.select()">
                    <button type="button" class="btn btn-sm btn-light border" data-lf-mcp-copy="#lf-mcp-url" title="{{ larafire_t('Copy') }}"><i class="{{ larafire_icon('ph-files') }}"></i></button>
                </div>

                <div class="lf-mcp-stats mb-3">
                    <div class="lf-mcp-stat"><div class="lf-mcp-stat-n">{{ count($mcpTools) }}</div><div class="lf-mcp-stat-l">{{ larafire_t('Tools') }}</div><div class="lf-mcp-stat-s">{{ larafire_t(':read read · :write change', ['read' => count($mcpRead), 'write' => count($mcpWrite)]) }}</div></div>
                    <div class="lf-mcp-stat"><div class="lf-mcp-stat-n">8</div><div class="lf-mcp-stat-l">{{ larafire_t('Resources') }}</div><div class="lf-mcp-stat-s">{{ larafire_t('+ 4 templates') }}</div></div>
                    <div class="lf-mcp-stat"><div class="lf-mcp-stat-n">{{ count($mcpPrompts) }}</div><div class="lf-mcp-stat-l">{{ larafire_t('Prompts') }}</div><div class="lf-mcp-stat-s">{{ larafire_t('ready-made tasks') }}</div></div>
                </div>

                <form method="POST" action="{{ route('admin.firewall.settings.mcp') }}" class="lf-mcp-switches">
                    @csrf
                    <label class="lf-mcp-switch">
                        <span class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="enabled" value="1" @checked($mcpEnabled)></span>
                        <span><span class="fw-semibold d-block">{{ larafire_t('MCP server on') }}</span><span class="fs-xs text-muted">{{ larafire_t('Off: every channel is closed.') }}</span></span>
                    </label>
                    <label class="lf-mcp-switch">
                        <span class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="read_only" value="1" @checked($mcpReadOnly)></span>
                        <span><span class="fw-semibold d-block">{{ larafire_t('Read-only') }}</span><span class="fs-xs text-muted">{{ larafire_t('Assistants can look at status, logs, IPs, rules and settings, but not change anything.') }}</span></span>
                    </label>

                    <div class="fs-xs fw-semibold text-muted text-uppercase mt-2">{{ larafire_t('Channels') }}</div>
                    <div class="lf-mcp-channels">
                        <label class="lf-mcp-channel">
                            <span class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="http" value="1" @checked($mcpSwitches['http'])></span>
                            <i class="{{ larafire_icon('ph-globe') }}"></i>
                            <span><span class="fw-semibold d-block">HTTP</span><span class="fs-xs text-muted">{{ larafire_t('Assistants on other machines, at the endpoint.') }}</span></span>
                        </label>
                        <label class="lf-mcp-channel">
                            <span class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="stdio" value="1" @checked($mcpSwitches['stdio'])></span>
                            <i class="{{ larafire_icon('ph-desktop') }}"></i>
                            <span><span class="fw-semibold d-block">stdio</span><span class="fs-xs text-muted">{{ larafire_t('Assistants on this server, through php artisan larafire:mcp.') }}</span></span>
                        </label>
                        <label class="lf-mcp-channel">
                            <span class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="waf" value="1" @checked($mcpWaf)></span>
                            <i class="{{ larafire_icon('ph-shield-check') }}"></i>
                            <span><span class="fw-semibold d-block">{{ larafire_t('WAF inspection') }}</span><span class="fs-xs text-muted">{{ larafire_t('The firewall checks MCP requests like any other (the mcp channel). Attacks are logged under it.') }}</span></span>
                        </label>
                        <label class="lf-mcp-channel">
                            <span class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="monitor" value="1" @checked($mcpSwitches['monitor'])></span>
                            <i class="{{ larafire_icon('ph-activity') }}"></i>
                            <span><span class="fw-semibold d-block">{{ larafire_t('Monitoring') }}</span><span class="fs-xs text-muted">{{ larafire_t('Record every request and refused connection, kept :days days.', ['days' => (int) config('firewall.mcp.log_days', 30)]) }}</span></span>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary mt-1"><i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i>{{ larafire_t('Save') }}</button>
                </form>

                <div class="fs-xs text-muted mt-3 d-flex gap-2">
                    <i class="{{ larafire_icon('ph-lock-key') }} mt-1"></i>
                    <div>{!! larafire_t('Signed in with the Management API token (full access) or your app’s own API token (that account’s Firewall permissions). Every change is in the audit log as <strong>mcp</strong> or the account’s name.') !!}</div>
                </div>
                @unless ($mcpApiOn)
                    <div class="fs-xs text-warning mt-2">{!! larafire_t('<code>FIREWALL_API=false</code> turns off the API and the MCP endpoint. Local (stdio) still works.') !!}</div>
                @endunless
            </div>

            {{-- Right: connect a client --}}
            <div class="{{ larafire_col(12, 7) }}">
                <div class="fs-sm fw-semibold mb-2">{{ larafire_t('Connect an assistant') }}</div>
                <div class="lf-mcp-tabs" role="tablist">
                    @foreach ($mcpClients as $key => $client)
                        <button type="button" role="tab" class="lf-mcp-tab @if ($loop->first) is-active @endif" data-lf-mcp-tab="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $client['label'] }}</button>
                    @endforeach
                </div>
                @foreach ($mcpClients as $key => $client)
                    <div class="lf-mcp-panel" data-lf-mcp-panel="{{ $key }}" @unless ($loop->first) hidden @endunless>
                        <div class="fs-xs text-muted mb-1">{{ $client['hint'] }}</div>
                        <div class="lf-mcp-code">
                            <pre id="lf-mcp-code-{{ $key }}">{{ $client['code'] }}</pre>
                            <button type="button" class="btn btn-sm btn-light border lf-mcp-code-copy" data-lf-mcp-copy="#lf-mcp-code-{{ $key }}"><i class="{{ larafire_icon('ph-files') }} me-1"></i>{{ larafire_t('Copy') }}</button>
                        </div>
                    </div>
                @endforeach
                @if (($apiToken ?? null) === null)
                    <div class="fs-xs text-muted mt-2 d-flex gap-2">
                        <i class="{{ larafire_icon('ph-key') }} mt-1"></i>
                        <div>{!! larafire_t('Replace <code>YOUR_LARAFIRE_TOKEN</code> with a token from Management API. A new token appears here once, filled in.') !!}</div>
                    </div>
                @else
                    <div class="fs-xs text-warning mt-2">{{ larafire_t('These snippets contain your new token. Copy them now; it is not shown again.') }}</div>
                @endif

                <form method="POST" action="{{ route('admin.firewall.settings.mcp') }}" class="lf-mcp-tools mt-3" id="lf-mcp-tools">
                    @csrf
                    <input type="hidden" name="action" value="tools">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <div class="fs-sm fw-semibold">{{ larafire_t('What assistants may do') }}</div>
                        <span class="fs-xs text-muted">{{ larafire_t(':on of :all tools on', ['on' => count($mcpTools) - count($mcpDisabled), 'all' => count($mcpTools)]) }}</span>
                    </div>
                    <div class="lf-mcp-scope fs-xs mb-2">
                        <i class="{{ larafire_icon('ph-shield-check') }}"></i>
                        <span>{{ larafire_t('Assistants only reach LaraFire, and only the tools you leave on. They never reach your application: not its code, database, files, users or other pages. They cannot change their own access.') }}</span>
                    </div>
                    <div class="lf-mcp-presets mb-2">
                        <span class="fs-xs text-muted">{{ larafire_t('Presets') }}:</span>
                        @foreach (['look' => larafire_t('Look only'), 'operations' => larafire_t('Day-to-day operations'), 'all' => larafire_t('Everything')] as $mcpPreset => $mcpPresetLabel)
                            <button type="button" @class(['lf-mcp-tab', 'is-active' => $mcpPresetNow === $mcpPreset]) data-lf-mcp-preset="{{ implode(',', $mcpPresets[$mcpPreset]) }}">{{ $mcpPresetLabel }}</button>
                        @endforeach
                    </div>
                    <div class="fs-xs text-muted mt-2 mb-1">{{ larafire_t('Look') }}</div>
                    <div class="lf-mcp-chips">
                        @foreach ($mcpRead as $name)
                            <label class="lf-mcp-chip lf-mcp-pick" title="{{ $mcpTools[$name]['description'] }}"><input type="checkbox" name="tools[]" value="{{ $name }}" @checked(! in_array($name, $mcpDisabled, true))><i class="{{ larafire_icon('ph-eye') }}"></i>{{ $name }}</label>
                        @endforeach
                    </div>
                    <div class="fs-xs text-muted mt-2 mb-1">{{ larafire_t('Change') }} @if ($mcpReadOnly)<span class="badge bg-info-subtle text-info border ms-1">{{ larafire_t('off while read-only') }}</span>@endif</div>
                    <div class="lf-mcp-chips">
                        @foreach ($mcpWrite as $name)
                            <label @class(['lf-mcp-chip lf-mcp-pick lf-mcp-chip-write', 'is-ro' => $mcpReadOnly, 'is-danger' => $mcpTools[$name]['destructive'] ?? false]) title="{{ $mcpTools[$name]['description'] }}"><input type="checkbox" name="tools[]" value="{{ $name }}" @checked(! in_array($name, $mcpDisabled, true))><i class="{{ larafire_icon(($mcpTools[$name]['destructive'] ?? false) ? 'ph-trash' : 'ph-pencil-simple') }}"></i>{{ $name }}</label>
                        @endforeach
                    </div>
                    <div class="fs-xs text-muted mt-2 mb-1">{{ larafire_t('Prompts') }} <span class="fw-normal">· {{ larafire_t('use the tools above') }}</span></div>
                    <div class="lf-mcp-chips">
                        @foreach ($mcpPrompts as $name => $prompt)
                            <span class="lf-mcp-chip lf-mcp-chip-prompt" title="{{ $prompt['description'] }}"><i class="{{ larafire_icon('ph-sparkle') }}"></i>{{ $prompt['title'] }}</span>
                        @endforeach
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                        <button type="submit" class="btn btn-sm btn-primary"><i class="{{ larafire_icon('ph-floppy-disk') }} me-1"></i>{{ larafire_t('Save tools') }}</button>
                        <span class="fs-xs text-muted">{!! larafire_t('Full reference: :link.', ['link' => '<a href="'.e(route('admin.firewall.manual')).'#mcp">'.e(larafire_t('Manual → MCP server')).'</a>']) !!}</span>
                    </div>
                </form>
            </div>
        </div>

        {{-- Monitoring: connections and requests --}}
        <div class="lf-mcp-activity mt-4 pt-3 border-top">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <i class="{{ larafire_icon('ph-activity') }} text-primary"></i>
                <div class="fs-sm fw-semibold">{{ larafire_t('Activity') }}</div>
                <div class="fs-xs text-muted">{{ larafire_t('Last 24 hours') }}</div>
                @if ($mcpActivity['ready'] && $mcpActivity['recent']->isNotEmpty())
                    <form method="POST" action="{{ route('admin.firewall.settings.mcp') }}" class="ms-auto" data-lf-confirm="{{ larafire_t('Delete all MCP activity?') }}"
                          data-lf-confirm-title="{{ larafire_t('Clear MCP activity') }}" data-lf-confirm-ok="{{ larafire_t('Delete') }}"
                          data-lf-confirm-tone="danger" data-lf-confirm-icon="ph-trash">
                        @csrf
                        <input type="hidden" name="action" value="clear_activity">
                        <button type="submit" class="btn btn-sm btn-light border"><i class="{{ larafire_icon('ph-trash') }} me-1"></i>{{ larafire_t('Clear') }}</button>
                    </form>
                @endif
            </div>

            @if (! $mcpActivity['ready'])
                <div class="fs-sm text-muted">{!! larafire_t('Run <code>php artisan migrate</code> to start recording MCP activity.') !!}</div>
            @else
                @unless ($mcpSwitches['monitor'])
                    <div class="fs-xs text-warning mb-2">{{ larafire_t('Monitoring is off: nothing new is recorded.') }}</div>
                @endunless
                <div class="lf-mcp-stats lf-mcp-stats-5 mb-3">
                    <div class="lf-mcp-stat"><div class="lf-mcp-stat-n">{{ number_format($mcpActivity['requests']) }}</div><div class="lf-mcp-stat-l">{{ larafire_t('Requests') }}</div></div>
                    <div class="lf-mcp-stat"><div class="lf-mcp-stat-n">{{ number_format($mcpActivity['tool_calls']) }}</div><div class="lf-mcp-stat-l">{{ larafire_t('Tool calls') }}</div></div>
                    <div class="lf-mcp-stat"><div @class(['lf-mcp-stat-n', 'text-danger' => $mcpActivity['errors'] > 0])>{{ number_format($mcpActivity['errors']) }}</div><div class="lf-mcp-stat-l">{{ larafire_t('Errors') }}</div></div>
                    <div class="lf-mcp-stat"><div @class(['lf-mcp-stat-n', 'text-warning' => $mcpActivity['denied'] > 0])>{{ number_format($mcpActivity['denied']) }}</div><div class="lf-mcp-stat-l">{{ larafire_t('Refused') }}</div></div>
                    <div class="lf-mcp-stat"><div @class(['lf-mcp-stat-n', 'text-danger' => $mcpActivity['blocked'] > 0])>{{ number_format($mcpActivity['blocked']) }}</div><div class="lf-mcp-stat-l">{{ larafire_t('Blocked by the WAF') }}</div></div>
                </div>

                <div class="fs-xs fw-semibold text-muted text-uppercase mb-1">{{ larafire_t('Connected clients (7 days)') }}</div>
                @if ($mcpActivity['clients'] === [])
                    <div class="fs-sm text-muted mb-3">{{ larafire_t('No assistant has connected yet.') }}</div>
                @else
                    <div class="table-responsive mb-3">
                        <table class="table table-sm fs-xs align-middle mb-0">
                            <thead><tr><th>{{ larafire_t('Client') }}</th><th>{{ larafire_t('Channel') }}</th><th>{{ larafire_t('Account') }}</th><th>IP</th><th class="text-end">{{ larafire_t('Requests') }}</th><th>{{ larafire_t('Last seen') }}</th></tr></thead>
                            <tbody>
                                @foreach ($mcpActivity['clients'] as $mcpClient)
                                    <tr>
                                        <td class="fw-semibold">{{ $mcpClient['client'] ?? '—' }}</td>
                                        <td><span class="lf-mcp-chip">{{ $mcpClient['transport'] }}</span></td>
                                        <td>{{ $mcpClient['account'] ?? '—' }}</td>
                                        <td class="font-monospace">{{ $mcpClient['ip'] ?? '—' }}</td>
                                        <td class="text-end">{{ number_format($mcpClient['requests']) }}</td>
                                        <td class="text-nowrap" title="{{ $mcpClient['last_seen']->toDateTimeString() }}">{{ $mcpClient['last_seen']->diffForHumans() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="fs-xs fw-semibold text-muted text-uppercase mb-1">{{ larafire_t('Recent requests') }}</div>
                @if ($mcpActivity['recent']->isEmpty())
                    <div class="fs-sm text-muted">{{ larafire_t('Nothing recorded yet.') }}</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm fs-xs align-middle mb-0">
                            <thead><tr><th>{{ larafire_t('When') }}</th><th>{{ larafire_t('Channel') }}</th><th>{{ larafire_t('Account') }}</th><th>{{ larafire_t('Request') }}</th><th>{{ larafire_t('Result') }}</th><th class="text-end">ms</th></tr></thead>
                            <tbody>
                                @foreach ($mcpActivity['recent'] as $mcpRow)
                                    <tr>
                                        <td class="text-nowrap" title="{{ $mcpRow->created_at?->toDateTimeString() }}">{{ $mcpRow->created_at?->diffForHumans() }}</td>
                                        <td><span class="lf-mcp-chip">{{ $mcpRow->transport }}</span></td>
                                        <td><div>{{ $mcpRow->user_name ?? '—' }}</div><div class="text-muted font-monospace">{{ $mcpRow->ip }}</div></td>
                                        <td class="text-break">
                                            <code>{{ $mcpRow->method }}</code>@if ($mcpRow->target) <span class="fw-semibold">{{ $mcpRow->target }}</span>@endif
                                            @if ($mcpRow->arguments)<div class="text-muted font-monospace">{{ \Illuminate\Support\Str::limit(json_encode($mcpRow->arguments, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 90) }}</div>@endif
                                        </td>
                                        <td>
                                            <span @class([
                                                'badge border',
                                                'bg-success-subtle text-success border-success-subtle' => $mcpRow->status === 'ok',
                                                'bg-warning-subtle text-warning-emphasis border-warning-subtle' => $mcpRow->status === 'denied',
                                                'bg-danger-subtle text-danger border-danger-subtle' => $mcpRow->status === 'error',
                                            ])>{{ match ($mcpRow->status) { 'ok' => larafire_t('OK'), 'denied' => larafire_t('Refused'), default => larafire_t('Error') } }}</span>
                                            @if ($mcpRow->message)<div class="text-muted">{{ \Illuminate\Support\Str::limit($mcpRow->message, 80) }}</div>@endif
                                        </td>
                                        <td class="text-end">{{ $mcpRow->duration_ms }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <div class="fs-xs text-muted mt-2">{!! larafire_t('More in the terminal: <code>php artisan larafire:mcp --activity</code> (--limit=, --status=, --json).') !!}</div>
            @endif
        </div>
    </div>
</div>

<style>
    .lf-mcp-url { display: flex; gap: .375rem; }
    .lf-mcp-url input { min-width: 0; }
    .lf-mcp-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; }
    .lf-mcp-stat { border: 1px solid var(--bs-border-color, #e5e7eb); border-radius: .6rem; padding: .55rem .7rem; background: var(--bs-tertiary-bg, #f8fafc); }
    .lf-mcp-stat-n { font-size: 1.35rem; font-weight: 700; line-height: 1.1; }
    .lf-mcp-stat-l { font-size: .78rem; font-weight: 600; }
    .lf-mcp-stat-s { font-size: .7rem; color: var(--bs-secondary-color, #6b7280); }
    .lf-mcp-switches { display: grid; gap: .5rem; justify-items: start; }
    .lf-mcp-switch { display: flex; gap: .6rem; align-items: flex-start; width: 100%; border: 1px solid var(--bs-border-color, #e5e7eb); border-radius: .6rem; padding: .55rem .7rem; cursor: pointer; margin: 0; }
    .lf-mcp-switch .form-check-input { cursor: pointer; margin-top: .15rem; }
    .lf-mcp-tabs { display: flex; flex-wrap: wrap; gap: .25rem; padding: .25rem; border-radius: .6rem; background: var(--bs-tertiary-bg, #f1f5f9); margin-bottom: .6rem; }
    .lf-mcp-tab { border: 0; background: transparent; border-radius: .45rem; padding: .3rem .65rem; font-size: .8rem; font-weight: 500; color: var(--bs-secondary-color, #6b7280); }
    .lf-mcp-tab:hover { color: var(--bs-body-color, #111827); }
    .lf-mcp-tab.is-active { background: var(--bs-body-bg, #fff); color: var(--bs-body-color, #111827); box-shadow: 0 1px 2px rgba(15, 23, 42, .12); }
    .lf-mcp-code { position: relative; }
    .lf-mcp-code pre { margin: 0; padding: .75rem .85rem; padding-right: 5.5rem; border-radius: .6rem; background: #0f172a; color: #e2e8f0; font-size: .75rem; line-height: 1.5; white-space: pre-wrap; word-break: break-all; max-height: 18rem; overflow: auto; }
    .lf-mcp-code-copy { position: absolute; top: .45rem; right: .45rem; font-size: .72rem; padding: .15rem .5rem; }
    .lf-mcp-tools summary { cursor: pointer; }
    .lf-mcp-chips { display: flex; flex-wrap: wrap; gap: .3rem; }
    .lf-mcp-chip { display: inline-flex; align-items: center; gap: .25rem; font-family: var(--bs-font-monospace, monospace); font-size: .7rem; padding: .12rem .45rem; border-radius: 999px; border: 1px solid var(--bs-border-color, #e5e7eb); background: var(--bs-body-bg, #fff); }
    .lf-mcp-chip-write { border-color: rgba(234, 88, 12, .35); background: rgba(249, 115, 22, .07); }
    .lf-mcp-chip-write.is-danger { border-color: rgba(220, 38, 38, .35); background: rgba(220, 38, 38, .06); }
    .lf-mcp-pick { cursor: pointer; user-select: none; margin: 0; }
    .lf-mcp-pick input { position: absolute; opacity: 0; pointer-events: none; }
    .lf-mcp-pick:has(input:not(:checked)) { opacity: .45; text-decoration: line-through; background: transparent; }
    .lf-mcp-pick:has(input:focus-visible) { outline: 2px solid var(--bs-primary, #2563eb); outline-offset: 1px; }
    .lf-mcp-chip-write.is-ro { border-style: dashed; }
    .lf-mcp-presets { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem; }
    .lf-mcp-presets .lf-mcp-tab { border: 1px solid var(--bs-border-color, #e5e7eb); }
    .lf-mcp-scope { display: flex; gap: .4rem; align-items: flex-start; padding: .45rem .6rem; border-radius: .5rem; background: rgba(22, 163, 74, .07); border: 1px solid rgba(22, 163, 74, .25); }
    .lf-mcp-scope i { color: #16a34a; margin-top: .1rem; }
    .lf-mcp-chip-prompt { font-family: inherit; border-color: rgba(99, 102, 241, .35); background: rgba(99, 102, 241, .07); }
    .lf-mcp-stats-5 { grid-template-columns: repeat(5, minmax(0, 1fr)); }
    .lf-mcp-channels { display: grid; gap: .35rem; width: 100%; }
    .lf-mcp-channel { display: flex; gap: .55rem; align-items: flex-start; border: 1px solid var(--bs-border-color, #e5e7eb); border-radius: .5rem; padding: .4rem .6rem; cursor: pointer; margin: 0; }
    .lf-mcp-channel > i { margin-top: .2rem; color: var(--bs-secondary-color, #6b7280); }
    .lf-mcp-channel .form-check-input { cursor: pointer; margin-top: .15rem; }
    @media (max-width: 767.98px) { .lf-mcp-stats-5 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 575.98px) { .lf-mcp-stats { grid-template-columns: 1fr; } }
</style>

<script>
(function () {
    const root = document.getElementById('lf-mcp');
    if (!root) return;
    root.querySelectorAll('[data-lf-mcp-tab]').forEach(function (tab) {
        tab.addEventListener('click', function () {
            const key = tab.getAttribute('data-lf-mcp-tab');
            root.querySelectorAll('[data-lf-mcp-tab]').forEach(function (t) {
                const on = t === tab;
                t.classList.toggle('is-active', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            root.querySelectorAll('[data-lf-mcp-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-lf-mcp-panel') !== key; });
        });
    });
    root.querySelectorAll('[data-lf-mcp-preset]').forEach(function (button) {
        button.addEventListener('click', function () {
            const on = button.getAttribute('data-lf-mcp-preset').split(',');
            root.querySelectorAll('#lf-mcp-tools input[name="tools[]"]').forEach(function (box) { box.checked = on.indexOf(box.value) !== -1; });
            root.querySelectorAll('[data-lf-mcp-preset]').forEach(function (b) { b.classList.toggle('is-active', b === button); });
        });
    });
    root.querySelectorAll('#lf-mcp-tools input[name="tools[]"]').forEach(function (box) {
        box.addEventListener('change', function () { root.querySelectorAll('[data-lf-mcp-preset]').forEach(function (b) { b.classList.remove('is-active'); }); });
    });
    root.querySelectorAll('[data-lf-mcp-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = root.querySelector(button.getAttribute('data-lf-mcp-copy'));
            if (!target) return;
            const text = 'value' in target && target.tagName === 'INPUT' ? target.value : target.textContent;
            const done = function () {
                const html = button.innerHTML;
                button.innerHTML = @json(larafire_t('Copied'));
                setTimeout(function () { button.innerHTML = html; }, 1500);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done);
            } else {
                const area = document.createElement('textarea');
                area.value = text; document.body.appendChild(area); area.select();
                try { document.execCommand('copy'); done(); } finally { area.remove(); }
            }
        });
    });
})();
</script>
