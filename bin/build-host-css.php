<?php

/**
 * Builds resources/assets/css/larafire-host.css: the Bootstrap 5 grid + utility rules that
 * LaraFire's views use, scoped to `.larafire-ui` so they never touch the host's own chrome.
 *
 * Hosts such as Foundation 3.x ship a trimmed Tailwind build without Bootstrap utilities
 * (no .row, .col-md-*, .d-flex …), which collapsed LaraFire pages into one stacked column.
 * Every var(--bs-*) gets Bootstrap's default as a fallback, so a Bootstrap host keeps its
 * own theme colours and any other host still gets sensible values.
 *
 * Re-run after adding new Bootstrap utility classes to the views:
 *   npm pack bootstrap@5.3.3 && tar -xzf bootstrap-5.3.3.tgz
 *   php bin/build-host-css.php package/dist/css
 */

$dist = rtrim($argv[1] ?? '', '/\\');

if ($dist === '' || ! is_file($dist.'/bootstrap-utilities.css') || ! is_file($dist.'/bootstrap-grid.css')) {
    fwrite(STDERR, "Usage: php bin/build-host-css.php <bootstrap>/dist/css\n");
    exit(1);
}

$root = dirname(__DIR__);
$scope = '.larafire-ui';

// 1. Every word used in LaraFire's views and PHP sources: a rule is kept only if its classes appear.
$tokens = [];
$files = [];

foreach (['/resources/views', '/src'] as $dir) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.$dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (str_ends_with($file->getFilename(), '.php')) {
            $files[] = $file->getPathname();
        }
    }
}

foreach ($files as $path) {
    preg_match_all('/[a-z][a-z0-9]*(?:-[a-z0-9]+)*/i', (string) file_get_contents($path), $m);
    foreach ($m[0] as $word) {
        $tokens[strtolower($word)] = true;
    }
}

// Built at runtime by UiLayout::colClass() / gridClass(), e.g. "col-md-{$md}".
foreach (range(1, 12) as $n) {
    $tokens["col-md-{$n}"] = true;
    $tokens["col-lg-{$n}"] = true;
}
$tokens['col-12'] = $tokens['row'] = $tokens['g-3'] = true;

// 2. Bootstrap's light-theme custom properties, for var() fallbacks.
$css = file_get_contents($dist.'/bootstrap-utilities.css').file_get_contents($dist.'/bootstrap-grid.css');
$css = preg_replace('#/\*.*?\*/#s', '', $css);

$defaults = [];
if (preg_match('/:root,\s*\[data-bs-theme=light\]\s*\{(.*?)\}/s', $css, $m)) {
    preg_match_all('/(--bs-[a-z0-9-]+)\s*:\s*([^;]+);/i', $m[1], $vars, PREG_SET_ORDER);
    foreach ($vars as [, $name, $value]) {
        $defaults[$name] = trim($value);
    }
}

$withFallbacks = function (string $body) use (&$withFallbacks, $defaults): string {
    return preg_replace_callback('/var\((--bs-[a-z0-9-]+)\)/i', function (array $m) use (&$withFallbacks, $defaults): string {
        $default = $defaults[$m[1]] ?? null;

        return $default === null ? $m[0] : 'var('.$m[1].', '.$withFallbacks($default).')';
    }, $body);
};

// 3. Walk the stylesheet: keep used rules, scope their selectors, keep @media wrappers.
$keepSelector = function (string $selector) use ($tokens): bool {
    preg_match_all('/\.([a-z0-9_-]+)/i', $selector, $m);

    if ($m[1] === []) {
        return false; // element / :root selectors would leak outside LaraFire's classes
    }

    foreach ($m[1] as $class) {
        if (! isset($tokens[strtolower($class)])) {
            return false;
        }
    }

    return true;
};

