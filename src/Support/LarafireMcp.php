<?php

namespace Larafire\Support;

use Larafire\Models\FirewallSetting;

/**
 * The LaraFire MCP server's switches: on or off, read-only (AI assistants may look but not change
 * anything), its two channels (HTTP and stdio) and monitoring. Saved in Settings → MCP server;
 * FIREWALL_MCP, _READ_ONLY, _HTTP, _STDIO and _MONITOR are the defaults.
 */
final class LarafireMcp
{
    /** Newest first; the first is offered when a client asks for one we do not know. */
    public const PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    /** Each switch and its .env default. */
    public const SWITCHES = [
        'enabled' => ['firewall.mcp.enabled', true],
        'read_only' => ['firewall.mcp.read_only', false],
        'http' => ['firewall.mcp.http', true],
        'stdio' => ['firewall.mcp.stdio', true],
        'monitor' => ['firewall.mcp.monitor', true],
    ];

    public static function enabled(): bool
    {
        return self::get('enabled');
    }

    public static function readOnly(): bool
    {
        return self::get('read_only');
    }

    /** The HTTP channel: remote assistants at url(). */
    public static function httpEnabled(): bool
    {
        return self::get('http');
    }

    /** The stdio channel: `php artisan larafire:mcp` on this server. */
    public static function stdioEnabled(): bool
    {
        return self::get('stdio');
    }

    /** Record every MCP request and refused connection (McpMonitor). */
    public static function monitored(): bool
    {
        return self::get('monitor');
    }

    public static function get(string $switch): bool
    {
        $stored = self::stored();
        [$config, $default] = self::SWITCHES[$switch];

        return array_key_exists($switch, $stored) ? (bool) $stored[$switch] : (bool) config($config, $default);
    }

    /**
     * @return array<string, bool>
     */
    public static function values(): array
    {
        $values = [];
        foreach (array_keys(self::SWITCHES) as $switch) {
            $values[$switch] = self::get($switch);
        }

        return $values;
    }

    /**
     * Change some switches; the others keep their value.
     *
     * @param  array<string, bool>  $values
     */
    public static function save(array $values): void
    {
        $values = array_intersect_key(array_map('boolval', $values), self::SWITCHES) + self::values();
        FirewallSetting::putValue('mcp', $values);
        FirewallSetting::forgetCache();
    }

    /**
     * Tool sets for Settings → MCP server: "look" (nothing changes), "operations" (day-to-day
     * incident work, no settings, rules or whitelist edits), "all".
     *
     * @return array<string, list<string>>
     */
    public static function presets(): array
    {
        $tools = \Larafire\Mcp\McpTools::all();
        $look = array_keys(array_filter($tools, static fn (array $t): bool => ! $t['write']));

        return [
            'look' => $look,
            'operations' => array_values(array_intersect(array_keys($tools), array_merge($look, [
                'set_incident_status', 'block_ip', 'unblock_ip', 'toggle_rule', 'set_lockdown', 'send_report',
            ]))),
            'all' => array_keys($tools),
        ];
    }

    /**
     * Tools turned off in Settings → MCP server (or FIREWALL_MCP_DISABLED_TOOLS). Assistants do not see them.
     *
     * @return list<string>
     */
    public static function disabledTools(): array
    {
        try {
            $stored = FirewallSetting::getValue('mcp_tools');
        } catch (\Throwable) {
            $stored = null;
        }

        $list = is_array($stored) && array_key_exists('disabled', $stored)
            ? (array) $stored['disabled']
            : (is_array($env = config('firewall.mcp.disabled_tools', [])) ? $env : explode(',', (string) $env));

        return array_values(array_filter(array_map(static fn ($t): string => trim((string) $t), $list)));
    }

    public static function toolAllowed(string $tool): bool
    {
        return ! in_array($tool, self::disabledTools(), true);
    }

    /**
     * Keep only these tools on.
     *
     * @param  list<string>  $enabled
     */
    public static function saveTools(array $enabled): void
    {
        $all = array_keys(\Larafire\Mcp\McpTools::all());
        FirewallSetting::putValue('mcp_tools', ['disabled' => array_values(array_diff($all, $enabled))]);
        FirewallSetting::forgetCache();
    }

    /**
     * Settings an assistant may never change through update_settings: its own access (mcp.*) and
     * whether the WAF inspects it. Only an administrator changes those.
     */
    public static function protectedSetting(string $key): bool
    {
        return str_starts_with($key, 'mcp.') || $key === 'channel.mcp';
    }

    /** Whether the WAF inspects MCP requests (the mcp channel, also in Settings → Channels). */
    public static function wafChannel(): bool
    {
        return app(\Larafire\Services\FirewallConfig::class)->channelEnabled('mcp');
    }

    public static function saveWafChannel(bool $on): void
    {
        $channels = FirewallSetting::getValue('channels');
        $channels = is_array($channels) ? $channels : [];
        $channels['mcp'] = $on;
        FirewallSetting::putValue('channels', $channels);
        FirewallSetting::forgetCache();
    }

    /** The Streamable HTTP endpoint. */
    public static function url(): string
    {
        return url(trim((string) config('firewall.api.prefix', 'api/firewall'), '/').'/mcp');
    }

    /** "On", "Read-only" or "Off", for badges. */
    public static function state(): string
    {
        if (! self::enabled() || (! self::stdioEnabled() && (! self::httpEnabled() || ! config('firewall.api.enabled', true)))) {
            return 'off';
        }

        return self::readOnly() ? 'read_only' : 'on';
    }

    /**
     * Extra browser origins allowed to call the endpoint (FIREWALL_MCP_ORIGINS). The app's own
     * origin and requests without an Origin header (desktop clients) are always allowed.
     *
     * @return list<string>
     */
    public static function allowedOrigins(): array
    {
        $origins = config('firewall.mcp.allowed_origins', []);
        $origins = is_array($origins) ? $origins : explode(',', (string) $origins);

        return array_values(array_filter(array_map(static fn ($o): string => rtrim(strtolower(trim((string) $o)), '/'), $origins)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function stored(): array
    {
        try {
            $value = FirewallSetting::getValue('mcp');
        } catch (\Throwable) {
            return [];
        }

        return is_array($value) ? $value : [];
    }
}
