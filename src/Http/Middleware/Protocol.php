<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;

/**
 * HTTP protocol anomalies: methods outside the allowed list, request smuggling signs (both
 * Content-Length and Transfer-Encoding, or a malformed length), oversized URLs, headers and
 * bodies, too many parameters, control characters in the URL or headers, and body content types
 * the app does not accept.
 */
class Protocol extends AbstractFirewallMiddleware
{
    protected string $middleware = 'protocol';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $method = strtoupper($request->getRealMethod());
        $allowed = array_map('strtoupper', (array) ($config['allowed_methods'] ?? []));

        if ($allowed !== [] && ! in_array($method, $allowed, true)) {
            return $this->found($request, 'Method '.$method.' is not allowed');
        }

        $uri = (string) $request->server('REQUEST_URI', $request->getRequestUri());
        $maxUri = (int) ($config['max_uri_length'] ?? 0);

        if ($maxUri > 0 && strlen($uri) > $maxUri) {
            return $this->found($request, 'URL of '.strlen($uri).' characters (limit '.$maxUri.')');
        }

        // Raw, or percent-encoded (%00, %01, …); tabs and line breaks may come from GET forms.
        if (preg_match('/[\x00-\x1F\x7F]/', $uri) === 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', rawurldecode($uri)) === 1) {
            return $this->found($request, 'Control character in the URL');
        }

        $headers = $request->headers->all();
        $maxCount = (int) ($config['max_header_count'] ?? 0);
        $count = array_sum(array_map(static fn ($values): int => count((array) $values), $headers));

        if ($maxCount > 0 && $count > $maxCount) {
            return $this->found($request, $count.' headers (limit '.$maxCount.')');
        }

        $maxLength = (int) ($config['max_header_length'] ?? 0);

        foreach ($headers as $name => $values) {
            foreach ((array) $values as $value) {
                $value = (string) $value;

                if ($maxLength > 0 && strlen($value) > $maxLength) {
                    return $this->found($request, 'Header '.$name.' of '.strlen($value).' bytes (limit '.$maxLength.')');
                }

                if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value) === 1) {
                    return $this->found($request, 'Control character in header '.$name);
                }
            }
        }

        $length = $request->headers->get('Content-Length');
        $transfer = $request->headers->get('Transfer-Encoding');

        if ($length !== null && $transfer !== null) {
            return $this->found($request, 'Both Content-Length and Transfer-Encoding (request smuggling)');
        }

        if ($length !== null && (preg_match('/^\d{1,15}$/', trim((string) $length)) !== 1)) {
            return $this->found($request, 'Malformed Content-Length');
        }

        if ($transfer !== null && ! in_array(strtolower(trim((string) $transfer)), ['chunked', 'identity', 'gzip, chunked', 'deflate, chunked'], true)) {
            return $this->found($request, 'Unusual Transfer-Encoding '.$transfer);
        }

        if (! $request->headers->has('Host') && $request->server('SERVER_PROTOCOL') !== 'HTTP/1.0') {
            return $this->found($request, 'No Host header');
        }

        $maxBody = (int) ($config['max_body_kb'] ?? 0);
        if ($maxBody > 0 && (int) $length > $maxBody * 1024) {
            return $this->found($request, 'Body of '.round((int) $length / 1024).' KB (limit '.$maxBody.' KB)');
        }

        $maxParams = (int) ($config['max_params'] ?? 0);
        if ($maxParams > 0) {
            $params = 0;
            $all = $request->all();
            array_walk_recursive($all, static function () use (&$params): void {
                $params++;
            });

            if ($params > $maxParams) {
                return $this->found($request, $params.' parameters (limit '.$maxParams.')');
            }
        }

        $types = array_map('strtolower', (array) ($config['allowed_content_types'] ?? []));
        if ($types !== [] && in_array($method, ['POST', 'PUT', 'PATCH'], true) && (int) $length > 0) {
            $type = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type', ''))[0]));

            if (! in_array($type, $types, true)) {
                return $this->found($request, 'Content type '.($type !== '' ? $type : '(none)').' is not accepted');
            }
        }

        return false;
    }

    protected function severity(): string
    {
        return 'low';
    }

    private function found(Request $request, string $detail): bool
    {
        $this->detail($request, $detail);

        return true;
    }
}
