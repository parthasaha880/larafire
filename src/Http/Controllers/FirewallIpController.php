<?php

namespace Larafire\Http\Controllers;

use Larafire\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Larafire\Http\Requests\QuickBlockFirewallIpRequest;
use Larafire\Http\Requests\StoreFirewallIpRequest;
use Larafire\Http\Requests\UpdateFirewallIpRequest;
use Larafire\Models\FirewallIp;
use Larafire\Services\FirewallService;

class FirewallIpController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', FirewallIp::class);

        $ips = FirewallIp::query()
            ->with('creator')
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $search = '%'.$request->string('search').'%';
                $q->where(function ($builder) use ($search): void {
                    $builder->where('ip', 'like', $search)
                        ->orWhere('reason', 'like', $search);
                });
            })
            ->latest('id')
            ->paginate($request->input('per_page', (int) config('firewall.pagination', 25)))
            ->withQueryString();

        return view('firewall::ips.index', compact('ips'));
    }

    public function create(): View
    {
        $this->authorize('create', FirewallIp::class);

        return view('firewall::ips.create');
    }

    public function store(StoreFirewallIpRequest $request, FirewallService $firewall): RedirectResponse
    {
        $this->authorize('create', FirewallIp::class);

        $data = $request->validated();
        $data['is_manual'] = true;
        $data['created_by'] = $request->user()?->getAuthIdentifier();
        $data['blocked_until'] ??= null; // empty = permanent (blacklist) / always (whitelist)

        FirewallIp::query()->updateOrCreate(
            ['ip' => $data['ip'], 'type' => $data['type']],
            $data,
        );

        $firewall->clearIpCache($data['ip']);

        return redirect()
            ->route('admin.firewall.ips.index')
            ->with('success', larafire_t('Firewall IP entry saved.'));
    }

    public function edit(FirewallIp $ip): View
    {
        $this->authorize('update', $ip);

        return view('firewall::ips.edit', compact('ip'));
    }

    public function update(UpdateFirewallIpRequest $request, FirewallIp $ip, FirewallService $firewall): RedirectResponse
    {
        $this->authorize('update', $ip);

        $data = $request->validated();
        $oldIp = $ip->ip;
        $data['blocked_until'] ??= null;

        $ip->update($data);

        $firewall->clearIpCache($oldIp);
        $firewall->clearIpCache($ip->ip);

        return redirect()
            ->route('admin.firewall.ips.index')
            ->with('success', larafire_t('Firewall IP entry updated.'));
    }

    public function destroy(FirewallIp $ip, FirewallService $firewall): RedirectResponse
    {
        $this->authorize('delete', $ip);

        $address = $ip->ip;
        $ip->delete();
        $firewall->clearIpCache($address);

        return redirect()
            ->route('admin.firewall.ips.index')
            ->with('success', larafire_t('Firewall IP entry deleted. It stays in the IP history.'));
    }

    public function quickBlock(QuickBlockFirewallIpRequest $request, FirewallService $firewall): JsonResponse
    {
        $this->authorize('create', FirewallIp::class);

        $data = $request->validated();
        $ip = (string) $data['ip'];

        if ($firewall->isWhitelisted($ip)) {
            return response()->json([
                'success' => false,
                'message' => larafire_t('That IP is whitelisted and cannot be blocked from here.'),
            ], 422);
        }

        $hours = isset($data['hours']) ? (int) $data['hours'] : 24;
        $reason = trim((string) ($data['reason'] ?? '')) ?: 'Quick block from firewall dashboard';

        $entry = FirewallIp::query()->updateOrCreate(
            ['ip' => $ip, 'type' => FirewallIp::TYPE_BLACKLIST],
            [
                'reason' => $reason,
                'blocked_until' => now()->addHours(max(1, $hours)),
                'is_manual' => true,
                'created_by' => $request->user()?->getAuthIdentifier(),
            ],
        );

        $firewall->clearIpCache($ip);

        return response()->json([
            'success' => true,
            'message' => larafire_t('Blocked :ip for :hours h.', ['ip' => $ip, 'hours' => $hours]),
            'ip' => $entry->ip,
            'blocked_until' => $entry->blocked_until?->toIso8601String(),
        ]);
    }
}
