<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallIpHistory;
use Larafire\Models\FirewallIpScore;
use Throwable;

/**
 * Dynamic IP reputation: every attack adds points to its IP by severity, the points fade by half
 * every half-life, and an IP that reaches the block score is banned. It also spots multi-stage
 * attacks (scan → inject → abuse access → upload) from one source, and rates where a request
 * comes from (Tor, VPN, threat feeds, fake bots) for the browser check.
 */
final class ReputationService
{
    /** Attack stages: which part of an attack each rule catches. */
    public const STAGES = [
        'recon' => ['url', 'behavior', 'automation', 'bot', 'agent', 'protocol', 'host', 'heuristic'],
        'inject' => ['sqli', 'xss', 'rce', 'lfi', 'rfi', 'php', 'traversal', 'xxe', 'ssrf', 'crlf', 'deserialize'],
        'access' => ['login', 'stuffing', 'rate', 'csrf', 'session'],
        'exploit' => ['upload'],
    ];

    /** Rules that never feed the score (they are its outcome, or not attacks). */
    private const IGNORED = ['reputation', 'multistage', 'whitelist', 'challenge'];

    public function __construct(private readonly FirewallConfig $config) {}

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return $this->config->middleware('reputation');
    }

    public function enabled(): bool
    {
        return $this->config->middlewareEnabled('reputation');
    }

    /**
     * Count one attack against its IP. Returns the new score.
     */
    public function recordAttack(Request $request, string $rule, string $level): float
    {
        $ip = $request->ip();

        if ($ip === null || in_array($rule, self::IGNORED, true) || ! FirewallIpScore::tableExists()) {
            return 0.0;
        }

        $settings = $this->settings();
        $weights = (array) ($settings['weights'] ?? []);
        $points = (float) ($weights[$level] ?? $weights['medium'] ?? 15);

        try {
            $row = FirewallIpScore::query()->firstOrNew(['ip' => $ip]);
            $score = $this->decayed((float) $row->score, $row->last_attack_at?->getTimestamp(), $settings) + $points;

            $rules = (array) ($row->rules ?? []);
            $rules[$rule] = (int) ($rules[$rule] ?? 0) + 1;

            $stages = $this->recentStages((array) ($row->stages ?? []), $settings);
            if (($stage = self::stageOf($rule)) !== null) {
                $stages[$stage] = time();
            }

            $row->fill([
                'score' => round(min($score, 9999), 2),
                'attacks' => (int) $row->attacks + 1,
                'rules' => $rules,
                'stages' => $stages,
                'last_attack_at' => now(),
            ])->save();

            Cache::forget("firewall.reputation.{$ip}");

            $this->checkMultiStage($request, $row, $settings);

            if ($this->enabled() && $row->score >= (float) ($settings['block_score'] ?? 100)) {
                $this->ban($ip, $row, $settings);
            }

            return (float) $row->score;
        } catch (Throwable) {
            return 0.0;
        }
    }

    /**
     * The IP's current (faded) score.
     */
    public function score(?string $ip): float
    {
        if ($ip === null || $ip === '' || ! FirewallIpScore::tableExists()) {
            return 0.0;
        }

        try {
            return (float) Cache::remember("firewall.reputation.{$ip}", 60, function () use ($ip): float {
                $row = FirewallIpScore::query()->where('ip', $ip)->first();

                return $row === null ? 0.0 : $this->decayed((float) $row->score, $row->last_attack_at?->getTimestamp(), $this->settings());
            });
        } catch (Throwable) {
            return 0.0;
        }
    }

    /**
     * Risk of this request: the IP's score plus points for where it comes from.
     *
     * @return array{score: float, reasons: list<string>}
     */
    public function requestRisk(Request $request): array
    {
        $ip = $request->ip();
        $factors = (array) ($this->settings()['factors'] ?? []);
        $score = $this->score($ip);
        $reasons = $score > 0 ? ['history'] : [];

        $add = static function (string $factor) use (&$score, &$reasons, $factors): void {
            $score += (float) ($factors[$factor] ?? 0);
            $reasons[] = $factor;
        };

        try {
            $feeds = app(ThreatFeeds::class);
            if ($feeds->isTor($ip)) {
                $add('tor');
            }
            if ($feeds->ipListed($ip) !== null) {
                $add('threat_feed');
            }
        } catch (Throwable) {
            // Feeds not downloaded yet.
        }

        if ($request->attributes->get('larafire.fake_bot') === true) {
            $add('fake_bot');
        }
        if ($request->attributes->get('larafire.automation') === true) {
            $add('automation');
        }

        // VPN / proxy / hosting only from the cached geo lookup: never a network call here.
        $geo = app(FirewallGeoService::class)->cached($ip);
        if (is_array($geo)) {
            foreach (['vpn' => 'is_vpn', 'proxy' => 'is_proxy', 'hosting' => 'is_hosting'] as $factor => $key) {
                if (! empty($geo[$key])) {
                    $add($factor);
                }
            }
        }

        return ['score' => round($score, 2), 'reasons' => $reasons];
    }

    public static function stageOf(string $rule): ?string
    {
        foreach (self::STAGES as $stage => $rules) {
            if (in_array($rule, $rules, true)) {
                return $stage;
            }
        }

        return null;
    }

    /**
     * Riskiest IPs right now.
     *
     * @return list<array{ip: string, score: float, attacks: int, rules: array<string, int>, stages: list<string>, last_attack_at: ?string, banned: bool}>
     */
    public function top(int $limit = 10): array
    {
        if (! FirewallIpScore::tableExists()) {
            return [];
        }

        $settings = $this->settings();

        try {
            return FirewallIpScore::query()
                ->where('last_attack_at', '>=', now()->subDays(7))
                ->orderByDesc('score')
                ->limit($limit * 3)
                ->get()
                ->map(fn (FirewallIpScore $row): array => [
                    'ip' => $row->ip,
                    'score' => round($this->decayed((float) $row->score, $row->last_attack_at?->getTimestamp(), $settings), 1),
                    'attacks' => (int) $row->attacks,
                    'rules' => (array) ($row->rules ?? []),
                    'stages' => array_keys((array) ($row->stages ?? [])),
                    'last_attack_at' => $row->last_attack_at?->toIso8601String(),
                    'banned' => $row->banned_at !== null && $row->banned_at->gt(now()->subSeconds((int) ($settings['ban_seconds'] ?? 3600))),
                ])
                ->filter(static fn (array $row): bool => $row['score'] >= 1)
                ->sortByDesc('score')
                ->take($limit)
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function decayed(float $score, ?int $since, array $settings): float
    {
        if ($score <= 0 || $since === null) {
            return max(0.0, $score);
        }

        $halfLife = max(60, (int) ($settings['half_life'] ?? 3600));
        $elapsed = max(0, time() - $since);

        return $score * (0.5 ** ($elapsed / $halfLife));
    }

    /**
     * @param  array<string, int>  $stages
     * @param  array<string, mixed>  $settings
     * @return array<string, int>
     */
    private function recentStages(array $stages, array $settings): array
    {
        $window = (int) ($settings['multistage']['window'] ?? 3600);

        return array_filter($stages, static fn ($at): bool => is_numeric($at) && (int) $at >= time() - $window);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function checkMultiStage(Request $request, FirewallIpScore $row, array $settings): void
    {
        $needed = max(2, (int) ($settings['multistage']['stages'] ?? 3));
        $stages = (array) $row->stages;

        if (count($stages) < $needed) {
            return;
        }

        // Once per window per IP.
        $window = (int) ($settings['multistage']['window'] ?? 3600);
        if (! Cache::add('firewall.multistage.'.$row->ip, true, $window)) {
            return;
        }

        $detail = $request->attributes->get('larafire.detail');
        $request->attributes->set('larafire.detail', 'Stages: '.implode(' → ', array_keys($stages)));
        app(FirewallService::class)->log($request, 'multistage', 'high');
        $request->attributes->set('larafire.detail', $detail);

        $row->score = round((float) $row->score + (float) ($settings['weights']['high'] ?? 30), 2);
        $row->save();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function ban(string $ip, FirewallIpScore $row, array $settings): void
    {
        $firewall = app(FirewallService::class);

        if ($firewall->isWhitelisted($ip)) {
            return;
        }

        $seconds = max(60, (int) ($settings['ban_seconds'] ?? 3600));

        FirewallIpHistory::withSource(
            FirewallIpHistory::SOURCE_AUTO,
            fn () => FirewallIp::query()->updateOrCreate(
                ['ip' => $ip, 'type' => FirewallIp::TYPE_BLACKLIST],
                [
                    'reason' => sprintf('Risk score %d reached (%d attacks)', (int) $row->score, (int) $row->attacks),
                    'blocked_until' => now()->addSeconds($seconds),
                    'is_manual' => false,
                ],
            ),
        );

        $row->banned_at = now();
        $row->save();
        $firewall->clearIpCache($ip);
    }
}
