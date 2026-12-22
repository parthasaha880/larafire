<?php

namespace Larafire\Http\Controllers;

use Illuminate\View\View;
use Larafire\Models\FirewallRule;
use Larafire\Services\FirewallConfig;
use Larafire\Support\FirewallAccess;
use Larafire\Support\LarafireVersion;
use Larafire\Support\ProtectionProfiles;
use Throwable;

/**
 * In-app user manual. Shows the live state (profile, rules on/off, overrides) next to
 * each topic so admins can read how a feature works and where to configure it.
 */
class FirewallManualController extends Controller
{
    /**
     * Anyone who can open any Firewall page may read the manual.
     *
     * @var list<string>
     */
    public const PERMISSIONS = [
        'View Firewall Dashboard', 'View Firewall IPs', 'Create Firewall IP', 'Edit Firewall IP',
        'Delete Firewall IP', 'View Firewall Logs', 'Delete Firewall Logs', 'View Firewall Rules',
        'Create Firewall Rule', 'Edit Firewall Rule', 'Delete Firewall Rule', 'Generate Firewall Rules',
        'Edit Firewall Settings', 'Manage Firewall Incidents', 'View Firewall Audit Log', 'Use Firewall Lockdown',
    ];

    public function __invoke(FirewallConfig $config): View
    {
        abort_unless(FirewallAccess::checkAny(auth()->user(), self::PERMISSIONS), 403);

        $ruleLabels = $config->ruleLabels();
        $ruleState = [];

        foreach (array_keys($ruleLabels) as $name) {
            if ($name === 'whitelist') {
                continue;
            }

            try {
                $ruleState[$name] = $config->middlewareEnabled($name);
            } catch (Throwable) {
                $ruleState[$name] = null;
            }
        }

        try {
            $customRuleGroups = array_map('count', FirewallRule::cachedEnabledByGroup());
        } catch (Throwable) {
            $customRuleGroups = [];
        }

        return view('firewall::manual', [
            'version' => LarafireVersion::current(),
            'enabled' => $config->enabled(),
            'profile' => $config->profile(),
            'profiles' => ProtectionProfiles::all(),
            'ruleLabels' => $ruleLabels,
            'ruleState' => $ruleState,
            'customRuleGroups' => $customRuleGroups,
            'channels' => $config->channels(),
            'canSettings' => FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'),
            'canRules' => FirewallAccess::checkAny(auth()->user(), ['View Firewall Rules', 'Create Firewall Rule', 'Edit Firewall Rule']),
            'canIps' => FirewallAccess::checkAny(auth()->user(), ['View Firewall IPs', 'Create Firewall IP', 'Edit Firewall IP']),
            'canLogs' => FirewallAccess::check(auth()->user(), 'View Firewall Logs'),
        ]);
    }
}
