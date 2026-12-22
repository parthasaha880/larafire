<?php

namespace Larafire\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallLog;
use Larafire\Models\FirewallRule;
use Larafire\Services\FirewallConfig;
use Larafire\Support\FirewallSchema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FirewallLogController extends Controller
{
    public function index(Request $request, FirewallConfig $config): View
    {
        $this->authorize('viewAny', FirewallLog::class);

        $logs = $this->filtered($request)
            ->with('user:id,first_name,last_name')
            ->latest('id')
            ->paginate($request->input('per_page', (int) config('firewall.pagination', 25)))
            ->withQueryString();

        $middlewareKeys = FirewallLog::query()
            ->whereNotNull('middleware')
            ->distinct()
            ->orderBy('middleware')
            ->pluck('middleware');

        $middlewareOptions = $middlewareKeys
            ->mapWithKeys(fn (string $key): array => [$key => $config->ruleLabel($key)])
            ->all();

        $ruleLabels = $config->ruleLabels();
        $incidents = FirewallSchema::ready();
        $statusCounts = [];

        if ($incidents) {
            $statusCounts = FirewallLog::query()
                ->where('level', '!=', 'monitor')
                ->selectRaw("COALESCE(status, 'open') as s, COUNT(*) as c")
                ->groupBy('s')
                ->pluck('c', 's')
                ->map(fn ($c): int => (int) $c)
                ->all();
        }

        $countryOptions = FirewallLog::hasCountryColumn()
            ? FirewallLog::query()->whereNotNull('country_code')->distinct()->orderBy('country_code')->pluck('country_code')->all()
            : [];

        $canManage = $request->user()?->can('manage', FirewallLog::class) ?? false;
        $tenantOptions = $this->tenantFilter()
            ? FirewallLog::query()->whereNotNull('tenant_id')->distinct()->orderBy('tenant_id')->limit(500)->pluck('tenant_id')->all()
            : [];

        return view('firewall::logs.index', compact('logs', 'middlewareOptions', 'ruleLabels', 'incidents', 'statusCounts', 'countryOptions', 'canManage', 'tenantOptions'));
    }

    public function show(FirewallLog $log, FirewallConfig $config, Request $request): View
    {
        $this->authorize('view', $log);

        $log->load('user:id,first_name,last_name,email');

        // Other entries from the same IP: its recent activity.
        $related = FirewallLog::query()
            ->where('ip', $log->ip)
            ->whereKeyNot($log->getKey())
            ->latest('id')
            ->limit(10)
            ->get(['id', 'created_at', 'middleware', 'level', 'method', 'url']);

        return view('firewall::logs.show', [
            'log' => $log,
            'ruleLabel' => $config->ruleLabel($log->middleware),
            'ruleLabels' => $config->ruleLabels(),
            'incidents' => FirewallSchema::ready(),
            'canManage' => $request->user()?->can('manage', $log) ?? false,
            'related' => $related,
            'params' => $this->matchedParameters($log),
            'rule' => FirewallSchema::ready() && $log->rule_id ? FirewallRule::query()->find($log->rule_id) : null,
            'statusUser' => FirewallSchema::ready() && $log->status_by ? larafire_user_model()::query()->find($log->status_by) : null,
        ]);
    }

    /**
     * Set the incident status of one entry, or of the selected entries.
     */
    public function status(Request $request, ?FirewallLog $log = null): RedirectResponse
    {
        $this->authorize('manage', FirewallLog::class);
        abort_unless(FirewallSchema::ready(), 409, 'Run php artisan migrate first.');

        $data = $request->validate([
            'status' => ['required', Rule::in(FirewallLog::STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $ids = $log !== null ? [$log->getKey()] : array_values(array_unique(array_map('intval', (array) ($data['ids'] ?? []))));

        if ($ids === []) {
            return redirect()->back()->withErrors(['ids' => larafire_t('Select at least one entry.')]);
        }

        $values = [
            'status' => $data['status'],
            'status_by' => $request->user()?->getAuthIdentifier(),
            'status_at' => now(),
        ];

        if ($log !== null) {
            $values['status_note'] = $data['note'] ?? $log->status_note;
        }

        $count = FirewallLog::query()->whereIn('id', $ids)->update($values);

        FirewallAuditLog::record('incident.status', sprintf('%d log entr%s marked %s', $count, $count === 1 ? 'y' : 'ies', $data['status']), 'log', $log?->getKey(), null, [
            'status' => $data['status'], 'ids' => count($ids) > 50 ? count($ids).' entries' : $ids, 'note' => $data['note'] ?? null,
        ]);

        return redirect()->back()->with('success', larafire_t(':count entries updated.', ['count' => $count]));
    }

    /**
     * Mark an entry a false positive and, if asked, add an exception (a custom Allow rule) so the
     * same check stops refusing this request.
     */
    public function falsePositive(Request $request, FirewallLog $log): RedirectResponse
    {
        $this->authorize('manage', $log);
        abort_unless(FirewallSchema::ready(), 409, 'Run php artisan migrate first.');

        $data = $request->validate([
            'exception' => ['required', Rule::in(['none', 'path', 'param', 'ip'])],
            'param' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $check = (string) $log->middleware;
        $path = '/'.ltrim((string) (parse_url((string) $log->url, PHP_URL_PATH) ?? '/'), '/');
        $rule = null;

        // A custom (or imported CRS) rule is skipped by id: "custom#12", one for each rule that fired.
        $skip = $check === 'custom' ? array_map(static fn (int $id): string => 'custom#'.$id, $log->customRuleIds()) : [$check];

        if ($data['exception'] === 'param' && $check === 'custom') {
            $data['exception'] = 'path';
        }

        if ($data['exception'] !== 'none' && $check !== '' && $skip !== []) {
            $conditions = match ($data['exception']) {
                'ip' => [['field' => 'ip', 'key' => null, 'operator' => 'equals', 'value' => (string) $log->ip]],
                default => [['field' => 'path', 'key' => null, 'operator' => 'equals', 'value' => $path]],
            };
            $options = ['skip' => $skip];

            if ($data['exception'] === 'param') {
                $param = trim((string) ($data['param'] ?? ''));

                if ($param === '') {
                    return redirect()->back()->withErrors(['param' => larafire_t('Choose the parameter to leave out.')]);
                }

                $options['skip_inputs'] = [$param];
            }

            $conditions = ['match' => 'all', 'items' => $conditions];
            $rule = FirewallRule::query()->create([
                'group' => FirewallRule::GROUP_CUSTOM,
                'name' => mb_substr(sprintf('Exception: %s on %s', strtoupper($check), $data['exception'] === 'ip' ? $log->ip : $path.($data['exception'] === 'param' ? ' ('.$options['skip_inputs'][0].')' : '')), 0, 255),
                'description' => mb_substr('False positive from log #'.$log->getKey().($data['note'] ? ': '.$data['note'] : ''), 0, 1000),
                'action' => FirewallRule::ACTION_ALLOW,
                'match_type' => 'conditions',
                'pattern' => \Larafire\Support\RuleConditions::summary($conditions),
                'conditions' => $conditions,
                'options' => $options,
                'is_enabled' => true,
                'is_default' => false,
                'sort_order' => 0,
                'created_by' => $request->user()?->getAuthIdentifier(),
            ]);
        }

        $log->forceFill([
            'status' => FirewallLog::STATUS_FALSE_POSITIVE,
            'status_note' => $data['note'] ?? $log->status_note,
            'status_by' => $request->user()?->getAuthIdentifier(),
            'status_at' => now(),
        ])->save();

        FirewallAuditLog::record('incident.false_positive', 'Log #'.$log->getKey().' marked a false positive'.($rule ? ', exception rule #'.$rule->getKey().' added' : ''), 'log', $log->getKey(), null, [
            'exception' => $data['exception'], 'rule_id' => $rule?->getKey(), 'note' => $data['note'] ?? null,
        ]);

        return redirect()->back()->with('success', $rule
            ? larafire_t('Marked as a false positive. Exception rule added: :name.', ['name' => $rule->name])
            : larafire_t('Marked as a false positive.'));
    }

    /**
     * The filtered entries as CSV (opens in Excel). Up to 50,000 rows.
     */
    public function export(Request $request, FirewallConfig $config): StreamedResponse
    {
        $this->authorize('viewAny', FirewallLog::class);

        $query = $this->filtered($request)->latest('id')->limit(50000);
        $incidents = FirewallSchema::ready();
        $labels = $config->ruleLabels();
        $statuses = FirewallLog::statusLabels();

        FirewallAuditLog::record('logs.exported', 'Attack logs exported (CSV)', 'log', null, null, array_filter($request->only(['search', 'ip', 'middleware', 'level', 'status', 'country', 'from', 'to'])));

        return response()->streamDownload(function () use ($query, $incidents, $labels, $statuses): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel shows non-Latin text
            fputcsv($out, array_merge(['ID', 'Time', 'IP', 'Country', 'Check', 'Level', 'Channel', 'Method', 'URL', 'User agent', 'Finding'], $incidents ? ['Status', 'Note', 'Rule ID'] : []));

            $query->lazyById(1000, 'id')->each(function (FirewallLog $log) use ($out, $incidents, $labels, $statuses): void {
                $row = [
                    $log->id,
                    $log->created_at?->format('Y-m-d H:i:s'),
                    $log->ip,
                    $log->country_code,
                    $labels[$log->middleware] ?? $log->middleware,
                    $log->level,
                    $log->channel,
                    $log->method,
                    $log->url,
                    $log->user_agent,
                    is_array($log->request) ? (string) ($log->request['_detail'] ?? '') : '',
                ];

                if ($incidents) {
                    array_push($row, $statuses[$log->incidentStatus()] ?? $log->incidentStatus(), (string) $log->status_note, $log->rule_id);
                }

                // Cells starting with = + - @ would run as formulas in a spreadsheet.
                fputcsv($out, array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v, $row));
            });

            fclose($out);
        }, 'larafire-logs-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(FirewallLog $log): RedirectResponse
    {
        $this->authorize('delete', $log);

        $log->delete();
        FirewallAuditLog::record('logs.deleted', 'Log #'.$log->getKey().' deleted', 'log', $log->getKey());

        return redirect()
            ->route('admin.firewall.logs.index')
            ->with('success', larafire_t('Firewall log deleted.'));
    }

    public function destroyAll(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', FirewallLog::class);

        $count = FirewallLog::query()->count();
        FirewallLog::query()->delete();
        FirewallAuditLog::record('logs.cleared', 'All attack logs cleared ('.$count.' entries)', 'log');

        return redirect()
            ->route('admin.firewall.logs.index')
            ->with('success', larafire_t('All firewall logs cleared.'));
    }

    /**
     * @return Builder<FirewallLog>
     */
    private function filtered(Request $request): Builder
    {
        $incidents = FirewallSchema::ready();

        return FirewallLog::query()
            ->when($request->filled('search'), function ($q) use ($request): void {
                $search = '%'.$request->string('search').'%';
                $q->where(function ($builder) use ($search): void {
                    $builder->where('ip', 'like', $search)
                        ->orWhere('url', 'like', $search)
                        ->orWhere('middleware', 'like', $search);
                });
            })
            ->when($request->filled('middleware'), fn ($q) => $q->where('middleware', $request->string('middleware')))
            ->when($request->filled('level'), fn ($q) => $q->where('level', $request->string('level')))
            ->when($request->filled('ip'), fn ($q) => $q->where('ip', $request->string('ip')))
            ->when($request->filled('country') && FirewallLog::hasCountryColumn(), fn ($q) => $q->where('country_code', strtoupper((string) $request->string('country'))))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $this->date((string) $request->string('from'))->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $this->date((string) $request->string('to'))->endOfDay()))
            ->when($incidents && $request->filled('status'), function ($q) use ($request): void {
                $status = (string) $request->string('status');
                $status === FirewallLog::STATUS_OPEN
                    ? $q->where(fn ($w) => $w->whereNull('status')->orWhere('status', FirewallLog::STATUS_OPEN))->where('level', '!=', 'monitor')
                    : $q->where('status', $status);
            })
            ->when($incidents && $request->filled('rule_id'), fn ($q) => $q->where('rule_id', (int) $request->input('rule_id')))
            ->when($request->filled('tenant') && $this->tenantFilter(), fn ($q) => $request->input('tenant') === '-'
                ? $q->whereNull('tenant_id')
                : $q->where('tenant_id', (string) $request->input('tenant')));
    }

    /** The central admin of a multi-tenant app can filter logs by tenant. */
    private function tenantFilter(): bool
    {
        return \Larafire\Support\Tenancy::appliesTo(new FirewallLog) && \Larafire\Support\Tenancy::current() === null;
    }

    private function date(string $value): \Illuminate\Support\Carbon
    {
        try {
            return \Illuminate\Support\Carbon::parse($value);
        } catch (\Throwable) {
            return now();
        }
    }

    /**
     * Request parameters whose value is the one the check matched (for a parameter exception).
     *
     * @return list<string>
     */
    private function matchedParameters(FirewallLog $log): array
    {
        $request = is_array($log->request) ? $log->request : [];
        $detail = (string) ($request['_detail'] ?? '');
        $matched = str_starts_with($detail, 'Matched: ') ? substr($detail, 9) : null;
        $names = [];

        foreach ($request as $key => $value) {
            if (! is_string($key) || str_starts_with($key, '_')) {
                continue;
            }

            if ($matched === null || (is_scalar($value) && (string) $value === $matched)) {
                $names[] = $key;
            }
        }

        // Nothing matched exactly (decoded or nested value): offer every parameter.
        if ($names === [] && $matched !== null) {
            $names = array_values(array_filter(array_keys($request), static fn ($k): bool => is_string($k) && ! str_starts_with($k, '_')));
        }

        return array_slice($names, 0, 30);
    }
}
