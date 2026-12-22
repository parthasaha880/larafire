<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Larafire\Models\FirewallAuditLog;
use Larafire\Support\FirewallAccess;
use Larafire\Support\FirewallSchema;

class FirewallAuditController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(FirewallAccess::checkAny($request->user(), ['View Firewall Audit Log', 'Edit Firewall Settings']), 403);

        $ready = FirewallSchema::ready();
        $entries = null;
        $actions = [];
        $verify = null;

        if ($ready) {
            $entries = FirewallAuditLog::query()
                ->when($request->filled('action'), fn ($q) => $q->where('action', 'like', $request->string('action').'%'))
                ->when($request->filled('user'), fn ($q) => $q->where('user_name', 'like', '%'.$request->string('user').'%'))
                ->when($request->filled('search'), fn ($q) => $q->where('summary', 'like', '%'.$request->string('search').'%'))
                ->latest('id')
                ->paginate($request->input('per_page', (int) config('firewall.pagination', 25)))
                ->withQueryString();

            $actions = FirewallAuditLog::query()->distinct()->orderBy('action')->pluck('action')
                ->map(fn (string $a): string => explode('.', $a)[0])->unique()->values()->all();

            if ($request->boolean('verify')) {
                $verify = FirewallAuditLog::verify();
            }
        }

        return view('firewall::audit.index', compact('ready', 'entries', 'actions', 'verify'));
    }
}
