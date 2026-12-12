<?php

namespace Larafire\Support;

/**
 * Removes LaraFire middleware references from bootstrap/app.php.
 *
 * Once the Composer package is gone, any `Larafire\...` class left in bootstrap/app.php makes
 * every request fail with "Target class [Larafire\Http\Middleware\Firewall] does not exist".
 * The lines are never required while the package is installed either: it attaches its
 * middleware to the configured groups itself (MiddlewareGroupAttacher).
 */
final class BootstrapAppPatcher
{
    public function __construct(private readonly ?string $file = null) {}

    public function path(): string
    {
        return $this->file ?? base_path('bootstrap'.DIRECTORY_SEPARATOR.'app.php');
    }

    public function referencesLarafire(): bool
    {
        return str_contains((string) @file_get_contents($this->path()), 'Larafire\\');
    }

    /**
     * @return array{changed: bool, backup: ?string, removed: list<string>, leftovers: list<string>}
     */
    public function removeLarafireMiddleware(?string $backupDir = null): array
    {
        return $this->removeReferences('Larafire\\', $backupDir);
    }

    /**
     * Remove imports and one-line middleware registrations of classes under $namespace
     * (e.g. 'Larafire\\' or the old module's 'Modules\\Firewall\\').
     *
     * @return array{changed: bool, backup: ?string, removed: list<string>, leftovers: list<string>}
     */
    public function removeReferences(string $namespace, ?string $backupDir = null): array
    {
        $file = $this->path();
        $original = (string) @file_get_contents($file);
        $nsRe = preg_quote($namespace, '/');

        if ($original === '' || ! str_contains($original, $namespace)) {
            return ['changed' => false, 'backup' => null, 'removed' => [], 'leftovers' => []];
        }

        $eol = str_contains($original, "\r\n") ? "\r\n" : "\n";
        $lines = preg_split('/\r\n|\n/', $original) ?: [];

        // `use Larafire\...\Foo;` or `use Larafire\...\Foo as Bar;` → names to look for in statements.
        $names = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*use\s+\\\\?('.$nsRe.'[\w\\\\]+?)(?:\s+as\s+(\w+))?\s*;\s*$/', $line, $m) === 1) {
                $names[] = $m[2] ?? substr($m[1], (int) strrpos($m[1], '\\') + 1);
            }
        }

        $classRef = '(?:\\\\?'.$nsRe.'[\w\\\\]+'.($names !== [] ? '|\b(?:'.implode('|', array_map('preg_quote', array_unique($names))).')' : '').')::class';

        $removed = [];
        $kept = [];

        foreach ($lines as $line) {
            $isImport = preg_match('/^\s*use\s+\\\\?'.$nsRe.'[\w\\\\]+(?:\s+as\s+\w+)?\s*;\s*$/', $line) === 1;
            // A whole statement on one line that only registers a LaraFire middleware:
            // $middleware->prependToGroup('web', X::class);  $middleware->append(X::class);  ->alias([... => X::class]);
            $isStatement = preg_match('/^\s*\$\w+->\w+\([^;]*'.$classRef.'[^;]*\)\s*;\s*(\/\/.*)?$/', $line) === 1;

            // One element of a multi-line array: `\Larafire\...\Firewall::class,` or `'lf' => X::class,`
            $isArrayItem = preg_match('/^\s*(?:[\'"][\w.\-]+[\'"]\s*=>\s*)?'.$classRef.'\s*,?\s*(\/\/.*)?$/', $line) === 1;

            if ($isImport || $isStatement || $isArrayItem) {
                $removed[] = trim($line);

                continue;
            }

            $kept[] = $line;
        }

        $contents = implode($eol, $kept);

        // A loop left empty by the removal, e.g. foreach (config('firewall.middleware_groups') as $group) { }
        $contents = preg_replace('/^[ \t]*foreach\s*\((?:[^()]|\([^()]*\))*\)\s*\{\s*\}[ \t]*(\r?\n)?/m', '', $contents) ?? $contents;

        $leftovers = [];
        foreach (preg_split('/\r\n|\n/', $contents) ?: [] as $number => $line) {
            if (str_contains($line, $namespace) || ($names !== [] && preg_match('/\b(?:'.implode('|', array_map('preg_quote', array_unique($names))).')::class/', $line) === 1)) {
                $leftovers[] = 'line '.($number + 1).': '.trim($line);
            }
        }

        if ($removed === []) {
            return ['changed' => false, 'backup' => null, 'removed' => [], 'leftovers' => $leftovers];
        }

        $backup = null;
        if ($backupDir !== null) {
            if (! is_dir($backupDir)) {
                @mkdir($backupDir, 0755, true);
            }
            $backup = $backupDir.DIRECTORY_SEPARATOR.'bootstrap-app.php.'.date('Ymd-His').'.bak';
            @copy($file, $backup);
        }

        // Only write a file that still parses: never leave the app unbootable.
        if (! $this->parses($contents)) {
            return ['changed' => false, 'backup' => null, 'removed' => [], 'leftovers' => array_merge($leftovers, ['(automatic edit skipped: result would not parse)'])];
        }

        file_put_contents($file, $contents);

        return ['changed' => true, 'backup' => $backup, 'removed' => $removed, 'leftovers' => $leftovers];
    }

    private function parses(string $code): bool
    {
        try {
            token_get_all($code, TOKEN_PARSE);

            return true;
        } catch (\ParseError) {
            return false;
        }
    }
}
