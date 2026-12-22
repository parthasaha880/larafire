<?php

namespace Larafire\Services;

use Larafire\Models\FirewallAuditLog;
use Larafire\Models\FirewallSetting;

/**
 * Turning the emergency lockdown on and off (dashboard, `larafire:lockdown`, the API). What it
 * does while on is in FirewallConfig::lockdown().
 */
final class Lockdown
{
    public function __construct(private readonly FirewallConfig $config) {}

    /**
     * @param  int|null  $minutes  ends by itself after this long; null = until turned off
     */
    public function on(?int $minutes = null, ?string $reason = null, bool $challenge = false, ?string $by = null): void
    {
        $until = $minutes !== null && $minutes > 0 ? time() + $minutes * 60 : null;
        $by ??= $this->who();

        FirewallSetting::putValue('lockdown', [
            'active' => true,
            'since' => time(),
            'until' => $until,
            'by' => $by,
            'reason' => $reason !== null ? mb_substr($reason, 0, 255) : null,
            'challenge' => $challenge,
        ]);

        FirewallAuditLog::record('lockdown.on', 'Emergency lockdown turned on'.($until ? ' until '.date('Y-m-d H:i', $until) : ''), 'lockdown', null, null, [
            'until' => $until ? date('Y-m-d H:i:s', $until) : null, 'reason' => $reason, 'challenge' => $challenge,
        ]);

        app(AlertDispatcher::class)->lockdownChanged(true, $by, $reason, $until);
    }

    public function off(?string $by = null): void
    {
        $was = $this->config->lockdown();
        FirewallSetting::putValue('lockdown', ['active' => false, 'ended' => time()]);

        if ($was['active']) {
            FirewallAuditLog::record('lockdown.off', 'Emergency lockdown ended', 'lockdown', null, ['since' => $was['since'] ? date('Y-m-d H:i:s', $was['since']) : null], null);
            app(AlertDispatcher::class)->lockdownChanged(false, $by ?? $this->who(), null);
        }
    }

    private function who(): string
    {
        try {
            $user = auth()->user();
            if ($user !== null) {
                return (string) ($user->name ?? $user->email ?? '#'.$user->getAuthIdentifier());
            }
        } catch (\Throwable) {
            // No auth.
        }

        return app()->runningInConsole() ? 'console' : 'api';
    }
}
