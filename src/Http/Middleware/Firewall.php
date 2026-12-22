<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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
        'firewall.rce' => Rce::class,
        'firewall.traversal' => Traversal::class,
        'firewall.xxe' => Xxe::class,
        'firewall.ssrf' => Ssrf::class,
        'firewall.crlf' => Crlf::class,
        'firewall.deserialize' => Deserialize::class,
        'firewall.protocol' => Protocol::class,
        'firewall.host' => Host::class,
        'firewall.upload' => Upload::class,
        'firewall.csrf' => Csrf::class,
        'firewall.rate' => Rate::class,
        'firewall.stuffing' => Stuffing::class,
        'firewall.automation' => Automation::class,
        'firewall.challenge' => Challenge::class,
        'firewall.asn' => Asn::class,
        'firewall.threat' => Threat::class,
        'firewall.reputation' => Reputation::class,
        'firewall.heuristic' => Heuristic::class,
    ];

    /** Detector classes by alias (for the service provider). */
    public static function aliases(): array
    {
        return (new \ReflectionClass(self::class))->getDefaultProperties()['map'];
    }

    public function __construct(
        private readonly FirewallConfig $config,
        private readonly RuntimeManager $runtime,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->enabled()) {
            return $next($request);
        }

        $channel = $this->resolveChannelName($request);

        // Every request is counted, also on channels the WAF does not inspect;
        // the count happens in terminate(), after the response is sent.
        $request->attributes->set('larafire.count_traffic', true);
        $request->attributes->set('larafire.traffic_channel', $channel);

        if (! $this->config->channelEnabled($channel)) {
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

        $response = $this->runLaravelPipeline($request, $next);

        // Security headers and CORS on the app's responses.
        try {
            return app(\Larafire\Services\SecurityHeaders::class)->apply($request, $response);
        } catch (\Throwable) {
            return $response;
        }
    }

    /**
     * After the response is sent: count the request for the dashboard's traffic panel.
     */
    public function terminate(Request $request, Response $response): void
    {
        if ($request->attributes->get('larafire.count_traffic') === true) {
            $request->attributes->set('larafire.count_traffic', false); // once, even if attached to two groups
            app(\Larafire\Services\TrafficStats::class)->record($request);

            // Behaviour over many requests: scanning, probing, fuzzing, slow requests.
            try {
                app(\Larafire\Services\BehaviorMonitor::class)->observe($request, $response);
            } catch (\Throwable) {
                // Never break the response cycle.
            }
        }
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

    private function resolveChannelName(Request $request): string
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
}
