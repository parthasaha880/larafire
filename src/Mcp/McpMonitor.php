<?php

namespace Larafire\Mcp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Larafire\Models\FirewallLog;
use Larafire\Models\FirewallMcpLog;
use Larafire\Support\LarafireMcp;

/**
 * Watches the MCP server: every message an assistant sends (who, from where, which tool with which
 * arguments, the outcome and how long it took) and every connection that was refused. Shown in
 * Settings → MCP server and by `php artisan larafire:mcp --activity`.
 *
 * Monitoring never breaks a request: if the table is missing or the write fails, it is skipped.
 */
final class McpMonitor
{
    private const SECRET_KEYS = '/pass(word)?|secret|token|api_?key|webhook|bot_token|signing|authorization/i';

    private static ?bool $ready = null;

    /**
     * @param  array{transport: string, ip?: ?string, user_agent?: ?string, user_name?: ?string}  $context
     * @param  array<string, mixed>|null  $answer
     */
    public static function record(array $context, mixed $message, ?array $answer, float $startedAt): void
    {
        if (! is_array($message) || ! isset($message['method']) || ! self::active()) {
            return;
        }

        $method = mb_substr((string) $message['method'], 0, 60);
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        $clientKey = 'larafire.mcp.client.'.sha1(($context['transport'] ?? '').'|'.($context['ip'] ?? '').'|'.($context['user_name'] ?? '').'|'.($context['user_agent'] ?? ''));

        if ($method === 'initialize' && is_array($params['clientInfo'] ?? null)) {
            $info = $params['clientInfo'];
            $client = trim(((string) ($info['title'] ?? $info['name'] ?? '')).' '.((string) ($info['version'] ?? '')));
            rescue(fn () => Cache::put($clientKey, $client, now()->addDay()), null, false);
        }

        $client = ($client ?? null) ?: rescue(fn () => Cache::get($clientKey), null, false) ?: ($context['user_agent'] ?? null);

        [$target, $arguments] = match ($method) {
            'tools/call' => [$params['name'] ?? null, $params['arguments'] ?? null],
            'prompts/get' => [$params['name'] ?? null, $params['arguments'] ?? null],
            'resources/read' => [$params['uri'] ?? null, null],
            default => [null, null],
        };

        [$status, $text] = self::outcome($answer);

        self::write([
            'transport' => $context['transport'],
            'client' => $client !== null ? mb_substr((string) $client, 0, 150) : null,
            'method' => $method,
            'target' => is_scalar($target) ? mb_substr((string) $target, 0, 150) : null,
            'arguments' => is_array($arguments) && $arguments !== [] ? self::shrink(self::mask($arguments)) : null,
            'status' => $status,
            'message' => $text,
            'duration_ms' => (int) max(0, round((microtime(true) - $startedAt) * 1000)),
            'ip' => $context['ip'] ?? null,
            'user_name' => isset($context['user_name']) ? mb_substr((string) $context['user_name'], 0, 120) : null,
        ]);
    }

    /** A connection refused before it reached the server: bad token, off, wrong origin, rate limit. */
    public static function refused(Request $request, int $status, string $message): void
    {
        if (! self::active()) {
            return;
        }

        $body = json_decode((string) $request->getContent(), true);
        $method = is_array($body) && isset($body['method']) && is_string($body['method']) ? mb_substr($body['method'], 0, 60) : '(connection)';

        self::write([
            'transport' => 'http',
            'client' => mb_substr((string) $request->userAgent(), 0, 150) ?: null,
            'method' => $method,
            'status' => FirewallMcpLog::DENIED,
            'message' => mb_substr($status.' '.$message, 0, 255),
            'ip' => $request->ip(),
        ]);
    }

    /** Monitoring is on and the table exists. */
    public static function active(): bool
    {
        if (! LarafireMcp::monitored()) {
            return false;
        }

        if (self::$ready === null) {
            try {
                self::$ready = (bool) Cache::remember('larafire.schema.mcp_logs', now()->addMinutes(10), static fn (): bool => Schema::hasTable('firewall_mcp_logs'));
            } catch (\Throwable) {
                self::$ready = false;
            }
        }

        return self::$ready;
    }

    public static function forget(): void
    {
        self::$ready = null;
        rescue(fn () => Cache::forget('larafire.schema.mcp_logs'), null, false);
    }

