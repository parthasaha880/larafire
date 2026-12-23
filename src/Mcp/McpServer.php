<?php

namespace Larafire\Mcp;

use Illuminate\Contracts\Auth\Authenticatable;
use Larafire\Support\HostApiTokens;
use Larafire\Support\LarafireMcp;
use Larafire\Support\LarafireVersion;

/**
 * LaraFire's Model Context Protocol server: JSON-RPC 2.0 messages in, answers out. The transport
 * (Streamable HTTP in FirewallMcpController, stdio in `larafire:mcp`) only moves the messages.
 *
 * Tools manage the firewall (McpTools), resources are read-only JSON views, prompts are ready-made
 * tasks. Who may do what: with the LaraFire token or stdio, everything; with an app token, what the
 * account's Firewall permissions allow (HostApiTokens). Read-only mode hides every tool that changes
 * something.
 */
final class McpServer
{
    private const PARSE_ERROR = -32700;

    private const INVALID_REQUEST = -32600;

    private const METHOD_NOT_FOUND = -32601;

    private const INVALID_PARAMS = -32602;

    private const RESOURCE_NOT_FOUND = -32002;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $tools = null;

    /**
     * @param  Authenticatable|null  $user  the app-token account, or null for full access (LaraFire token, stdio)
     */
    public function __construct(private readonly ?Authenticatable $user = null) {}

    /** @var array{transport: string, ip?: ?string, user_agent?: ?string, user_name?: ?string}|null */
    private ?array $context = null;

    /**
     * Where messages come from, for McpMonitor. Without it nothing is recorded.
     *
     * @param  array{transport: string, ip?: ?string, user_agent?: ?string, user_name?: ?string}  $context
     */
    public function monitor(array $context): self
    {
        $this->context = $context;

        return $this;
    }