// Right-to-left (Arabic, Urdu): LaraFire's wrapper gets dir="rtl". Every kept rule that sets a
// physical side (margin-left, text-align:right, …) gets a mirrored copy under that wrapper, which
// also resets the original side — the host's own LTR Bootstrap may set it too.
$rtlScope = $scope.'[dir=rtl]';
$mirror = function (string $declarations): string {
    $swap = [
        'margin-left' => 'margin-right', 'margin-right' => 'margin-left',
        'padding-left' => 'padding-right', 'padding-right' => 'padding-left',
        'left' => 'right', 'right' => 'left',
        'border-left' => 'border-right', 'border-right' => 'border-left',
        'border-left-width' => 'border-right-width', 'border-right-width' => 'border-left-width',
        'border-left-color' => 'border-right-color', 'border-right-color' => 'border-left-color',
        'border-left-style' => 'border-right-style', 'border-right-style' => 'border-left-style',
        'border-top-left-radius' => 'border-top-right-radius', 'border-top-right-radius' => 'border-top-left-radius',
        'border-bottom-left-radius' => 'border-bottom-right-radius', 'border-bottom-right-radius' => 'border-bottom-left-radius',
    ];
    $neutral = ['margin' => '0', 'padding' => '0', 'left' => 'auto', 'right' => 'auto', 'border' => '0', 'border-left' => '0', 'border-right' => '0'];

    $props = [];
    foreach (array_filter(array_map('trim', explode(';', $declarations))) as $declaration) {
        [$prop, $value] = array_map('trim', explode(':', $declaration, 2)) + [1 => ''];
        $props[strtolower($prop)] = $value;
    }

    $out = [];
    $changed = false;
    foreach ($props as $prop => $value) {
        $important = str_contains($value, '!important') ? '!important' : '';
        if (isset($swap[$prop])) {
            $out[$swap[$prop]] = $value;
            if (! isset($props[$swap[$prop]])) {
                $base = preg_replace('/-(width|color|style)$/', '', $prop);
                $reset = str_contains($prop, 'radius') ? '0' : ($neutral[$base] ?? ($neutral[explode('-', $base)[0]] ?? null));
                if ($reset !== null && ! isset($out[$prop])) {
                    $out[$prop] = $reset.$important;
                }
            }
            $changed = true;
        } elseif (in_array($prop, ['text-align', 'float'], true) && preg_match('/\b(left|right)\b/', $value)) {
            $out[$prop] = strtr($value, ['left' => 'right', 'right' => 'left']);
            $changed = true;
        }
    }

    if (! $changed) {
        return '';
    }

    return implode(';', array_map(fn ($p, $v) => $p.':'.$v, array_keys($out), $out));
};

$process = function (string $block) use (&$process, $keepSelector, $withFallbacks, $scope, $rtlScope, $mirror): string {
    $out = '';
    $i = 0;
    $length = strlen($block);

    while ($i < $length) {
        $open = strpos($block, '{', $i);
        if ($open === false) {
            break;
        }

        $prelude = trim(substr($block, $i, $open - $i));

        // Find the matching close brace.
        $depth = 1;
        $j = $open + 1;
        while ($j < $length && $depth > 0) {
            $depth += $block[$j] === '{' ? 1 : ($block[$j] === '}' ? -1 : 0);
            $j++;
        }
        $body = substr($block, $open + 1, $j - $open - 2);
        $i = $j;

        if (str_starts_with($prelude, '@media') || str_starts_with($prelude, '@supports')) {
            $inner = $process($body);
            if ($inner !== '') {
                $out .= $prelude.'{'.$inner.'}';
            }

            continue;
        }

        if (str_starts_with($prelude, '@')) {
            continue;
        }

        $selectors = array_filter(array_map('trim', explode(',', $prelude)), $keepSelector);

        if ($selectors === []) {
            continue;
        }

        $scoped = implode(',', array_map(fn (string $s): string => $scope.' '.$s, $selectors));
        $declarations = trim(preg_replace('/\s+/', ' ', $withFallbacks($body)));
        $out .= $scoped.'{'.$declarations.'}';

        if (($mirrored = $mirror($declarations)) !== '') {
            $out .= implode(',', array_map(fn (string $s): string => $rtlScope.' '.$s, $selectors)).'{'.$mirrored.'}';
        }
    }

    return $out;
};

