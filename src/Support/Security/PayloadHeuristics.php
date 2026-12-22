<?php

namespace Larafire\Support\Security;

/**
 * Scores how much a value looks like an attack, without signatures: a sum of independent signs,
 * each common in payloads and rare in what people type. The score is 0–1.
 */
final class PayloadHeuristics
{
    /** Attack vocabulary by language; hits in two or more languages at once are telling. */
    private const VOCABULARY = [
        'sql' => '/\b(?:union\s+(?:all\s+)?select|select\s+.+\s+from|information_schema|sleep\s*\(|benchmark\s*\(|waitfor\s+delay|order\s+by\s+\d+|group_concat|load_file|into\s+outfile)\b/i',
        'html' => '/<\s*(?:script|iframe|svg|img|body|object|embed|math|details)\b|\bon(?:error|load|mouseover|focus|toggle|begin)\s*=|javascript\s*:|srcdoc\s*=/i',
        'shell' => '/(?:;|\||&&|`|\$\()\s*[a-z]{2,10}\b|\/bin\/|\/etc\/(?:passwd|shadow|hosts)|\bwget\s|\bcurl\s/i',
        'code' => '/\b(?:eval|assert|exec|system|passthru|base64_decode|fromCharCode|atob|constructor|__proto__|prototype)\s*[\(\[.]/i',
        'path' => '/\.\.[\/\\\\]|%2e%2e|\/proc\/self|c:\\\\windows/i',
        'template' => '/\{\{.*\}\}|\$\{.*\}|<%.*%>/s',
    ];

    /**
     * @return array{score: float, signals: list<string>}
     */
    public static function analyze(string $value): array
    {
        $length = strlen($value);

        if ($length === 0) {
            return ['score' => 0.0, 'signals' => []];
        }

        $signals = [];
        $score = 0.0;
        $variants = PayloadDecoder::variants($value);
        $decoded = (string) end($variants);

        // 1. Metacharacter density: payloads are punctuation; sentences are letters.
        $meta = preg_match_all('/[\'"`<>;(){}\[\]|&$\\\\%=*]/', $decoded);
        $density = $meta / max(1, strlen($decoded));
        if ($density > 0.18 && $meta >= 6) {
            $score += min(0.3, $density);
            $signals[] = 'metacharacters';
        }

        // 2. Encoding layers: one layer is a browser, two or more is evasion.
        $depth = PayloadDecoder::encodingDepth($value);
        if ($depth >= 2) {
            $score += 0.25;
            $signals[] = 'encoded '.$depth.'x';
        }
        if (preg_match('/\\\\x[0-9a-f]{2}.*\\\\x[0-9a-f]{2}|\\\\u[0-9a-f]{4}.*\\\\u[0-9a-f]{4}|&#x?[0-9a-f]+;.*&#x?[0-9a-f]+;/i', $value) === 1) {
            $score += 0.15;
            $signals[] = 'escapes';
        }

        // 3. Attack vocabulary, more telling when several languages mix.
        $languages = [];
        foreach (self::VOCABULARY as $language => $pattern) {
            foreach ($variants as $variant) {
                if (preg_match($pattern, $variant) === 1) {
                    $languages[] = $language;
                    break;
                }
            }
        }
        if ($languages !== []) {
            $score += min(0.6, 0.3 * count($languages));
            $signals[] = 'vocabulary: '.implode('/', $languages);
        }

        // 4. Quote balancing tricks: a quote, then a comment or boolean to close the query.
        if (preg_match('/[\'"]\s*(?:--|#|\/\*|;|\)\s*(?:or|and)\b|\b(?:or|and)\b\s+[\'"\d])/i', $decoded) === 1) {
            $score += 0.2;
            $signals[] = 'quote breakout';
        }

        // 5. Long high-entropy runs in a short field (packed shellcode or serialized blobs).
        if ($length >= 64 && preg_match('/[A-Za-z0-9+\/]{64,}={0,2}/', $value) === 1 && self::entropy($value) > 5.2) {
            $score += 0.15;
            $signals[] = 'packed data';
        }

        // 6. Control characters people cannot type.
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $decoded) === 1) {
            $score += 0.2;
            $signals[] = 'control characters';
        }

        return ['score' => round(min(1.0, $score), 2), 'signals' => $signals];
    }

    private static function entropy(string $value): float
    {
        $length = strlen($value);
        $entropy = 0.0;

        foreach (count_chars($value, 1) as $count) {
            $p = $count / $length;
            $entropy -= $p * log($p, 2);
        }

        return $entropy;
    }
}
