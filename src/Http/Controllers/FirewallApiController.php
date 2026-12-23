<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallIpHistory;
use Larafire\Models\FirewallLog;
use Larafire\Models\FirewallRule;
use Larafire\Http\Requests\ApiFirewallRuleRequest;
use Larafire\Mail\FirewallReportMail;
use Larafire\Notifications\FirewallReportNotification;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallReportService;
use Larafire\Support\FirewallMailer;
use Larafire\Support\FirewallSchema;
use Larafire\Support\LarafireModes;
use Larafire\Support\SettingsCatalog;
use Larafire\Support\SettingsValidationException;
use Larafire\Support\Tenancy;
use Larafire\Services\FirewallService;
use Larafire\Services\Lockdown;
use Larafire\Services\PerformanceStats;
use Larafire\Services\TrafficStats;
use Larafire\Support\LarafireVersion;
use Larafire\Support\Security\IpRangeSet;

/**
 * Management API (JSON, Bearer token): see the manual's "Management API" section, which documents
 * every endpoint here. Keep the two in step.
 */
class FirewallApiController extends Controller
{
    /** Every endpoint, for GET / (method, path, what it does). */
    public const ENDPOINTS = [
        ['GET', '/', 'This list, with the LaraFire version'],
        ['GET', '/status', 'Firewall switch, profile, lockdown, today\'s counts'],
        ['GET', '/settings', 'Every setting with its value and what it accepts'],
        ['GET', '/settings/{key}', 'One setting'],
        ['PATCH', '/settings', 'Change several settings at once (all or nothing)'],
        ['PUT', '/settings/{key}', 'Change one setting'],
        ['GET', '/modes', 'GUI mode and CLI mode'],
        ['PUT', '/modes', 'Turn GUI mode and CLI mode on or off'],
        ['POST', '/lockdown', 'Emergency lockdown on or off'],
        ['GET', '/logs', 'Attack logs, newest first (filters)'],
        ['GET', '/logs/{id}', 'One attack log entry with its request'],
        ['PATCH', '/logs/{id}', 'Set an entry\'s incident status and note'],
        ['DELETE', '/logs/{id}', 'Delete one attack log entry'],
        ['GET', '/ips', 'Blocked or whitelisted IPs'],
        ['POST', '/ips/block', 'Block an IP or range'],
        ['POST', '/ips/unblock', 'Remove an IP from the blocklist'],
        ['POST', '/ips/allow', 'Whitelist an IP or range'],
        ['POST', '/ips/unallow', 'Remove an IP from the whitelist'],
        ['GET', '/rules', 'Detection rules'],
        ['GET', '/rules/{id}', 'One rule'],
        ['POST', '/rules', 'Create a rule'],
        ['PUT', '/rules/{id}', 'Replace a rule'],
        ['POST', '/rules/{id}/toggle', 'Turn a rule on or off'],
        ['DELETE', '/rules/{id}', 'Delete a rule'],
        ['POST', '/report/send', 'Email the firewall report now'],
        ['GET', '/audit', 'Audit log: who changed what'],
    ];

    public function index(): JsonResponse
    {
        $base = '/'.trim((string) config('firewall.api.prefix', 'api/firewall'), '/');

        return response()->json([
            'name' => 'LaraFire management API',
            'version' => LarafireVersion::current(),
            'endpoints' => array_map(fn (array $e): array => ['method' => $e[0], 'path' => rtrim($base.$e[1], '/') ?: '/', 'description' => $e[2]], self::ENDPOINTS),
        ]);
    }

    public function settings(): JsonResponse
    {
        Tenancy::abortUnlessCentral();
        $catalog = SettingsCatalog::make();
        $data = [];

        foreach (array_keys($catalog->definitions()) as $key) {
            $data[$key] = ['value' => $catalog->get($key)] + $catalog->describe($key);
        }

        return response()->json(['data' => $data]);
    }

