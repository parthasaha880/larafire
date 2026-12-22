<?php

namespace Larafire\Services\Crs;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Where Core Rule Set files come from: uploaded .conf / .data files, a .zip or .tar.gz of a CRS
 * release, or the latest release downloaded from GitHub. Archives are read in a temporary file
 * and only their rule and data files are kept; nothing from them is ever executed or extracted.
 */
final class CrsSource
{
    public const RELEASES = 'https://api.github.com/repos/coreruleset/coreruleset/releases/latest';

    /** Largest archive or file read (bytes). */
    private const MAX_BYTES = 20 * 1024 * 1024;

    /** Largest single rule or data file (bytes). */
    private const MAX_FILE = 4 * 1024 * 1024;

    /**
     * @param  list<UploadedFile>  $uploads
     * @return array<string, string> path → contents
     */
    public function fromUploads(array $uploads): array
    {
        $files = [];

        foreach ($uploads as $upload) {
            if (! $upload instanceof UploadedFile || ! $upload->isValid()) {
                continue;
            }

            $name = strtolower($upload->getClientOriginalName());

            if (preg_match('/\.(zip|tar\.gz|tgz)$/', $name) === 1) {
                $files += $this->fromArchive((string) $upload->getRealPath(), str_ends_with($name, '.zip') ? 'zip' : 'tgz');
            } elseif (preg_match('/\.(conf|data)$/', $name) === 1 && $upload->getSize() <= self::MAX_FILE) {
                $files[basename($upload->getClientOriginalName())] = (string) file_get_contents((string) $upload->getRealPath());
            }
        }

        return $files;
    }

    /**
     * The newest CRS release from GitHub.
     *
     * @return array{version: string, files: array<string, string>}
     */
    public function latest(?string $knownVersion = null): array
    {
        $release = $this->latestRelease();

        if ($knownVersion !== null && $release['version'] === $knownVersion) {
            return ['version' => $release['version'], 'files' => []];
        }

        $response = Http::timeout(60)->withOptions(['stream' => false])->get($release['url']);

        if (! $response->successful() || strlen($response->body()) > self::MAX_BYTES) {
            throw new RuntimeException('The Core Rule Set download failed (HTTP '.$response->status().').');
        }

        $temp = tempnam(sys_get_temp_dir(), 'lfcrs');
        if ($temp === false) {
            throw new RuntimeException('No temporary file for the download.');
        }

        try {
            file_put_contents($temp, $response->body());

            return ['version' => $release['version'], 'files' => $this->fromArchive($temp, $release['type'])];
        } finally {
            @unlink($temp);
        }
    }

    /**
     * The newest release's version and archive URL (the small "minimal" package when there is one).
     *
     * @return array{version: string, url: string, type: string}
     */
    public function latestRelease(): array
    {
        $response = Http::timeout(20)->acceptJson()->withHeaders(['User-Agent' => 'LaraFire-WAF'])->get(self::RELEASES);

        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('GitHub did not answer (HTTP '.$response->status().').');
        }

        $data = (array) $response->json();
        $version = ltrim((string) ($data['tag_name'] ?? ''), 'v');

        foreach ((array) ($data['assets'] ?? []) as $asset) {
            $name = (string) ($asset['name'] ?? '');
            if (str_ends_with($name, '-minimal.zip') && ! empty($asset['browser_download_url'])) {
                return ['version' => $version, 'url' => (string) $asset['browser_download_url'], 'type' => 'zip'];
            }
        }

        if (empty($data['zipball_url']) || $version === '') {
            throw new RuntimeException('GitHub sent no Core Rule Set release.');
        }

        return ['version' => $version, 'url' => (string) $data['zipball_url'], 'type' => 'zip'];
    }

    /**
     * The .conf and .data files in an archive; the version from its folder name when there is one.
     *
     * @return array<string, string>
     */
    public function fromArchive(string $path, string $type): array
    {
        if (! is_file($path) || filesize($path) > self::MAX_BYTES) {
            throw new RuntimeException('The archive is missing or too large.');
        }

        $files = [];

        if ($type === 'zip') {
            if (! class_exists(\ZipArchive::class)) {
                throw new RuntimeException('PHP\'s zip extension is needed to read .zip files.');
            }

            $zip = new \ZipArchive;
            if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('This is not a readable .zip file.');
            }

            try {
                for ($i = 0; $i < $zip->numFiles && $i < 5000; $i++) {
                    $stat = $zip->statIndex($i);
                    $name = (string) ($stat['name'] ?? '');

                    if ($this->wanted($name) && (int) ($stat['size'] ?? 0) <= self::MAX_FILE) {
                        $files[$name] = (string) $zip->getFromIndex($i);
                    }
                }
            } finally {
                $zip->close();
            }

            return $files;
        }

        try {
            $phar = new \PharData($path);

            foreach (new \RecursiveIteratorIterator($phar) as $file) {
                $name = str_replace('\\', '/', (string) $file->getPathname());
                $name = (string) preg_replace('~^phar://.+?\.(tar\.gz|tgz|tar)/~i', '', $name);

                if ($this->wanted($name) && $file->getSize() <= self::MAX_FILE) {
                    $files[$name] = (string) file_get_contents($file->getPathname());
                }
            }
        } catch (\Throwable $e) {
            throw new RuntimeException('This is not a readable .tar.gz file.', 0, $e);
        }

        return $files;
    }

    /**
     * The version a set of paths names ("coreruleset-4.32.0/rules/…"), or ''.
     *
     * @param  array<string, string>  $files
     */
    public static function versionOf(array $files): string
    {
        foreach (array_keys($files) as $path) {
            if (preg_match('~(?:^|/)coreruleset-v?(\d+\.\d+(?:\.\d+)?)~i', $path, $m) === 1) {
                return $m[1];
            }
        }

        foreach ($files as $contents) {
            if (preg_match("~ver:'OWASP_CRS/(\\d+\\.\\d+(?:\\.\\d+)?)'~", $contents, $m) === 1) {
                return $m[1];
            }
        }

        return '';
    }

    private function wanted(string $name): bool
    {
        return ! str_contains($name, '..') && preg_match('~\.(conf|data)$~i', $name) === 1;
    }
}
