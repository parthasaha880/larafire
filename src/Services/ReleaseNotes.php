<?php

namespace Larafire\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Larafire\Support\LarafireVersion;
use Throwable;

/**
 * "What's new" between the installed version and the latest release, for the release notes modal.
 *
 * Sources, best first:
 *   1. CHANGELOG.md at the new release's tag: the "## [1.2.3] - date" sections newer than the installed version;
 *   2. GitHub Releases published for those tags;
 *   3. the commit messages between the two tags.
 * Cached per version pair; GitHub is only asked when the modal is opened.
 */
final class ReleaseNotes
{
    private const CACHE_HOURS = 12;

    /**
     * @return array{from: string, to: string, source: ?string, entries: list<array{version: string, date: ?string, html: string}>,
     *               url: ?string, error: ?string}
     */
    public function between(string $from, string $to, ?string $repository = null): array
    {
        $from = ltrim($from, 'v');
        $to = ltrim($to, 'v');
        $repository = rtrim($repository ?: 'https://github.com/parthasaha880/larafire', '/');
        $repo = preg_match('#github\.com[/:]([\w.-]+)/([\w.-]+?)(?:\.git)?$#i', $repository, $m) === 1 ? $m[1].'/'.$m[2] : null;

        $result = [
            'from' => $from,
            'to' => $to,
            'source' => null,
            'entries' => [],
            'url' => $repo ? "https://github.com/{$repo}/compare/v{$from}...v{$to}" : null,
            'error' => null,
        ];

        if ($repo === null || version_compare($to, $from, '<=')) {
            return $result;
        }

        $key = 'larafire.release_notes.'.md5($repo.'|'.$from.'|'.$to);

        if (is_array($cached = Cache::get($key))) {
            return $cached;
        }

        foreach (['changelog' => 'fromChangelog', 'releases' => 'fromReleases', 'commits' => 'fromCommits'] as $source => $method) {
            try {
                $entries = $this->{$method}($repo, $from, $to);
            } catch (Throwable $e) {
                $result['error'] = 'Could not load release notes: '.Str::limit($e->getMessage(), 160);

                continue;
            }

            if ($entries !== []) {
                $result = ['source' => $source, 'entries' => $entries, 'error' => null] + $result;

                break;
            }
        }

        // Found notes (or GitHub answered with none): keep them. A network error is retried next time.
        if ($result['entries'] !== [] || $result['error'] === null) {
            Cache::put($key, $result, now()->addHours(self::CACHE_HOURS));
        }

        return $result;
    }

    /**
     * @return list<array{version: string, date: ?string, html: string}>
     */
    private function fromChangelog(string $repo, string $from, string $to): array
    {
        $response = $this->http()->get("https://raw.githubusercontent.com/{$repo}/v{$to}/CHANGELOG.md");

        if ($response->status() === 404) {
            return [];
        }

        if (! $response->successful()) {
            throw new \RuntimeException('GitHub responded with HTTP '.$response->status().'.');
        }

        return self::parseChangelog($response->body(), $from, $to);
    }

    /**
     * "## [1.2.3] - 2026-12-13", "## v1.2.3 (2026-12-13)" or "## 1.2.3": one section per version.
     *
     * @return list<array{version: string, date: ?string, html: string}>
     */
    public static function parseChangelog(string $markdown, string $from, string $to): array
    {
        $parts = preg_split('/^##\s+(?=\[?v?\d)/m', str_replace("\r\n", "\n", $markdown)) ?: [];
        array_shift($parts); // the title and intro before the first version

        $entries = [];

        foreach ($parts as $part) {
            [$heading, $body] = array_pad(explode("\n", $part, 2), 2, '');

            if (preg_match('/^\[?v?(\d+\.\d+\.\d+)\]?(?:.*?(\d{4}-\d{2}-\d{2}))?/', trim($heading), $m) !== 1) {
                continue;
            }

            $version = $m[1];

            if (version_compare($version, $from, '<=') || version_compare($version, $to, '>')) {
                continue;
            }

            // Stop at a lower-level "# " heading or link references at the end of the file.
            $body = trim((string) preg_replace('/^\[[^\]]+\]:\s*\S+\s*$/m', '', $body));

            $entries[] = ['version' => $version, 'date' => $m[2] ?? null, 'html' => self::html($body)];
        }

        usort($entries, fn ($a, $b) => version_compare($b['version'], $a['version']));

        return $entries;
    }

    /**
     * @return list<array{version: string, date: ?string, html: string}>
     */
    private function fromReleases(string $repo, string $from, string $to): array
    {
        $response = $this->http()->get("https://api.github.com/repos/{$repo}/releases", ['per_page' => 50]);

        if (! $response->successful()) {
            throw new \RuntimeException('GitHub responded with HTTP '.$response->status().'.');
        }

        $entries = [];

        foreach ((array) $response->json() as $release) {
            $version = ltrim((string) ($release['tag_name'] ?? ''), 'v');
            $body = trim((string) ($release['body'] ?? ''));

            if ($body === '' || ! preg_match('/^\d+\.\d+\.\d+$/', $version) || ! empty($release['draft']) || ! empty($release['prerelease'])) {
                continue;
            }

            if (version_compare($version, $from, '>') && version_compare($version, $to, '<=')) {
                $entries[] = [
                    'version' => $version,
                    'date' => isset($release['published_at']) ? substr((string) $release['published_at'], 0, 10) : null,
                    'html' => self::html($body),
                ];
            }
        }

        usort($entries, fn ($a, $b) => version_compare($b['version'], $a['version']));

        return $entries;
    }

    /**
     * @return list<array{version: string, date: ?string, html: string}>
     */
    private function fromCommits(string $repo, string $from, string $to): array
    {
        $response = $this->http()->get("https://api.github.com/repos/{$repo}/compare/v{$from}...v{$to}");

        if (! $response->successful()) {
            throw new \RuntimeException('GitHub responded with HTTP '.$response->status().'.');
        }

        $commits = array_reverse((array) ($response->json('commits') ?? []));
        $lines = [];
        $date = null;

        foreach ($commits as $commit) {
            $message = trim(strtok((string) ($commit['commit']['message'] ?? ''), "\n") ?: '');
            $date ??= isset($commit['commit']['committer']['date']) ? substr((string) $commit['commit']['committer']['date'], 0, 10) : null;

            if ($message !== '' && ! str_starts_with($message, 'Merge ')) {
                $lines[] = '- '.$message;
            }
        }

        return $lines === [] ? [] : [['version' => $to, 'date' => $date, 'html' => self::html(implode("\n", array_unique($lines)))]];
    }

    private function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::timeout(6)
            ->withHeaders(['User-Agent' => 'LaraFire-Updater/'.LarafireVersion::current(), 'Accept' => 'application/vnd.github+json']);
    }

    /**
     * Markdown to HTML with raw HTML stripped and unsafe links removed: the notes come from the network.
     */
    private static function html(string $markdown): string
    {
        return (string) Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }
}
