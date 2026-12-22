<?php

namespace Larafire\Http\Controllers;

use Larafire\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Larafire\Http\Requests\StoreFirewallRuleRequest;
use Larafire\Http\Requests\UpdateFirewallRuleRequest;
use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallRule;
use Larafire\Services\FirewallRuleTransfer;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallRuleService;

class FirewallRuleController extends Controller
{
    public function index(Request $request, FirewallConfig $config): View
    {
        $this->authorize('viewAny', FirewallRule::class);

        $rules = FirewallRule::query()
            ->with('creator')
            ->when($request->filled('group'), fn ($q) => $q->where('group', $request->string('group')))
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->string('action')))
            ->when($request->filled('enabled'), function ($q) use ($request): void {
                $q->where('is_enabled', $request->string('enabled') === '1');
            })
            ->when($request->filled('search'), function ($q) use ($request): void {
                $search = '%'.$request->string('search').'%';
                $q->where(function ($builder) use ($search): void {
                    $builder->where('name', 'like', $search)
                        ->orWhere('pattern', 'like', $search);
                });
            })
            ->when(in_array($request->input('source'), ['own', 'crs', 'feed'], true) && \Larafire\Support\FirewallSchema::ready(), function ($q) use ($request): void {
                $source = (string) $request->input('source');
                if ($source === 'own') {
                    $q->where(fn ($w) => $w->whereNull('options')->orWhere('options', 'not like', '%"source"%'));
                } else {
                    // JSON is stored compact or with a space after the colon, depending on the database.
                    $q->where(fn ($w) => $w->where('options', 'like', '%"source":"'.$source.'"%')->orWhere('options', 'like', '%"source": "'.$source.'"%'));
                }
            })
            ->when($request->input('sort') === 'hits' && \Larafire\Support\FirewallSchema::ready(), fn ($q) => $q->orderByDesc('hits'))
            ->orderBy('group')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($request->input('per_page', (int) config('firewall.pagination', 25)))
            ->withQueryString();

        $ruleLabels = $this->groupLabels($config);
        $byGroup = FirewallRule::query()
            ->selectRaw('`group`, COUNT(*) as total, SUM(CASE WHEN is_enabled = 1 THEN 1 ELSE 0 END) as enabled_count')
            ->groupBy('group')
            ->orderByDesc('total')
            ->get();

        $stats = [
            'total' => FirewallRule::query()->count(),
            'enabled' => FirewallRule::query()->where('is_enabled', true)->count(),
            'disabled' => FirewallRule::query()->where('is_enabled', false)->count(),
            'block' => FirewallRule::query()->where('action', FirewallRule::ACTION_BLOCK)->count(),
            'allow' => FirewallRule::query()->where('action', FirewallRule::ACTION_ALLOW)->count(),
            'defaults' => FirewallRule::query()->where('is_default', true)->count(),
            'custom' => FirewallRule::query()->where('is_default', false)->count(),
            'groups' => $byGroup->count(),
        ];

        $groupChart = $byGroup->map(fn ($row): array => [
            'name' => $ruleLabels[$row->group] ?? strtoupper((string) $row->group),
            'value' => (int) $row->total,
            'group' => (string) $row->group,
            'enabled' => (int) $row->enabled_count,
        ])->values()->all();

        return view('firewall::rules.index', [
            'rules' => $rules,
            'ruleLabels' => $ruleLabels,
            'ruleCount' => $stats['total'],
            'stats' => $stats,
            'groupChart' => $groupChart,
            'byGroup' => $byGroup,
            'actionLabels' => self::actionLabels(),
        ] + $this->sourceData($request));
    }

    /**
     * The Core Rule Set card and rule updates (only for those who may import rules).
     *
     * @return array<string, mixed>
     */
    private function sourceData(Request $request): array
    {
        if (! \Larafire\Support\FirewallSchema::ready() || ! $request->user()?->can('generateDefaults', FirewallRule::class)) {
            return ['crs' => null];
        }

        $importer = app(\Larafire\Services\Crs\CrsImporter::class);
        $updates = app(\Larafire\Services\RuleUpdater::class)->settings();

        return [
            'crs' => $importer->settings() + ['status' => $importer->status()],
            'ruleUpdates' => ['has_secret' => $updates['feed_secret'] !== ''] + \Illuminate\Support\Arr::except($updates, ['feed_secret']),
            'anomalyThreshold' => app(\Larafire\Services\FirewallConfig::class)->anomalyThreshold(),
            'feedSourceCount' => app(\Larafire\Services\RuleUpdater::class)->rulesFrom(\Larafire\Services\RuleUpdater::FEED)->count(),
        ];
    }

    public function create(FirewallConfig $config): View
    {
        $this->authorize('create', FirewallRule::class);

        return view('firewall::rules.create', $this->formData($config) + [
            'channelOptions' => $this->channelOptions($config),
        ]);
    }

    public function store(StoreFirewallRuleRequest $request): RedirectResponse
    {
        $this->authorize('create', FirewallRule::class);

        $data = $request->ruleData();
        $data['created_by'] = $request->user()?->getAuthIdentifier();
        $data['is_default'] = false;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        FirewallRule::query()->create($data);

        return redirect()
            ->route('admin.firewall.rules.index')
            ->with('success', larafire_t('Firewall rule created.'));
    }

    public function edit(FirewallRule $rule, FirewallConfig $config): View
    {
        $this->authorize('update', $rule);

        return view('firewall::rules.edit', $this->formData($config) + [
            'rule' => $rule,
            'channelOptions' => $this->channelOptions($config, $rule),
            'history' => \Larafire\Support\FirewallSchema::ready()
                ? FirewallAuditLog::query()->where('subject_type', 'rule')->where('subject_id', (string) $rule->getKey())->latest('id')->limit(20)->get()
                : collect(),
        ]);
    }

    public function update(UpdateFirewallRuleRequest $request, FirewallRule $rule): RedirectResponse
    {
        $this->authorize('update', $rule);

        $data = $request->ruleData();
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        $rule->update($data);

        return redirect()
            ->route('admin.firewall.rules.index')
            ->with('success', larafire_t('Firewall rule updated.'));
    }

    public function destroy(FirewallRule $rule): RedirectResponse
    {
        $this->authorize('delete', $rule);

        $rule->delete();

        return redirect()
            ->route('admin.firewall.rules.index')
            ->with('success', larafire_t('Firewall rule deleted.'));
    }

    public function toggle(Request $request, FirewallRule $rule): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $rule);

        $rule->update(['is_enabled' => ! $rule->is_enabled]);
        $rule->refresh();

        $message = $rule->is_enabled ? 'Rule enabled.' : 'Rule disabled.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'is_enabled' => $rule->is_enabled,
                'id' => $rule->id,
            ]);
        }

        return redirect()
            ->back()
            ->with('success', $message);
    }

    public function generateDefaults(Request $request, FirewallRuleService $service): RedirectResponse
    {
        $this->authorize('generateDefaults', FirewallRule::class);

        $result = FirewallAuditLog::quietly(fn () => $service->generateDefaults($request->user()?->getAuthIdentifier()));

        if ($result['created'] > 0) {
            FirewallAuditLog::record('rule.defaults', 'Default rules generated: '.$result['created'].' added', 'rule');
        }

        return redirect()
            ->route('admin.firewall.rules.index')
            ->with('success', larafire_t('Default rules generated: :created added, :skipped already existed.', ['created' => $result['created'], 'skipped' => $result['skipped']]));
    }

    /**
     * Turn every rule of a group (or all rules) on or off.
     */
    public function bulk(Request $request): RedirectResponse
    {
        // A tenant's admin switches only that tenant's own rules.
        $tenant = \Larafire\Support\Tenancy::appliesTo(new FirewallRule) ? \Larafire\Support\Tenancy::current() : null;
        $this->authorize('update', new FirewallRule($tenant !== null ? ['tenant_id' => $tenant] : []));

        $data = $request->validate([
            'group' => ['nullable', 'string', 'max:50'],
            'enabled' => ['required', 'boolean'],
        ]);
        $on = (bool) $data['enabled'];
        $group = $data['group'] ?? null;

        $count = FirewallRule::query()
            ->when($group !== null && $group !== '', fn ($q) => $q->where('group', $group))
            ->when($tenant !== null, fn ($q) => $q->where('tenant_id', $tenant))
            ->where('is_enabled', ! $on)
            ->update(['is_enabled' => $on, 'updated_at' => now()]);

        FirewallRule::forgetCache();
        FirewallAuditLog::record($on ? 'rule.bulk_enabled' : 'rule.bulk_disabled', sprintf('%s %d rule(s)%s', $on ? 'Enabled' : 'Disabled', $count, $group ? ' in group '.$group : ''), 'rule', null, null, ['group' => $group, 'enabled' => $on, 'count' => $count]);

        return redirect()->back()->with('success', $on
            ? larafire_t(':count rules enabled.', ['count' => $count])
            : larafire_t(':count rules disabled.', ['count' => $count]));
    }

    /**
     * Download the rules (all, or one group) as JSON, to import elsewhere or keep as a backup.
     */
    public function export(Request $request, FirewallRuleTransfer $transfer): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorize('viewAny', FirewallRule::class);

        $group = $request->filled('group') ? (string) $request->string('group') : null;
        $json = json_encode($transfer->export($group), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $name = 'larafire-rules'.($group ? '-'.preg_replace('/[^a-z0-9_-]/i', '', $group) : '').'-'.now()->format('Ymd-His').'.json';

        return response((string) $json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /**
     * Add rules from an exported JSON file. Rules that already exist are skipped.
     */
    public function import(Request $request, FirewallRuleTransfer $transfer): RedirectResponse
    {
        $this->authorize('create', FirewallRule::class);

        $request->validate([
            'file' => ['required', 'file', 'max:2048'],
            'enable' => ['nullable', 'boolean'],
        ]);

        $data = json_decode((string) file_get_contents($request->file('file')->getRealPath()), true);

        if (! is_array($data)) {
            return redirect()->back()->withErrors(['file' => larafire_t('The file is not valid JSON.')]);
        }

        $result = $transfer->import($data, $request->user()?->getAuthIdentifier(), $request->boolean('enable', true));

        return redirect()->route('admin.firewall.rules.index')->with('success', larafire_t('Rules imported: :created added, :skipped already existed, :invalid not valid.', [
            'created' => $result['created'], 'skipped' => $result['skipped'], 'invalid' => $result['invalid'],
        ]));
    }

    /**
     * Put a rule back the way it was after an earlier change (its version history).
     */
    public function restore(FirewallRule $rule, FirewallAuditLog $audit): RedirectResponse
    {
        $this->authorize('update', $rule);

        abort_unless($audit->subject_type === 'rule' && $audit->subject_id === (string) $rule->getKey() && is_array($audit->after), 404);

        $values = array_intersect_key($audit->after, array_flip(FirewallRule::VERSIONED));
        $rule->fill($values)->save();

        return redirect()->route('admin.firewall.rules.edit', $rule)->with('success', larafire_t('Rule restored to the version of :date.', ['date' => $audit->created_at?->format('Y-m-d H:i')]));
    }

    /**
     * Group labels for the form and filters: groups a check reads, plus any group rules already use.
     *
     * @return array<string, string>
     */
    private function groupLabels(FirewallConfig $config): array
    {
        $all = $config->ruleLabels();
        $labels = [];

        foreach (\Larafire\Http\Requests\FirewallRuleRequest::groups() as $group) {
            $labels[$group] = $all[$group] ?? strtoupper($group);
        }

        try {
            foreach (FirewallRule::query()->distinct()->pluck('group') as $group) {
                $labels[(string) $group] ??= $all[$group] ?? strtoupper((string) $group);
            }
        } catch (\Throwable) {
            // Table missing.
        }

        return $labels;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(FirewallConfig $config): array
    {
        $checks = [];
        foreach ($config->ruleNames() as $name) {
            if ($name !== 'custom') {
                $checks[$name] = $config->ruleLabel($name);
            }
        }
        asort($checks);

        return [
            'ruleLabels' => array_intersect_key($this->groupLabels($config), array_flip(\Larafire\Http\Requests\FirewallRuleRequest::groups())),
            'engineReady' => \Larafire\Support\FirewallSchema::ready(),
            'fieldLabels' => \Larafire\Support\RuleConditions::fieldLabels(),
            'keyedFields' => array_keys(array_filter(\Larafire\Support\RuleConditions::FIELDS)),
            'operatorLabels' => \Larafire\Support\RuleConditions::operatorLabels(),
            'checkLabels' => $checks,
            'actionLabels' => self::actionLabels(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function actionLabels(): array
    {
        return [
            FirewallRule::ACTION_BLOCK => larafire_t('Block'),
            FirewallRule::ACTION_ALLOW => larafire_t('Allow'),
            FirewallRule::ACTION_LOG => larafire_t('Log only'),
            FirewallRule::ACTION_CHALLENGE => larafire_t('Browser check'),
            FirewallRule::ACTION_CAPTCHA => larafire_t('CAPTCHA'),
            FirewallRule::ACTION_RATE_LIMIT => larafire_t('Rate limit'),
            FirewallRule::ACTION_BAN => larafire_t('Temporary ban'),
            FirewallRule::ACTION_SCORE => larafire_t('Add to anomaly score'),
        ];
    }

    /**
     * Channels a rule can be limited to: name => [label, on]. Includes channels a rule still
     * names after they were removed from config, so editing it doesn't silently drop them.
     *
     * @return array<string, array{label: string, on: bool}>
     */
    private function channelOptions(FirewallConfig $config, ?FirewallRule $rule = null): array
    {
        $options = [];

        foreach ($config->channels() as $name => $on) {
            $options[$name] = ['label' => larafire_t($name === 'api' ? 'API' : ucfirst($name)), 'on' => (bool) $on];
        }

        foreach ((array) $rule?->channelList() as $name) {
            $options[$name] ??= ['label' => larafire_t(':channel (not configured)', ['channel' => ucfirst($name)]), 'on' => false];
        }

        return $options;
    }
}
