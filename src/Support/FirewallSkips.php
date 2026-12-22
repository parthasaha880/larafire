<?php

namespace Larafire\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * Checks a request may skip, and inputs a check leaves out:
 *
 * - per route, in the app's route files:
 *       Route::post('webhooks/stripe', ...)->withoutFirewall();               // every check
 *       Route::post('cms/pages', ...)->withoutFirewall(['xss', 'sqli']);       // only these
 *       Route::post('cms/pages', ...)->withoutFirewallInputs(['body'], ['xss']);
 * - per request, set by a custom Allow rule (CustomRules) or a false-positive exception.
 *
 * "Every check" never includes the IP block list: a blocked IP stays blocked unless "ip" is named.
 */
final class FirewallSkips
{
    public const ATTRIBUTE = 'larafire.skip';

    public const INPUTS_ATTRIBUTE = 'larafire.except_inputs';

    public static function registerMacros(): void
    {
        if (! Route::hasMacro('withoutFirewall')) {
            Route::macro('withoutFirewall', function (array|string $rules = ['*']): Route {
                /** @var Route $this */
                $this->action['larafire_skip'] = FirewallSkips::normalize((array) $rules);

                return $this;
            });
        }

        if (! Route::hasMacro('withoutFirewallInputs')) {
            Route::macro('withoutFirewallInputs', function (array|string $inputs, array|string $rules = ['*']): Route {
                /** @var Route $this */
                $map = (array) ($this->action['larafire_except_inputs'] ?? []);

                foreach (FirewallSkips::normalize((array) $rules) as $rule) {
                    $map[$rule] = array_values(array_unique(array_merge((array) ($map[$rule] ?? []), array_map('strval', (array) $inputs))));
                }

                $this->action['larafire_except_inputs'] = $map;

                return $this;
            });
        }
    }

    /**
     * Whether the check $rule is skipped for this request.
     */
    public static function skips(Request $request, string $rule): bool
    {
        $rule = strtolower($rule);
        $lists = [(array) $request->attributes->get(self::ATTRIBUTE, [])];

        try {
            $route = $request->route();
            if ($route instanceof Route) {
                $lists[] = (array) ($route->getAction('larafire_skip') ?? []);
            }
        } catch (\Throwable) {
            // No route yet.
        }

        foreach ($lists as $list) {
            if (in_array($rule, $list, true) || ($rule !== 'ip' && in_array('*', $list, true))) {
                return true;
            }
        }

        return false;
    }

    /** Every check skipped (the whole pipeline can be left out). */
    public static function skipsAll(Request $request): bool
    {
        try {
            $route = $request->route();

            return $route instanceof Route && in_array('*', (array) ($route->getAction('larafire_skip') ?? []), true);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Inputs check $rule leaves out on this request.
     *
     * @return list<string>
     */
    public static function exceptInputs(Request $request, string $rule): array
    {
        $maps = [(array) $request->attributes->get(self::INPUTS_ATTRIBUTE, [])];

        try {
            $route = $request->route();
            if ($route instanceof Route) {
                $maps[] = (array) ($route->getAction('larafire_except_inputs') ?? []);
            }
        } catch (\Throwable) {
            // No route yet.
        }

        $inputs = [];
        foreach ($maps as $map) {
            $inputs = array_merge($inputs, (array) ($map[strtolower($rule)] ?? []), (array) ($map['*'] ?? []));
        }

        return array_values(array_unique(array_map('strval', $inputs)));
    }

    /** Add checks to skip on this request. */
    public static function add(Request $request, array $rules): void
    {
        $current = (array) $request->attributes->get(self::ATTRIBUTE, []);
        $request->attributes->set(self::ATTRIBUTE, array_values(array_unique(array_merge($current, self::normalize($rules)))));
    }

    /** Leave inputs out of checks on this request. */
    public static function addInputs(Request $request, array $inputs, array $rules): void
    {
        $map = (array) $request->attributes->get(self::INPUTS_ATTRIBUTE, []);

        foreach (self::normalize($rules === [] ? ['*'] : $rules) as $rule) {
            $map[$rule] = array_values(array_unique(array_merge((array) ($map[$rule] ?? []), array_map('strval', $inputs))));
        }

        $request->attributes->set(self::INPUTS_ATTRIBUTE, $map);
    }

    /**
     * @param  array<int, mixed>  $rules
     * @return list<string>
     */
    public static function normalize(array $rules): array
    {
        $clean = [];

        foreach ($rules as $rule) {
            $rule = strtolower(trim((string) $rule));
            $rule = str_starts_with($rule, 'firewall.') ? substr($rule, 9) : $rule;

            if ($rule === 'all') {
                $rule = '*';
            }

            // "custom#12" skips one custom rule (an exception for an imported OWASP CRS rule).
            if ($rule !== '' && preg_match('/^(\*|[a-z][a-z0-9_-]{0,40}|custom#\d{1,10})$/', $rule) === 1) {
                $clean[] = $rule;
            }
        }

        return array_values(array_unique($clean === [] ? ['*'] : $clean));
    }
}
