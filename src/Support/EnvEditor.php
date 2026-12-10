<?php

namespace Larafire\Support;

final class EnvEditor
{
    public function set(string $key, string $value, ?string $envPath = null): bool
    {
        $envPath ??= base_path('.env');

        if (! is_file($envPath) || ! is_writable($envPath)) {
            return false;
        }

        $contents = file_get_contents($envPath);

        if ($contents === false) {
            return false;
        }

        $line = $key.'='.$this->formatValue($value);
        $pattern = '/^'.preg_quote($key, '/').'=.*/m';

        if (preg_match($pattern, $contents) === 1) {
            $contents = preg_replace($pattern, $line, $contents, 1) ?? $contents;
        } else {
            $contents = rtrim($contents, "\r\n").PHP_EOL.PHP_EOL.$line.PHP_EOL;
        }

        return file_put_contents($envPath, $contents) !== false;
    }

    /**
     * @param  list<string>  $keys
     */
    public function remove(array $keys, ?string $envPath = null): bool
    {
        $envPath ??= base_path('.env');

        if (! is_file($envPath) || ! is_writable($envPath) || $keys === []) {
            return false;
        }

        $contents = file_get_contents($envPath);

        if ($contents === false) {
            return false;
        }

        foreach ($keys as $key) {
            $contents = preg_replace('/^'.preg_quote($key, '/').'=.*\R?/m', '', $contents) ?? $contents;
        }

        $contents = preg_replace("/\n{3,}/", "\n\n", $contents) ?? $contents;

        return file_put_contents($envPath, rtrim($contents).PHP_EOL) !== false;
    }

    private function formatValue(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/\s|#|"|\'/', $value) === 1) {
            return '"'.str_replace('"', '\\"', $value).'"';
        }

        return $value;
    }
}
