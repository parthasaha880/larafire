<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Larafire\Models\FirewallLog;
use Throwable;

/**
 * Attack correlation: each attack log gets a fingerprint of how it was made (rule, tool, page
 * shape and parameter names, not the IP). The same fingerprint from several IPs is one campaign:
 * a botnet or a scanner rotating its addresses.
 */
final class CampaignAnalyzer
{
    public static function fingerprint(Request $request, string $rule): string
    {
        $ua = strtolower((string) $request->userAgent());
        // The tool, not its version: "python-requests/2.31" and "/2.32" are the same campaign.
        $tool = preg_replace('/[\d._]+/', '', $ua) ?? $ua;
        $tool = substr(trim((string) preg_replace('/\s+/', ' ', $tool)), 0, 120);

        $path = '/'.trim($request->path(), '/');
        $path = preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '{uuid}', $path) ?? $path;
        $path = preg_replace('/\b[0-9a-f]{16,}\b/i', '{hash}', $path) ?? $path;
        $path = preg_replace('/\d+/', '{n}', $path) ?? $path;

        $params = array_keys($request->except(['_token', 'password', 'password_confirmation']));
        sort($params);

        return sha1(implode('|', [$rule, $tool, strtoupper($request->method()), $path, implode(',', array_slice($params, 0, 30))]));
    }

    /**
     * Fingerprints seen from at least $minIps IPs in the last $hours hours.
     *
     * @return list<array{fingerprint: string, ips: int, hits: int, rules: list<string>, first_at: string, last_at: string, sample_url: ?string, sample_agent: ?string, ip_list: list<string>}>
     */
    public function recent(int $hours = 24, int $minIps = 3, int $limit = 10): array
    {
        if (! FirewallLog::hasFingerprintColumn()) {
            return [];
        }

        try {
            $since = now()->subHours($hours);

            $groups = FirewallLog::query()
                ->select('fingerprint', DB::raw('COUNT(DISTINCT ip) as ips'), DB::raw('COUNT(*) as hits'), DB::raw('MIN(created_at) as first_at'), DB::raw('MAX(created_at) as last_at'), DB::raw('MAX(id) as last_id'))
                ->whereNotNull('fingerprint')
                ->where('created_at', '>=', $since)
                ->groupBy('fingerprint')
                ->havingRaw('COUNT(DISTINCT ip) >= ?', [$minIps])
                ->orderByDesc('ips')
                ->orderByDesc('hits')
                ->limit($limit)
                ->get();

            return $groups->map(function ($group) use ($since): array {
                $sample = FirewallLog::query()->find($group->last_id);
                $logs = FirewallLog::query()->where('fingerprint', $group->fingerprint)->where('created_at', '>=', $since);

                return [
                    'fingerprint' => (string) $group->fingerprint,
                    'ips' => (int) $group->ips,
                    'hits' => (int) $group->hits,
                    'rules' => (clone $logs)->distinct()->pluck('middleware')->filter()->values()->all(),
                    'first_at' => (string) $group->first_at,
                    'last_at' => (string) $group->last_at,
                    'sample_url' => $sample?->url,
                    'sample_agent' => $sample?->user_agent,
                    'ip_list' => (clone $logs)->distinct()->limit(500)->pluck('ip')->filter()->values()->all(),
                ];
            })->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    public function ipsOf(string $fingerprint, int $hours = 24): array
    {
        if (! FirewallLog::hasFingerprintColumn() || preg_match('/^[0-9a-f]{40}$/', $fingerprint) !== 1) {
            return [];
        }

        return FirewallLog::query()
            ->where('fingerprint', $fingerprint)
            ->where('created_at', '>=', now()->subHours($hours))
            ->distinct()
            ->limit(1000)
            ->pluck('ip')
            ->filter()
            ->values()
            ->all();
    }
}
