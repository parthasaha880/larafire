<?php

namespace Larafire\Mcp;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Larafire\Http\Controllers\FirewallApiController;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallLog;
use Larafire\Models\FirewallRule;
use Larafire\Services\FirewallReportService;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The MCP tools. Most stand for one management-API endpoint and run its controller method, so the
 * checks, permissions ("route") and audit-log entries are the API's. A tool returns
 * [status, data]: status 200–299 is success, anything else an error the assistant can read.
 */
final class McpTools
{
    /**
     * Every tool: name => title, description, input schema, API route (for the permission),
     * read-only or not, and how to run it.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $levels = ['low', 'medium', 'high', 'monitor'];
        $statuses = FirewallLog::STATUSES;
        $id = ['type' => 'integer', 'minimum' => 1];
        $ip = ['type' => 'string', 'description' => 'IPv4 or IPv6 address, or a CIDR range such as 203.0.113.0/24.'];

        $ruleFields = [
            'group' => ['type' => 'string', 'description' => 'custom (with conditions) or a built-in check fed by a pattern: sqli, xss, lfi, php, session, rfi, url, bot, agent, referrer, swear.'],
            'name' => ['type' => 'string', 'maxLength' => 255],
            'action' => ['type' => 'string', 'description' => 'block or allow; custom rules also log, challenge, captcha, rate_limit, ban or score.'],
            'match_type' => ['type' => 'string', 'enum' => ['regex', 'contains', 'wildcard'], 'description' => 'Pattern rules only.'],
            'pattern' => ['type' => 'string', 'description' => 'Pattern rules only.'],
            'conditions' => ['type' => 'object', 'description' => 'Custom rules: {"match": "all"|"any", "items": [{"field": "path", "key": null, "operator": "equals", "value": "login"}]}. Fields: ip, country, path, url, query, method, host, user_agent, referer, header, param, cookie, route, channel, auth, args, body, files, uri, filename. Operators: equals, not_equals, contains, not_contains, starts_with, ends_with, wildcard, regex, in, not_in, exists, not_exists.'],
            'options' => ['type' => 'object', 'description' => 'rate_limit: {limit, window (seconds)}; ban: {ban_minutes}; score: {score 1–100}; allow: {skip: [checks], skip_inputs}.'],
            'channels' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Only on these channels, e.g. ["api"]. Leave out for every channel.'],
            'severity' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
            'description' => ['type' => 'string'],
            'is_enabled' => ['type' => 'boolean', 'default' => true],
            'sort_order' => ['type' => 'integer', 'minimum' => 0],
            'starts_at' => ['type' => 'string', 'format' => 'date-time'],
            'expires_at' => ['type' => 'string', 'format' => 'date-time'],
        ];

        $tools = [
            // Overview & settings
            'get_status' => self::api('Firewall status', 'Is the firewall on? Profile, lockdown, fail mode, version, today\'s requests, attacks and check time, blocked IPs and enabled rules.',
                [], 'status', 'GET', 'status'),
            'list_settings' => self::api('List settings', 'Every LaraFire setting with its current value, group, type and the values it accepts. Use the keys with update_settings.',
                ['group' => ['type' => 'string', 'description' => 'Only this group, e.g. "General", "Country & VPN", "Email & reports".']], 'settings', 'GET', 'settings',
                filter: static function (array $data, array $args): array {
                    if (! empty($args['group'])) {
                        $data['data'] = array_filter($data['data'] ?? [], fn (array $s): bool => strcasecmp((string) $s['group'], (string) $args['group']) === 0);
                    }

                    return $data;
                }),
            'get_setting' => self::api('Get a setting', 'One setting by key (see list_settings).', ['key' => ['type' => 'string']], 'settings.show', 'GET', 'setting',
                required: ['key'], params: fn (array $a): array => ['key' => (string) $a['key']], input: fn () => []),
            'update_settings' => self::api('Change settings', 'Change one or more settings at once, e.g. {"settings": {"profile": "standard", "country.block": ["CN", "RU"]}}. Every value is checked first; one bad value saves nothing. Rule switches (rule.*) need profile "custom".',
                ['settings' => ['type' => 'object', 'description' => 'Setting key => new value (true/false, a choice, a number or a list).', 'additionalProperties' => true]],
                'settings.update', 'PATCH', 'updateSettings', write: true, idempotent: true, required: ['settings'], input: fn (array $a): array => (array) ($a['settings'] ?? [])),
            'get_modes' => self::api('GUI and CLI modes', 'Whether the admin pages (GUI mode) and the artisan commands (CLI mode) are on.', [], 'modes', 'GET', 'modes'),
            'set_modes' => self::api('Set GUI and CLI modes', 'Turn GUI mode and/or CLI mode on or off. At least one stays on.',
                ['gui' => ['type' => 'boolean'], 'cli' => ['type' => 'boolean']], 'modes.update', 'PUT', 'updateModes', write: true, idempotent: true),
            'set_lockdown' => self::api('Emergency lockdown', 'Turn emergency lockdown on or off. On: every check blocks, Monitor-only is ignored, the Advanced profile applies.',
                ['state' => ['type' => 'string', 'enum' => ['on', 'off']], 'minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10080, 'description' => 'Ends it on its own.'],
                    'reason' => ['type' => 'string'], 'challenge' => ['type' => 'boolean', 'description' => 'Send every visitor through the browser check.']],
                'lockdown', 'POST', 'lockdown', write: true, required: ['state']),

            // Attack logs
            'list_attack_logs' => self::api('List attack logs', 'Attack logs, newest first. With since_id, only newer entries, oldest first.',
                ['since_id' => ['type' => 'integer', 'minimum' => 0], 'level' => ['type' => 'string', 'enum' => $levels], 'ip' => ['type' => 'string'],
                    'rule' => ['type' => 'string', 'description' => 'Check name, e.g. sqli, xss, ip, rate.'], 'status' => ['type' => 'string', 'enum' => $statuses],
                    'search' => ['type' => 'string', 'description' => 'Text in the URL, IP or user agent.'], 'days' => ['type' => 'integer', 'minimum' => 1],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 50]],
                'logs', 'GET', 'logs', input: fn (array $a): array => $a + ['limit' => 50]),
            'get_attack_log' => self::api('Get an attack log entry', 'One attack log entry with its user agent, request data, headers and incident note.',
                ['id' => $id], 'logs.show', 'GET', 'showLog', required: ['id'], params: fn (array $a): array => ['log' => FirewallLog::query()->findOrFail((int) $a['id'])], input: fn () => []),
            'set_incident_status' => self::api('Set incident status', 'Mark an attack log entry open, investigating, resolved or false_positive, with an optional note.',
                ['id' => $id, 'status' => ['type' => 'string', 'enum' => $statuses], 'note' => ['type' => 'string']], 'logs.update', 'PATCH', 'updateLog', write: true, idempotent: true,
                required: ['id', 'status'], params: fn (array $a): array => ['log' => FirewallLog::query()->findOrFail((int) $a['id'])], input: fn (array $a): array => array_diff_key($a, ['id' => 1])),
            'delete_attack_log' => self::api('Delete an attack log entry', 'Delete one attack log entry.', ['id' => $id], 'logs.delete', 'DELETE', 'deleteLog', write: true, destructive: true,
                required: ['id'], params: fn (array $a): array => ['log' => FirewallLog::query()->findOrFail((int) $a['id'])], input: fn () => []),
            'top_attackers' => [
                'title' => 'Top attacking IPs', 'route' => 'logs', 'write' => false,
                'description' => 'The IPs with the most attacks (monitor-only hits left out), with whether each is blocked.',
                'schema' => ['days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365, 'default' => 7], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 10]],
                'run' => fn (array $a): array => [200, self::topAttackers((int) ($a['days'] ?? 7), (int) ($a['limit'] ?? 10))],
            ],

            // IP lists
            'list_ips' => self::api('List IPs', 'Blocked IPs (type blacklist), whitelisted ones (whitelist) or both (all). Expired entries are left out.',
                ['type' => ['type' => 'string', 'enum' => ['blacklist', 'whitelist', 'all'], 'default' => 'blacklist'], 'search' => ['type' => 'string']], 'ips', 'GET', 'ips'),
            'check_ip' => [
                'title' => 'Check an IP', 'route' => 'ips', 'write' => false, 'required' => ['ip'],
                'description' => 'Is this IP whitelisted, blocked or not listed? With its attack history (count, levels, checks, first and last seen).',
                'schema' => ['ip' => $ip],
                'run' => fn (array $a): array => [200, self::checkIp((string) $a['ip'])],
            ],
            'block_ip' => self::api('Block an IP', 'Block an IP or range. Without minutes the block is permanent. A whitelisted IP cannot be blocked.',
                ['ip' => $ip, 'minutes' => ['type' => 'integer', 'minimum' => 1], 'reason' => ['type' => 'string']], 'ips.block', 'POST', 'block', write: true, idempotent: true, required: ['ip']),
            'unblock_ip' => self::api('Unblock an IP', 'Remove an IP from the blocklist.', ['ip' => $ip], 'ips.unblock', 'POST', 'unblock', write: true, idempotent: true, required: ['ip']),
            'allow_ip' => self::api('Whitelist an IP', 'Whitelist an IP or range: it skips every rule. Any block on it is removed. Only for addresses you trust.',
                ['ip' => $ip, 'minutes' => ['type' => 'integer', 'minimum' => 1], 'reason' => ['type' => 'string']], 'ips.allow', 'POST', 'allow', write: true, idempotent: true, required: ['ip']),
            'unallow_ip' => self::api('Remove from whitelist', 'Remove an IP from the whitelist.', ['ip' => $ip], 'ips.unallow', 'POST', 'unallow', write: true, idempotent: true, required: ['ip']),

            // Rules
            'list_rules' => self::api('List rules', 'Detection rules with their action, pattern, hits and whether they are on.',
                ['group' => ['type' => 'string'], 'enabled' => ['type' => 'boolean']], 'rules', 'GET', 'rules'),
            'get_rule' => self::api('Get a rule', 'One rule with all its fields.', ['id' => $id], 'rules.show', 'GET', 'showRule',
                required: ['id'], params: fn (array $a): array => ['rule' => FirewallRule::query()->findOrFail((int) $a['id'])], input: fn () => []),
            'create_rule' => self::api('Create a rule', 'Create a detection rule: a custom rule with conditions, or a pattern for a built-in check.',
                $ruleFields, 'rules.store', 'POST', 'storeRule', write: true, required: ['group', 'name', 'action']),
            'update_rule' => self::api('Replace a rule', 'Replace a rule: send every field, as when creating it (get_rule shows the current ones).',
                ['id' => $id] + $ruleFields, 'rules.update', 'PUT', 'updateRule', write: true, idempotent: true, required: ['id', 'group', 'name', 'action'],
                params: fn (array $a): array => ['rule' => FirewallRule::query()->findOrFail((int) $a['id'])], input: fn (array $a): array => array_diff_key($a, ['id' => 1])),
            'toggle_rule' => self::api('Turn a rule on or off', 'Turn a rule on (enabled true) or off (false); without enabled it flips.',
                ['id' => $id, 'enabled' => ['type' => 'boolean']], 'rules.toggle', 'POST', 'toggleRule', write: true,
                required: ['id'], params: fn (array $a): array => ['rule' => FirewallRule::query()->findOrFail((int) $a['id'])], input: fn (array $a): array => array_diff_key($a, ['id' => 1])),
            'delete_rule' => self::api('Delete a rule', 'Delete a rule.', ['id' => $id], 'rules.delete', 'DELETE', 'deleteRule', write: true, destructive: true,
                required: ['id'], params: fn (array $a): array => ['rule' => FirewallRule::query()->findOrFail((int) $a['id'])], input: fn () => []),

            // Reports & audit
            'send_report' => self::api('Send the report', 'Email the firewall report now. "to" defaults to the notify.to setting.',
                ['to' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'email']], 'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 90],
                    'style' => ['type' => 'string', 'enum' => FirewallReportService::STYLES], 'format' => ['type' => 'string', 'enum' => ['html', 'pdf', 'both']]],
                'report.send', 'POST', 'sendReport', write: true),
            'get_audit_log' => self::api('Audit log', 'Who changed what and when, with the values before and after.',
                ['since_id' => ['type' => 'integer', 'minimum' => 0], 'action' => ['type' => 'string', 'description' => 'e.g. settings.updated, ip.blocked, rule.updated.'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 50]],
                'audit', 'GET', 'audit', input: fn (array $a): array => $a + ['limit' => 50]),
        ];

        return $tools;
    }

    /**
     * A tool that runs a FirewallApiController method.
     *
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    private static function api(
        string $title, string $description, array $schema, string $route, string $method, string $action,
        bool $write = false, bool $destructive = false, bool $idempotent = false, array $required = [],
        ?callable $params = null, ?callable $input = null, ?callable $filter = null,
    ): array {
        return [
            'title' => $title, 'description' => $description, 'schema' => $schema, 'required' => $required,
            'route' => $route, 'write' => $write, 'destructive' => $destructive, 'idempotent' => $idempotent,
            'run' => function (array $args) use ($method, $action, $params, $input, $filter): array {
                try {
                    $parameters = $params ? $params($args) : [];
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                    return [404, ['message' => 'Not found: no entry with id '.($args['id'] ?? '?').'.']];
                }

                [$status, $data] = self::callApi($method, $action, $input ? $input($args) : $args, $parameters);

                return [$status, $filter && $status < 300 ? $filter($data, $args) : $data];
            },
        ];
    }

    /**
     * Run a management-API controller method as if the request came in, and give back its answer.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $parameters  route parameters (bound models, keys)
     * @return array{0: int, 1: mixed}
     */
    public static function callApi(string $method, string $action, array $input, array $parameters = []): array
    {
        $app = app();
        $previous = $app->bound('request') ? $app->make('request') : null;

        $request = Request::create('/'.trim((string) config('firewall.api.prefix', 'api/firewall'), '/').'/mcp', $method, $input);
        $request->headers->set('Accept', 'application/json');
        $request->attributes->set('larafire.api', true);
        $request->attributes->set('larafire.mcp', true);
        if ($previous instanceof Request) {
            $request->server->set('REMOTE_ADDR', $previous->server->get('REMOTE_ADDR', '127.0.0.1'));
            $request->setUserResolver($previous->getUserResolver());
        }

        $app->instance('request', $request);
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');

        try {
            $response = $app->call([$app->make(FirewallApiController::class), $action], $parameters);

            return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
        } catch (ValidationException $exception) {
            return [422, ['message' => $exception->getMessage(), 'errors' => $exception->errors()]];
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return [404, ['message' => 'Not found.']];
        } catch (HttpExceptionInterface $exception) {
            return [$exception->getStatusCode(), ['message' => $exception->getMessage() ?: 'Not allowed.']];
        } finally {
            if ($previous !== null) {
                $app->instance('request', $previous);
                \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function topAttackers(int $days, int $limit): array
    {
        $days = max(1, min(365, $days));
        $rows = FirewallLog::query()
            ->where('created_at', '>=', now()->subDays($days))
            ->where('level', '!=', 'monitor')
            ->selectRaw('ip, COUNT(*) as attacks, MAX(created_at) as last_seen')
            ->groupBy('ip')->orderByDesc('attacks')->limit(max(1, min(100, $limit)))->get();

        $blocked = FirewallIp::query()->activeBlacklist()->whereIn('ip', $rows->pluck('ip'))->pluck('ip')->all();

        return ['days' => $days, 'data' => $rows->map(fn ($r): array => [
            'ip' => $r->ip, 'attacks' => (int) $r->attacks,
            'last_seen' => $r->last_seen ? \Illuminate\Support\Carbon::parse($r->last_seen)->toIso8601String() : null,
            'blocked' => in_array($r->ip, $blocked, true),
        ])->all()];
    }

    /**
     * @return array<string, mixed>
     */
    private static function checkIp(string $ip): array
    {
        $entries = FirewallIp::query()->where('ip', $ip)->notExpired()->get();
        $logs = FirewallLog::query()->where('ip', $ip);

        return [
            'ip' => $ip,
            'status' => $entries->contains('type', FirewallIp::TYPE_WHITELIST) ? 'whitelisted' : ($entries->contains('type', FirewallIp::TYPE_BLACKLIST) ? 'blocked' : 'not listed'),
            'entries' => $entries->map(fn (FirewallIp $e): array => [
                'type' => $e->type, 'reason' => $e->reason, 'until' => $e->blocked_until?->toIso8601String(), 'since' => $e->created_at?->toIso8601String(),
            ])->values()->all(),
            'attacks' => [
                'total' => (clone $logs)->count(),
                'by_level' => (clone $logs)->selectRaw('level, COUNT(*) as n')->groupBy('level')->pluck('n', 'level')->map(fn ($n) => (int) $n)->all(),
                'by_check' => (clone $logs)->selectRaw('middleware, COUNT(*) as n')->groupBy('middleware')->orderByDesc('n')->limit(10)->pluck('n', 'middleware')->map(fn ($n) => (int) $n)->all(),
                'first_seen' => ($first = (clone $logs)->min('created_at')) ? \Illuminate\Support\Carbon::parse($first)->toIso8601String() : null,
                'last_seen' => ($last = (clone $logs)->max('created_at')) ? \Illuminate\Support\Carbon::parse($last)->toIso8601String() : null,
            ],
        ];
    }
}
