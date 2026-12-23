<?php

namespace Larafire\Console\Commands;

use Illuminate\Console\Command;
use Larafire\Mcp\McpMonitor;
use Larafire\Mcp\McpServer;
use Larafire\Models\FirewallMcpLog;
use Larafire\Support\LarafireMcp;

/**
 * LaraFire's MCP server over stdio, for AI assistants on the same machine (Claude Desktop,
 * Claude Code, Cursor …): one JSON-RPC message per line on stdin, answers on stdout. No token: whoever
 * can run artisan here already manages the app. Read-only mode (Settings → MCP server) still applies.
 *
 *   {"mcpServers": {"larafire": {"command": "php", "args": ["/path/to/artisan", "larafire:mcp"]}}}
 *
 * With --activity it shows what assistants did instead (the MCP monitor).
 */
class McpCommand extends Command
{
    use Concerns\RespectsCliMode;

    protected $signature = 'larafire:mcp
        {--activity : Show recent MCP requests and connected clients instead of serving}
        {--limit=25 : With --activity: how many requests}
        {--status= : With --activity: only ok, error or denied}
        {--json : With --activity: as JSON}';

    protected $description = 'Run the LaraFire MCP server over stdio, or show MCP activity (--activity)';

    public function handle(): int
    {
        if ($this->option('activity')) {
            return $this->activity();
        }

        if (! LarafireMcp::enabled() || ! LarafireMcp::stdioEnabled()) {
            fwrite(STDERR, LarafireMcp::enabled()
                ? "The stdio channel of the LaraFire MCP server is off (Settings → MCP server, or FIREWALL_MCP_STDIO=false).\n"
                : "The LaraFire MCP server is off (Settings → MCP server, or FIREWALL_MCP=false).\n");

            return self::FAILURE;
        }

        $user = function_exists('get_current_user') ? (string) @get_current_user() : '';
        $server = (new McpServer)->monitor(['transport' => 'stdio', 'ip' => null, 'user_agent' => null, 'user_name' => $user !== '' ? 'console ('.$user.')' : 'console']);
        $in = defined('STDIN') ? STDIN : fopen('php://stdin', 'r');
        $out = defined('STDOUT') ? STDOUT : fopen('php://stdout', 'w');
        fwrite(STDERR, 'LaraFire MCP server ready (stdio'.(LarafireMcp::readOnly() ? ', read-only' : '').").\n");

        while (($line = fgets($in)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $message = json_decode($line, true);
            $answer = is_array($message)
                ? (array_is_list($message) && $message !== []
                    ? array_values(array_filter(array_map(fn ($m) => $server->handle($m), $message)))
                    : $server->handle($message))
                : McpServer::parseError();

            if ($answer !== null && $answer !== []) {
                fwrite($out, json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
                fflush($out);
            }

            // Fresh settings for the next message, as each web request would have.
            \Larafire\Models\FirewallSetting::resetMemo();
        }

        return self::SUCCESS;
    }

    private function activity(): int
    {
        $summary = McpMonitor::summary(0);

        if (! $summary['ready']) {
            $this->components->warn('No MCP activity table yet: run php artisan migrate.');

            return self::FAILURE;
        }

        $query = FirewallMcpLog::query()->latest('id')->limit(max(1, min(500, (int) $this->option('limit'))));
        if (in_array($this->option('status'), [FirewallMcpLog::OK, FirewallMcpLog::ERROR, FirewallMcpLog::DENIED], true)) {
            $query->where('status', $this->option('status'));
        }
        $rows = $query->get();

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'last_24h' => array_intersect_key($summary, array_flip(['requests', 'tool_calls', 'errors', 'denied', 'blocked'])),
                'clients' => array_map(fn (array $c): array => ['last_seen' => $c['last_seen']->toIso8601String()] + $c, $summary['clients']),
                'requests' => $rows->map->toApi()->all(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->components->twoColumnDetail('<fg=gray>MCP server</>', match (LarafireMcp::state()) {
            'on' => '<fg=green>on</>', 'read_only' => '<fg=yellow>read-only</>', default => '<fg=red>off</>',
        }.' · HTTP '.(LarafireMcp::httpEnabled() ? 'on' : 'off').' · stdio '.(LarafireMcp::stdioEnabled() ? 'on' : 'off')
            .' · WAF '.(LarafireMcp::wafChannel() ? 'on' : 'off').' · monitor '.(LarafireMcp::monitored() ? 'on' : 'off'));
        $this->components->twoColumnDetail('<fg=gray>Last 24 hours</>', $summary['requests'].' requests, '.$summary['tool_calls'].' tool calls, '
            .$summary['errors'].' errors, '.$summary['denied'].' refused, '.$summary['blocked'].' blocked by the WAF');

        if ($summary['clients'] !== []) {
            $this->newLine();
            $this->line('<options=bold>Clients (7 days)</>');
            $this->table(['Client', 'Channel', 'Account', 'IP', 'Requests', 'Last seen'], array_map(fn (array $c): array => [
                $c['client'] ?? '—', $c['transport'], $c['account'] ?? '—', $c['ip'] ?? '—', $c['requests'], $c['last_seen']->diffForHumans(),
            ], $summary['clients']));
        }

        $this->newLine();
        $this->line('<options=bold>Requests</>');
        if ($rows->isEmpty()) {
            $this->line('  None yet.');

            return self::SUCCESS;
        }

        $this->table(['When', 'Channel', 'Account', 'IP', 'Method', 'Target', 'Result', 'ms'], $rows->map(fn (FirewallMcpLog $r): array => [
            $r->created_at?->format('Y-m-d H:i:s'), $r->transport, $r->user_name ?? '—', $r->ip ?? '—', $r->method, $r->target ?? '',
            $r->status === FirewallMcpLog::OK ? '<fg=green>ok</>' : ($r->status === FirewallMcpLog::DENIED ? '<fg=yellow>refused</>' : '<fg=red>error</>')
                .($r->message ? ' '.\Illuminate\Support\Str::limit($r->message, 50) : ''),
            $r->duration_ms,
        ])->all());

        return self::SUCCESS;
    }
}
