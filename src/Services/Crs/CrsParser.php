<?php

namespace Larafire\Services\Crs;

use Larafire\Services\FirewallPatternValidator;
use Larafire\Support\RuleConditions;

/**
 * Reads OWASP Core Rule Set (ModSecurity SecLang) files into LaraFire custom-rule definitions.
 *
 * Only the part that maps cleanly comes over: request rules (phase 1 and 2) that block, with
 * request variables LaraFire can read (parameters, headers, cookies, body, URI, file names …) and
 * pattern operators (@rx, @pm, @pmFromFile, @streq, @contains, @beginsWith, @endsWith). Rules that
 * need ModSecurity internals (TX variables, macros, counters, libinjection, numeric checks, negated
 * operators, response bodies) are skipped and counted, so the result never pretends to be more than
 * it is. Each rule keeps its CRS id, message, severity, paranoia level and tags.
 */
final class CrsParser
{
    /** CRS severity → [LaraFire severity, anomaly points] (CRS's own default scores). */
    private const SEVERITY = [
        'CRITICAL' => ['high', 5], 'EMERGENCY' => ['high', 5], 'ALERT' => ['high', 5],
        'ERROR' => ['high', 4], 'WARNING' => ['medium', 3], 'NOTICE' => ['low', 2],
    ];

    /** ModSecurity transformation → LaraFire transform (null: has no effect on matching here). */
    private const TRANSFORMS = [
        'urldecode' => 'url_decode', 'urldecodeuni' => 'url_decode',
        'htmlentitydecode' => 'html_decode', 'lowercase' => 'lowercase',
        'removenulls' => 'remove_nulls', 'compresswhitespace' => 'compress_whitespace',
        'removewhitespace' => 'remove_whitespace', 'cmdline' => 'cmd_line',
        'normalizepath' => 'normalize_path', 'normalisepath' => 'normalize_path',
        'normalizepathwin' => 'normalize_path', 'normalisepathwin' => 'normalize_path',
        'replacecomments' => 'replace_comments', 'removecomments' => 'replace_comments',
        'removecommentschar' => 'replace_comments', 'base64decode' => 'base64_decode',
        'base64decodeext' => 'base64_decode', 'trim' => 'trim', 'trimleft' => 'trim', 'trimright' => 'trim',
        'utf8tounicode' => null, 'jsdecode' => null, 'cssdecode' => null, 'escapeseqdecode' => null,
        'hexdecode' => null, 'sqlhexdecode' => null, 'replacenulls' => 'remove_nulls',
    ];

    /** Transformations that change what the value is (a length, a hash): such rules are skipped. */
    private const OPAQUE = ['length', 'md5', 'sha1', 'hexencode', 'urlencode', 'base64encode', 'none_'];

    /** Request headers with a field of their own. */
    private const HEADER_FIELDS = ['user-agent' => 'user_agent', 'referer' => 'referer', 'host' => 'host'];

    /** Files never imported: setup, exclusions, scoring and response rules. */
    private const SKIP_FILES = '/(^|\/)(crs-setup|plugins\/|REQUEST-90[0-9]-|REQUEST-949-|RESPONSE-|REQUEST-999-)/i';

    /** @var array<string, int> why rules were skipped */
    private array $skipped = [];

    /** @var array<string, list<string>> data files: name → entries */
    private array $data = [];

