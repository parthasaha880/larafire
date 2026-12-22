<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Larafire\Services\ChallengeService;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallService;
use Larafire\Services\ReputationService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser verification: suspicious visitors (automation signs, a high risk score, Tor or a threat
 * feed) and pages that always ask get a check page before the site. Only page views (GET / HEAD
 * that accept HTML) are checked; JSON, Inertia and API calls are left to the other rules.
 */
class Challenge
{
    public function __construct(
        private readonly FirewallConfig $config,
        private readonly FirewallService $firewall,
        private readonly ChallengeService $challenge,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->middlewareEnabled('challenge') || ! $this->checkable($request) || $this->challenge->passed($request)) {
            return $next($request);
        }

        if ($this->firewall->isWhitelisted($request->ip()) || $request->attributes->get('larafire.verified_crawler') === true) {
            return $next($request);
        }

        $reason = $this->reason($request);

        if ($reason === null) {
            return $next($request);
        }

        $request->attributes->set('larafire.blocked', true);
        $settings = $this->challenge->settings();
        $captcha = $this->challenge->captcha();

        return response()
            ->view('firewall::challenge', [
                'token' => $this->challenge->issue($request, $request->getRequestUri()),
                'provider' => $this->challenge->provider(),
                'captcha' => $captcha,
                'siteKey' => (string) ($settings['site_key'] ?? ''),
                'difficulty' => $this->challenge->difficulty(),
                'action' => route('larafire.challenge.verify'),
                'failed' => $request->query('larafire_check') === 'failed',
            ], 403)
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    private function checkable(Request $request): bool
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || $request->ajax() || $request->header('X-Inertia') || $request->expectsJson()) {
            return false;
        }

        if ($request->is('api/*') || $request->routeIs('larafire.*') || str_starts_with(trim($request->path(), '/'), 'larafire/')) {
            return false;
        }

        $accept = (string) $request->header('Accept', '');

        return $accept === '' || str_contains($accept, 'text/html') || str_contains($accept, '*/*');
    }

    private function reason(Request $request): ?string
    {
        $settings = $this->challenge->settings();

        if (! empty($settings['everyone'])) {
            return 'everyone';
        }

        if (is_string($reason = $request->attributes->get('larafire.challenge'))) {
            return $reason;
        }

        $path = trim($request->path(), '/');
        foreach ((array) ($settings['paths'] ?? []) as $pattern) {
            if ($pattern !== '' && Str::is(trim((string) $pattern, '/'), $path)) {
                return 'page';
            }
        }

        $risk = app(ReputationService::class)->requestRisk($request);
        $threshold = (float) ($settings['score'] ?? 40);

        return $threshold > 0 && $risk['score'] >= $threshold ? 'risk '.implode(', ', $risk['reasons']) : null;
    }
}
