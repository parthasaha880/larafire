<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Larafire\Services\Lockdown;
use Larafire\Support\FirewallAccess;

class FirewallLockdownController extends Controller
{
    public function update(Request $request, Lockdown $lockdown): RedirectResponse
    {
        \Larafire\Support\Tenancy::abortUnlessCentral(); // lockdown covers every tenant
        abort_unless(FirewallAccess::checkAny($request->user(), ['Use Firewall Lockdown', 'Edit Firewall Settings']), 403);

        $data = $request->validate([
            'state' => ['required', 'in:on,off'],
            'minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'reason' => ['nullable', 'string', 'max:255'],
            'challenge' => ['nullable', 'boolean'],
        ]);

        if ($data['state'] === 'on') {
            $lockdown->on(! empty($data['minutes']) ? (int) $data['minutes'] : null, $data['reason'] ?? null, $request->boolean('challenge'));

            return redirect()->back()->with('success', larafire_t('Emergency lockdown is on. Every check blocks and the Advanced profile applies.'));
        }

        $lockdown->off();

        return redirect()->back()->with('success', larafire_t('Emergency lockdown ended. Your own profile applies again.'));
    }
}
