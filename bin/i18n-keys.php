<?php

/**
 * Collects every larafire_t('...') text used by the package and checks the
 * translation files in lang/translations/.
 *
 *   php bin/i18n-keys.php            summary: keys found, missing/unused per language
 *   php bin/i18n-keys.php --dump     print all keys as a JSON object (English => English)
 *   php bin/i18n-keys.php --missing=bn   print the keys bn.json does not translate yet
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$dirs = [$root.'/src', $root.'/resources/views'];
$keys = [];

$pattern = '/larafire_t\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")/s';

foreach ($dirs as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $code = (string) file_get_contents($file->getPathname());
        if (! preg_match_all($pattern, $code, $matches, PREG_SET_ORDER)) {
            continue;
        }
        foreach ($matches as $m) {
            if (isset($m[2]) && $m[2] !== '') {
                $key = stripcslashes($m[2]);
            } else {
                $key = strtr($m[1], ['\\\\' => '\\', "\\'" => "'"]);
            }
            if ($key !== '') {
                $keys[$key] = true;
            }
        }
    }
}

// Menu labels are translated through Languages::menuLabel().
$menu = require $root.'/lang/en/menu.php';
array_walk_recursive($menu, function ($value) use (&$keys): void {
    if (is_string($value) && $value !== '') {
        $keys[$value] = true;
    }
});

// Rule labels from config/firewall.php (translated through FirewallConfig::ruleLabel()).
$config = (string) file_get_contents($root.'/config/firewall.php');
if (preg_match("/'rule_labels' => \[(.*?)\n    \],/s", $config, $block)) {
    preg_match_all("/=> '((?:[^'\\\\]|\\\\.)*)'/", $block[1], $labels);
    foreach ($labels[1] as $label) {
        $keys[$label] = true;
    }
}

// Rule labels of the detectors added later (src/Support/RuleDefaults.php, labels()).
$defaults = (string) file_get_contents($root.'/src/Support/RuleDefaults.php');
if (preg_match('/function labels\(\).*?return \[(.*?)\];/s', $defaults, $block)) {
    preg_match_all("/=> '((?:[^'\\\\]|\\\\.)*)'/", $block[1], $labels);
    foreach ($labels[1] as $label) {
        $keys[stripslashes($label)] = true;
    }
}

// Rule descriptions, option and route names (src/Support/RuleDescriptions.php).
$descriptions = (string) file_get_contents($root.'/src/Support/RuleDescriptions.php');
preg_match_all("/=> '((?:[^'\\\\]|\\\\.)*)'/", $descriptions, $labels);
foreach ($labels[1] as $label) {
    if ($label !== '' && ! in_array($label, ['hCaptcha'], true)) {
        $keys[stripslashes($label)] = true;
    }
}

// Protection page fields: [type, label, help] and section titles (FirewallProtectionController::schema()).
$protection = (string) file_get_contents($root.'/src/Http/Controllers/FirewallProtectionController.php');
preg_match_all("/\['(?:bool|int|float|list|text|secret|routes|feeds|select:[^']*)',\s*'((?:[^'\\\\]|\\\\.)*)'(?:,\s*'((?:[^'\\\\]|\\\\.)*)')?\]/", $protection, $fields, PREG_SET_ORDER);
foreach ($fields as $field) {
    $keys[stripslashes($field[1])] = true;
    if (($field[2] ?? '') !== '') {
        $keys[stripslashes($field[2])] = true;
    }
}
preg_match_all("/'title' => '((?:[^'\\\\]|\\\\.)*)'/", $protection, $titles);
foreach ($titles[1] as $title) {
    $keys[stripslashes($title)] = true;
}

// Texts passed to larafire_t() as variables (levels, list types, modes).
foreach (['Critical', 'Blocklist', 'Allowlist', 'Disabled', 'n/a', 'Home', 'Create',
    // Field names on the log detail page.
    'Time', 'IP', 'Rule', 'Level', 'Method', 'Response', 'User', 'URL', 'User agent', 'Finding'] as $extra) {
    $keys[$extra] = true;
}

ksort($keys, SORT_STRING | SORT_FLAG_CASE);
$keys = array_keys($keys);

$args = array_slice($argv, 1);

if (in_array('--dump', $args, true)) {
    echo json_encode(array_combine($keys, $keys), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
}

foreach ($args as $arg) {
    if (str_starts_with($arg, '--missing=')) {
        $code = substr($arg, 10);
        $file = $root.'/lang/translations/'.$code.'.json';
        $have = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        $missing = array_values(array_filter($keys, fn ($k) => ! isset($have[$k])));
        echo json_encode($missing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
        exit(0);
    }
}

echo count($keys)." texts in use\n";
$status = 0;
foreach (glob($root.'/lang/translations/*.json') ?: [] as $file) {
    $data = json_decode((string) file_get_contents($file), true);
    if (! is_array($data)) {
        echo basename($file).": invalid JSON\n";
        $status = 1;
        continue;
    }
    $missing = count(array_diff($keys, array_keys($data)));
    $unused = count(array_diff(array_keys($data), $keys));
    $badPlaceholders = 0;
    foreach ($data as $en => $tr) {
        preg_match_all('/:[a-z_]+/', (string) $en, $a);
        preg_match_all('/:[a-z_]+/', (string) $tr, $b);
        sort($a[0]);
        sort($b[0]);
        if (array_unique($a[0]) != array_unique($b[0])) {
            $badPlaceholders++;
        }
    }
    printf("%-10s missing %4d  unused %4d  placeholder mismatches %d\n", basename($file), $missing, $unused, $badPlaceholders);
    if ($missing > 0 || $badPlaceholders > 0) {
        $status = 1;
    }
}
exit($status);
