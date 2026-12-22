<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Larafire\Services\SecurityHeaders;

/**
 * Cross-origin requests: a form post or other state-changing request sent from another site
 * (Origin / Referer of a foreign host, or Origin "null" from a sandboxed frame), on top of
 * Laravel's CSRF token check. API requests from browsers on origins outside the API's list are
 * refused too (CORS enforced on the server, not only in the browser).
 */
class Csrf extends AbstractFirewallMiddleware
{
    protected string $middleware = 'csrf';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $origin = (string) $request->headers->get('Origin', '');
        $own = strtolower($request->getHost());
        $isApi = in_array($this->channel, ['api', 'mobile'], true) || $request->is('api/*');

        if ($isApi) {
            $apiOrigins = (array) ($config['api_origins'] ?? []);

            if ($apiOrigins !== [] && $origin !== '' && ! $this->sameHost($origin, $own) && ! SecurityHeaders::originAllowed($origin, $apiOrigins)) {
                $this->detail($request, 'API call from origin '.$origin);

                return true;
            }

            return false;
        }

        $trusted = (array) ($config['trusted_origins'] ?? []);

        if ($origin !== '') {
            if (strtolower($origin) === 'null') {
                $this->detail($request, 'Origin null (sandboxed frame or file)');

                return true;
            }

            if (! $this->sameHost($origin, $own) && ! SecurityHeaders::originAllowed($origin, $trusted)) {
                $this->detail($request, 'Sent from '.$origin);

                return true;
            }

            return false;
        }

        $referer = (string) $request->headers->get('Referer', '');

        if ($referer !== '' && ! $this->sameHost($referer, $own) && ! SecurityHeaders::originAllowed($this->originOf($referer), $trusted)) {
            $this->detail($request, 'Sent from '.$this->originOf($referer));

            return true;
        }

        return false;
    }

    private function sameHost(string $url, string $own): bool
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST)) === $own;
    }

    private function originOf(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
