<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Larafire\Services\ReputationService;

/**
 * Risk score: an IP whose attacks pushed its score past the block score is refused until the
 * score fades (it is also banned for ban_seconds when it crosses the line).
 */
class Reputation extends AbstractFirewallMiddleware
{
    protected string $middleware = 'reputation';

    protected function attackDetected(Request $request): bool
    {
        $limit = (float) ($this->ruleConfig()['block_score'] ?? 100);
        $score = app(ReputationService::class)->score($request->ip());

        if ($limit > 0 && $score >= $limit) {
            $this->detail($request, sprintf('Risk score %d (limit %d)', (int) $score, (int) $limit));

            return true;
        }

        return false;
    }

    /** Refusals are not new attacks: they must not raise the score further. */
    protected function shouldRecord(Request $request): bool
    {
        return \Illuminate\Support\Facades\Cache::add('firewall.reputation.logged.'.$request->ip(), true, 600);
    }
}
