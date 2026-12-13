<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$dir = $root.'/lang/translations';

$dump = (string) file_get_contents($dir.'/_en_dump.json');
$dump = preg_replace('/^\xEF\xBB\xBF/', '', $dump) ?? $dump;
$english = json_decode($dump, true);
if (! is_array($english)) {
    fwrite(STDERR, "English dump missing\n");
    exit(1);
}

$keep = [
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

$identityOk = static function (string $key) use ($keep): bool {
    if (in_array($key, $keep, true)) {
        return true;
    }

    return (bool) preg_match('/^[A-Za-z0-9 .:+@,_\/-]+$/', $key) && strlen($key) <= 24;
};

foreach (glob($dir.'/*.json') ?: [] as $file) {
    $name = basename($file);
    if (str_starts_with($name, '_')) {
        continue;
    }

    $data = json_decode((string) file_get_contents($file), true);
    if (! is_array($data)) {
        echo "$name invalid\n";
        continue;
    }

    foreach (array_keys($english) as $key) {
        if (! isset($data[$key]) || $data[$key] === '') {
            $data[$key] = $key;
        }
    }

    foreach ($data as $en => $tr) {
        $tr = (string) $tr;
        $tr = preg_replace('/(?<=\S)(:[a-z_]+)/', ' $1', $tr) ?? $tr;
        $tr = preg_replace('/(:[a-z_]+)(?=[\p{L}\p{N}])/u', '$1 ', $tr) ?? $tr;
        $tr = preg_replace('/\s{2,}/', ' ', $tr) ?? $tr;

        preg_match_all('/:[a-z_]+/', (string) $en, $a);
        preg_match_all('/:[a-z_]+/', $tr, $b);
        $left = array_values(array_unique($a[0]));
        $right = array_values(array_unique($b[0]));
        sort($left);
        sort($right);
        if ($left !== $right) {
            echo $name.' placeholder '.$en.' => '.$tr."\n";
            $tr = (string) $en;
        }

        $data[$en] = trim($tr);
    }

    ksort($data, SORT_STRING | SORT_FLAG_CASE);
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL);
    echo "repaired $name\n";
}
