<?php

namespace Larafire\Support;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Rebuilds the host app's front-end assets after LaraFire changes its sidebar (Vue / React
 * starter kits), so the user does not have to run the build, or know how, themselves.
 *
 * Modern toolchains run Rust code that uses a thread pool (Rolldown in Vite 8 and Vite+,
 * Tailwind 4's engine, Lightning CSS). On a few machines (containers with a low thread limit,
 * some Windows setups) that pool cannot start and the build panics. Typing the usual fix,
 * RAYON_NUM_THREADS=1, differs per shell and fails in PowerShell and cmd. So the build runs
 * normally first, and only a Rust thread-pool failure is retried once with one thread, set on
 * the process itself, which works on every OS. A toolchain without Rust gets the plain build.
 */
final class AssetBuilder
{
    public function __construct(private readonly ?string $root = null) {}

    private function path(string $file = ''): string
    {
        return rtrim($this->root ?? base_path(), '/\\').($file === '' ? '' : DIRECTORY_SEPARATOR.$file);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function packageJson(string $file = 'package.json'): ?array
    {
        $raw = @file_get_contents($this->path($file));
        $json = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($json) ? $json : null;
    }

    public function hasBuildScript(): bool
    {
        return is_string($this->packageJson()['scripts']['build'] ?? null);
    }

    /**
     * npm, pnpm, yarn or bun: the one whose lock file the app has.
     */
    public function packageManager(): string
    {
        $manager = (string) ($this->packageJson()['packageManager'] ?? '');
        if (preg_match('/^(npm|pnpm|yarn|bun)@/', $manager, $match)) {
            return $match[1];
        }

        return match (true) {
            is_file($this->path('package-lock.json')) => 'npm',
            is_file($this->path('pnpm-lock.yaml')) => 'pnpm',
            is_file($this->path('yarn.lock')) => 'yarn',
            is_file($this->path('bun.lock')), is_file($this->path('bun.lockb')) => 'bun',
            default => 'npm',
        };
    }

    public function command(): string
    {
        return $this->packageManager() === 'yarn' ? 'yarn build' : $this->packageManager().' run build';
    }

    /**
     * Rust tools in the app's build, by name; empty when the build is plain JavaScript.
     *
     * @return list<string>
     */
    public function rustTools(): array
    {
        $package = $this->packageJson() ?? [];
        $deps = array_merge((array) ($package['dependencies'] ?? []), (array) ($package['devDependencies'] ?? []));
        $buildScript = (string) ($package['scripts']['build'] ?? '');
        $tools = [];

        $viteSpec = (string) ($deps['vite'] ?? '');
        $installedVite = (string) ($this->packageJson('node_modules/vite/package.json')['version'] ?? '');

        if (isset($deps['vite-plus']) || preg_match('/(^|[\s;&|])vp\s/', $buildScript.' ')) {
            $tools[] = 'Vite+';
        } elseif (isset($deps['rolldown']) || isset($deps['rolldown-vite']) || str_contains($viteSpec, 'rolldown')
            || version_compare($installedVite !== '' ? $installedVite : '0', '8.0.0-0', '>=')
            || ($installedVite === '' && preg_match('/^\D*(\d+)/', $viteSpec, $m) && (int) $m[1] >= 8)) {
            $tools[] = 'Rolldown (Vite 8)';
        }

        if (isset($deps['@tailwindcss/vite']) || isset($deps['@tailwindcss/postcss'])
            || is_dir($this->path('node_modules/@tailwindcss/oxide'))) {
            $tools[] = 'Tailwind CSS 4';
        }

        if (isset($deps['lightningcss']) || is_dir($this->path('node_modules/lightningcss'))) {
            $tools[] = 'Lightning CSS';
        }

        return $tools;
    }

    public function nodeAvailable(): bool
    {
        return (new ExecutableFinder)->find($this->packageManager()) !== null;
    }

    /**
     * The command a person types in their own shell to build with one thread.
     */
    public function singleThreadCommand(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return '$env:RAYON_NUM_THREADS=1; '.$this->command().'   (PowerShell)  or  set RAYON_NUM_THREADS=1 && '.$this->command().'   (cmd)';
        }

        return 'RAYON_NUM_THREADS=1 '.$this->command();
    }

    /**
     * True when the output shows Rust's thread pool failing to start, the case one thread fixes.
     */
    public static function threadPoolFailure(string $output): bool
    {
        return (bool) preg_match(
            '/rayon|thread ?pool|ThreadPoolBuildError|failed to spawn thread|Resource temporarily unavailable|os error 11\b|EAGAIN|panicked at/i',
            $output
        );
    }

    /**
     * Runs the build in the app folder. $write receives the build's output as it comes.
     *
     * @param  callable(string): void  $write
     * @return array{ok: bool, single_thread: bool, output: string}
     */
    public function build(callable $write, int $timeout = 900): array
    {
        $first = $this->runOnce($write, [], $timeout);

        if ($first['ok'] || $this->rustTools() === [] || ! self::threadPoolFailure($first['output'])) {
            return $first + ['single_thread' => false];
        }

        $write(PHP_EOL.'The Rust thread pool could not start. Building again with one thread (RAYON_NUM_THREADS=1)…'.PHP_EOL.PHP_EOL);

        return $this->runOnce($write, ['RAYON_NUM_THREADS' => '1'], $timeout) + ['single_thread' => true];
    }

    /**
     * @param  callable(string): void  $write
     * @param  array<string, string>  $env
     * @return array{ok: bool, output: string}
     */
    private function runOnce(callable $write, array $env, int $timeout): array
    {
        $output = '';

        try {
            // A shell command line, so npm.cmd / pnpm.cmd resolve on Windows like in a terminal.
            $process = Process::fromShellCommandline($this->command(), $this->path(), $env + ['FORCE_COLOR' => '0'], null, $timeout);
            $process->run(function (string $type, string $chunk) use (&$output, $write): void {
                $output .= $chunk;
                $write($chunk);
            });

            return ['ok' => $process->isSuccessful(), 'output' => $output];
        } catch (Throwable $exception) {
            $write($exception->getMessage().PHP_EOL);

            return ['ok' => false, 'output' => $output.$exception->getMessage()];
        }
    }
}
