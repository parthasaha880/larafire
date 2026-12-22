<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Larafire\Models\FirewallRule;
use Larafire\Services\ChallengeService;
use Larafire\Support\FirewallSkips;
use Larafire\Support\RuleConditions;
use Symfony\Component\HttpFoundation\Response;

/**
 * Custom rules: the admin's own rules with conditions (IP, country, path, method, header,
 * parameter, …) and an action, checked in priority order (lowest sort order first) right after
 * the IP lists.
 *
 * - Allow: stops here and lets the request on; skips every later check, or only those listed.
 * - Log: records the request and goes on to the next rule.
 * - Rate limit: over the limit → 429; under it → the next rule.
 * - Challenge / CAPTCHA: a visitor who passed goes on to the next rule; page views get the
 *   check page, other requests (forms, JSON) that never passed are blocked.
 * - Block / Temporary ban: refused (and the IP banned for a while).
 * - Add to anomaly score: adds the rule's points and goes on; after the last rule, a request whose
 *   score reached the threshold is blocked (OWASP CRS anomaly scoring). The log names every rule
 *   that added points.
 *
 * In Monitor only, a matching rule is logged and nothing else happens. An Allow rule can skip
 * single custom rules ("custom#12"), which is how a false positive on an imported rule gets its
 * exception.
 */
