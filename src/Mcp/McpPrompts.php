<?php

namespace Larafire\Mcp;

/**
 * Ready-made tasks an assistant can start from (MCP prompts): they tell it which LaraFire tools
 * to use and what to report. Arguments are strings, as the protocol sends them.
 */
final class McpPrompts
{
    /**
     * @return array<string, array{title: string, description: string, arguments: list<array<string, mixed>>, text: callable}>
     */
    public static function all(): array
    {
        return [
            'security_briefing' => [
                'title' => 'Security briefing',
                'description' => 'A short briefing on the firewall: status, recent attacks, top attackers and anything that needs attention.',
                'arguments' => [['name' => 'days', 'description' => 'How many days to cover (default 1).', 'required' => false]],
                'text' => fn (array $a): string => 'Give me a security briefing for the last '.self::days($a, 1).' day(s) from LaraFire. '
                    .'Use get_status, list_attack_logs (days='.self::days($a, 1).', level=high first) and top_attackers. '
                    .'Report: is the firewall on and which profile; how many attacks, by severity and check; the top attacking IPs and whether they are blocked; '
                    .'open high-severity incidents. End with up to three recommended actions. Do not change anything.',
            ],
            'investigate_ip' => [
                'title' => 'Investigate an IP',
                'description' => 'Everything about one IP: list status, attack history, what it tried, and a recommendation.',
                'arguments' => [['name' => 'ip', 'description' => 'The IP address to look at.', 'required' => true]],
                'text' => fn (array $a): string => 'Investigate the IP '.trim((string) ($a['ip'] ?? '')).' in LaraFire. '
                    .'Use check_ip, then list_attack_logs with ip='.trim((string) ($a['ip'] ?? '')).' and get_attack_log on the most serious entries. '
                    .'Tell me what it tried (checks, URLs, payloads), when, whether it looks automated, and whether it is blocked or whitelisted. '
                    .'Recommend block (for how long), keep watching, or nothing. Ask me before you block it.',
            ],
            'triage_incidents' => [
                'title' => 'Triage open incidents',
                'description' => 'Go through open high-severity attacks, group them, and propose a status for each.',
                'arguments' => [['name' => 'days', 'description' => 'How many days back (default 7).', 'required' => false]],
                'text' => fn (array $a): string => 'Triage the open LaraFire incidents of the last '.self::days($a, 7).' days. '
                    .'Use list_attack_logs with status=open, level=high, days='.self::days($a, 7).'. Group them by IP and check, and look at a few with get_attack_log. '
                    .'For each group, propose a status (investigating, resolved or false_positive) with a one-line reason, and whether to block the IP. '
                    .'Show me the plan first; only after I agree, apply it with set_incident_status and block_ip.',
            ],
            'harden_firewall' => [
                'title' => 'Review the configuration',
                'description' => 'Review LaraFire\'s settings and rules against recent attacks and suggest safe improvements.',
                'arguments' => [],
                'text' => fn (array $a): string => 'Review my LaraFire configuration. Use get_status, list_settings, list_rules and top_attackers (days=30). '
                    .'Check: the profile, fail mode, which checks are off, country/VPN rules, alerts and report recipients, trusted proxies, log retention. '
                    .'Suggest concrete changes with the setting key and new value, and explain the risk of each (false positives, blocking real users). '
                    .'Do not change anything until I confirm; then use update_settings.',
            ],
            'block_attacker' => [
                'title' => 'Block an attacker',
                'description' => 'Check an IP and block it for a while, with a reason in the audit log.',
                'arguments' => [
                    ['name' => 'ip', 'description' => 'The IP or range to block.', 'required' => true],
                    ['name' => 'hours', 'description' => 'How long (default 24; 0 = permanent).', 'required' => false],
                ],
                'text' => function (array $a): string {
                    $hours = isset($a['hours']) && is_numeric($a['hours']) ? max(0, (int) $a['hours']) : 24;

                    return 'Block '.trim((string) ($a['ip'] ?? '')).' in LaraFire'.($hours > 0 ? ' for '.$hours.' hours' : ' permanently').'. '
                        .'First use check_ip: if it is whitelisted, stop and tell me. Otherwise call block_ip'.($hours > 0 ? ' with minutes='.($hours * 60) : '')
                        .' and a short reason based on its attack history, then confirm what was done.';
                },
            ],
        ];
    }

    private static function days(array $a, int $default): int
    {
        return isset($a['days']) && is_numeric($a['days']) ? max(1, min(365, (int) $a['days'])) : $default;
    }
}
