<?php

namespace Larafire\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the rule-engine migration has run. New code can be live before `php artisan migrate`
 * (between Composer and migrate, or on a host that skipped it): until then the new columns and the
 * audit table are left alone and LaraFire behaves as before. Checked every 10 minutes.
 */
final class FirewallSchema
{
    private static ?bool $ready = null;

    public static function ready(): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }

        try {
            return self::$ready = (bool) Cache::remember('larafire.schema.rule_engine', now()->addMinutes(10), static function (): bool {
                return Schema::hasTable('firewall_audit_logs')
                    && Schema::hasColumn('firewall_rules', 'conditions')
                    && Schema::hasColumn('firewall_logs', 'status');
            });
        } catch (\Throwable) {
            return self::$ready = false;
        }
    }

    /** After migrate (or in tests): look again. */
    public static function forget(): void
    {
        self::$ready = null;

        try {
            Cache::forget('larafire.schema.rule_engine');
        } catch (\Throwable) {
            // No cache store yet.
        }
    }
}