    /**
     * Counts for the last 24 hours, clients seen in the last 7 days, and the newest entries.
     *
     * @return array{ready: bool, requests: int, tool_calls: int, errors: int, denied: int, blocked: int, clients: list<array<string, mixed>>, recent: \Illuminate\Support\Collection<int, FirewallMcpLog>}
     */
    public static function summary(int $recent = 15): array
    {
        $empty = ['ready' => false, 'requests' => 0, 'tool_calls' => 0, 'errors' => 0, 'denied' => 0, 'blocked' => self::blocked(), 'clients' => [], 'recent' => collect()];

        if (! self::tableExists()) {
            return $empty;
        }

        try {
            $day = now()->subDay();
            $counts = FirewallMcpLog::query()->where('created_at', '>=', $day)
                ->selectRaw('status, count(*) as total, sum(case when method = ? then 1 else 0 end) as tools', ['tools/call'])
                ->groupBy('status')->get()->keyBy('status');

            $clients = FirewallMcpLog::query()->where('created_at', '>=', now()->subDays(7))
                ->where('status', '!=', FirewallMcpLog::DENIED)
                ->selectRaw('transport, client, user_name, ip, count(*) as requests, max(created_at) as last_seen')
                ->groupBy('transport', 'client', 'user_name', 'ip')
                ->orderByDesc('last_seen')->limit(10)->get()
                ->map(fn ($row): array => [
                    'transport' => $row->transport, 'client' => $row->client, 'account' => $row->user_name, 'ip' => $row->ip,
                    'requests' => (int) $row->requests, 'last_seen' => \Illuminate\Support\Carbon::parse($row->last_seen),
                ])->all();

            return [
                'ready' => true,
                'requests' => (int) $counts->sum('total'),
                'tool_calls' => (int) $counts->sum('tools'),
                'errors' => (int) ($counts[FirewallMcpLog::ERROR]->total ?? 0),
                'denied' => (int) ($counts[FirewallMcpLog::DENIED]->total ?? 0),
                'blocked' => self::blocked(),
                'clients' => $clients,
                'recent' => FirewallMcpLog::query()->latest('id')->limit($recent)->get(),
            ];
        } catch (\Throwable) {
            return $empty;
        }
    }

    /** Delete entries older than FIREWALL_MCP_LOG_DAYS (default 30); 0 keeps everything. */
    public static function prune(): int
    {
        $days = (int) config('firewall.mcp.log_days', 30);

        if ($days <= 0 || ! self::tableExists()) {
            return 0;
        }

        return (int) rescue(fn () => FirewallMcpLog::query()->where('created_at', '<', now()->subDays($days))->delete(), 0, false);
    }

    public static function clear(): int
    {
        return self::tableExists() ? (int) FirewallMcpLog::query()->delete() : 0;
    }

    /** Requests the WAF blocked on the mcp channel in the last 24 hours. */
    private static function blocked(): int
    {
        try {
            return (int) FirewallLog::query()->where('channel', 'mcp')->where('created_at', '>=', now()->subDay())->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    private static function tableExists(): bool
    {
        try {
            return Schema::hasTable('firewall_mcp_logs');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function write(array $row): void
    {
        try {
            FirewallMcpLog::query()->create($row + ['created_at' => now()]);

            if (random_int(1, 200) === 1) {
                self::prune();
            }
        } catch (\Throwable) {
            // Monitoring must never break the MCP server.
        }
    }

    /**
     * ok, error or denied, with the error text.
     *
     * @param  array<string, mixed>|null  $answer
     * @return array{0: string, 1: ?string}
     */
    private static function outcome(?array $answer): array
    {
        if ($answer === null) {
            return [FirewallMcpLog::OK, null];
        }

        if (isset($answer['error'])) {
            $text = (string) ($answer['error']['message'] ?? 'Error');
            $refused = str_contains($text, 'turned off') || str_contains($text, 'may not');

            return [$refused ? FirewallMcpLog::DENIED : FirewallMcpLog::ERROR, mb_substr($text, 0, 255)];
        }

        if (is_array($answer['result'] ?? null) && ($answer['result']['isError'] ?? false) === true) {
            $text = (string) ($answer['result']['content'][0]['text'] ?? 'Error');
            $line = strtok($text, "\n") ?: $text;

            return [str_starts_with($line, 'Error 403') ? FirewallMcpLog::DENIED : FirewallMcpLog::ERROR, mb_substr($line, 0, 255)];
        }

        return [FirewallMcpLog::OK, null];
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function mask(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEYS, $key) === 1 && $value !== null && $value !== '' && ! is_bool($value)) {
                $values[$key] = '••••••';
            } elseif (is_array($value)) {
                $values[$key] = self::mask($value);
            }
        }

        return $values;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function shrink(array $values): array
    {
        $json = (string) json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return strlen($json) <= 4000 ? $values : ['_truncated' => mb_substr($json, 0, 1000).'…'];
    }
}
