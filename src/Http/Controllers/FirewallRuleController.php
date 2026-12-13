<?php

namespace Larafire\Http\Controllers;

use Larafire\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Larafire\Http\Requests\StoreFirewallRuleRequest;
use Larafire\Http\Requests\UpdateFirewallRuleRequest;
use Larafire\Models\FirewallRule;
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
            ->orderBy('group')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($request->input('per_page', (int) config('firewall.pagination', 25)))
            ->withQueryString();

        $ruleLabels = $config->ruleLabels();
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
        ]);
    }

    public function create(FirewallConfig $config): View
    {
        $this->authorize('create', FirewallRule::class);

        return view('firewall::rules.create', [
            'ruleLabels' => $config->ruleLabels(),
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

        return view('firewall::rules.edit', [
            'rule' => $rule,
            'ruleLabels' => $config->ruleLabels(),
            'channelOptions' => $this->channelOptions($config, $rule),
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

        $result = $service->generateDefaults($request->user()?->getAuthIdentifier());

        return redirect()
            ->route('admin.firewall.rules.index')
            ->with('success', larafire_t('Default rules generated: :created added, :skipped already existed.', ['created' => $result['created'], 'skipped' => $result['skipped']]));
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