    /**
     * One JSON-RPC message. Null for a notification or a response (nothing to send back).
     *
     * @return array<string, mixed>|null
     */
    public function handle(mixed $message): ?array
    {
        $started = microtime(true);
        $answer = $this->dispatch($message);

        if ($this->context !== null) {
            try {
                McpMonitor::record($this->context, $message, $answer, $started);
            } catch (\Throwable $exception) {
                report($exception); // Monitoring never breaks an answer.
            }
        }

        return $answer;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function dispatch(mixed $message): ?array
    {
        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0') {
            return $this->error(null, self::INVALID_REQUEST, 'Not a JSON-RPC 2.0 message.');
        }

        // A response or notification from the client: nothing to answer.
        if (! array_key_exists('id', $message) || ! isset($message['method'])) {
            return null;
        }

        $id = $message['id'];
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        try {
            return match ((string) $message['method']) {
                'initialize' => $this->result($id, $this->initialize($params)),
                'ping' => $this->result($id, new \stdClass),
                'tools/list' => $this->result($id, ['tools' => $this->listTools()]),
                'tools/call' => $this->callTool($id, $params),
                'resources/list' => $this->result($id, ['resources' => $this->listResources()]),
                'resources/templates/list' => $this->result($id, ['resourceTemplates' => $this->resourceTemplates()]),
                'resources/read' => $this->readResource($id, $params),
                'prompts/list' => $this->result($id, ['prompts' => array_values(array_map(fn (array $p, string $name): array => [
                    'name' => $name, 'title' => $p['title'], 'description' => $p['description'], 'arguments' => $p['arguments'],
                ], McpPrompts::all(), array_keys(McpPrompts::all())))]),
                'prompts/get' => $this->getPrompt($id, $params),
                'logging/setLevel', 'completion/complete' => $this->result($id, new \stdClass),
                default => $this->error($id, self::METHOD_NOT_FOUND, 'Unknown method: '.$message['method']),
            };
        } catch (\Throwable $exception) {
            report($exception);

            return $this->error($id, -32603, 'Internal error: '.$exception->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function parseError(): array
    {
        return ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => self::PARSE_ERROR, 'message' => 'Parse error: the body is not JSON.']];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function initialize(array $params): array
    {
        $asked = (string) ($params['protocolVersion'] ?? '');

        return [
            'protocolVersion' => in_array($asked, LarafireMcp::PROTOCOL_VERSIONS, true) ? $asked : LarafireMcp::PROTOCOL_VERSIONS[0],
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'resources' => ['listChanged' => false, 'subscribe' => false],
                'prompts' => ['listChanged' => false],
            ],
            'serverInfo' => ['name' => 'larafire', 'title' => 'LaraFire WAF', 'version' => LarafireVersion::current()],
            'instructions' => $this->instructions(),
        ];
    }

    private function instructions(): string
    {
        return 'LaraFire is the web application firewall (WAF) of '.config('app.name', 'this Laravel app').'. '
            .'Use these tools to check its status and attacks, manage blocked and whitelisted IPs, rules, settings, lockdown and reports. '
            .'Start with get_status; list_settings shows every setting key for update_settings. '
            .'Every change is written to the LaraFire audit log. Before you block an IP, whitelist one, change settings or start a lockdown, say what you will do and why; '
            .'never whitelist an address you cannot verify, because whitelisted IPs skip every rule. '
            .'You only reach LaraFire: not the application, its code, database, files or users. Only the tools listed are available; an administrator chose them.'
            .(LarafireMcp::readOnly() ? ' This server is read-only: you can look, not change anything.' : '');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function tools(): array
    {
        if ($this->tools !== null) {
            return $this->tools;
        }

        $readOnly = LarafireMcp::readOnly();

        return $this->tools = array_filter(McpTools::all(), fn (array $tool, string $name): bool => ! ($readOnly && $tool['write']) && LarafireMcp::toolAllowed($name) && $this->may($tool['route']), ARRAY_FILTER_USE_BOTH);
    }

    /** A tool behind a resource: turned on and allowed for this account (read-only mode does not matter, it only reads). */
    private function readable(string $tool): bool
    {
        return isset(McpTools::all()[$tool]) && LarafireMcp::toolAllowed($tool) && $this->may((string) McpTools::all()[$tool]['route']);
    }

    private function may(string $route): bool
    {
        return $this->user === null || HostApiTokens::allowsRoute($this->user, $route);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listTools(): array
    {
        $list = [];

        foreach ($this->tools() as $name => $tool) {
            $schema = ['type' => 'object', 'properties' => $tool['schema'] === [] ? new \stdClass : $tool['schema']];
            if (($tool['required'] ?? []) !== []) {
                $schema['required'] = $tool['required'];
            }

            $list[] = [
                'name' => $name,
                'title' => $tool['title'],
                'description' => $tool['description'],
                'inputSchema' => $schema,
                'annotations' => [
                    'title' => $tool['title'],
                    'readOnlyHint' => ! $tool['write'],
                    'destructiveHint' => (bool) ($tool['destructive'] ?? false),
                    'idempotentHint' => ! $tool['write'] || (bool) ($tool['idempotent'] ?? false),
                    'openWorldHint' => false,
                ],
            ];
        }

        return $list;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function callTool(mixed $id, array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $all = McpTools::all();

        if (! isset($all[$name])) {
            return $this->error($id, self::INVALID_PARAMS, 'Unknown tool: '.$name);
        }

        if (! isset($this->tools()[$name])) {
            $why = match (true) {
                $all[$name]['write'] && LarafireMcp::readOnly() => 'The LaraFire MCP server is read-only (Settings → MCP server), so '.$name.' is not available.',
                ! LarafireMcp::toolAllowed($name) => 'An administrator turned '.$name.' off for assistants (Settings → MCP server).',
                default => 'This account may not use '.$name.'.',
            };

            return $this->result($id, $this->toolResult(403, ['message' => $why]));
        }

        foreach ($all[$name]['required'] ?? [] as $field) {
            if (! array_key_exists($field, $args) || $args[$field] === null || $args[$field] === '') {
                return $this->result($id, $this->toolResult(422, ['message' => 'Missing argument: '.$field, 'errors' => [$field => ['Required.']]]));
            }
        }

        // Its own access is for an administrator to change, not for an assistant.
        if ($name === 'update_settings' && is_array($args['settings'] ?? null)) {
            $locked = array_values(array_filter(array_map('strval', array_keys($args['settings'])), [LarafireMcp::class, 'protectedSetting']));
            if ($locked !== []) {
                return $this->result($id, $this->toolResult(403, ['message' => 'Assistants may not change '.implode(', ', $locked).'. Only an administrator can, in Settings → MCP server.']));
            }
        }

        [$status, $data] = ($all[$name]['run'])($args);

        return $this->result($id, $this->toolResult($status, $data));
    }

    /**
     * @return array<string, mixed>
     */
    private function toolResult(int $status, mixed $data): array
    {
        $structured = is_array($data) && ! array_is_list($data) ? $data : ['data' => $data];
        $error = $status >= 400;

        $text = $error
            ? 'Error '.$status.': '.($structured['message'] ?? 'failed').(isset($structured['errors']) ? "\n".json_encode($structured['errors'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '')
            : (string) json_encode($structured, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return ['content' => [['type' => 'text', 'text' => $text]], 'structuredContent' => $structured, 'isError' => $error];
    }

    /**
     * Read-only JSON views: uri => [name, title, description, tool, arguments].
     *
     * @return array<string, array<string, mixed>>
     */
    private function resources(): array
    {
        return [
            'larafire://status' => ['status', 'Firewall status', 'Switch, profile, lockdown and today\'s counts.', 'get_status', []],
            'larafire://settings' => ['settings', 'Settings', 'Every setting with its value and the values it accepts.', 'list_settings', []],
            'larafire://attacks/recent' => ['recent-attacks', 'Recent attacks', 'The 50 newest attack log entries.', 'list_attack_logs', ['limit' => 50]],
            'larafire://attackers/top' => ['top-attackers', 'Top attacking IPs (7 days)', 'The IPs with the most attacks this week.', 'top_attackers', []],
            'larafire://ips/blocked' => ['blocked-ips', 'Blocked IPs', 'Every active block.', 'list_ips', ['type' => 'blacklist']],
            'larafire://ips/whitelisted' => ['whitelisted-ips', 'Whitelisted IPs', 'Every whitelisted IP.', 'list_ips', ['type' => 'whitelist']],
            'larafire://rules' => ['rules', 'Rules', 'Every detection rule.', 'list_rules', []],
            'larafire://audit/recent' => ['recent-audit', 'Recent changes', 'The 50 newest audit log entries.', 'get_audit_log', ['limit' => 50]],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listResources(): array
    {
        $list = [];

        foreach ($this->resources() as $uri => [$name, $title, $description, $tool]) {
            if ($this->readable($tool)) {
                $list[] = ['uri' => $uri, 'name' => $name, 'title' => $title, 'description' => $description, 'mimeType' => 'application/json'];
            }
        }

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resourceTemplates(): array
    {
        $tools = ['attack' => 'get_attack_log', 'rule' => 'get_rule', 'setting' => 'get_setting', 'ip' => 'check_ip'];

        return array_values(array_filter($this->allTemplates(), fn (array $t): bool => $this->readable($tools[$t['name']])));
    }

    /**
     * @return list<array<string, string>>
     */
    private function allTemplates(): array
    {
        return [
            ['uriTemplate' => 'larafire://attacks/{id}', 'name' => 'attack', 'title' => 'Attack log entry', 'description' => 'One attack log entry.', 'mimeType' => 'application/json'],
            ['uriTemplate' => 'larafire://rules/{id}', 'name' => 'rule', 'title' => 'Rule', 'description' => 'One detection rule.', 'mimeType' => 'application/json'],
            ['uriTemplate' => 'larafire://settings/{key}', 'name' => 'setting', 'title' => 'Setting', 'description' => 'One setting.', 'mimeType' => 'application/json'],
            ['uriTemplate' => 'larafire://ips/{ip}', 'name' => 'ip', 'title' => 'IP check', 'description' => 'Whether an IP is listed, with its attack history.', 'mimeType' => 'application/json'],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function readResource(mixed $id, array $params): array
    {
        $uri = (string) ($params['uri'] ?? '');
        $fixed = $this->resources()[$uri] ?? null;

        if ($fixed !== null) {
            [, , , $tool, $args] = $fixed;
        } elseif (preg_match('#^larafire://(attacks|rules|settings|ips)/(.+)$#', $uri, $m) === 1 && $m[2] !== 'recent' && $m[2] !== 'blocked' && $m[2] !== 'whitelisted') {
            [$tool, $args] = match ($m[1]) {
                'attacks' => ['get_attack_log', ['id' => (int) $m[2]]],
                'rules' => ['get_rule', ['id' => (int) $m[2]]],
                'settings' => ['get_setting', ['key' => rawurldecode($m[2])]],
                'ips' => ['check_ip', ['ip' => rawurldecode($m[2])]],
            };
        } else {
            return $this->error($id, self::RESOURCE_NOT_FOUND, 'Resource not found: '.$uri);
        }

        $definition = McpTools::all()[$tool];

        if (! $this->readable($tool)) {
            return $this->error($id, self::INVALID_PARAMS, LarafireMcp::toolAllowed($tool)
                ? 'This account may not read '.$uri.'.'
                : $uri.' is turned off in Settings → MCP server.');
        }

        [$status, $data] = ($definition['run'])($args);

        if ($status >= 400) {
            return $this->error($id, $status === 404 ? self::RESOURCE_NOT_FOUND : self::INVALID_PARAMS, (string) ($data['message'] ?? 'Could not read '.$uri));
        }

        return $this->result($id, ['contents' => [[
            'uri' => $uri, 'mimeType' => 'application/json',
            'text' => (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]]]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function getPrompt(mixed $id, array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $prompt = McpPrompts::all()[$name] ?? null;

        if ($prompt === null) {
            return $this->error($id, self::INVALID_PARAMS, 'Unknown prompt: '.$name);
        }

        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        foreach ($prompt['arguments'] as $argument) {
            if (($argument['required'] ?? false) && trim((string) ($args[$argument['name']] ?? '')) === '') {
                return $this->error($id, self::INVALID_PARAMS, 'Missing argument: '.$argument['name']);
            }
        }

        return $this->result($id, [
            'description' => $prompt['description'],
            'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => ($prompt['text'])($args)]]],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
