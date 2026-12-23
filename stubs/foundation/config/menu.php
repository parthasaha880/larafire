<?php

/*
|--------------------------------------------------------------------------
| Foundation sidebar items (SidebarMenu → config('firewall.menu'))
|--------------------------------------------------------------------------
|
| Requires a "firewall" parent in the host project's config/sidebar.php.
| Icons use Phosphor 2: "ph ph-*" (weight + name). Same order as LaraFire's own sidebar:
| Monitoring (10–30), Security (40–70), Administration (80–100).
|
*/

return [
    [
        'group' => 'firewall',
        'label' => 'Dashboard',
        'icon' => 'ph ph-gauge',
        'route' => 'admin.firewall.dashboard',
        'routes' => [
            'admin.firewall.dashboard',
            'admin.firewall.live-attacks',
        ],
        'permissions' => [
            'View Firewall Dashboard',
            'View Firewall Logs',
        ],
        'order' => 10,
    ],
    [
        'group' => 'firewall',
        'label' => 'Attack logs',
        'icon' => 'ph ph-warning-octagon',
        'route' => 'admin.firewall.logs.index',
        'routes' => [
            'admin.firewall.logs.index',
            'admin.firewall.logs.show',
        ],
        'permissions' => [
            'View Firewall Logs',
            'Delete Firewall Logs',
        ],
        'order' => 20,
    ],
    [
        'group' => 'firewall',
        'label' => 'Report',
        'icon' => 'ph ph-chart-line-up',
        'route' => 'admin.firewall.report.show',
        'routes' => [
            'admin.firewall.report.show',
            'admin.firewall.report.print',
            'admin.firewall.report.pdf',
        ],
        'permissions' => [
            'View Firewall Dashboard',
            'View Firewall Logs',
            'Edit Firewall Settings',
        ],
        'order' => 30,
    ],
    [
        'group' => 'firewall',
        'label' => 'Rules',
        'icon' => 'ph ph-shield-check',
        'route' => 'admin.firewall.rules.index',
        'routes' => [
            'admin.firewall.rules.index',
            'admin.firewall.rules.create',
            'admin.firewall.rules.edit',
        ],
        'permissions' => [
            'View Firewall Rules',
            'Create Firewall Rule',
            'Edit Firewall Rule',
            'Delete Firewall Rule',
            'Generate Firewall Rules',
        ],
        'order' => 40,
    ],
    [
        'group' => 'firewall',
        'label' => 'Protection',
        'icon' => 'ph ph-sliders-horizontal',
        'route' => 'admin.firewall.protection.index',
        'routes' => [
            'admin.firewall.protection.index',
        ],
        'permissions' => [
            'Edit Firewall Settings',
        ],
        'order' => 50,
    ],
    [
        'group' => 'firewall',
        'label' => 'IP lists',
        'icon' => 'ph ph-globe-hemisphere-west',
        'route' => 'admin.firewall.ips.index',
        'routes' => [
            'admin.firewall.ips.index',
            'admin.firewall.ips.create',
            'admin.firewall.ips.edit',
        ],
        'permissions' => [
            'View Firewall IPs',
            'Create Firewall IP',
            'Edit Firewall IP',
            'Delete Firewall IP',
        ],
        'order' => 60,
    ],
    [
        'group' => 'firewall',
        'label' => 'IP history',
        'icon' => 'ph ph-clock-counter-clockwise',
        'route' => 'admin.firewall.ip-history.index',
        'routes' => [
            'admin.firewall.ip-history.index',
        ],
        'permissions' => [
            'View Firewall IPs',
        ],
        'order' => 70,
    ],
    [
        'group' => 'firewall',
        'label' => 'Settings',
        'icon' => 'ph ph-gear-six',
        'route' => 'admin.firewall.settings.index',
        'routes' => [
            'admin.firewall.settings.index',
        ],
        'permissions' => [
            'Edit Firewall Settings',
        ],
        'order' => 80,
    ],
    [
        'group' => 'firewall',
        'label' => 'Audit log',
        'icon' => 'ph ph-scroll',
        'route' => 'admin.firewall.audit.index',
        'routes' => [
            'admin.firewall.audit.index',
        ],
        'permissions' => [
            'View Firewall Audit Log',
            'Edit Firewall Settings',
        ],
        'order' => 90,
    ],
    [
        'group' => 'firewall',
        'label' => 'Manual',
        'icon' => 'ph ph-book-open',
        'route' => 'admin.firewall.manual',
        'routes' => [
            'admin.firewall.manual',
        ],
        // Plain list (no package class reference) so this file still loads if the package is removed.
        'permissions' => [
            'View Firewall Dashboard', 'View Firewall IPs', 'Create Firewall IP', 'Edit Firewall IP',
            'Delete Firewall IP', 'View Firewall Logs', 'Delete Firewall Logs', 'View Firewall Rules',
            'Create Firewall Rule', 'Edit Firewall Rule', 'Delete Firewall Rule', 'Generate Firewall Rules',
            'Edit Firewall Settings',
        ],
        'order' => 100,
    ],
];
