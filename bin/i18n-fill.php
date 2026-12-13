<?php

/**
 * Fill missing LaraFire translation JSON files using Google Translate.
 *
 *   php bin/i18n-fill.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$dump = [];

// Reuse the key collector by evaluating the same sources the checker uses.
passthru('php '.escapeshellarg($root.'/bin/i18n-keys.php').' --dump', $dumpCode);
// The dump goes to stdout; capture instead.
$dumpJson = shell_exec('php '.escapeshellarg($root.'/bin/i18n-keys.php').' --dump');
$english = json_decode((string) $dumpJson, true);

if (! is_array($english)) {
    fwrite(STDERR, "Could not dump English keys\n");
    exit(1);
}

$targets = [
    'ru' => 'ru',
    'hi' => 'hi',
    'ur' => 'ur',
    'id' => 'id',
    'ko' => 'ko',
    'it' => 'it',
    'tr' => 'tr',
    'vi' => 'vi',
    'th' => 'th',
    'nl' => 'nl',
    'pl' => 'pl',
];

$keepExact = [
    '#<\s*script\b#i  or  wp-admin*',
    'admin, pos, kiosk',
    'API',
    'BD, US, GB',
    'CN, RU, KP',
    'HTML + PDF',
    'IP',
    'LaraFire',
    'Larafire WAF',
    'PDF',
    'security@example.com',
    'URL',
    'User-Agent: HTTrack Website Copier',
    'CLI:',
    'disabled | blocklist | allowlist.',
    'Regex (PCRE)',
];

function protect(string $text): array
{
    $tokens = [];
    $protected = preg_replace_callback(
        '/<\/?[a-zA-Z][^>]*>|:[a-z_]+|`[^`]+`|FIREWALL_[A-Z0-9_]+|X-Client-Channel|CF-IPCountry|\{[^}]+\}/',
        function (array $m) use (&$tokens): string {
            $tokens[] = $m[0];

            return '⟦'.(count($tokens) - 1).'⟧';
        },
        $text
    ) ?? $text;

    return [$protected, $tokens];
}

function restore(string $text, array $tokens): string
{
    foreach ($tokens as $i => $token) {
        $text = str_replace(['⟦'.$i.'⟧', '[['.$i.']]', '['.$i.']'], $token, $text);
    }

    // Translators sometimes insert spaces inside the markers.
    $text = preg_replace_callback('/⟦\s*(\d+)\s*⟧/u', function (array $m) use ($tokens): string {
        return $tokens[(int) $m[1]] ?? $m[0];
    }, $text) ?? $text;

    return $text;
}

function translateBatch(array $texts, string $tl): array
{
    $sep = "\n<|>\n";
    $query = implode($sep, $texts);
    $url = 'https://translate.googleapis.com/translate_a/single?client=gtx&sl=en&tl='.rawurlencode($tl).'&dt=t';

    $attempt = 0;
    while ($attempt < 5) {
        $attempt++;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['q' => $query]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (is_string($raw) && $status === 200) {
            $json = json_decode($raw, true);
            if (is_array($json) && isset($json[0]) && is_array($json[0])) {
                $translated = '';
                foreach ($json[0] as $part) {
                    $translated .= (string) ($part[0] ?? '');
                }
                $pieces = preg_split('/\n?<\|>\n?/', $translated) ?: [];
                if (count($pieces) === count($texts)) {
                    return array_map('trim', $pieces);
                }
            }
        }

        usleep(400000 * $attempt);
    }

    // Fallback: one string at a time.
    $out = [];
    foreach ($texts as $text) {
        $out[] = translateOne($text, $tl);
    }

    return $out;
}

function translateOne(string $text, string $tl): string
{
    $url = 'https://translate.googleapis.com/translate_a/single?client=gtx&sl=en&tl='.rawurlencode($tl).'&dt=t&q='.rawurlencode($text);
    $raw = @file_get_contents($url);
    $json = is_string($raw) ? json_decode($raw, true) : null;
    if (! is_array($json) || ! isset($json[0])) {
        return $text;
    }
    $translated = '';
    foreach ($json[0] as $part) {
        $translated .= (string) ($part[0] ?? '');
    }

    return trim($translated) !== '' ? trim($translated) : $text;
}

function placeholdersOk(string $en, string $tr): bool
{
    preg_match_all('/:[a-z_]+/', $en, $a);
    preg_match_all('/:[a-z_]+/', $tr, $b);
    $left = array_values(array_unique($a[0]));
    $right = array_values(array_unique($b[0]));
    sort($left);
    sort($right);

    return $left === $right;
}

$dir = $root.'/lang/translations';

foreach ($targets as $fileCode => $tl) {
    $path = $dir.'/'.$fileCode.'.json';
    $have = is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
    $todo = [];

    foreach (array_keys($english) as $key) {
        if (! isset($have[$key]) || $have[$key] === '') {
            $todo[] = $key;
        }
    }

    echo $fileCode.': '.count($todo)." to translate\n";

    $batchKeys = [];
    $batchTexts = [];
    $batchTokens = [];

    $flush = function () use (&$batchKeys, &$batchTexts, &$batchTokens, &$have, $tl, $fileCode): void {
        if ($batchKeys === []) {
            return;
        }
        $translated = translateBatch($batchTexts, $tl);
        foreach ($batchKeys as $i => $key) {
            $value = restore((string) ($translated[$i] ?? $key), $batchTokens[$i]);
            if ($value === '' || ! placeholdersOk($key, $value)) {
                $retry = restore(translateOne($batchTexts[$i], $tl), $batchTokens[$i]);
                $value = placeholdersOk($key, $retry) ? $retry : $key;
            }
            $have[$key] = $value;
        }
        $batchKeys = [];
        $batchTexts = [];
        $batchTokens = [];
        usleep(150000);
        echo '  '.$fileCode.' '.count($have)."\n";
    };

    foreach ($todo as $key) {
        if (in_array($key, $keepExact, true)) {
            $have[$key] = $key;
            continue;
        }
        [$protected, $tokens] = protect($key);
        $batchKeys[] = $key;
        $batchTexts[] = $protected;
        $batchTokens[] = $tokens;
        if (count($batchKeys) >= 12 || strlen(implode('', $batchTexts)) > 1400) {
            $flush();
        }
    }
    $flush();

    ksort($have, SORT_STRING | SORT_FLAG_CASE);
    file_put_contents(
        $path,
        json_encode($have, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL
    );
    echo "wrote {$path}\n";
}

// Fill missing keys on existing languages. Technical leftovers stay English;
// real UI words are translated.
$existing = [
    'zh-CN' => 'zh-CN',
    'es' => 'es',
    'ar' => 'ar',
    'fr' => 'fr',
    'pt' => 'pt',
    'de' => 'de',
    'ja' => 'ja',
    'bn' => 'bn',
];

foreach ($existing as $fileCode => $tl) {
    $path = $dir.'/'.$fileCode.'.json';
    $have = (array) json_decode((string) file_get_contents($path), true);
    $changed = false;

    foreach (array_keys($english) as $key) {
        if (isset($have[$key]) && $have[$key] !== '') {
            continue;
        }
        if (in_array($key, $keepExact, true) || preg_match('/^[A-Z0-9 +.:@,_-]+$/', $key)) {
            $have[$key] = $key;
        } else {
            [$protected, $tokens] = protect($key);
            $value = restore(translateOne($protected, $tl), $tokens);
            $have[$key] = placeholdersOk($key, $value) ? $value : $key;
            usleep(80000);
        }
        $changed = true;
    }

    if ($changed) {
        ksort($have, SORT_STRING | SORT_FLAG_CASE);
        file_put_contents(
            $path,
            json_encode($have, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL
        );
        echo "filled {$fileCode}\n";
    }
}

echo "done\n";
