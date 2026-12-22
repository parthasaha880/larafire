<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class FirewallGeoService
{
    /**
     * @return array{
     *     ip: string,
     *     country_code: string|null,
     *     country: string|null,
     *     is_vpn: bool,
     *     is_proxy: bool,
     *     is_hosting: bool,
     *     isp: string|null,
     *     source: string
     * }
     */
    public function lookup(?string $ip, ?Request $request = null): array
    {
        $ip ??= '';

        if ($ip === '' || $this->isLocalIp($ip)) {
            return [
                'ip' => $ip,
                'country_code' => 'LO',
                'country' => 'Local',
                'is_vpn' => false,
                'is_proxy' => false,
                'is_hosting' => false,
                'isp' => 'Local',
                'source' => 'local',
            ];
        }

        $headerCountry = $this->countryFromHeaders($request);
        $cacheKey = 'firewall.geo.'.md5($ip);

        /** @var array<string, mixed> $resolved */
        $resolved = Cache::remember($cacheKey, now()->addHours(12), function () use ($ip, $headerCountry): array {
            return $this->resolveRemote($ip, $headerCountry);
        });

        if ($headerCountry !== null && ($resolved['country_code'] ?? null) !== $headerCountry) {
            $resolved['country_code'] = $headerCountry;
            $resolved['source'] = trim(($resolved['source'] ?? 'cache').'+header', '+');
        }

        return [
            'ip' => $ip,
            'country_code' => $resolved['country_code'] ?? $headerCountry,
            'country' => $resolved['country'] ?? null,
            'is_vpn' => (bool) ($resolved['is_vpn'] ?? false),
            'is_proxy' => (bool) ($resolved['is_proxy'] ?? false),
            'is_hosting' => (bool) ($resolved['is_hosting'] ?? false),
            'isp' => $resolved['isp'] ?? null,
            'asn' => $resolved['asn'] ?? null,
            'source' => (string) ($resolved['source'] ?? 'unknown'),
        ];
    }

    /**
     * The cached lookup of an IP without any network call, or null.
     *
     * @return array<string, mixed>|null
     */
    public function cached(?string $ip): ?array
    {
        if ($ip === null || $ip === '') {
            return null;
        }

        $value = Cache::get('firewall.geo.'.md5($ip));

        return is_array($value) ? $value : null;
    }

    /**
     * The network (AS number, "AS15169") an IP belongs to; looked up again when an older
     * cached entry has no AS number yet.
     */
    public function asn(?string $ip, ?Request $request = null): ?string
    {
        $ip ??= '';

        if ($ip === '' || $this->isLocalIp($ip)) {
            return null;
        }

        $cacheKey = 'firewall.geo.'.md5($ip);
        $cached = Cache::get($cacheKey);

        if (! is_array($cached) || ! array_key_exists('asn', $cached)) {
            $cached = $this->resolveRemote($ip, $this->countryFromHeaders($request));
            Cache::put($cacheKey, $cached, now()->addHours(12));
        }

        return is_string($cached['asn'] ?? null) ? $cached['asn'] : null;
    }

    /**
     * "AS15169 Google LLC" → "AS15169".
     */
    public static function parseAsn(?string $value): ?string
    {
        return is_string($value) && preg_match('/\bAS(\d{1,10})\b/i', $value, $m) === 1 ? 'AS'.$m[1] : null;
    }

    private function countryFromHeaders(?Request $request): ?string
    {
        if ($request === null) {
            return null;
        }

        foreach (['CF-IPCountry', 'X-AppEngine-Country', 'X-Country-Code', 'CloudFront-Viewer-Country'] as $header) {
            $value = strtoupper(trim((string) $request->headers->get($header, '')));
            if (preg_match('/^[A-Z]{2}$/', $value) === 1 && ! in_array($value, ['XX', 'T1'], true)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveRemote(string $ip, ?string $headerCountry): array
    {
        $fromIpApi = $this->fromIpApi($ip);
        if ($fromIpApi !== null) {
            if ($headerCountry !== null) {
                $fromIpApi['country_code'] = $headerCountry;
            }

            return $fromIpApi;
        }

        $fromIpInfo = $this->fromIpInfo($ip);
        if ($fromIpInfo !== null) {
            if ($headerCountry !== null) {
                $fromIpInfo['country_code'] = $headerCountry;
            }

            return $fromIpInfo;
        }

        return [
            'country_code' => $headerCountry,
            'country' => null,
            'is_vpn' => false,
            'is_proxy' => false,
            'is_hosting' => false,
            'isp' => null,
            'asn' => null,
            'source' => $headerCountry ? 'header' : 'unknown',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fromIpApi(string $ip): ?array
    {
        try {
            $response = Http::timeout(3)
                ->get("http://ip-api.com/json/{$ip}", [
                    'fields' => 'status,message,country,countryCode,isp,org,as,proxy,hosting,query',
                ]);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();
            if (($data['status'] ?? '') !== 'success') {
                return null;
            }

            $isp = (string) ($data['isp'] ?? $data['org'] ?? '');
            $isProxy = (bool) ($data['proxy'] ?? false);
            $isHosting = (bool) ($data['hosting'] ?? false);
            $looksLikeVpn = $this->looksLikeVpnOrProxy($isp);

            return [
                'country_code' => strtoupper((string) ($data['countryCode'] ?? '')),
                'country' => $data['country'] ?? null,
                'is_vpn' => $isProxy || $looksLikeVpn,
                'is_proxy' => $isProxy || $looksLikeVpn,
                'is_hosting' => $isHosting,
                'isp' => $isp !== '' ? $isp : null,
                'asn' => self::parseAsn((string) ($data['as'] ?? '')),
                'source' => 'ip-api',
            ];
        } catch (\Throwable $e) {
            Log::debug('Firewall geo ip-api failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fromIpInfo(string $ip): ?array
    {
        try {
            $token = config('firewall.geo.ipinfo_token');
            $request = Http::timeout(3);

            if (is_string($token) && $token !== '') {
                $request = $request->withToken($token);
            }

            $response = $request->get("https://ipinfo.io/{$ip}/json");

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();
            if (! is_array($data) || isset($data['error'])) {
                return null;
            }

            $isp = (string) ($data['org'] ?? '');
            $privacy = (array) ($data['privacy'] ?? []);
            $isVpn = (bool) ($privacy['vpn'] ?? false);
            $isProxy = (bool) ($privacy['proxy'] ?? false) || (bool) ($privacy['tor'] ?? false);
            $isHosting = (bool) ($privacy['hosting'] ?? false);

            if (! $isVpn && ! $isProxy) {
                $looksLike = $this->looksLikeVpnOrProxy($isp);
                $isVpn = $looksLike;
                $isProxy = $looksLike;
            }

            return [
                'country_code' => strtoupper((string) ($data['country'] ?? '')),
                'country' => null,
                'is_vpn' => $isVpn,
                'is_proxy' => $isProxy,
                'is_hosting' => $isHosting,
                'isp' => $isp !== '' ? $isp : null,
                'asn' => self::parseAsn($isp),
                'source' => 'ipinfo',
            ];
        } catch (\Throwable $e) {
            Log::debug('Firewall geo ipinfo failed: '.$e->getMessage());

            return null;
        }
    }

    private function looksLikeVpnOrProxy(string $haystack): bool
    {
        if ($haystack === '') {
            return false;
        }

        return (bool) preg_match(
            '/\b(vpn|proxy|tor|tunnel|anonym|hide\.me|nordvpn|expressvpn|surfshark|mullvad|cyberghost|private internet|datacamp|ovhcloud|digitalocean|linode|vultr|hetzner)\b/i',
            $haystack
        );
    }

    private function isLocalIp(string $ip): bool
    {
        if (in_array($ip, ['127.0.0.1', '::1', 'localhost'], true)) {
            return true;
        }

        return str_starts_with($ip, '10.')
            || str_starts_with($ip, '192.168.')
            || (bool) preg_match('/^172\.(1[6-9]|2\d|3[0-1])\./', $ip);
    }
}
