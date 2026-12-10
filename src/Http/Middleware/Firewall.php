<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Larafire\Enums\RequestChannel;
use Larafire\Services\FirewallConfig;
use Larafire\Services\RequestChannelResolver;
use Larafire\Support\RuntimeManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs every enabled firewall.* middleware in config order (firewall.all).
 */
class Firewall
{
    /**
     * @var array<string, class-string>
     */
    private array $map = [
        'firewall.ip' => Ip::class,
        'firewall.country' => Country::class,
        'firewall.vpn' => Vpn::class,
        'firewall.agent' => Agent::class,
        'firewall.bot' => Bot::class,
        'firewall.lfi' => Lfi::class,
        'firewall.php' => Php::class,
        'firewall.referrer' => Referrer::class,
        'firewall.rfi' => Rfi::class,
        'firewall.session' => Session::class,
        'firewall.sqli' => Sqli::class,
        'firewall.swear' => Swear::class,
        'firewall.url' => Url::class,
        'firewall.xss' => Xss::class,
        'firewall.whitelist' => Whitelist::class,
        'firewall.login' => Login::class,
    ];

    public function __construct(
        private readonly FirewallConfig $config,
        private readonly RuntimeManager $runtime,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->enabled()) {
            return $next($request);
        }

        $channel = $this->resolveChannel($request);
        if (! $this->config->channelEnabled($channel->value)) {
            return $next($request);
        }

        $request->attributes->set('larafire.runtime', $this->runtime->engine()->value);

        // Native Go/Rust engines plug in here later; missing binaries fall back to Laravel PHP.
        if ($this->runtime->usesNativeEngine()) {
            Log::debug('Larafire native runtime selected', [
                'engine' => $this->runtime->engine()->value,
                'binary' => $this->runtime->binaryPath(),
            ]);
        }

        return $this->runLaravelPipeline($request, $next);
    }

    private function runLaravelPipeline(Request $request, Closure $next): Response
    {
        $pipeline = array_reverse($this->config->allMiddlewareAliases());
        $destination = $next;

        foreach ($pipeline as $alias) {
            $class = $this->map[$alias] ?? null;
            if ($class === null) {
                continue;
            }

            $previous = $destination;
            $destination = function (Request $req) use ($class, $previous) {
                return app()->make($class)->handle($req, $previous);
            };
        }

        return $destination($request);
    }

    private function resolveChannel(Request $request): RequestChannel
    {
        $attribute = $request->attributes->get(RequestChannelResolver::ATTRIBUTE_KEY);

        if ($attribute instanceof RequestChannel) {
            return $attribute;
        }

        try {
            return app(RequestChannelResolver::class)->detect($request);
        } catch (\Throwable) {
            if ($request->is('api') || $request->is('api/*')) {
                return RequestChannel::Api;
            }

            return RequestChannel::Web;
        }
    }
}
