<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallIpHistory;
use Larafire\Services\FirewallService;

/**
 * Read-only history of the IP lists: who added, changed or deleted which entry, and when.
 */
class FirewallIpHistoryController extends Controller
{
    public function index(Request $request, FirewallService $firewall): View
    {
        $this->authorize('viewAny', FirewallIp::class);

        // `search` is the filter bar's box; `ip` is kept for links into the history (?ip=…).
        $search = trim((string) $request->input('search', $request->input('ip', '')));
        $exact = $search !== '' && filter_var($search, FILTER_VALIDATE_IP) !== false;

        $history = FirewallIpHistory::query()
            ->when($search !== '', fn ($q) => $exact ? $q->where('ip', $search) : $q->where('ip', 'like', '%'.$search.'%'))
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->string('action')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->latest('id')
            ->paginate($request->input('per_page', (int) config('firewall.pagination', 25)))
            ->withQueryString();

        // A full IP address: show where it stands right now, above its history.
        $current = null;
        if ($exact) {
            $current = [
                'ip' => $search,
                'whitelisted' => $firewall->isWhitelisted($search),
                'blocked' => $firewall->isBlacklisted($search),
                'entries' => FirewallIp::query()->where('ip', $search)->get(),
                'deleted' => FirewallIp::onlyTrashed()->where('ip', $search)->count(),
                'changes' => FirewallIpHistory::query()->where('ip', $search)->count(),
            ];
        }

        return view('firewall::ips.history', compact('history', 'current', 'search'));
    }
}
