<?php

namespace Larafire\Support;

use Larafire\Enums\RuntimeFlavor;

final class RuntimeDetector
{
    public function resolve(?RuntimeFlavor $preferred = null): RuntimeFlavor
    {
        $preferred ??= RuntimeFlavor::tryFrom((string) config('firewall.runtime.flavor', 'auto'))
            ?? RuntimeFlavor::Auto;

        if ($preferred !== RuntimeFlavor::Auto) {
            return $preferred;
        }

        if ($this->binaryExists('rust')) {
            return RuntimeFlavor::Rust;
        }

        if ($this->binaryExists('go')) {
            return RuntimeFlavor::Go;
        }

        return RuntimeFlavor::Laravel;
    }

    public function binaryExists(string $engine): bool
    {
        $path = $this->binaryPath($engine);

        if ($path === null || $path === '') {
            return false;
        }

        if (is_file($path) && is_executable($path)) {
            return true;
        }

        // Windows: allow .exe without executable bit.
        if (is_file($path) && (str_ends_with(strtolower($path), '.exe') || DIRECTORY_SEPARATOR === '\\')) {
            return true;
        }

        return false;
    }

    public function binaryPath(string $engine): ?string
    {
        $engine = strtolower($engine);

        $configured = (string) config("firewall.runtime.binaries.{$engine}", '');

        if ($configured !== '') {
            return $this->expandPath($configured);
        }

        $candidates = match ($engine) {
            'go' => [
                base_path('bin/larafire-go'),
                base_path('bin/larafire-go.exe'),
                base_path('vendor/bin/larafire-go'),
            ],
            'rust' => [
                base_path('bin/larafire-rust'),
                base_path('bin/larafire-rust.exe'),
                base_path('vendor/bin/larafire-rust'),
            ],
            default => [],
        };

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function expandPath(string $path): string
    {
        if (str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1) {
            return $path;
        }

        return base_path($path);
    }
}
