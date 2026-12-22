<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Larafire\Support\Security\PayloadHeuristics;

/**
 * Suspicious payloads no signature knows yet (zero-day patterns): values built like attacks —
 * dense in quotes, brackets and shell characters, layered encodings, keywords from several
 * attack languages at once. Starts in monitor mode: see what it flags before letting it block.
 */
class Heuristic extends AbstractFirewallMiddleware
{
    protected string $middleware = 'heuristic';

    protected function attackDetected(Request $request): bool
    {
        $config = $this->ruleConfig();
        $threshold = (float) ($config['threshold'] ?? 0.7);
        $minLength = (int) ($config['min_length'] ?? 12);

        foreach ($this->fields($request) as $key => $value) {
            if (strlen($value) < $minLength || preg_match('/pass|secret|token|key|signature|hash|captcha|nonce/i', (string) $key) === 1) {
                continue;
            }

            $result = PayloadHeuristics::analyze($value);

            if ($result['score'] >= $threshold) {
                $this->detail($request, sprintf('%s: score %.2f (%s): %s', $key, $result['score'], implode(', ', $result['signals']), mb_substr($value, 0, 120)));

                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private function fields(Request $request): array
    {
        $fields = ['_uri' => (string) $request->server('REQUEST_URI', '')];
        $walk = function (array $data, string $prefix) use (&$walk, &$fields): void {
            foreach ($data as $key => $value) {
                $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;

                if (is_array($value)) {
                    $walk($value, $name);
                } elseif (is_scalar($value)) {
                    $fields[$name] = (string) $value;
                }
            }
        };
        $walk($request->all(), '');

        return $fields;
    }
}
