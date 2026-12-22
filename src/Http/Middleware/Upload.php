<?php

namespace Larafire\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * File upload protection: script and executable extensions (also hidden as shell.php.jpg),
 * server config files, names with control characters, files whose content does not match their
 * image extension, code inside images or PDFs (polyglots), scripts in SVGs, and oversized files.
 */
class Upload extends AbstractFirewallMiddleware
{
    protected string $middleware = 'upload';

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'ico', 'avif'];

    protected function attackDetected(Request $request): bool
    {
        $files = [];
        $all = $request->allFiles();
        array_walk_recursive($all, static function ($file) use (&$files): void {
            if ($file instanceof UploadedFile) {
                $files[] = $file;
            }
        });

        if ($files === []) {
            return false;
        }

        $config = $this->ruleConfig();

        foreach ($files as $file) {
            if (($reason = $this->problem($file, $config)) !== null) {
                $this->detail($request, $file->getClientOriginalName().': '.$reason);

                return true;
            }
        }

        return false;
    }

    protected function severity(): string
    {
        return 'high';
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function problem(UploadedFile $file, array $config): ?string
    {
        $name = (string) $file->getClientOriginalName();
        $lower = strtolower(trim($name));

        if (preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            return 'control character in the file name';
        }

        if (in_array($lower, array_map('strtolower', (array) ($config['blocked_names'] ?? [])), true)) {
            return 'server configuration file';
        }

        // Every dot-separated part counts: shell.php.jpg and shell.jpg.php are both scripts.
        $parts = array_slice(explode('.', rtrim($lower, '. ')), 1);
        $blocked = array_map('strtolower', (array) ($config['blocked_extensions'] ?? []));

        foreach ($parts as $part) {
            if (in_array($part, $blocked, true)) {
                return 'blocked extension .'.$part;
            }
        }

        $extension = (string) end($parts);
        $allowed = array_map('strtolower', (array) ($config['allowed_extensions'] ?? []));

        if ($allowed !== [] && ! in_array($extension, $allowed, true)) {
            return 'extension .'.$extension.' is not accepted';
        }

        $maxKb = (int) ($config['max_file_kb'] ?? 0);
        if ($maxKb > 0 && (int) $file->getSize() > $maxKb * 1024) {
            return round((int) $file->getSize() / 1024).' KB (limit '.$maxKb.' KB)';
        }

        if (! $file->isValid() || ! is_readable((string) $file->getRealPath())) {
            return null;
        }

        if (($config['check_mime'] ?? true) && in_array($extension, self::IMAGE_EXTENSIONS, true)) {
            try {
                $mime = (string) $file->getMimeType();
            } catch (\Throwable) {
                $mime = ''; // fileinfo missing or the file unreadable: the content scan below still runs
            }

            if ($mime !== '' && ! str_starts_with($mime, 'image/') && $mime !== 'application/octet-stream') {
                return 'content is '.$mime.', not an image';
            }
        }

        $head = (string) @file_get_contents((string) $file->getRealPath(), false, null, 0, 65536);

        if ($extension === 'svg' && ($config['block_svg_scripts'] ?? true)
            && preg_match('/<script\b|\bon[a-z]+\s*=|javascript:|<foreignObject\b|<iframe\b|<embed\b/i', $head) === 1) {
            return 'script inside an SVG';
        }

        if (($config['scan_content'] ?? true) && ! in_array($extension, ['txt', 'csv', 'md', 'json', 'xml', 'html', 'htm', 'log', 'svg'], true)
            && preg_match('/<\?php|<\?=|<%@|<script\b[^>]*>|\beval\s*\(\s*(?:base64_decode|gzinflate|\$_(?:GET|POST|REQUEST|COOKIE))/i', $head) === 1) {
            return 'code inside the file';
        }

        return null;
    }
}
