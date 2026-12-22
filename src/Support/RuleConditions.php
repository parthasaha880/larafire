<?php

namespace Larafire\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Larafire\Services\FirewallGeoService;
use Larafire\Services\FirewallPatternValidator;
use Larafire\Services\RequestChannelResolver;
use Larafire\Support\Security\IpRangeSet;

/**
 * Conditions of a custom rule, and whether a request meets them.
 *
 * Stored as {"match": "all"|"any", "items": [{"field": "path", "key": null, "operator": "wildcard", "value": "admin/*"}]}.
 * Text comparisons ignore case. "in" / "not in" take a comma or line separated list; for IP it
 * takes addresses and ranges (203.0.113.0/24, 2001:db8::/32).
 *
 * Fields that hold several values (any parameter, any header, any cookie, their names, uploaded
 * file names) match when one value does; "does not …" operators need every value to pass. An item
 * may list "transform" steps applied to the value first (URL / HTML decoding, removing comments,
 * command-line normalisation …), as OWASP CRS rules do.
 */
final class RuleConditions
{
    /** Fields; those marked true need a key (the header, parameter or cookie name). */
    public const FIELDS = [
        'ip' => false,
        'country' => false,
        'path' => false,
        'url' => false,
        'query' => false,
        'method' => false,
        'host' => false,
        'user_agent' => false,
        'referer' => false,
        'header' => true,
        'param' => true,
        'cookie' => true,
        'route' => false,
        'channel' => false,
        'auth' => false,
        'args' => false,
        'args_names' => false,
        'headers' => false,
        'header_names' => false,
        'cookies' => false,
        'cookie_names' => false,
        'body' => false,
        'files' => false,
        'uri' => false,
        'filename' => false,
    ];

    /** Fields with several values per request. */
    private const MULTI = ['args', 'args_names', 'headers', 'header_names', 'cookies', 'cookie_names', 'files'];

    public const TRANSFORMS = [
        'url_decode', 'html_decode', 'lowercase', 'remove_nulls', 'compress_whitespace', 'remove_whitespace',
        'cmd_line', 'normalize_path', 'replace_comments', 'base64_decode', 'trim',
    ];

    /** Regex values may be long (OWASP CRS patterns); other values stay short. */
    public const MAX_REGEX = 65000;

    public const OPERATORS = [
        'equals', 'not_equals', 'contains', 'not_contains', 'starts_with', 'ends_with',
        'wildcard', 'regex', 'in', 'not_in', 'exists', 'not_exists',
    ];

