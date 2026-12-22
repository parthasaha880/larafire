<?php

namespace Larafire\Support\Security;

/**
 * Turns an obfuscated request value into the forms an attack hides behind, so one pattern
 * catches every spelling: URL encoding (also double and %uXXXX), HTML entities, \xNN / \uNNNN
 * escapes, null bytes, base64 and comment / whitespace padding.
 */
final class PayloadDecoder
{
    /** Values longer than this are inspected only up to it, so huge bodies stay cheap. */
    public const MAX_LENGTH = 16384;

    /**
     * The value and its decoded forms, without duplicates.
     *
     * @return list<string>
     */
    public static function variants(string $value): array
    {
        if ($value === '') {
            return [];
        }

        // Every detector inspects the same values: decode each once.
        static $memo = [];
        $key = strlen($value) > 256 ? 'h'.hash('xxh128', $value) : 'v'.$value;

        if (isset($memo[$key])) {
            return $memo[$key];
        }

        if (count($memo) > 512) {
            $memo = [];
        }

        return $memo[$key] = self::decode($value);
    }

    /**
     * @return list<string>
     */
    private static function decode(string $value): array
    {
        if (strlen($value) > self::MAX_LENGTH) {
            $value = substr($value, 0, self::MAX_LENGTH);
        }

        $variants = [$value];

        // Fast path: plain text needs no decoding.
        if (! preg_match('/[%&\\\\+\x00]|[A-Za-z0-9+\/]{24,}={0,2}/', $value)) {
            return $variants;
        }

        $decoded = self::urlDecode($value);
        $variants[] = $decoded;

        $entities = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $variants[] = $entities;

        $escapes = self::unescape($entities);
        $variants[] = $escapes;
        $variants[] = str_replace("\0", '', $escapes);

        if (($base64 = self::base64($value)) !== null) {
            $variants[] = $base64;
        }

        return array_values(array_unique(array_filter($variants, static fn (string $v): bool => $v !== '')));
    }

    /**
     * How many layers of encoding the value carries (0 for plain text).
     */
    public static function encodingDepth(string $value): int
    {
        $depth = 0;

        while ($depth < 4 && preg_match('/%[0-9a-f]{2}|%u[0-9a-f]{4}/i', $value)) {
            $next = self::urlDecodeOnce($value);

            if ($next === $value) {
                break;
            }

            $value = $next;
            $depth++;
        }

        return $depth;
    }

    /**
     * URL-decode until the value stops changing (at most three times), %uXXXX included.
     */
    public static function urlDecode(string $value): string
    {
        for ($i = 0; $i < 3; $i++) {
            $next = self::urlDecodeOnce($value);

            if ($next === $value) {
                break;
            }

            $value = $next;
        }

        return $value;
    }

    private static function urlDecodeOnce(string $value): string
    {
        $value = preg_replace_callback('/%u([0-9a-f]{4})/i', static fn (array $m): string => mb_chr((int) hexdec($m[1]), 'UTF-8') ?: '', $value) ?? $value;

        // Overlong UTF-8 dots and slashes (%c0%ae, %c0%af, %c1%9c) that old servers accepted.
        $value = str_ireplace(['%c0%ae', '%e0%80%ae', '%c0%af', '%e0%80%af', '%c1%9c', '%c1%1c', '%c0%5c'], ['.', '.', '/', '/', '\\', '/', '\\'], $value);

        return rawurldecode(str_replace('+', ' ', $value));
    }

    /**
     * \xNN, \uNNNN and \NNN (octal) escapes as used in JavaScript, JSON and PHP strings.
     */
    private static function unescape(string $value): string
    {
        if (! str_contains($value, '\\')) {
            return $value;
        }

        $value = preg_replace_callback('/\\\\u\{?([0-9a-f]{4})\}?/i', static fn (array $m): string => mb_chr((int) hexdec($m[1]), 'UTF-8') ?: '', $value) ?? $value;
        $value = preg_replace_callback('/\\\\x([0-9a-f]{2})/i', static fn (array $m): string => chr((int) hexdec($m[1])), $value) ?? $value;

        return preg_replace_callback('/\\\\([0-7]{3})/', static fn (array $m): string => chr((int) octdec($m[1]) & 0xFF), $value) ?? $value;
    }

    /**
     * The decoded text of a value that is base64 for printable text, else null.
     */
    private static function base64(string $value): ?string
    {
        $candidate = trim($value);

        if (strlen($candidate) < 16 || strlen($candidate) > 8192 || preg_match('/^[A-Za-z0-9+\/_-]+={0,2}$/', $candidate) !== 1) {
            return null;
        }

        $decoded = base64_decode(strtr($candidate, '-_', '+/'), true);

        if ($decoded === false || $decoded === '') {
            return null;
        }

        // Mostly printable text only: binary data (images, keys) is not a payload.
        $printable = preg_match_all('/[\x20-\x7E\t\r\n]/', $decoded);

        return $printable / strlen($decoded) >= 0.9 ? $decoded : null;
    }
}
