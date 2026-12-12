<?php

namespace Larafire\Support;

/**
 * Minimal Composer version-constraint matcher (composer/semver is not a dependency).
 *
 * Supports: "^8.2|^9.0", "||", ">=8.2 <9", ">=8.2,<9", "~1.2", "~1.2.3", "8.*", "*",
 * "1.0 - 2.0", "!=1.2", exact versions and stability flags ("@stable", "-dev").
 * Used for the pre-update compatibility check; `composer --dry-run` stays authoritative.
 */
final class VersionConstraint
{
    public static function satisfies(string $version, string $constraint): bool
    {
        $version = self::normalize($version);
        $constraint = trim($constraint);

        if ($version === null) {
            return false;
        }

        if ($constraint === '' || $constraint === '*') {
            return true;
        }

        foreach (preg_split('/\s*\|\|?\s*/', $constraint) ?: [] as $alternative) {
            if (self::matchesAll($version, $alternative)) {
                return true;
            }
        }

        return false;
    }

    /**
     * "1.2.3", "v1.2", "13.46.0.0" → "1.2.3"; null when not a numeric version.
     */
    public static function normalize(string $version): ?string
    {
        $version = ltrim(trim(explode('@', $version)[0]), 'vV=');
        $version = preg_replace('/[-+].*$/', '', $version) ?? $version;

        if (! preg_match('/^\d+(\.\d+){0,3}$/', $version)) {
            return null;
        }

        $parts = array_map('intval', explode('.', $version));

        return implode('.', array_slice(array_pad($parts, 3, 0), 0, 3));
    }

    private static function matchesAll(string $version, string $group): bool
    {
        $group = trim($group);

        // Hyphen range: "1.0 - 2.0" (partial upper bound means "below next")
        if (preg_match('/^(\S+)\s+-\s+(\S+)$/', $group, $m)) {
            $upperParts = explode('.', ltrim($m[2], 'vV'));

            return version_compare($version, (string) self::normalize($m[1]), '>=')
                && (count($upperParts) >= 3
                    ? version_compare($version, (string) self::normalize($m[2]), '<=')
                    : version_compare($version, self::bump($upperParts, count($upperParts) - 1), '<'));
        }

        foreach (preg_split('/\s*,\s*|\s+/', $group) ?: [] as $atom) {
            if ($atom !== '' && ! self::matchesAtom($version, $atom)) {
                return false;
            }
        }

        return true;
    }

    private static function matchesAtom(string $version, string $atom): bool
    {
        $atom = trim(explode('@', $atom)[0]);

        if ($atom === '' || $atom === '*') {
            return true;
        }

        if (preg_match('/^(>=|<=|>|<|!=|==|=)\s*(.+)$/', $atom, $m)) {
            $target = self::normalize($m[2]);
            $op = $m[1] === '=' ? '==' : $m[1];

            return $target !== null && version_compare($version, $target, $op);
        }

        $base = ltrim($atom, '^~');
        $parts = explode('.', rtrim(ltrim($base, 'vV'), '.*'));
        $lower = self::normalize(implode('.', $parts));

        if ($lower === null) {
            return false;
        }

        if (str_starts_with($atom, '^')) {
            // ^1.2.3 → <2.0.0 ; ^0.3 → <0.4.0 ; ^0.0.3 → <0.0.4
            $nums = array_map('intval', explode('.', $lower));
            $idx = $nums[0] > 0 ? 0 : ($nums[1] > 0 || count($parts) < 3 ? 1 : 2);

            return version_compare($version, $lower, '>=') && version_compare($version, self::bump($nums, $idx), '<');
        }

        if (str_starts_with($atom, '~')) {
            // ~1.2 → <2.0 ; ~1.2.3 → <1.3.0
            $idx = max(0, count($parts) - 2);

            return version_compare($version, $lower, '>=') && version_compare($version, self::bump($parts, $idx), '<');
        }

        if (str_contains($atom, '*')) {
            // 8.* → >=8.0 <9.0 ; 8.2.* → >=8.2 <8.3
            $idx = count($parts) - 1;

            return version_compare($version, $lower, '>=') && version_compare($version, self::bump($parts, $idx), '<');
        }

        return version_compare($version, $lower, '==');
    }

    /**
     * Increment part $idx and zero everything after it: ([1,2,3], 0) → "2.0.0".
     *
     * @param  list<int|string>  $parts
     */
    private static function bump(array $parts, int $idx): string
    {
        $parts = array_map('intval', array_pad($parts, 3, 0));
        $parts[$idx]++;

        for ($i = $idx + 1; $i < 3; $i++) {
            $parts[$i] = 0;
        }

        return implode('.', array_slice($parts, 0, 3));
    }
}
