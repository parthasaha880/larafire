<?php

namespace Larafire\Http\Middleware;

use Larafire\Services\RequestChannelResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallPatternValidator;
use Larafire\Services\FirewallService;
use Larafire\Support\Security\PayloadDecoder;
use Symfony\Component\HttpFoundation\Response;

abstract class AbstractFirewallMiddleware
{
    protected string $middleware = '';

    public function __construct(
        protected FirewallConfig $config,
        protected FirewallService $firewall,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->middlewareEnabled($this->middleware)) {
            return $next($request);
        }

        $channel = $this->resolveChannelName($request);
        $this->channel = $channel;

        if (! $this->config->channelEnabled($channel)) {
            return $next($request);
        }

        if ($this->config->shouldSkipMiddlewareForChannel($this->middleware, $channel)) {
            return $next($request);
        }

        if ($this->shouldSkipRoute($request) || ! $this->methodAllowed($request)) {
            return $next($request);
        }

        // Route::...->withoutFirewall([...]) or an Allow rule that skips this check.
        if (\Larafire\Support\FirewallSkips::skips($request, $this->middleware)) {
            return $next($request);
        }

        if ($this->firewall->isWhitelisted($request->ip())) {
            return $next($request);
        }

        if ($this->middleware === 'ip' && $this->firewall->isBlacklisted($request->ip())) {
            $this->firewall->log($request, $this->middleware, 'high');

            return $this->deny($request);
        }

        $request->attributes->remove('larafire.detail');
        $request->attributes->remove('larafire.rule_id');

        if ($this->attackDetected($request)) {
            // Monitor mode: log what would have been blocked and let the request through.
            if ($this->monitoring()) {
                $this->firewall->log($request, $this->middleware, 'monitor');

                return $next($request);
            }

            if ($this->shouldRecord($request)) {
                $this->firewall->log($request, $this->middleware, $this->severity());
                $this->firewall->autoBlock($request, $this->middleware);
            }

            return $this->deny($request);
        }

