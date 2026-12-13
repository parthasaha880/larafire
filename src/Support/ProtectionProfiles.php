<?php

namespace Larafire\Support;

/**
 * Protection profiles: one-click presets for beginners, "custom" for full control.
 *
 * A preset profile decides which detection rules run and how aggressively offenders are
 * auto-blocked. Country and VPN restrictions are never part of a preset — they depend on
 * the business, so they stay under the admin's control in every profile.
 *
 * This class is the single source of truth for both the runtime (FirewallConfig) and the
 * comparison matrix on the Settings page.
 */
final class ProtectionProfiles
{
    public const BASIC = 'basic';

    public const STANDARD = 'standard';

    public const ADVANCED = 'advanced';

    public const CUSTOM = 'custom';

    public const DEFAULT = self::BASIC;

    /**
     * Rules a preset profile controls (country / vpn are excluded on purpose).
     *
     * @var list<string>
     */
    public const MANAGED_RULES = [
        'ip', 'sqli', 'xss', 'lfi', 'php', 'url', 'login',
        'bot', 'agent', 'session', 'rfi', 'referrer', 'swear',
    ];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return [self::BASIC, self::STANDARD, self::ADVANCED, self::CUSTOM];
    }

    public static function isValid(?string $profile): bool
    {
        return in_array($profile, self::keys(), true);
    }

    public static function isPreset(string $profile): bool
    {
        return $profile !== self::CUSTOM && self::isValid($profile);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        // auto_block tuples: [attempts, window seconds, block seconds]
        return [
            self::BASIC => [
                'label' => larafire_t('Basic'),
                'tagline' => larafire_t('Essential protection'),
                'icon' => 'ph-shield',
                'description' => larafire_t('Blocks well-known injection attacks with the lowest risk of blocking real visitors. Best starting point.'),
                'best_for' => larafire_t('Most sites, first-time setup'),
                'false_positive_risk' => larafire_t('Very low'),
                'rules' => [
                    'ip' => true, 'sqli' => true, 'xss' => true, 'lfi' => true, 'php' => true,
                    'url' => true, 'login' => true,
                    'bot' => false, 'agent' => false, 'session' => false,
                    'rfi' => false, 'referrer' => false, 'swear' => false,
                ],
                'auto_block' => [
                    'default' => [5, 300, 900],
                    'url' => [20, 60, 900],
                    'login' => [10, 900, 900],
                ],
            ],
            self::STANDARD => [
                'label' => larafire_t('Standard'),
                'tagline' => larafire_t('Balanced protection'),
                'icon' => 'ph-shield-check',
                'description' => larafire_t('Adds bad-bot, scripted-client and cookie-tampering checks with moderate auto-blocking.'),
                'best_for' => larafire_t('Business sites, logged-in users'),
                'false_positive_risk' => larafire_t('Low'),
                'rules' => [
                    'ip' => true, 'sqli' => true, 'xss' => true, 'lfi' => true, 'php' => true,
                    'url' => true, 'login' => true,
                    'bot' => true, 'agent' => true, 'session' => true,
                    'rfi' => false, 'referrer' => false, 'swear' => false,
                ],
                'auto_block' => [
                    'default' => [3, 300, 1800],
                    'url' => [10, 60, 1800],
                    'login' => [5, 900, 3600],
                ],
            ],
            self::ADVANCED => [
                'label' => larafire_t('Advanced'),
                'tagline' => larafire_t('Enhanced protection'),
                'icon' => 'ph-shield-star',
                'description' => larafire_t('Every detector on, including remote-URL inputs, with strict 24-hour blocks. May need allowlists for URL fields.'),
                'best_for' => larafire_t('Admin panels, high-risk or regulated apps'),
                'false_positive_risk' => larafire_t('Medium'),
                'rules' => [
                    'ip' => true, 'sqli' => true, 'xss' => true, 'lfi' => true, 'php' => true,
                    'url' => true, 'login' => true,
                    'bot' => true, 'agent' => true, 'session' => true,
                    'rfi' => true, 'referrer' => true, 'swear' => true,
                ],
                'auto_block' => [
                    'default' => [2, 600, 86400],
                    'url' => [5, 60, 3600],
                    'login' => [3, 900, 86400],
                ],
            ],
            self::CUSTOM => [
                'label' => larafire_t('Custom'),
                'tagline' => larafire_t('Full control'),
                'icon' => 'ph-sliders-horizontal',
                'description' => larafire_t('Pick each detection rule yourself. Thresholds come from config/firewall.php.'),
                'best_for' => larafire_t('Security administrators'),
                'false_positive_risk' => larafire_t('Depends on your choices'),
                'rules' => null,
                'auto_block' => null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function get(string $profile): array
    {
        return self::all()[$profile] ?? self::all()[self::DEFAULT];
    }

    /**
     * Rule on/off map for a preset; null for custom.
     *
     * @return array<string, bool>|null
     */
    public static function rules(string $profile): ?array
    {
        return self::get($profile)['rules'];
    }

    /**
     * Auto-block policy a preset applies to one rule; null when the rule is untouched.
     *
     * @return array{attempts: int, frequency: int, period: int}|null
     */
    public static function autoBlockFor(string $profile, string $rule): ?array
    {
        $policy = self::get($profile)['auto_block'];

        if (! is_array($policy) || $rule === 'ip' || ! in_array($rule, self::MANAGED_RULES, true)) {
            return null;
        }

        [$attempts, $frequency, $period] = $policy[$rule] ?? $policy['default'];

        return ['attempts' => $attempts, 'frequency' => $frequency, 'period' => $period];
    }

    /**
     * Apply a preset to one rule's resolved config. Custom returns the config untouched.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public static function apply(string $profile, string $rule, array $config): array
    {
        $rules = self::rules($profile);

        if ($rules === null || ! array_key_exists($rule, $rules)) {
            return $config;
        }

        $config['enabled'] = $rules[$rule];

        if (($auto = self::autoBlockFor($profile, $rule)) !== null) {
            $config['auto_block'] = $auto;
        }

        return $config;
    }

    public static function describeBlock(?array $auto): string
    {
        if ($auto === null) {
            return '—';
        }

        return larafire_t(':count hits / :window → :duration', [
            'count' => (int) $auto['attempts'],
            'window' => self::humanSeconds($auto['frequency']),
            'duration' => self::humanSeconds($auto['period']),
        ]);
    }

    public static function humanSeconds(int $seconds): string
    {
        return match (true) {
            $seconds % 86400 === 0 => ($seconds / 86400).'d',
            $seconds % 3600 === 0 => ($seconds / 3600).'h',
            $seconds % 60 === 0 => ($seconds / 60).'m',
            default => $seconds.'s',
        };
    }
}
