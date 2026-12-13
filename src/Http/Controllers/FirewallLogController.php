<?php

namespace Larafire\Http\Controllers;

use Larafire\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Larafire\Models\FirewallLog;
use Larafire\Services\FirewallConfig;

class FirewallLogController extends Controller
{
    public function index(Request $request, FirewallConfig $config): View
    {
        $this->authorize('viewAny', FirewallLog::class);

        $logs = FirewallLog::query()
            ->with('user:id,first_name,last_name')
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

        return view('firewall::logs.index', compact('logs', 'middlewareOptions', 'ruleLabels'));
    }

    public function show(FirewallLog $log, FirewallConfig $config): View
    {
        $this->authorize('view', $log);

        $log->load('user:id,first_name,last_name,email');

        return view('firewall::logs.show', [
            'log' => $log,
            'ruleLabel' => $config->ruleLabel($log->middleware),
        ]);
    }

    public function destroy(FirewallLog $log): RedirectResponse
    {
        $this->authorize('delete', $log);

        $log->delete();

        return redirect()
            ->route('admin.firewall.logs.index')
            ->with('success', larafire_t('Firewall log deleted.'));
    }

    public function destroyAll(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', FirewallLog::class);

        FirewallLog::query()->delete();

        return redirect()
            ->route('admin.firewall.logs.index')
            ->with('success', larafire_t('All firewall logs cleared.'));
    }
}