        return $next($request);
    }

    /** Headers whose values the injection detectors inspect, besides User-Agent and Referer. */
    protected const INSPECTED_HEADERS = ['X-Forwarded-Host', 'X-Original-URL', 'X-Rewrite-URL', 'X-Client-IP', 'True-Client-IP', 'X-Api-Version'];

    protected function monitoring(): bool
    {
        // During an emergency lockdown every check blocks, also those set to Monitor only.
        if ($this->config->lockdownActive()) {
            return false;
        }

        return ($this->ruleConfig()['mode'] ?? 'block') === 'monitor';
    }

    /** Whether this detection is logged and counted (a flood can be logged once). */
    protected function shouldRecord(Request $request): bool
    {
        return true;
    }

    /** Log level of a detection. */
    protected function severity(): string
    {
        return 'medium';
    }

    /**
     * Say what matched; it is stored with the attack log.
     */
    protected function detail(Request $request, string $detail): void
    {
        $request->attributes->set('larafire.detail', mb_substr($detail, 0, 300));
    }

    abstract protected function attackDetected(Request $request): bool;

    /** Channel of the request being checked (web, mobile, api or a custom one). */
    protected ?string $channel = null;

    /**
     * This detector's settings with the DB rules that apply to the current request's channel
     * (rules for every channel + rules limited to this one).
     *
     * @return array<string, mixed>
     */
    protected function ruleConfig(): array
    {
        return $this->config->middleware($this->middleware, $this->channel);
    }

    protected function resolveChannelName(Request $request): string
    {
        try {
            return app(RequestChannelResolver::class)->detectName($request);
        } catch (\Throwable) {
            if ($request->is('api') || $request->is('api/*')) {
                return 'api';
            }

            if ($request->is('mobile') || $request->is('mobile/*')) {
                return 'mobile';
            }

            return 'web';
        }
    }

    protected function methodAllowed(Request $request): bool
    {
        $methods = (array) ($this->ruleConfig()['methods'] ?? ['*']);

        if (in_array('*', $methods, true) || in_array('all', $methods, true)) {
            return true;
        }

        $normalized = array_map(fn ($method) => strtoupper((string) $method), $methods);

        return in_array(strtoupper($request->method()), $normalized, true);
    }

    protected function shouldSkipRoute(Request $request): bool
    {
        // The MCP endpoint sits under the firewall's own API, which `except` skips; it has its own
        // switch instead (the mcp channel, Settings → MCP server), so AI traffic is inspected.
        if ($this->channel === 'mcp') {
            return false;
        }

        $path = trim($request->path(), '/');

        foreach ($this->config->exceptRoutes() as $pattern) {
            if (Str::is($pattern, $path) || Str::is($pattern, $request->path())) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    protected function inspectableValues(Request $request): array
    {
        $except = array_merge(
            (array) ($this->ruleConfig()['except_inputs'] ?? []),
            \Larafire\Support\FirewallSkips::exceptInputs($request, $this->middleware),
        );
        $values = [];

        foreach ($request->all() as $key => $value) {
            if (in_array((string) $key, $except, true)) {
                continue;
            }

            $this->flatten($value, $values);
        }

        $values[] = (string) $request->getRequestUri();
        $values[] = (string) $request->header('User-Agent', '');
        $values[] = (string) $request->header('Referer', '');

        foreach (static::INSPECTED_HEADERS as $header) {
            if ($request->headers->has($header)) {
                $values[] = (string) $request->header($header, '');
            }
        }

        return array_values(array_filter($values, static fn (string $value): bool => $value !== ''));
    }

    /**
     * @param  list<string>  $patterns
     */
    protected function matchesPatterns(Request $request, array $patterns): bool
    {
        if ($patterns === []) {
            return false;
        }

        foreach ($this->inspectableValues($request) as $value) {
            if ($this->valueMatchesPatterns((string) $value, $patterns)) {
                $this->detail($request, $this->isSecretValue($request, (string) $value) ? 'Matched in a password field' : 'Matched: '.$value);

                // The database rule behind the pattern, if it came from one.
                $ruleId = $this->ruleConfig()['pattern_rules'][$this->matchedPattern] ?? null;
                if (is_int($ruleId)) {
                    $request->attributes->set('larafire.rule_id', $ruleId);
                }

                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $patterns
     */
    protected function valueMatchesPatterns(string $value, array $patterns): bool
    {
        /** @var FirewallPatternValidator $validator */
        $validator = app(FirewallPatternValidator::class);
        $valid = [];
        foreach ($patterns as $pattern) {
            $pattern = (string) $pattern;

            if ($pattern === '') {
                continue;
            }

            if (! $validator->isValidRegex($pattern)) {
                Log::warning("Firewall skipped invalid {$this->middleware} pattern: {$pattern}");

                continue;
            }

            $valid[] = $pattern;
        }

        foreach ($this->candidates($value) as $candidate) {
            foreach ($valid as $pattern) {
                if (preg_match($pattern, $candidate) === 1) {
                    $this->matchedPattern = $pattern;

                    return true;
                }
            }
        }

        return false;
    }

    /** The last pattern that matched (see valueMatchesPatterns). */
    protected ?string $matchedPattern = null;

    /**
     * The value as sent and decoded (URL, entities, escapes, base64), each also normalized.
     *
     * @return list<string>
     */
    protected function candidates(string $value): array
    {
        $candidates = [];
        foreach (PayloadDecoder::variants($value) as $variant) {
            $candidates[] = $variant;
            $candidates[] = $this->normalizeInspectableValue($variant);
        }

        return array_values(array_unique(array_filter($candidates, static fn (string $candidate): bool => $candidate !== '')));
    }

    /**
     * Optional value normalization before pattern matching (e.g. strip SQL comments).
     */
    protected function normalizeInspectableValue(string $value): string
    {
        return $value;
    }

    /**
     * Whether a value came from a password or secret field (never written to the log).
     */
    protected function isSecretValue(Request $request, string $value): bool
    {
        foreach ($request->all() as $key => $input) {
            if (is_string($input) && $input === $value && preg_match('/pass|secret|token|pin|otp|cvv|card/i', (string) $key)) {
                return true;
            }
        }

        return false;
    }

    /** HTTP status of the block response; null = the configured block code. */
    protected function denyStatus(): ?int
    {
        return null;
    }

    protected function deny(Request $request): Response
    {
        $request->attributes->set('larafire.blocked', true);
        $block = $this->config->blockOptions();
        $code = $this->denyStatus() ?? (int) ($block['code'] ?? 403);
        $message = 'Access denied by firewall.';

        if ($this->shouldRespondJson($request)) {
            return response()->json([
                'message' => $message,
                'error' => 'firewall_blocked',
                'middleware' => $this->middleware,
            ], $code);
        }

        if (! empty($block['redirect'])) {
            return redirect()->to((string) $block['redirect']);
        }

        if (! empty($block['view'])) {
            return response()->view((string) $block['view'], [
                'ip' => $request->ip(),
            ], $code);
        }

        if ($block['abort']) {
            abort($code, $message);
        }

        return response($message, $code);
    }

    protected function shouldRespondJson(Request $request): bool
    {
        if ($request->expectsJson() || $request->wantsJson() || $request->ajax()) {
            return true;
        }

        // Inertia (Vue/React) and common SPA headers.
        if ($request->header('X-Inertia') || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return true;
        }

        if ($request->is('api') || $request->is('api/*')) {
            return true;
        }

        $stack = (string) config('firewall.frontend.stack', 'auto');
        $jsonPreferred = (bool) config('firewall.frontend.json_block_responses', true);

        if ($jsonPreferred && in_array($stack, ['vue', 'react', 'api'], true)) {
            return true;
        }

        $channel = $this->resolveChannelName($request);

        return in_array($channel, ['api', 'mobile'], true);
    }

    private function flatten(mixed $value, array &$values): void
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                $this->flatten($item, $values);
            }

            return;
        }

        if (is_scalar($value) || $value === null) {
            $values[] = (string) $value;
        }
    }
}
