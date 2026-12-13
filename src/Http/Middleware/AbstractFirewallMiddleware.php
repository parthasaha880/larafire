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

        if ($this->firewall->isWhitelisted($request->ip())) {
            return $next($request);
        }

        if ($this->middleware === 'ip' && $this->firewall->isBlacklisted($request->ip())) {
            $this->firewall->log($request, $this->middleware, 'high');

            return $this->deny($request);
        }

        if ($this->attackDetected($request)) {
            $this->firewall->log($request, $this->middleware);
            $this->firewall->autoBlock($request, $this->middleware);

            return $this->deny($request);
        }

        return $next($request);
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
        $except = (array) ($this->ruleConfig()['except_inputs'] ?? []);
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

        return $values;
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
        $candidates = array_values(array_unique(array_filter([
            $value,
            $this->normalizeInspectableValue($value),
        ], static fn (string $candidate): bool => $candidate !== '')));

        foreach ($candidates as $candidate) {
            foreach ($patterns as $pattern) {
                $pattern = (string) $pattern;

                if ($pattern === '') {
                    continue;
                }

                if (! $validator->isValidRegex($pattern)) {
                    Log::warning("Firewall skipped invalid {$this->middleware} pattern: {$pattern}");

                    continue;
                }

                if (preg_match($pattern, $candidate) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Optional value normalization before pattern matching (e.g. strip SQL comments).
     */
    protected function normalizeInspectableValue(string $value): string
    {
        return $value;
    }

    protected function deny(Request $request): Response
    {
        $block = $this->config->blockOptions();
        $code = (int) ($block['code'] ?? 403);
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
