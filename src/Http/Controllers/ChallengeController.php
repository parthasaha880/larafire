<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Larafire\Services\ChallengeService;
use Larafire\Services\FirewallService;

class ChallengeController extends Controller
{
    public function verify(Request $request, ChallengeService $challenge, FirewallService $firewall): RedirectResponse
    {
        $return = $challenge->verify($request);

        if ($return === null) {
            $request->attributes->set('larafire.detail', $request->boolean('webdriver') ? 'Automation flag set (navigator.webdriver)' : 'Browser check failed');
            $firewall->log($request, 'challenge', 'low');

            $back = (string) $request->input('return', '/');
            $back = str_starts_with($back, '/') && ! str_starts_with($back, '//') ? $back : '/';

            return redirect()->to($back.(str_contains($back, '?') ? '&' : '?').'larafire_check=failed');
        }

        return redirect()->to($return)->withCookie($challenge->passCookie($request));
    }
}