    /**
     * @return array<string, string>
     */
    public static function fieldLabels(): array
    {
        return [
            'ip' => larafire_t('IP address'),
            'country' => larafire_t('Country'),
            'path' => larafire_t('Path'),
            'url' => larafire_t('Full URL'),
            'query' => larafire_t('Query string'),
            'method' => larafire_t('Method'),
            'host' => larafire_t('Host'),
            'user_agent' => larafire_t('User agent'),
            'referer' => larafire_t('Referrer'),
            'header' => larafire_t('Header'),
            'param' => larafire_t('Parameter'),
            'cookie' => larafire_t('Cookie'),
            'route' => larafire_t('Route name'),
            'channel' => larafire_t('Channel'),
            'auth' => larafire_t('Signed in'),
            'args' => larafire_t('Any parameter'),
            'args_names' => larafire_t('Parameter names'),
            'headers' => larafire_t('Any header'),
            'header_names' => larafire_t('Header names'),
            'cookies' => larafire_t('Any cookie'),
            'cookie_names' => larafire_t('Cookie names'),
            'body' => larafire_t('Request body'),
            'files' => larafire_t('Uploaded file names'),
            'uri' => larafire_t('Request URI (as sent)'),
            'filename' => larafire_t('Path (as sent)'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function operatorLabels(): array
    {
        return [
            'equals' => larafire_t('equals'),
            'not_equals' => larafire_t('does not equal'),
            'contains' => larafire_t('contains'),
            'not_contains' => larafire_t('does not contain'),
            'starts_with' => larafire_t('starts with'),
            'ends_with' => larafire_t('ends with'),
            'wildcard' => larafire_t('matches wildcard'),
            'regex' => larafire_t('matches regex'),
            'in' => larafire_t('is one of'),
            'not_in' => larafire_t('is not one of'),
            'exists' => larafire_t('is present'),
            'not_exists' => larafire_t('is missing'),
        ];
    }

    /**
     * Clean submitted conditions: known fields and operators, trimmed values, at most 20.
     *
     * @param  mixed  $conditions
     * @return array{match: string, items: list<array{field: string, key: ?string, operator: string, value: string}>}
     */
    public static function normalize(mixed $conditions): array
    {
        $conditions = is_array($conditions) ? $conditions : [];
        $items = [];

        foreach (array_values((array) ($conditions['items'] ?? [])) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $field = strtolower(trim((string) ($item['field'] ?? '')));
            $operator = strtolower(trim((string) ($item['operator'] ?? '')));

            if (! array_key_exists($field, self::FIELDS) || ! in_array($operator, self::OPERATORS, true)) {
                continue;
            }

            $key = self::FIELDS[$field] ? trim((string) ($item['key'] ?? '')) : null;

            if (self::FIELDS[$field] && $key === '') {
                continue;
            }

            $row = [
                'field' => $field,
                'key' => $key,
                'operator' => $operator,
                'value' => mb_substr(trim((string) ($item['value'] ?? '')), 0, $operator === 'regex' ? self::MAX_REGEX : 2000),
            ];

            $transform = array_values(array_intersect(array_map('strval', (array) ($item['transform'] ?? [])), self::TRANSFORMS));
            if ($transform !== []) {
                $row['transform'] = $transform;
            }

            $items[] = $row;

            if (count($items) >= 20) {
                break;
            }
        }

        return [
            'match' => ($conditions['match'] ?? 'all') === 'any' ? 'any' : 'all',
            'items' => $items,
        ];
    }

    /**
     * Problems with conditions, for the form: invalid regex, empty values, bad IP ranges.
     *
     * @param  array{match: string, items: list<array<string, mixed>>}  $conditions
     * @return list<string>
     */
    public static function errors(array $conditions): array
    {
        $errors = [];

        if ($conditions['items'] === []) {
            return [larafire_t('Add at least one condition.')];
        }

        foreach ($conditions['items'] as $i => $item) {
            $n = $i + 1;

            if (! in_array($item['operator'], ['exists', 'not_exists'], true) && $item['value'] === '' && $item['field'] !== 'auth') {
                $errors[] = larafire_t('Condition :number needs a value.', ['number' => $n]);

                continue;
            }

            if ($item['operator'] === 'regex' && self::regex($item['value']) === null) {
                $errors[] = larafire_t('Condition :number: the regular expression is not valid.', ['number' => $n]);
            }

            if ($item['field'] === 'ip' && in_array($item['operator'], ['equals', 'not_equals', 'in', 'not_in'], true)) {
                foreach (self::list($item['value']) as $entry) {
                    if (filter_var($entry, FILTER_VALIDATE_IP) === false && ! IpRangeSet::isRange($entry)) {
                        $errors[] = larafire_t('Condition :number: :value is not an IP address or range.', ['number' => $n, 'value' => $entry]);
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * One line describing the conditions (stored as the rule's pattern; shown in the table).
     *
     * @param  array{match: string, items: list<array<string, mixed>>}  $conditions
     */
    public static function summary(array $conditions): string
    {
        $parts = [];

        foreach ($conditions['items'] as $item) {
            $field = $item['field'].($item['key'] ? '['.$item['key'].']' : '');
            $parts[] = trim($field.' '.str_replace('_', ' ', $item['operator']).' '.$item['value']);
        }

        return mb_substr(implode($conditions['match'] === 'any' ? ' OR ' : ' AND ', $parts), 0, 1000);
    }

    /**
     * Whether the request meets the conditions. No conditions never match.
     *
     * @param  mixed  $conditions
     */
    public static function matches(mixed $conditions, Request $request): bool
    {
        $conditions = is_array($conditions) ? $conditions : [];
        $items = (array) ($conditions['items'] ?? []);

        if ($items === []) {
            return false;
        }

        $any = ($conditions['match'] ?? 'all') === 'any';

        foreach ($items as $item) {
            $met = is_array($item) && self::itemMatches($item, $request);

            if ($any && $met) {
                return true;
            }

            if (! $any && ! $met) {
                return false;
            }
        }

        return ! $any;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private static function itemMatches(array $item, Request $request): bool
    {
        $field = (string) ($item['field'] ?? '');
        $operator = (string) ($item['operator'] ?? '');
        $expected = (string) ($item['value'] ?? '');
        $transform = (array) ($item['transform'] ?? []);

        if (in_array($field, self::MULTI, true)) {
            $values = self::multi($field, $request, $transform);

            if ($operator === 'exists') {
                return array_filter($values, static fn (string $v): bool => $v !== '') !== [];
            }

            if ($operator === 'not_exists') {
                return array_filter($values, static fn (string $v): bool => $v !== '') === [];
            }

            if (str_starts_with($operator, 'not_')) {
                foreach ($values as $value) {
                    if (! self::compare($operator, $field, $value, $expected)) {
                        return false;
                    }
                }

                return true;
            }

            foreach ($values as $value) {
                if (self::compare($operator, $field, $value, $expected)) {
                    return true;
                }
            }

            return false;
        }

        $actual = self::value($field, (string) ($item['key'] ?? ''), $request);

        if ($actual !== null && $transform !== []) {
            $actual = self::transform($actual, $transform);
        }

        if ($field === 'auth') {
            // "Signed in equals yes / no".
            $wanted = in_array(strtolower($expected), ['', '1', 'yes', 'true', 'user', 'signed in'], true);
            $is = $actual === '1';

            return $operator === 'not_equals' ? $is !== $wanted : $is === $wanted;
        }

        if ($operator === 'exists') {
            return $actual !== null && $actual !== '';
        }

        if ($operator === 'not_exists') {
            return $actual === null || $actual === '';
        }

        return self::compare($operator, $field, (string) $actual, $expected);
    }

    private static function compare(string $operator, string $field, string $actual, string $expected): bool
    {
        if ($field === 'path') {
            $actual = trim($actual, '/');
            $expected = in_array($operator, ['regex'], true) ? $expected : trim($expected, '/');
        }

        if ($field === 'ip' && in_array($operator, ['equals', 'not_equals', 'in', 'not_in'], true)) {
            $inList = self::ipInList($actual, $operator === 'equals' || $operator === 'not_equals' ? [$expected] : self::list($expected));

            return str_starts_with($operator, 'not_') ? ! $inList : $inList;
        }

        if ($operator === 'regex') {
            $regex = self::regex($expected);

            return $regex !== null && preg_match($regex, $actual) === 1;
        }

        $a = mb_strtolower($actual);
        $e = mb_strtolower($expected);

        return match ($operator) {
            'equals' => $a === $e,
            'not_equals' => $a !== $e,
            'contains' => $e !== '' && str_contains($a, $e),
            'not_contains' => $e === '' || ! str_contains($a, $e),
            'starts_with' => $e !== '' && str_starts_with($a, $e),
            'ends_with' => $e !== '' && str_ends_with($a, $e),
            'wildcard' => Str::is($e, $a),
            'in' => in_array($a, array_map('mb_strtolower', self::list($expected)), true),
            'not_in' => ! in_array($a, array_map('mb_strtolower', self::list($expected)), true),
            default => false,
        };
    }

    /**
     * The request's value for a field; null when it is not there at all.
     */
    private static function value(string $field, string $key, Request $request): ?string
    {
        return match ($field) {
            'ip' => (string) $request->ip(),
            'country' => self::country($request),
            'path' => '/'.ltrim($request->path(), '/'),
            'url' => $request->fullUrl(),
            'query' => (string) $request->getQueryString(),
            'method' => strtoupper($request->method()),
            'host' => $request->getHost(),
            'user_agent' => (string) $request->userAgent(),
            'referer' => (string) $request->headers->get('referer', ''),
            'header' => $request->headers->has($key) ? (string) $request->headers->get($key, '') : null,
            'param' => self::param($request, $key),
            'cookie' => $request->cookies->has($key) ? (string) $request->cookies->get($key) : null,
            'route' => (string) ($request->route()?->getName() ?? ''),
            'channel' => self::channel($request),
            'auth' => self::signedIn($request) ? '1' : '0',
            'body' => mb_strcut((string) $request->getContent(), 0, 65536),
            'uri' => (string) $request->getRequestUri(),
            'filename' => (string) parse_url((string) $request->getRequestUri(), PHP_URL_PATH),
            default => null,
        };
    }

    /**
     * Every value of a multi-value field, once per request.
     *
     * @return list<string>
     */
    /**
     * A multi-value field's values, decoded by $transform, remembered for the request: imported rule
     * sets check the same values with the same steps in many rules.
     *
     * @param  list<string>  $transform
     * @return list<string>
     */
    private static function multi(string $field, Request $request, array $transform = []): array
    {
        /** @var \WeakMap<Request, array<string, list<string>>>|null $memo (object ids get reused: never key by them) */
        static $memo = null;
        $memo ??= new \WeakMap;
        $cache = $memo[$request] ?? [];
        $key = $field.'|'.implode(',', $transform);

        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $raw = $cache[$field.'|'] ?? self::rawMulti($field, $request);
        $cache[$field.'|'] = $raw;
        $cache[$key] = $transform === [] ? $raw : array_map(static fn (string $v): string => self::transform($v, $transform), $raw);
        $memo[$request] = $cache;

        return $cache[$key];
    }

    /**
     * @return list<string>
     */
    private static function rawMulti(string $field, Request $request): array
    {
        return match ($field) {
            'args' => self::flatten((array) $request->input(), false),
            'args_names' => self::flatten((array) $request->input(), true),
            'headers' => self::flatten($request->headers->all(), false),
            'header_names' => array_keys($request->headers->all()),
            'cookies' => self::flatten($request->cookies->all(), false),
            'cookie_names' => array_map('strval', array_keys($request->cookies->all())),
            'files' => array_values(array_map(
                static fn ($file): string => $file instanceof \Illuminate\Http\UploadedFile ? (string) $file->getClientOriginalName() : '',
                \Illuminate\Support\Arr::flatten($request->allFiles()),
            )),
            default => [],
        };
    }

    /**
     * Nested input as a flat list of values (or of names: "a", "a[b]"), at most 500, each cut at 20 000 characters.
     *
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private static function flatten(array $data, bool $names, string $prefix = ''): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';

            if (is_array($value)) {
                if ($names) {
                    $out[] = $name;
                }
                array_push($out, ...self::flatten($value, $names, $name));
            } elseif ($names) {
                $out[] = $name;
            } elseif (is_scalar($value)) {
                $out[] = mb_strcut((string) $value, 0, 20000);
            }

            if (count($out) >= 500) {
                return array_slice($out, 0, 500);
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $steps
     */
    public static function transform(string $value, array $steps): string
    {
        foreach ($steps as $step) {
            $value = match ($step) {
                'url_decode' => urldecode($value),
                'html_decode' => html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'lowercase' => mb_strtolower($value),
                'remove_nulls' => str_replace("\0", '', $value),
                'compress_whitespace' => (string) preg_replace('/\s+/u', ' ', $value),
                'remove_whitespace' => (string) preg_replace('/\s+/u', '', $value),
                // CRS t:cmdLine: drop \ " ' ^, no space before / and (, , and ; become spaces.
                'cmd_line' => mb_strtolower((string) preg_replace(['/[\\\\"\'^]/', '/\s+(?=[\/(])/', '/[,;]/', '/\s+/'], ['', '', ' ', ' '], $value)),
                'normalize_path' => self::normalizePath($value),
                'replace_comments' => (string) preg_replace('~/\*.*?(\*/|$)~s', ' ', $value),
                'base64_decode' => ($decoded = base64_decode($value, true)) !== false ? $decoded : $value,
                'trim' => trim($value),
                default => $value,
            };
        }

        return $value;
    }

    private static function normalizePath(string $value): string
    {
        $value = (string) preg_replace('#/{2,}#', '/', str_replace('\\', '/', $value));
        $value = (string) preg_replace('#(/\.)+(/|$)#', '/', $value);

        do {
            $before = $value;
            $value = (string) preg_replace('#/[^/]+/\.\.(/|$)#', '/', $value, 1);
        } while ($value !== $before);

        return $value;
    }

    private static function param(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        if ($value === null) {
            return $request->query->has($key) ? '' : null;
        }

        return is_scalar($value) ? (string) $value : (json_encode($value) ?: '');
    }

    private static function country(Request $request): string
    {
        static $memo = [];
        $ip = (string) $request->ip();

        if (isset($memo[$ip])) {
            return $memo[$ip];
        }

        try {
            $geo = app(FirewallGeoService::class)->lookup($ip, $request);
            $code = strtoupper((string) ($geo['country_code'] ?? ''));
        } catch (\Throwable) {
            $code = '';
        }

        if (count($memo) > 500) {
            $memo = [];
        }

        return $memo[$ip] = $code;
    }

    private static function channel(Request $request): string
    {
        try {
            return app(RequestChannelResolver::class)->detectName($request);
        } catch (\Throwable) {
            return 'web';
        }
    }

    private static function signedIn(Request $request): bool
    {
        try {
            return $request->user() !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  list<string>  $list
     */
    private static function ipInList(string $ip, array $list): bool
    {
        if ($ip === '') {
            return false;
        }

        $exact = array_filter($list, static fn (string $entry): bool => ! IpRangeSet::isRange($entry));

        if (in_array($ip, $exact, true)) {
            return true;
        }

        $ranges = array_values(array_filter($list, [IpRangeSet::class, 'isRange']));

        return $ranges !== [] && IpRangeSet::fromList($ranges)->contains($ip);
    }

    /**
     * A comma or line separated list.
     *
     * @return list<string>
     */
    public static function list(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $value) ?: []), static fn (string $v): bool => $v !== ''));
    }

    /**
     * The pattern as a PCRE: as written when it has delimiters, else wrapped (case-insensitive).
     */
    public static function regex(string $pattern): ?string
    {
        if ($pattern === '') {
            return null;
        }

        // Checked once per pattern and process: rules run on every request.
        static $memo = [];
        $key = strlen($pattern) > 200 ? 'h'.sha1($pattern) : 'p'.$pattern;

        if (array_key_exists($key, $memo)) {
            return $memo[$key];
        }

        if (count($memo) > 2000) {
            $memo = [];
        }

        return $memo[$key] = self::compile($pattern);
    }

    private static function compile(string $pattern): ?string
    {
        $validator = app(FirewallPatternValidator::class);

        if ($validator->isValidRegex($pattern)) {
            return $pattern;
        }

        $wrapped = '~'.str_replace('~', '\~', $pattern).'~i';

        return $validator->isValidRegex($wrapped) ? $wrapped : null;
    }
}
