<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Larafire\Support\ProtectionProfiles;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on the app's responses (HSTS, nosniff, frame options, referrer and permissions
 * policy, COOP, optional CSP) and a CORS policy. A header the app already sets is left alone.
 * The Basic profile sends only the headers that cannot break a page.
 */
final class SecurityHeaders
{
    public function __construct(private readonly FirewallConfig $config) {}

    public function apply(Request $request, Response $response): Response
    {
        $settings = $this->config->middleware('headers');

        if (! $this->config->enabled() || ! ($settings['enabled'] ?? true)) {
            return $response;
        }

        $headers = $response->headers;
        $set = static function (string $name, ?string $value) use ($headers): void {
            if ($value !== null && $value !== '' && ! $headers->has($name)) {
                $headers->set($name, $value);
            }
        };
        // Basic, and Custom until the headers are set up on the Protection page: only the headers
        // that cannot break a page (frame options would break apps embedded in an iframe).
        $minimal = in_array($this->config->profile(), [ProtectionProfiles::BASIC, ProtectionProfiles::CUSTOM], true)
            && ! is_array(\Larafire\Models\FirewallSetting::getValue('middleware.headers'));

        if ($settings['nosniff'] ?? true) {
            $set('X-Content-Type-Options', 'nosniff');
        }

        $set('Referrer-Policy', (string) ($settings['referrer_policy'] ?? ''));

        if (! $minimal) {
            $frame = strtoupper((string) ($settings['frame_options'] ?? ''));
            $set('X-Frame-Options', in_array($frame, ['DENY', 'SAMEORIGIN'], true) ? $frame : null);
            $set('Permissions-Policy', (string) ($settings['permissions_policy'] ?? ''));
            $set('Cross-Origin-Opener-Policy', (string) ($settings['cross_origin_opener_policy'] ?? ''));

            $hsts = (array) ($settings['hsts'] ?? []);
            if (($hsts['enabled'] ?? false) && $request->isSecure()) {
                $value = 'max-age='.max(0, (int) ($hsts['max_age'] ?? 31536000));
                $value .= ! empty($hsts['include_subdomains']) ? '; includeSubDomains' : '';
                $value .= ! empty($hsts['preload']) ? '; preload' : '';
                $set('Strict-Transport-Security', $value);
            }
        }

        $csp = trim((string) ($settings['csp'] ?? ''));
        if ($csp !== '') {
            $set(! empty($settings['csp_report_only']) ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', $csp);
        }

        foreach ((array) ($settings['remove'] ?? []) as $name) {
            $headers->remove((string) $name);
        }
        if (in_array('X-Powered-By', (array) ($settings['remove'] ?? []), true) && function_exists('header_remove') && ! headers_sent()) {
            @header_remove('X-Powered-By');
        }

        $this->cors($request, $response, (array) ($settings['cors'] ?? []));

        return $response;
    }

    /**
     * @param  array<string, mixed>  $cors
     */
    private function cors(Request $request, Response $response, array $cors): void
    {
        $origin = (string) $request->headers->get('Origin', '');

        if (! ($cors['enabled'] ?? false) || $origin === '' || $response->headers->has('Access-Control-Allow-Origin')) {
            return;
        }

        if (! self::originAllowed($origin, (array) ($cors['origins'] ?? []))) {
            return;
        }

        $headers = $response->headers;
        $headers->set('Access-Control-Allow-Origin', $origin);
        $headers->set('Vary', trim(($headers->get('Vary') ? $headers->get('Vary').', ' : '').'Origin', ', '));

        if (! empty($cors['credentials'])) {
            $headers->set('Access-Control-Allow-Credentials', 'true');
        }

        if ($request->isMethod('OPTIONS')) {
            $headers->set('Access-Control-Allow-Methods', implode(', ', (array) ($cors['methods'] ?? [])));
            $headers->set('Access-Control-Allow-Headers', implode(', ', (array) ($cors['headers'] ?? [])));
            $headers->set('Access-Control-Max-Age', (string) (int) ($cors['max_age'] ?? 600));
        }
    }

    /**
     * Whether an Origin is in a list: exact origins, "*" or wildcard hosts like https://*.example.com.
     *
     * @param  list<string>  $allowed
     */
    public static function originAllowed(string $origin, array $allowed): bool
    {
        $origin = rtrim(strtolower($origin), '/');

        foreach ($allowed as $entry) {
            $entry = rtrim(strtolower(trim((string) $entry)), '/');

            if ($entry === '') {
                continue;
            }

            if ($entry === '*' || $entry === $origin) {
                return true;
            }

            if (str_contains($entry, '*')) {
                $pattern = '/^'.str_replace('\*', '[a-z0-9.-]+', preg_quote($entry, '/')).'$/';

                if (preg_match($pattern, $origin) === 1) {
                    return true;
                }
            }

            // A bare host matches any scheme.
            if (! str_contains($entry, '://') && parse_url($origin, PHP_URL_HOST) === $entry) {
                return true;
            }
        }

        return false;
    }
}