class CustomRules extends AbstractFirewallMiddleware
{
    protected string $middleware = 'custom';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->middlewareEnabled($this->middleware)) {
            return $next($request);
        }

        $this->channel = $this->resolveChannelName($request);

        if (! $this->config->channelEnabled($this->channel) || $this->shouldSkipRoute($request)
            || FirewallSkips::skips($request, $this->middleware) || $this->firewall->isWhitelisted($request->ip())) {
            return $next($request);
        }

        $monitor = $this->monitoring();
        $score = 0;
        $scored = [];

        foreach ((array) ($this->ruleConfig()['rules'] ?? []) as $rule) {
            if (! is_array($rule) || FirewallSkips::skips($request, 'custom#'.(int) ($rule['id'] ?? 0))
                || ! RuleConditions::matches($rule['conditions'] ?? null, $request)) {
                continue;
            }

            if (($rule['action'] ?? null) === FirewallRule::ACTION_SCORE) {
                $points = max(1, (int) ($rule['options']['score'] ?? 5));
                $score += $points;
                $scored[(int) ($rule['id'] ?? 0)] = [$points, (string) ($rule['name'] ?? '')];
                FirewallRule::recordHit((int) ($rule['id'] ?? 0));

                continue;
            }

            $id = (int) ($rule['id'] ?? 0);
            $action = (string) ($rule['action'] ?? FirewallRule::ACTION_BLOCK);
            $options = (array) ($rule['options'] ?? []);
            $request->attributes->set('larafire.rule_id', $id);
            $this->detail($request, 'Custom rule #'.$id.': '.(string) ($rule['name'] ?? ''));

            if ($action === FirewallRule::ACTION_RATE_LIMIT && ! $this->overLimit($request, $id, $options)) {
                continue; // under the limit: not a hit
            }

            if (in_array($action, [FirewallRule::ACTION_CHALLENGE, FirewallRule::ACTION_CAPTCHA], true)
                && app(ChallengeService::class)->passed($request, $action === FirewallRule::ACTION_CAPTCHA)) {
                continue; // already verified
            }

            FirewallRule::recordHit($id);

            if ($monitor && $action !== FirewallRule::ACTION_ALLOW) {
                $this->firewall->log($request, $this->middleware, 'monitor');

                return $next($request);
            }

            switch ($action) {
                case FirewallRule::ACTION_ALLOW:
                    // With inputs named, the checks still run but leave those inputs out.
                    if (! empty($options['skip_inputs'])) {
                        FirewallSkips::addInputs($request, (array) $options['skip_inputs'], (array) ($options['skip'] ?? ['*']));
                    } else {
                        FirewallSkips::add($request, (array) ($options['skip'] ?? ['*']));
                    }
                    $request->attributes->remove('larafire.rule_id');
                    $request->attributes->remove('larafire.detail');

                    return $next($request);

                case FirewallRule::ACTION_LOG:
                    $this->firewall->log($request, $this->middleware, 'monitor');
                    $request->attributes->remove('larafire.rule_id');

                    continue 2;

                case FirewallRule::ACTION_CHALLENGE:
                case FirewallRule::ACTION_CAPTCHA:
                    if (Challenge::checkable($request)) {
                        $request->attributes->set('larafire.blocked', true);

                        return app(ChallengeService::class)->page($request, $action === FirewallRule::ACTION_CAPTCHA ? 'captcha' : 'pow');
                    }

                    // A form post or API call from a visitor who never passed the check.
                    $this->firewall->log($request, $this->middleware, $this->level($rule, 'low'));

                    return $this->deny($request);

                case FirewallRule::ACTION_RATE_LIMIT:
                    // Logged once per window, not for every refused request.
                    if (Cache::add('firewall.custom.rate_logged.'.$id.'.'.sha1((string) $request->ip()), true, max(1, (int) ($options['window'] ?? 60)))) {
                        $this->firewall->log($request, $this->middleware, $this->level($rule, 'low'));
                    }
                    $this->retryAfter = max(1, (int) ($options['window'] ?? 60));

                    return $this->tooMany($request);

                case FirewallRule::ACTION_BAN:
                    $this->firewall->log($request, $this->middleware, $this->level($rule, 'high'));
                    $minutes = max(1, min(525600, (int) ($options['ban_minutes'] ?? 60)));
                    $this->firewall->ban((string) $request->ip(), $minutes * 60, 'Custom rule #'.$id.': '.(string) ($rule['name'] ?? ''), 'custom');

                    return $this->deny($request);

                default: // block
                    $this->firewall->log($request, $this->middleware, $this->level($rule, 'medium'));
                    $this->firewall->autoBlock($request, $this->middleware);

                    return $this->deny($request);
            }
        }

        if ($scored !== [] && $score >= ($threshold = $this->config->anomalyThreshold())) {
            arsort($scored);
            $top = (int) array_key_first($scored);
            $request->attributes->set('larafire.rule_id', $top);
            $this->detail($request, sprintf('Anomaly score %d (threshold %d): %s', $score, $threshold, implode('; ', array_map(
                static fn (int $id, array $hit): string => '#'.$id.' '.$hit[1].' (+'.$hit[0].')',
                array_keys(array_slice($scored, 0, 10, true)),
                array_slice($scored, 0, 10, true),
            ))));

            if ($monitor) {
                $this->firewall->log($request, $this->middleware, 'monitor');

                return $next($request);
            }

            $this->firewall->log($request, $this->middleware, $score >= $threshold * 2 ? 'high' : 'medium');
            $this->firewall->autoBlock($request, $this->middleware);

            return $this->deny($request);
        }

        $request->attributes->remove('larafire.rule_id');
        $request->attributes->remove('larafire.detail');

        return $next($request);
    }

    protected function attackDetected(Request $request): bool
    {
        return false; // handle() does the work
    }

    private int $retryAfter = 60;

    private ?int $status = null;

    protected function denyStatus(): ?int
    {
        return $this->status;
    }

    private function tooMany(Request $request): Response
    {
        $this->status = 429;

        try {
            $response = $this->deny($request);
        } finally {
            $this->status = null;
        }

        $response->headers->set('Retry-After', (string) $this->retryAfter);

        return $response;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function overLimit(Request $request, int $id, array $options): bool
    {
        $limit = max(1, (int) ($options['limit'] ?? 60));
        $window = max(1, (int) ($options['window'] ?? 60));
        $key = 'firewall.custom.rate.'.$id.'.'.sha1((string) $request->ip());

        return RateLimiter::hit($key, $window) > $limit;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function level(array $rule, string $default): string
    {
        $severity = (string) ($rule['severity'] ?? '');

        return in_array($severity, FirewallRule::SEVERITIES, true) ? $severity : $default;
    }
}