    public function setting(string $key): JsonResponse
    {
        Tenancy::abortUnlessCentral();
        $catalog = SettingsCatalog::make();

        if (! $catalog->has($key)) {
            return response()->json(['message' => 'Unknown setting "'.$key.'". GET /settings lists them.'], 404);
        }

        return response()->json(['key' => $key, 'value' => $catalog->get($key)] + $catalog->describe($key));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $changes = $request->json()->all() ?: $request->all();

        if (! is_array($changes) || $changes === [] || array_is_list($changes)) {
            return response()->json(['message' => 'Send a JSON object of setting keys and values, e.g. {"profile": "standard"}.'], 422);
        }

        return $this->saveSettings($changes);
    }

    public function updateSetting(Request $request, string $key): JsonResponse
    {
        if (! SettingsCatalog::make()->has($key)) {
            return response()->json(['message' => 'Unknown setting "'.$key.'". GET /settings lists them.'], 404);
        }

        if (! $request->exists('value')) {
            return response()->json(['message' => 'Send {"value": …}.', 'errors' => ['value' => ['The value field is required.']]], 422);
        }

        return $this->saveSettings([$key => $request->input('value')]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function saveSettings(array $changes): JsonResponse
    {
        Tenancy::abortUnlessCentral();

        try {
            $result = SettingsCatalog::make()->change($changes, 'through the API');
        } catch (SettingsValidationException $exception) {
            return response()->json([
                'message' => 'Nothing was saved: '.count($exception->errors).' value'.(count($exception->errors) === 1 ? ' was' : 's were').' refused.',
                'errors' => array_map(fn (string $m): array => [$m], $exception->errors),
            ], 422);
        }

        return response()->json(['data' => $result['changed'], 'notes' => $result['notes']]);
    }

    public function modes(): JsonResponse
    {
        return response()->json($this->modesPayload());
    }

    public function updateModes(Request $request): JsonResponse
    {
        Tenancy::abortUnlessCentral();
        $data = $request->validate(['gui' => ['sometimes', 'boolean'], 'cli' => ['sometimes', 'boolean']]);

        if ($data === []) {
            return response()->json(['message' => 'Send gui and/or cli: true or false.'], 422);
        }

        $before = LarafireModes::current();
        $gui = (bool) ($data['gui'] ?? $before['gui']);
        $cli = (bool) ($data['cli'] ?? $before['cli']);

        try {
            LarafireModes::save($gui, $cli);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['gui' => ['At least one mode stays on.']]], 422);
        }

        \Larafire\Models\FirewallSetting::forgetCache();

        if ($before !== LarafireModes::current()) {
            FirewallAuditLog::record('modes.updated', 'LaraFire mode set to '.LarafireModes::label().' through the API', 'settings', null, ['modes' => $before], ['modes' => LarafireModes::current()]);
        }

        return response()->json($this->modesPayload());
    }

    /**
     * @return array<string, mixed>
     */
    private function modesPayload(): array
    {
        return LarafireModes::current() + ['label' => LarafireModes::label(), 'source' => LarafireModes::source()];
    }

    public function showLog(FirewallLog $log): JsonResponse
    {
        return response()->json($this->logRow($log, true));
    }