$built = $process($css);

// 4. Helpers LaraFire's views use that are not in Bootstrap (Limitless / Tailwind names),
//    plus Bootstrap component behaviour that host component styles override.
$built .= $scope.' .fs-lg{font-size:1rem!important}'
    .$scope.' .fs-sm{font-size:.75rem!important}'
    .$scope.' .fs-xs{font-size:.625rem!important}'
    .$scope.' .min-w-0{min-width:0!important}'
    // Bootstrap badges are white on a solid bg-*; host badge styles (e.g. Foundation's) set their
    // own text colour, which left "badge bg-danger" red on red. text-* utilities still win (!important).
    .$scope.' .badge.bg-primary,'.$scope.' .badge.bg-secondary,'.$scope.' .badge.bg-success,'
    .$scope.' .badge.bg-danger,'.$scope.' .badge.bg-dark{color:#fff}'
    .$scope.' .badge.bg-warning,'.$scope.' .badge.bg-info,'.$scope.' .badge.bg-light{color:#212529}'
    // Bootstrap alerts are blocks of running text; a flex .alert (Foundation) splits them into
    // columns. .d-flex / .d-none on an alert still win (!important).
    .$scope.' .alert{display:block}'
    // Bootstrap "content" classes (from bootstrap.css, not the utilities) that hosts like
    // Foundation lack: the update steps list and its animated progress bar.
    .$scope.' .list-unstyled{padding-left:0;list-style:none}'
    .$rtlScope.' .list-unstyled{padding-right:0}'
    // RTL text flow inside LaraFire's content (tables, forms, cards follow dir automatically).
    .$rtlScope.'{direction:rtl;text-align:right}'
    .$scope.' .progress-bar-striped{background-image:linear-gradient(45deg,rgba(255,255,255,.15) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.15) 50%,rgba(255,255,255,.15) 75%,transparent 75%,transparent);background-size:1rem 1rem}'
    .'@keyframes larafire-progress-bar-stripes{0%{background-position-x:1rem}}'
    .$scope.' .progress-bar-animated{animation:1s linear infinite larafire-progress-bar-stripes}'
    .'@media (prefers-reduced-motion:reduce){'.$scope.' .progress-bar-animated{animation:none}}'
    // Tall dialogs (the update plan + progress) scroll inside the window, header and buttons stay put.
    .$scope.' .modal{overflow-x:hidden;overflow-y:auto}'
    .$scope.' .modal-dialog-scrollable{height:calc(100% - 3.5rem)}'
    .$scope.' .modal-dialog-scrollable .modal-content{max-height:100%;overflow:hidden}'
    .$scope.' .modal-dialog-scrollable .modal-body{overflow-y:auto}'
    // Foundation's filter panel (<x-search-card>) is a 12-column CSS grid whose cells default to
    // the full row: give LaraFire's columns their span there, so filters sit side by side.
    .$scope.' .grid-cols-12>.larafire-col{width:auto;max-width:none;min-width:0;grid-column:1/-1}'
    .'@media (min-width:768px){'.implode('', array_map(
        static fn (int $n): string => $scope." .grid-cols-12>.col-md-{$n}{grid-column:span {$n}/span {$n}}",
        range(1, 12)
    )).'}';

$header = "/*! LaraFire host compatibility: Bootstrap v5.3.3 grid + utilities used by LaraFire, scoped to {$scope}.\n"
    ." * Bootstrap (c) 2011-2024 The Bootstrap Authors, MIT licence. Generated by bin/build-host-css.php — do not edit. */\n";

$target = $root.'/resources/assets/css/larafire-host.css';
@mkdir(dirname($target), 0777, true);
file_put_contents($target, $header.$built."\n");

printf("Wrote %s (%s KB, %d rules)\n", $target, number_format(strlen($built) / 1024, 1), substr_count($built, '}'));
