<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Larafire\Services\FirewallGeoService;

/**
 * Network operator (autonomous system) filter: block traffic from chosen networks (a hosting
 * provider abused for attacks, say AS14061), or allow only listed ones.
 */
class Asn extends AbstractFirewallMiddleware
{
    protected string $middleware = 'asn';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $block = self::normalize((array) ($config['block'] ?? []));
        $allow = self::normalize((array) ($config['allow'] ?? []));

        if ($block === [] && $allow === []) {
            return false;
        }

        $asn = app(FirewallGeoService::class)->asn($request->ip(), $request);

        if ($asn === null) {
            return false;
        }

        if (in_array($asn, $block, true)) {
            $this->detail($request, 'Network '.$asn.' is blocked');

            return true;
        }

        if ($allow !== [] && ! in_array($asn, $allow, true)) {
            $this->detail($request, 'Network '.$asn.' is not on the allow list');

            return true;
        }

        return false;
    }

    /**
     * "14061", "as14061", "AS14061 DigitalOcean" → "AS14061".
     *
     * @param  list<mixed>  $list
     * @return list<string>
     */
    public static function normalize(array $list): array
    {
        $out = [];

        foreach ($list as $entry) {
            if (preg_match('/(?:AS)?\s*(\d{1,10})/i', (string) $entry, $m) === 1) {
                $out[] = 'AS'.$m[1];
            }
        }

        return array_values(array_unique($out));
    }
}