    /**
     * @param  array<string, string>  $files  path → contents (.conf rule files and .data lists)
     * @return array{rules: list<array<string, mixed>>, skipped: array<string, int>, files: int}
     */
    public function parse(array $files): array
    {
        $this->skipped = [];
        $this->data = [];

        foreach ($files as $path => $contents) {
            if (str_ends_with(strtolower($path), '.data')) {
                $this->data[strtolower(basename($path))] = $this->dataList($contents);
            }
        }

        $rules = [];
        $count = 0;
        ksort($files, SORT_NATURAL);

        foreach ($files as $path => $contents) {
            if (! str_ends_with(strtolower($path), '.conf') || preg_match(self::SKIP_FILES, $path) === 1) {
                continue;
            }

            $count++;
            foreach ($this->parseFile($contents) as $rule) {
                $rules[$rule['source_id']] = $rule;
            }
        }

        ksort($this->skipped);

        return ['rules' => array_values($rules), 'skipped' => $this->skipped, 'files' => $count];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseFile(string $contents): array
    {
        $rules = [];
        $paranoia = 1;
        $chain = null;

        foreach ($this->directives($contents) as $tokens) {
            if (strcasecmp($tokens[0], 'SecRule') !== 0 || count($tokens) < 3) {
                continue;
            }

            [$variables, $operator] = [$tokens[1], $tokens[2]];
            $actions = $this->actions($tokens[3] ?? '');

            // Paranoia markers: "SecRule TX:DETECTION_PARANOIA_LEVEL "@lt 2" … skipAfter" opens level 2.
            if (preg_match('/^TX:(DETECTION_)?PARANOIA_LEVEL$/i', $variables) === 1
                && preg_match('/^@lt\s+(\d)$/i', trim($operator), $m) === 1) {
                $paranoia = max(1, min(4, (int) $m[1]));

                continue;
            }

            if ($chain !== null) {
                // A chained link: its condition joins the rule above (all must match).
                $link = $this->items($variables, $operator, $actions);
                if ($link === null || count($link) !== 1 || $chain['broken']) {
                    $chain['broken'] = true;
                    $chain['reason'] = $chain['reason'] ?? ($link === null ? $this->lastReason : 'chain with several variables');
                } else {
                    $chain['items'][] = $link[0] + ['_link' => true];
                }

                if (! isset($actions['chain'])) {
                    $this->finish($chain, $rules);
                    $chain = null;
                }

                continue;
            }

            $rule = $this->rule($variables, $operator, $actions, $paranoia);

            if ($rule === null) {
                continue;
            }

            if (isset($actions['chain'])) {
                $rule['broken'] = $rule['broken'] || count($rule['items']) !== 1;
                if ($rule['broken'] && ! isset($rule['reason'])) {
                    $rule['reason'] = 'chain with several variables';
                }
                $chain = $rule;

                continue;
            }

            $this->finish($rule, $rules);
        }

        if ($chain !== null) {
            $this->finish($chain, $rules);
        }

        return $rules;
    }

    private string $lastReason = '';

    /**
     * The start of a rule, or null when it is not a detection rule at all (markers, setup).
     *
     * @param  array<string, list<string>>  $actions
     * @return array<string, mixed>|null
     */
    private function rule(string $variables, string $operator, array $actions, int $paranoia): ?array
    {
        $id = (int) ($actions['id'][0] ?? 0);
        $disruptive = isset($actions['block']) || isset($actions['deny']) || isset($actions['drop']);

        if ($id <= 0 || ! $disruptive) {
            return null; // markers, initialisation and scoring helpers: not detections
        }

        $phase = strtolower((string) ($actions['phase'][0] ?? '2'));
        $tags = array_values(array_unique($actions['tag'] ?? []));

        foreach ($tags as $tag) {
            if (preg_match('~^paranoia-level/(\d)$~', $tag, $m) === 1) {
                $paranoia = max(1, min(4, (int) $m[1]));
            }
        }

        $severity = strtoupper((string) ($actions['severity'][0] ?? 'CRITICAL'));
        [$level, $score] = self::SEVERITY[$severity] ?? ['medium', 3];
        $items = $this->items($variables, $operator, $actions);

        $rule = [
            'source_id' => (string) $id,
            'name' => mb_substr('CRS '.$id.': '.$this->macroFree((string) ($actions['msg'][0] ?? 'rule '.$id)), 0, 255),
            'severity' => $level,
            'score' => $score,
            'paranoia' => $paranoia,
            'tags' => array_slice(array_values(array_filter($tags, static fn (string $t): bool => ! str_starts_with($t, 'OWASP_CRS') || $t === 'OWASP_CRS')), 0, 12),
            'version' => (string) ($actions['ver'][0] ?? ''),
            'items' => $items ?? [],
            'match' => 'any',
            'broken' => $items === null,
        ];

        if ($items === null) {
            $rule['reason'] = $this->lastReason;
        } elseif (! in_array($phase, ['1', '2', 'request'], true)) {
            $rule['broken'] = true;
            $rule['reason'] = 'not a request rule';
        }

        return $rule;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  list<array<string, mixed>>  $rules
     */
    private function finish(array $rule, array &$rules): void
    {
        $items = $rule['items'];

        if (! $rule['broken'] && count($items) > 20) {
            $rule['broken'] = true;
            $rule['reason'] = 'too many variables';
        }

        if ($rule['broken']) {
            $reason = (string) ($rule['reason'] ?? 'not supported');
            $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + 1;

            return;
        }

        // A rule's own variables are alternatives ("any"); a chain joins single conditions ("all").
        $match = ($items[1]['_link'] ?? false) ? 'all' : 'any';
        $items = array_map(static function (array $item): array {
            unset($item['_link']);

            return $item;
        }, $items);

        $conditions = RuleConditions::normalize(['match' => $match, 'items' => $items]);

        if (count($conditions['items']) !== count($items) || RuleConditions::errors($conditions) !== []) {
            $this->skipped['not valid here'] = ($this->skipped['not valid here'] ?? 0) + 1;

            return;
        }

        unset($rule['items'], $rule['match'], $rule['broken'], $rule['reason']);
        $rule['conditions'] = $conditions;
        $rules[] = $rule;
    }

    /**
     * The conditions for "VARIABLES "OPERATOR"", one per variable, or null (reason in lastReason).
     *
     * @param  array<string, list<string>>  $actions
     * @return list<array<string, mixed>>|null
     */
    private function items(string $variables, string $operator, array $actions): ?array
    {
        $operator = trim($operator);

        if (str_starts_with($operator, '!')) {
            return $this->fail('negated operator');
        }

        if (! str_starts_with($operator, '@')) {
            $operator = '@rx '.$operator;
        }

        [$name, $argument] = array_pad(preg_split('/\s+/', substr($operator, 1), 2) ?: [], 2, '');
        $name = strtolower($name);

        if (str_contains($argument, '%{')) {
            return $this->fail('uses ModSecurity variables');
        }

        $match = match ($name) {
            'rx' => ['regex', $this->delimit($argument)],
            'pm' => ['regex', $this->phraseRegex(preg_split('/\s+/', trim($argument)) ?: [])],
            'pmfromfile', 'pmf' => ['regex', $this->fromFiles($argument)],
            'streq' => ['equals', $argument],
            'contains' => ['contains', $argument],
            'beginswith' => ['starts_with', $argument],
            'endswith' => ['ends_with', $argument],
            'within' => ['in', implode(',', preg_split('/\s+/', trim($argument)) ?: [])],
            default => null,
        };

        if ($match === null) {
            return $this->fail('operator @'.$name);
        }

        if ($match[1] === null || $match[1] === '') {
            return $this->fail($name === 'pmfromfile' || $name === 'pmf' ? 'data file missing' : 'pattern not usable');
        }

        if ($match[0] === 'regex' && strlen($match[1]) > RuleConditions::MAX_REGEX) {
            return $this->fail('pattern too long');
        }

        $transform = $this->transforms($actions['t'] ?? []);

        if ($transform === null) {
            return $this->fail('transformation not supported');
        }

        $items = [];
        foreach ($this->splitVariables($variables) as $variable) {
            if (str_starts_with($variable, '!')) {
                continue; // exclusions (e.g. !REQUEST_COOKIES:/__utm/): the rule checks a little more
            }

            $field = $this->field($variable);

            if ($field === false) {
                return $this->fail('variable '.strtoupper(explode(':', $variable)[0]));
            }

            if ($field === null) {
                continue; // a variable with nothing to read here (e.g. XML on a non-XML request)
            }

            $item = ['field' => $field[0], 'key' => $field[1], 'operator' => $match[0], 'value' => $match[1]];
            if ($transform !== []) {
                $item['transform'] = $transform;
            }
            $items[] = $item;
        }

        if ($items === []) {
            return $this->fail('no variable to check');
        }

        // Identical conditions (ARGS and ARGS_GET both → args) count once.
        return array_values(array_map('unserialize', array_unique(array_map('serialize', $items))));
    }

    /**
     * [field, key] for a ModSecurity variable; null: nothing to check; false: not supported.
     *
     * @return array{0: string, 1: ?string}|false|null
     */
    private function field(string $variable): array|false|null
    {
        [$collection, $key] = array_pad(explode(':', $variable, 2), 2, null);
        $collection = strtoupper(trim($collection));
        $key = $key !== null ? trim($key, " '\"") : null;

        if ($collection === 'XML') {
            return null; // XML bodies: LaraFire reads the raw body through REQUEST_BODY instead
        }

        if ($key !== null && (str_starts_with($key, '/') || str_starts_with($collection, '&'))) {
            return false; // regex keys and counters
        }

        if (str_starts_with($collection, '&')) {
            return false;
        }

        if ($key !== null && $key !== '') {
            return match ($collection) {
                'ARGS', 'ARGS_GET', 'ARGS_POST' => ['param', $key],
                'REQUEST_HEADERS' => isset(self::HEADER_FIELDS[strtolower($key)]) ? [self::HEADER_FIELDS[strtolower($key)], null] : ['header', $key],
                'REQUEST_COOKIES' => ['cookie', $key],
                'XML' => null,
                default => false,
            };
        }

        return match ($collection) {
            'ARGS', 'ARGS_GET', 'ARGS_POST' => ['args', null],
            'ARGS_NAMES', 'ARGS_GET_NAMES', 'ARGS_POST_NAMES' => ['args_names', null],
            'REQUEST_HEADERS' => ['headers', null],
            'REQUEST_HEADERS_NAMES' => ['header_names', null],
            'REQUEST_COOKIES' => ['cookies', null],
            'REQUEST_COOKIES_NAMES' => ['cookie_names', null],
            'REQUEST_URI', 'REQUEST_URI_RAW', 'REQUEST_LINE' => ['uri', null],
            'REQUEST_FILENAME', 'REQUEST_BASENAME' => ['filename', null],
            'QUERY_STRING' => ['query', null],
            'REQUEST_METHOD' => ['method', null],
            'REQUEST_BODY' => ['body', null],
            'FILES', 'FILES_NAMES' => ['files', null],
            'XML' => null,
            default => false,
        };
    }

    /**
     * @param  list<string>  $steps
     * @return list<string>|null
     */
    private function transforms(array $steps): ?array
    {
        $out = [];

        foreach ($steps as $step) {
            $step = strtolower(trim($step));

            if ($step === 'none') {
                $out = [];

                continue;
            }

            if (in_array($step, self::OPAQUE, true)) {
                return null;
            }

            $mapped = self::TRANSFORMS[$step] ?? null;
            if ($mapped !== null && ! in_array($mapped, $out, true)) {
                $out[] = $mapped;
            }
        }

        return $out;
    }

    /**
     * A PCRE ModSecurity pattern as a PHP regex: wrapped in a delimiter it does not contain, with
     * ModSecurity's own flags (dot matches newlines, $ only at the very end).
     */
    private function delimit(string $pattern): ?string
    {
        if ($pattern === '') {
            return null;
        }

        foreach (['~', '#', '%', '@', '!', '`', ';', '|', ',', "\x01"] as $delimiter) {
            if (! str_contains($pattern, $delimiter)) {
                $regex = $delimiter.$pattern.$delimiter.'sD';

                return app(FirewallPatternValidator::class)->isValidRegex($regex) ? $regex : null;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $phrases
     */
    private function phraseRegex(array $phrases): ?string
    {
        $phrases = array_values(array_unique(array_filter(array_map('trim', $phrases), static fn (string $p): bool => $p !== '')));

        if ($phrases === []) {
            return null;
        }

        // Longest first, so the alternation never stops at a shorter prefix.
        usort($phrases, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return '~(?:'.implode('|', array_map(static fn (string $p): string => preg_quote($p, '~'), $phrases)).')~i';
    }

    private function fromFiles(string $argument): ?string
    {
        $phrases = [];

        foreach (preg_split('/\s+/', trim($argument)) ?: [] as $file) {
            $list = $this->data[strtolower(basename($file))] ?? null;

            if ($list === null) {
                return null;
            }

            array_push($phrases, ...$list);
        }

        return $this->phraseRegex($phrases);
    }

    /**
     * @return list<string>
     */
    private function dataList(string $contents): array
    {
        $out = [];

        foreach (preg_split('/\R/', $contents) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && ! str_starts_with($line, '#')) {
                $out[] = $line;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function splitVariables(string $variables): array
    {
        // "|" separates variables, except inside a /regex/ key.
        $out = [];
        $current = '';
        $inRegex = false;

        for ($i = 0, $n = strlen($variables); $i < $n; $i++) {
            $c = $variables[$i];

            if ($c === '/' && ($i === 0 || $variables[$i - 1] !== '\\') && ($inRegex || ($i > 0 && $variables[$i - 1] === ':'))) {
                $inRegex = ! $inRegex;
            }

            if ($c === '|' && ! $inRegex) {
                $out[] = trim($current);
                $current = '';

                continue;
            }

            $current .= $c;
        }

        $out[] = trim($current);

        return array_values(array_filter($out, static fn (string $v): bool => $v !== ''));
    }

    /**
     * Directives as token lists, with comments dropped and "\" line continuations joined.
     *
     * @return list<list<string>>
     */
    private function directives(string $contents): array
    {
        $out = [];
        $buffer = '';

        foreach (preg_split('/\R/', $contents) ?: [] as $line) {
            $trimmed = trim($line);

            if ($buffer === '' && ($trimmed === '' || str_starts_with($trimmed, '#'))) {
                continue;
            }

            if (str_ends_with($trimmed, '\\')) {
                $buffer .= substr($trimmed, 0, -1).' ';

                continue;
            }

            $buffer .= $trimmed;
            $tokens = $this->tokens($buffer);
            $buffer = '';

            if ($tokens !== []) {
                $out[] = $tokens;
            }
        }

        return $out;
    }

    /**
     * Whitespace-separated tokens; double-quoted tokens may hold spaces and \" escapes.
     *
     * @return list<string>
     */
    private function tokens(string $line): array
    {
        $tokens = [];
        $i = 0;
        $n = strlen($line);

        while ($i < $n) {
            while ($i < $n && ctype_space($line[$i])) {
                $i++;
            }

            if ($i >= $n) {
                break;
            }

            if ($line[$i] === '"') {
                $i++;
                $token = '';

                while ($i < $n && $line[$i] !== '"') {
                    if ($line[$i] === '\\' && $i + 1 < $n && $line[$i + 1] === '"') {
                        $token .= '"';
                        $i += 2;

                        continue;
                    }

                    $token .= $line[$i++];
                }

                $i++; // closing quote
                $tokens[] = $token;

                continue;
            }

            $start = $i;
            while ($i < $n && ! ctype_space($line[$i])) {
                $i++;
            }
            $tokens[] = substr($line, $start, $i - $start);
        }

        return $tokens;
    }

    /**
     * "id:1,phase:2,t:none,t:lowercase,msg:'…'" → ['id' => ['1'], 't' => ['none', 'lowercase'], …].
     *
     * @return array<string, list<string>>
     */
    private function actions(string $actions): array
    {
        $out = [];
        $current = '';
        $quoted = false;

        for ($i = 0, $n = strlen($actions); $i <= $n; $i++) {
            $c = $i < $n ? $actions[$i] : ',';

            if ($c === "'" && ($i === 0 || $actions[$i - 1] !== '\\')) {
                $quoted = ! $quoted;
                $current .= $c;

                continue;
            }

            if ($c === ',' && ! $quoted) {
                $current = trim($current);
                if ($current !== '') {
                    [$key, $value] = array_pad(explode(':', $current, 2), 2, '');
                    $value = trim($value);
                    if (strlen($value) >= 2 && $value[0] === "'" && str_ends_with($value, "'")) {
                        $value = str_replace("\\'", "'", substr($value, 1, -1));
                    }
                    $out[strtolower(trim($key))][] = $value;
                }
                $current = '';

                continue;
            }

            $current .= $c;
        }

        return $out;
    }

    private function macroFree(string $text): string
    {
        return trim((string) preg_replace('/\s*%\{[^}]*\}/', '', $text));
    }

    private function fail(string $reason): ?array
    {
        $this->lastReason = $reason;

        return null;
    }
}
