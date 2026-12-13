<?php

namespace Larafire\Support;

/**
 * Adds the "firewall" parent to a Foundation host's config/sidebar.php.
 *
 * Foundation 3.x keeps sidebar parents under a `groups` key and ignores anything
 * else at the top level; older Foundation releases kept them at the top level.
 * LaraFire up to v1.0.19 always wrote the top level, so on a `groups` host the
 * Firewall parent never rendered. This patcher writes to the right place and moves
 * that stale top-level entry (only LaraFire's own, unchanged) out of the way.
 */
final class SidebarConfigPatcher
{
    public const LABEL = 'Firewall';

    public const ICON = 'ph ph-shield-warning';

    public function __construct(private readonly string $file) {}

    /**
     * @return bool|string true when patched, false when already right, 'missing' when there
     *                     is no file, 'manual' when it could not be patched safely
     */
    public function ensureFirewallGroup(): bool|string
    {
        if (! is_file($this->file)) {
            return 'missing';
        }

        $original = (string) file_get_contents($this->file);
        $config = $this->evaluate();

        if (is_array($config) && is_array($config['groups'] ?? null)) {
            return $this->ensureInGroups($original, $config);
        }

        return $this->ensureAtTopLevel($original);
    }

    /**
     * Foundation 3.x: config('sidebar.groups.firewall').
     *
     * @param  array<string, mixed>  $config
     */
    private function ensureInGroups(string $contents, array $config): bool|string
    {
        $patched = $contents;

        // Earlier LaraFire versions put the parent at the top level, where Foundation never looks.
        if (isset($config['firewall']) && $this->isOurEntry($config['firewall'])) {
            $patched = $this->removeTopLevelEntry($patched);
        }

        if (! isset($config['groups']['firewall'])) {
            $inserted = $this->insertIntoGroups($patched);

            if ($inserted === null) {
                return 'manual';
            }

            $patched = $inserted;
        }

        if ($patched === $contents) {
            return false;
        }

        return $this->write($patched) ? true : 'manual';
    }

    /**
     * Older Foundation: config('sidebar.firewall').
     */
    private function ensureAtTopLevel(string $contents): bool|string
    {
        if (preg_match("/['\"]firewall['\"]\\s*=>/", $contents) === 1) {
            return false;
        }

        if (preg_match('/\R\];\s*$/', $contents) !== 1) {
            return 'manual';
        }

        $eol = $this->eol($contents);
        $snippet = "    'firewall' => [".$eol
            ."        'label' => '".self::LABEL."',".$eol
            ."        'icon' => '".self::ICON."',".$eol
            .'    ],'.$eol.$eol;

        $patched = preg_replace('/\R\];\s*$/', $eol.$snippet.'];'.$eol, $contents, 1);

        return is_string($patched) && $this->write($patched) ? true : 'manual';
    }

    /**
     * Adds the firewall line just before the `]` that closes the top-level `groups` array.
     */
    private function insertIntoGroups(string $contents): ?string
    {
        $close = $this->groupsClosingOffset($contents);

        if ($close === null) {
            return null;
        }

        $before = substr($contents, 0, $close);
        $after = substr($contents, $close);
        $trimmed = rtrim($before);
        $eol = $this->eol($contents);

        // Keep the host's indentation: the closing bracket's own indent, plus one level.
        $closingIndent = preg_match('/\R([ \t]*)$/', $before, $m) === 1 ? $m[1] : '    ';
        $itemIndent = $closingIndent.'    ';

        $separator = str_ends_with($trimmed, ',') || str_ends_with($trimmed, '[') ? '' : ',';
        $line = $itemIndent."'firewall' => ['label' => '".self::LABEL."', 'icon' => '".self::ICON."'],";

        return $trimmed.$separator.$eol.$line.$eol.$closingIndent.$after;
    }

    /**
     * Byte offset of the `]` closing `'groups' => [ ... ]` in the returned array, or null.
     */
    private function groupsClosingOffset(string $contents): ?int
    {
        try {
            $tokens = token_get_all($contents, TOKEN_PARSE);
        } catch (\ParseError) {
            return null;
        }

        $offset = 0;
        $depth = 0;
        $seenReturn = false;
        $groupsDepth = null;
        $expectGroupsArray = 0; // 1 = saw 'groups', 2 = saw =>

        foreach ($tokens as $token) {
            $text = is_array($token) ? $token[1] : $token;
            $id = is_array($token) ? $token[0] : null;
            $start = $offset;
            $offset += strlen($text);

            if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            if ($id === T_RETURN) {
                $seenReturn = true;

                continue;
            }

            if (! $seenReturn) {
                continue;
            }

            if ($text === '[' || $text === '(') {
                $depth++;

                if ($expectGroupsArray === 2 && $text === '[') {
                    $groupsDepth = $depth;
                }

                $expectGroupsArray = 0;

                continue;
            }

            if ($text === ']' || $text === ')') {
                if ($groupsDepth !== null && $depth === $groupsDepth && $text === ']') {
                    return $start;
                }

                $depth--;

                continue;
            }

            if ($depth === 1 && $id === T_CONSTANT_ENCAPSED_STRING && trim($text, '\'"') === 'groups') {
                $expectGroupsArray = 1;

                continue;
            }

            if ($expectGroupsArray === 1 && $id === T_DOUBLE_ARROW) {
                $expectGroupsArray = 2;

                continue;
            }

            $expectGroupsArray = 0;
        }

        return null;
    }

    private function removeTopLevelEntry(string $contents): string
    {
        $pattern = "/\\R[ \\t]*'firewall'\\s*=>\\s*\\[\\s*'label'\\s*=>\\s*'".self::LABEL."',\\s*"
            ."'icon'\\s*=>\\s*'".preg_quote(self::ICON, '/')."',?\\s*\\],[ \\t]*(?=\\R)/";

        $patched = preg_replace($pattern, '', $contents, 1);

        if (! is_string($patched)) {
            return $contents;
        }

        // The old snippet was followed by a blank line; don't leave two in a row before `];`.
        return preg_replace('/(\R)\R(\];\s*)$/', '$1$2', $patched) ?? $patched;
    }

    private function isOurEntry(mixed $entry): bool
    {
        return is_array($entry)
            && ($entry['label'] ?? null) === self::LABEL
            && ($entry['icon'] ?? null) === self::ICON
            && count($entry) === 2;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function evaluate(): ?array
    {
        try {
            $file = $this->file;
            $config = (static fn () => require $file)();

            return is_array($config) ? $config : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function write(string $contents): bool
    {
        try {
            token_get_all($contents, TOKEN_PARSE);
        } catch (\ParseError) {
            return false;
        }

        return file_put_contents($this->file, $contents) !== false;
    }

    private function eol(string $contents): string
    {
        return str_contains($contents, "\r\n") ? "\r\n" : "\n";
    }
}
