<?php

namespace Larafire\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Larafire\Services\FirewallConfig;
use Symfony\Component\HttpFoundation\Response;

/**
 * Automated traffic on web pages: scripts and attack tools (python-requests, curl, sqlmap,
 * Nikto, …), headless browsers (HeadlessChrome, Puppeteer, Selenium), a "browser" missing the
 * headers every browser sends, and scraping (too many different pages a minute). Verified search
 * engines pass. With the browser check on, such visitors are asked to prove they are a browser
 * instead of being blocked. API and mobile channels are not checked: clients there are scripts.
 */
class Automation extends AbstractFirewallMiddleware
{
    protected string $middleware = 'automation';

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($this->resolveChannelName($request), ['api', 'mobile'], true) || $request->attributes->get('larafire.verified_crawler') === true) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $ua = (string) $request->userAgent();
        $reason = null;

        foreach ((array) ($config['tools'] ?? []) as $tool) {
            if ($tool !== '' && stripos($ua, (string) $tool) !== false) {
                $reason = 'Script or tool: '.$tool;
                break;
            }
        }

        if ($reason === null) {
            foreach ((array) ($config['headless'] ?? []) as $marker) {
                if ($marker !== '' && stripos($ua, (string) $marker) !== false) {
                    $reason = 'Headless browser: '.$marker;
                    break;
                }
            }
        }

        if ($reason === null && ($config['check_browser_headers'] ?? true) && str_starts_with($ua, 'Mozilla/')
            && ! $request->headers->has('Accept-Language') && ! $request->headers->has('Sec-Fetch-Mode')) {
            $reason = 'Browser user agent without browser headers';
        }

        $perMinute = (int) ($config['pages_per_minute'] ?? 0);
        if ($reason === null && $perMinute > 0 && $this->scraping($request, $perMinute)) {
            $reason = 'Scraping: over '.$perMinute.' different pages a minute';
        }

        if ($reason === null) {
            return false;
        }

        $this->detail($request, $reason);
        $request->attributes->set('larafire.automation', true);

        // The browser check takes it from here: a real browser passes, a script does not.
        if (app(FirewallConfig::class)->middlewareEnabled('challenge') && ! str_starts_with($reason, 'Script or tool')) {
            $request->attributes->set('larafire.challenge', $reason);

            return false;
        }

        return true;
    }

    private function scraping(Request $request, int $perMinute): bool
    {
        $key = 'firewall.pages.'.$request->ip().'.'.intdiv(time(), 60);
        $pages = (array) Cache::get($key, []);
        $pages[md5($request->path())] = true;
        Cache::put($key, $pages, 120);

        return count($pages) > $perMinute;
    }
}
