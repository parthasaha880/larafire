<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallIpHistory;
use Larafire\Models\FirewallLog;
use Larafire\Models\FirewallRule;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallService;
use Larafire\Services\Lockdown;
use Larafire\Services\PerformanceStats;
use Larafire\Services\TrafficStats;
use Larafire\Support\LarafireVersion;
use Larafire\Support\Security\IpRangeSet;

/**
 * Management API (JSON, Bearer token): see the manual's "Management API" section.
 */
class FirewallApiController extends Controller
{
    public function status(FirewallConfig $config, TrafficStats $traffic, PerformanceStats $performance): JsonResponse
    {
        return response()->json([
            'enabled' => $config->enabled(),
            'profile' => $config->profile(),
            'lockdown' => $config->lockdown(),
            'fail_mode' => $config->failMode(),
            'version' => LarafireVersion::current(),
            'today' => [
                'requests' => $traffic->forDay()['requests'],
                'attacks' => FirewallLog::query()->where('created_at', '>=', now()->startOfDay())->where('level', '!=', 'monitor')->count(),
                'monitored' => FirewallLog::query()->where('created_at', '>=', now()->startOfDay())->where('level', 'monitor')->count(),
                'check_ms' => $performance->forDay()['avg_ms'],
            ],
            'blocked_ips' => FirewallIp::query()->activeBlacklist()->count(),
            'rules_enabled' => FirewallRule::query()->where('is_enabled', true)->count(),
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $data = $request->validate([
            'since_id' => ['nullable', 'integer', 'min:0'],
            'level' => ['nullable', 'in:low,medium,high,monitor'],
            'ip' => ['nullable', 'string', 'max:45'],
            'rule' => ['nullable', 'string', 'max:50'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $logs = FirewallLog::query()
            ->when(isset($data['since_id']), fn ($q) => $q->where('id', '>', (int) $data['since_id']))
            ->when(isset($data['level']), fn ($q) => $q->where('level', $data['level']))
            ->when(isset($data['ip']), fn ($q) => $q->where('ip', $data['ip']))
            ->when(isset($data['rule']), fn ($q) => $q->where('middleware', $data['rule']))
            ->orderBy('id', isset($data['since_id']) ? 'asc' : 'desc')
            ->limit((int) ($data['limit'] ?? 100))
            ->get()
            ->map(fn (FirewallLog $log): array => [
                'id' => $log->id,
                'time' => $log->created_at?->toIso8601String(),
                'ip' => $log->ip,
                'country' => $log->country_code,
                'rule' => $log->middleware,
                'level' => $log->level,
                'channel' => $log->channel,
                'method' => $log->method,
                'url' => $log->url,
                'finding' => is_array($log->request) ? ($log->request['_detail'] ?? null) : null,
                'status' => $log->incidentStatus(),
                'rule_id' => $log->rule_id,
            ]);

        return response()->json(['data' => $logs]);
    }

    public function ips(Request $request): JsonResponse
    {
        $type = $request->input('type') === 'whitelist' ? FirewallIp::TYPE_WHITELIST : FirewallIp::TYPE_BLACKLIST;

        $ips = FirewallIp::query()->where('type', $type)->notExpired()->orderByDesc('id')->limit(1000)
            ->get(['ip', 'type', 'reason', 'blocked_until', 'is_manual', 'created_at'])
            ->map(fn (FirewallIp $ip): array => [
                'ip' => $ip->ip,
                'type' => $ip->type,
                'reason' => $ip->reason,
                'until' => $ip->blocked_until?->toIso8601String(),
                'manual' => (bool) $ip->is_manual,
                'since' => $ip->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $ips]);
    }

    public function block(Request $request, FirewallService $firewall): JsonResponse
    {
        $data = $request->validate([
            'ip' => ['required', 'string', 'max:45'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:5256000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if (! IpRangeSet::isIpOrRange($data['ip'])) {
            return response()->json(['message' => 'Not an IP address or range.'], 422);
        }

        if ($firewall->isWhitelisted($data['ip'])) {
            return response()->json(['message' => 'This IP is whitelisted; remove it from the whitelist first.'], 409);
        }

        $until = isset($data['minutes']) ? now()->addMinutes((int) $data['minutes']) : null;

        FirewallIpHistory::withSource(FirewallIpHistory::SOURCE_CONSOLE, fn () => FirewallIp::query()->updateOrCreate(
            ['ip' => $data['ip'], 'type' => FirewallIp::TYPE_BLACKLIST],
            ['reason' => $data['reason'] ?? 'Blocked through the API', 'blocked_until' => $until, 'is_manual' => true],
        ));
        $firewall->clearIpCache($data['ip']);
        FirewallAuditLog::record('ip.blocked', 'IP '.$data['ip'].' blocked through the API', 'ip', $data['ip'], null, ['until' => $until?->toIso8601String(), 'reason' => $data['reason'] ?? null]);

        return response()->json(['blocked' => $data['ip'], 'until' => $until?->toIso8601String()], 201);
    }

    public function unblock(Request $request, FirewallService $firewall): JsonResponse
    {
        $data = $request->validate(['ip' => ['required', 'string', 'max:45']]);

        $count = 0;
        FirewallIpHistory::withSource(FirewallIpHistory::SOURCE_CONSOLE, function () use ($data, &$count): void {
            FirewallIp::query()->where('ip', $data['ip'])->where('type', FirewallIp::TYPE_BLACKLIST)->get()->each(function (FirewallIp $ip) use (&$count): void {
                $ip->delete();
                $count++;
            });
        });
        $firewall->clearIpCache($data['ip']);

        if ($count > 0) {
            FirewallAuditLog::record('ip.unblocked', 'IP '.$data['ip'].' unblocked through the API', 'ip', $data['ip']);
        }

        return response()->json(['unblocked' => $count > 0, 'ip' => $data['ip']]);
    }

    public function lockdown(Request $request, Lockdown $lockdown, FirewallConfig $config): JsonResponse
    {
        \Larafire\Support\Tenancy::abortUnlessCentral();

        $data = $request->validate([
            'state' => ['required', 'in:on,off'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'reason' => ['nullable', 'string', 'max:255'],
            'challenge' => ['nullable', 'boolean'],
        ]);

        $data['state'] === 'on'
            ? $lockdown->on(isset($data['minutes']) ? (int) $data['minutes'] : null, $data['reason'] ?? null, (bool) ($data['challenge'] ?? false), 'api')
            : $lockdown->off('api');

        \Larafire\Models\FirewallSetting::resetMemo();

        return response()->json(['lockdown' => $config->lockdown()]);
    }

    public function rules(Request $request): JsonResponse
    {
        $rules = FirewallRule::query()
            ->when($request->filled('group'), fn ($q) => $q->where('group', (string) $request->string('group')))
            ->orderBy('group')->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (FirewallRule $r): array => [
                'id' => $r->id, 'group' => $r->group, 'name' => $r->name, 'action' => $r->action,
                'pattern' => $r->pattern, 'enabled' => (bool) $r->is_enabled, 'hits' => (int) ($r->hits ?? 0),
                'last_hit' => $r->last_hit_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $rules]);
    }

    public function toggleRule(Request $request, FirewallRule $rule): JsonResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $rule->update(['is_enabled' => (bool) $data['enabled']]); // recorded in the rule's history

        return response()->json(['id' => $rule->id, 'enabled' => (bool) $rule->is_enabled]);
    }
}