    public function updateLog(Request $request, FirewallLog $log): JsonResponse
    {
        if (! FirewallSchema::ready()) {
            return response()->json(['message' => 'Run php artisan migrate first: incident statuses need the newest tables.'], 409);
        }

        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', FirewallLog::STATUSES)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $log->forceFill([
            'status' => $data['status'],
            'status_by' => auth()->id(),
            'status_at' => now(),
            'status_note' => array_key_exists('note', $data) ? $data['note'] : $log->status_note,
        ])->save();

        FirewallAuditLog::record('incident.status', '1 log entry marked '.$data['status'].' (API)', 'log', $log->id, null, ['status' => $data['status'], 'ids' => [$log->id], 'note' => $data['note'] ?? null]);

        return response()->json($this->logRow($log->refresh()));
    }

    public function deleteLog(FirewallLog $log): JsonResponse
    {
        $id = $log->id;
        $log->delete();
        FirewallAuditLog::record('logs.deleted', 'Log #'.$id.' deleted (API)', 'log', $id);

        return response()->json(['deleted' => true, 'id' => $id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function logRow(FirewallLog $log, bool $full = false): array
    {
        $incidents = FirewallSchema::ready();
        $row = [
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
            'status' => $incidents ? $log->incidentStatus() : null,
            'rule_id' => $log->rule_id,
        ];

        if ($full) {
            $row += [
                'user_agent' => $log->user_agent,
                'user_id' => $log->user_id,
                'response_code' => $log->response_code,
                'note' => $incidents ? $log->status_note : null,
                'status_at' => $incidents ? ($log->status_at ? \Illuminate\Support\Carbon::parse($log->status_at)->toIso8601String() : null) : null,
                'request' => $log->request,
                'headers' => $log->headers,
            ];
        }

        return $row;
    }

    public function allow(Request $request, FirewallService $firewall): JsonResponse
    {
        $data = $request->validate([
            'ip' => ['required', 'string', 'max:45'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:5256000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if (! IpRangeSet::isIpOrRange($data['ip'])) {
            return response()->json(['message' => 'Not an IP address or range.', 'errors' => ['ip' => ['Not an IP address or range.']]], 422);
        }

        $until = isset($data['minutes']) ? now()->addMinutes((int) $data['minutes']) : null;
        $unblocked = 0;

        FirewallIpHistory::withSource(FirewallIpHistory::SOURCE_CONSOLE, function () use ($data, $until, &$unblocked): void {
            FirewallIp::query()->updateOrCreate(
                ['ip' => $data['ip'], 'type' => FirewallIp::TYPE_WHITELIST],
                ['reason' => $data['reason'] ?? 'Allowed through the API', 'blocked_until' => $until, 'is_manual' => true],
            );
            // A whitelisted IP is never blocked: drop any block entry, one by one for the IP history.
            foreach (FirewallIp::query()->where('ip', $data['ip'])->where('type', FirewallIp::TYPE_BLACKLIST)->get() as $block) {
                $unblocked += (int) $block->delete();
            }
        });
        $firewall->clearIpCache($data['ip']);
        FirewallAuditLog::record('ip.allowed', 'IP '.$data['ip'].' whitelisted through the API', 'ip', $data['ip'], null, ['until' => $until?->toIso8601String(), 'reason' => $data['reason'] ?? null]);

        return response()->json(['allowed' => $data['ip'], 'until' => $until?->toIso8601String(), 'unblocked' => $unblocked > 0], 201);
    }

    public function unallow(Request $request, FirewallService $firewall): JsonResponse
    {
        $data = $request->validate(['ip' => ['required', 'string', 'max:45']]);

        $count = 0;
        FirewallIpHistory::withSource(FirewallIpHistory::SOURCE_CONSOLE, function () use ($data, &$count): void {
            FirewallIp::query()->where('ip', $data['ip'])->where('type', FirewallIp::TYPE_WHITELIST)->get()->each(function (FirewallIp $ip) use (&$count): void {
                $ip->delete();
                $count++;
            });
        });
        $firewall->clearIpCache($data['ip']);

        if ($count > 0) {
            FirewallAuditLog::record('ip.unallowed', 'IP '.$data['ip'].' removed from the whitelist through the API', 'ip', $data['ip']);
        }

        return response()->json(['unallowed' => $count > 0, 'ip' => $data['ip']]);
    }

    public function showRule(FirewallRule $rule): JsonResponse
    {
        return response()->json($this->ruleRow($rule, true));
    }

    public function storeRule(ApiFirewallRuleRequest $request): JsonResponse
    {
        $data = $request->ruleData();
        $data['created_by'] = auth()->id();
        $data['is_default'] = false;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        $rule = FirewallRule::query()->create($data); // recorded in the rule's history

        return response()->json($this->ruleRow($rule->refresh(), true), 201);
    }

    public function updateRule(ApiFirewallRuleRequest $request, FirewallRule $rule): JsonResponse
    {
        abort_unless(Tenancy::canChange($rule), 403, 'This rule belongs to the central admin.');

        $data = $request->ruleData();
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $rule->update($data);

        return response()->json($this->ruleRow($rule->refresh(), true));
    }

    public function deleteRule(FirewallRule $rule): JsonResponse
    {
        abort_unless(Tenancy::canChange($rule), 403, 'This rule belongs to the central admin.');

        $id = $rule->id;
        $rule->delete();

        return response()->json(['deleted' => true, 'id' => $id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ruleRow(FirewallRule $r, bool $full = false): array
    {
        $row = [
            'id' => $r->id, 'group' => $r->group, 'name' => $r->name, 'action' => $r->action,
            'pattern' => $r->pattern, 'enabled' => (bool) $r->is_enabled, 'hits' => (int) ($r->hits ?? 0),
            'last_hit' => $r->last_hit_at?->toIso8601String(),
        ];

        if ($full) {
            $attributes = $r->getAttributes();
            $row += [
                'match_type' => $r->match_type,
                'description' => $attributes['description'] ?? null,
                'severity' => $attributes['severity'] ?? null,
                'channels' => $r->channels ?? null,
                'conditions' => $r->conditions ?? null,
                'options' => $r->options ?? null,
                'sort_order' => (int) $r->sort_order,
                'default' => (bool) $r->is_default,
                'starts_at' => isset($attributes['starts_at']) && $attributes['starts_at'] ? \Illuminate\Support\Carbon::parse($attributes['starts_at'])->toIso8601String() : null,
                'expires_at' => isset($attributes['expires_at']) && $attributes['expires_at'] ? \Illuminate\Support\Carbon::parse($attributes['expires_at'])->toIso8601String() : null,
            ];
        }

        return $row;
    }

    public function sendReport(Request $request, FirewallReportService $reports): JsonResponse
    {
        Tenancy::abortUnlessCentral();

        $data = $request->validate([
            'to' => ['nullable'],
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'style' => ['nullable', 'in:'.implode(',', FirewallReportService::STYLES)],
            'format' => ['nullable', 'in:html,pdf,both'],
        ]);

        $invalid = [];
        $recipients = isset($data['to']) && $data['to'] !== '' && $data['to'] !== []
            ? FirewallReportService::parseEmails(is_array($data['to']) ? implode(',', $data['to']) : (string) $data['to'], $invalid)
            : $reports->recipients();

        if ($invalid !== []) {
            return response()->json(['message' => 'Not a valid email address: '.implode(', ', $invalid), 'errors' => ['to' => ['Not a valid email address: '.implode(', ', $invalid)]]], 422);
        }

        if ($recipients === []) {
            return response()->json(['message' => 'No recipients: send "to", or set the notify.to setting.', 'errors' => ['to' => ['No recipients.']]], 422);
        }

        $mailer = app(FirewallMailer::class);
        if (! $mailer->canSend()) {
            return response()->json(['message' => $mailer->describe()], 409);
        }

        $style = $data['style'] ?? null;
        $format = $data['format'] ?? FirewallReportMail::FORMAT_BOTH;

        try {
            \Illuminate\Support\Facades\Notification::route('mail', $recipients)
                ->notifyNow(new FirewallReportNotification($reports->build(isset($data['days']) ? (int) $data['days'] : null), manual: true, format: $format, style: $style));
        } catch (\Throwable $exception) {
            return response()->json(['message' => 'The report could not be sent: '.$exception->getMessage()], 502);
        }

        FirewallAuditLog::record('report.sent', 'Firewall report sent through the API', 'report', null, null, ['to' => $recipients, 'style' => $style ?? $reports->reportStyle(), 'format' => $format]);

        return response()->json(['sent' => true, 'to' => $recipients, 'style' => $style ?? $reports->reportStyle(), 'format' => $format, 'mailer' => $mailer->describe()]);
    }

    public function audit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'since_id' => ['nullable', 'integer', 'min:0'],
            'action' => ['nullable', 'string', 'max:64'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $rows = FirewallAuditLog::query()
            ->when(isset($data['since_id']), fn ($q) => $q->where('id', '>', (int) $data['since_id']))
            ->when(isset($data['action']), fn ($q) => $q->where('action', $data['action']))
            ->orderBy('id', isset($data['since_id']) ? 'asc' : 'desc')
            ->limit((int) ($data['limit'] ?? 100))
            ->get()
            ->map(fn (FirewallAuditLog $a): array => [
                'id' => $a->id,
                'time' => $a->created_at?->toIso8601String(),
                'user' => $a->user_name,
                'action' => $a->action,
                'summary' => $a->summary,
                'subject' => $a->subject_type,
                'subject_id' => $a->subject_id,
                'before' => $a->before,
                'after' => $a->after,
                'ip' => $a->ip,
            ]);

        return response()->json(['data' => $rows]);
    }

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
            'status' => ['nullable', 'in:'.implode(',', FirewallLog::STATUSES)],
            'search' => ['nullable', 'string', 'max:200'],
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $logs = FirewallLog::query()
            ->when(isset($data['since_id']), fn ($q) => $q->where('id', '>', (int) $data['since_id']))
            ->when(isset($data['level']), fn ($q) => $q->where('level', $data['level']))
            ->when(isset($data['ip']), fn ($q) => $q->where('ip', $data['ip']))
            ->when(isset($data['rule']), fn ($q) => $q->where('middleware', $data['rule']))
            ->when(isset($data['days']), fn ($q) => $q->where('created_at', '>=', now()->subDays((int) $data['days'])))
            ->when(isset($data['status']) && FirewallSchema::ready(), function ($q) use ($data): void {
                $data['status'] === FirewallLog::STATUS_OPEN
                    ? $q->where(fn ($q) => $q->whereNull('status')->orWhere('status', FirewallLog::STATUS_OPEN))
                    : $q->where('status', $data['status']);
            })
            ->when(isset($data['search']), function ($q) use ($data): void {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $data['search']).'%';
                $q->where(fn ($q) => $q->where('url', 'like', $like)->orWhere('ip', 'like', $like)->orWhere('user_agent', 'like', $like));
            })
            ->orderBy('id', isset($data['since_id']) ? 'asc' : 'desc')
            ->limit((int) ($data['limit'] ?? 100))
            ->get()
            ->map(fn (FirewallLog $log): array => $this->logRow($log));

        return response()->json(['data' => $logs]);
    }

    public function ips(Request $request): JsonResponse
    {
        $type = (string) $request->input('type', 'blacklist');

        $ips = FirewallIp::query()
            ->when($type !== 'all', fn ($q) => $q->where('type', $type === 'whitelist' ? FirewallIp::TYPE_WHITELIST : FirewallIp::TYPE_BLACKLIST))
            ->when($request->filled('search'), fn ($q) => $q->where('ip', 'like', '%'.str_replace(['%', '_'], '', (string) $request->input('search')).'%'))
            ->notExpired()->orderByDesc('id')->limit(1000)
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
            ->when($request->has('enabled'), fn ($q) => $q->where('is_enabled', $request->boolean('enabled')))
            ->get()
            ->map(fn (FirewallRule $r): array => $this->ruleRow($r));

        return response()->json(['data' => $rules]);
    }

    public function toggleRule(Request $request, FirewallRule $rule): JsonResponse
    {
        abort_unless(Tenancy::canChange($rule), 403, 'This rule belongs to the central admin.');

        $data = $request->validate(['enabled' => ['nullable', 'boolean']]);
        // Without "enabled" it flips, like the switch on the Rules page.
        $rule->update(['is_enabled' => array_key_exists('enabled', $data) && $data['enabled'] !== null ? (bool) $data['enabled'] : ! $rule->is_enabled]); // recorded in the rule's history

        return response()->json(['id' => $rule->id, 'enabled' => (bool) $rule->is_enabled]);
    }
}
