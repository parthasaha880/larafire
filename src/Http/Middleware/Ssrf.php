<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Larafire\Support\Security\PayloadDecoder;

/**
 * Server-side request forgery: a URL in an input that points at the server's own network
 * (localhost, private and link-local ranges, cloud metadata at 169.254.169.254, IPs written in
 * decimal / hex / octal, DNS names like 127.0.0.1.nip.io) or uses a dangerous scheme
 * (file://, gopher://, dict://, php://, …).
 */
class Ssrf extends AbstractFirewallMiddleware
{
    protected string $middleware = 'ssrf';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $schemes = array_map('strtolower', (array) ($config['blocked_schemes'] ?? []));
        $blockedHosts = array_map('strtolower', (array) ($config['blocked_hosts'] ?? []));
        $allowHosts = array_map('strtolower', (array) ($config['allow_hosts'] ?? []));
        $ownHost = strtolower($request->getHost());

        foreach ($this->inputs($request) as $value) {
            foreach (PayloadDecoder::variants($value) as $variant) {
                if (! preg_match_all('#\b([a-z][a-z0-9+.-]{1,15}):(?://|\\\\\\\\)([^\s"\'<>]{1,500})#i', $variant, $matches, PREG_SET_ORDER)) {
                    continue;
                }

                foreach ($matches as $match) {
                    $scheme = strtolower($match[1]);

                    if (in_array($scheme, $schemes, true)) {
                        $this->detail($request, 'Scheme '.$scheme.'://');

                        return true;
                    }

                    if (! in_array($scheme, ['http', 'https', 'ftp', 'ws', 'wss'], true)) {
                        continue;
                    }

                    $host = $this->hostOf($match[2]);

                    if ($host === '' || $host === $ownHost || $this->listed($host, $allowHosts)) {
                        continue;
                    }

                    if ($this->listed($host, $blockedHosts)) {
                        $this->detail($request, 'Internal host '.$host);

                        return true;
                    }

                    if (($config['block_private'] ?? true) && $this->isInternalIp($host)) {
                        $this->detail($request, 'Internal address '.$host);

                        return true;
                    }
                }
            }
        }

        return false;
    }

    protected function severity(): string
    {
        return 'high';
    }

    /**
     * Request inputs only: the page's own URL and Referer are not fetched by the server.
     *
     * @return list<string>
     */
    private function inputs(Request $request): array
    {
        $values = [];
        $input = $request->all();
        array_walk_recursive($input, static function ($value) use (&$values): void {
            if (is_string($value) && $value !== '' && str_contains($value, ':')) {
                $values[] = $value;
            }
        });

        $body = (string) $request->getContent();
        if ($body !== '' && str_contains($body, '://') && ! str_starts_with((string) $request->header('Content-Type', ''), 'multipart/')) {
            $values[] = substr($body, 0, 65536);
        }

        return $values;
    }

    private function hostOf(string $rest): string
    {
        // Authority ends at the first / ? or #; credentials (user@) and the port are dropped.
        $authority = (string) preg_split('#[/?\#\\\\]#', $rest, 2)[0];
        $authority = substr((string) strrchr('@'.$authority, '@'), 1);

        if (str_starts_with($authority, '[')) {
            return strtolower(trim((string) strstr($authority, ']', true), '[]'));
        }

        return strtolower(rtrim((string) preg_replace('/:\d*$/', '', $authority), '.'));
    }

    /**
     * @param  list<string>  $patterns
     */
    private function listed(string $host, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if ($pattern !== '' && ($host === $pattern || Str::is($pattern, $host))) {
                return true;
            }
        }

        return false;
    }

    private function isInternalIp(string $host): bool
    {
        $ip = $this->normalizeIp($host);

        if ($ip === null) {
            return false;
        }

        // IPv4-mapped IPv6 (::ffff:127.0.0.1).
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m) === 1) {
            $ip = $m[1];
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * An IP in any spelling a URL parser accepts: 2130706433, 0x7f000001, 0177.0.0.1, 127.1.
     */
    private function normalizeIp(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        if (! preg_match('/^(?:0x[0-9a-f]+|\d+)(?:\.(?:0x[0-9a-f]+|\d+)){0,3}$/i', $host)) {
            return null;
        }

        $parts = array_map(static function (string $part): int {
            if (str_starts_with(strtolower($part), '0x')) {
                return (int) hexdec(substr($part, 2));
            }

            return strlen($part) > 1 && $part[0] === '0' ? (int) octdec($part) : (int) $part;
        }, explode('.', $host));

        $last = array_pop($parts);
        $value = 0;

        foreach ($parts as $i => $part) {
            if ($part > 255) {
                return null;
            }
            $value += $part << (24 - 8 * $i);
        }

        $remaining = 32 - 8 * count($parts);
        if ($last >= 2 ** $remaining) {
            return null;
        }

        return long2ip($value + $last) ?: null;
    }
}
