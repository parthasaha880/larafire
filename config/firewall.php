<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Master switch
    |--------------------------------------------------------------------------
    */
    'enabled' => env('FIREWALL_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Management modes
    |--------------------------------------------------------------------------
    |
    | GUI mode: the admin pages (/admin/firewall). CLI mode: the php artisan larafire:* management
    | commands. Both are on by default; the firewall protects requests in every mode.
    | php artisan larafire:mode (or larafire:install --gui / --cli) saves a choice that wins.
    |
    */
    'modes' => [
        'gui' => env('FIREWALL_GUI', true),
        'cli' => env('FIREWALL_CLI', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fail mode
    |--------------------------------------------------------------------------
    |
    | What happens when a check itself fails (LaraFire's database or cache is unreachable, a
    | broken setting) — not an attack:
    | open   — log the error and let the request through without that check (default)
    | closed — refuse the request with 503 until it is fixed
    | Settings → Fail mode overrides this once saved.
    |
    */
    'fail_mode' => env('FIREWALL_FAIL_MODE', 'open'),

    /*
    | Trusted proxies: which visitor IP LaraFire and the app see behind a proxy or CDN.
    | Empty = leave it to the app's own trustProxies(); "*" = trust whoever connects directly;
    | "cloudflare" = Cloudflare's ranges and CF-Connecting-IP; or a list of IPs / CIDR ranges.
    | The header (for a list or "*"): x-forwarded-for | x-real-ip | true-client-ip | cf-connecting-ip.
    | A choice saved in Settings wins.
    */
    'proxies' => [
        'trusted' => env('FIREWALL_TRUSTED_PROXIES', ''),
        'header' => env('FIREWALL_PROXY_HEADER', 'x-forwarded-for'),
    ],

    /*
    | Multi-tenant apps: rules, IP lists, logs and audit entries per tenant (run php artisan migrate).
    | resolver: auto (stancl/tenancy, spatie/laravel-multitenancy) | host | header | a class with
    | resolve(Request): ?string. A tenant gets the shared rules and IP entries plus its own and sees
    | only its own logs; the central admin (no tenant) sees everything and changes the settings.
    | isolate_bans: automatic bans only for the tenant where the attack happened (default: shared).
    | Use "header" only behind a proxy that sets it: visitors can send any header.
    */
    'tenancy' => [
        'enabled' => (bool) env('FIREWALL_TENANCY', false),
        'resolver' => env('FIREWALL_TENANT_RESOLVER', 'auto'),
        'header' => env('FIREWALL_TENANT_HEADER', 'X-Tenant'),
        'isolate_bans' => (bool) env('FIREWALL_TENANT_ISOLATE_BANS', false),
    ],

    /*
    | OWASP Core Rule Set (Rules → Core Rule Set, or php artisan larafire:crs update).
    | "Add to anomaly score" rules block a request once its score reaches the threshold
    | (5 = one critical match, as in CRS). Paranoia 1–4; mode score | log | block.
    | Choices saved on the Rules page win.
    */
    'anomaly_threshold' => (int) env('FIREWALL_ANOMALY_THRESHOLD', 5),

    'crs' => [
        'paranoia' => (int) env('FIREWALL_CRS_PARANOIA', 1),
        'mode' => env('FIREWALL_CRS_MODE', 'score'),
    ],

    /*
    | Automatic rule updates (daily, with the scheduler): new CRS releases, and a rule feed —
    | a URL serving a LaraFire rules export, optionally signed (X-Larafire-Signature:
    | sha256=HMAC of the body with the secret).
    */
    'rule_updates' => [
        'crs' => (bool) env('FIREWALL_CRS_AUTO_UPDATE', false),
        'feed_url' => env('FIREWALL_RULE_FEED_URL', ''),
        'feed_secret' => env('FIREWALL_RULE_FEED_SECRET', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Protection profile
    |--------------------------------------------------------------------------
    |
    | basic    — Essential protection: injection attacks only, lenient blocking (default)
    | standard — Balanced: + bot / user-agent / cookie checks, moderate blocking
    | advanced — Enhanced: every detector, strict 24h blocks
    | custom   — Full control: per-rule toggles below + Settings page
    |
    | Presets set each rule's "enabled" flag and auto_block thresholds; patterns,
    | lists and country/VPN restrictions are always taken from this file / Settings.
    | Definitions: Larafire\Support\ProtectionProfiles. Can be changed in Settings.
    |
    | Left empty: fresh installs use "basic"; installs upgraded with existing
    | settings (or an older published config) stay on "custom", unchanged.
    |
    */
    'profile' => env('FIREWALL_PROFILE'),

    /*
    |--------------------------------------------------------------------------
    | Runtime flavor (chosen by `php artisan larafire:install`)
    |--------------------------------------------------------------------------
    |
    | flavor: auto | laravel | go | rust
    | engine: resolved engine after auto-detect (laravel | go | rust)
    |
    | Auto detect prefers Rust binary, then Go, otherwise pure Laravel PHP.
    |
    */
    'runtime' => [
        'flavor' => env('FIREWALL_RUNTIME', 'auto'),
        'engine' => env('FIREWALL_RUNTIME_ENGINE'),
        'binaries' => [
            'go' => env('FIREWALL_RUNTIME_BINARY_GO', 'bin/larafire-go'),
            'rust' => env('FIREWALL_RUNTIME_BINARY_RUST', 'bin/larafire-rust'),
        ],
        // When go/rust binary is missing, fall back to Laravel PHP middleware.
        'fallback_to_laravel' => (bool) env('FIREWALL_RUNTIME_FALLBACK', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Host frontend stack (Blade / Vue / React / API)
    |--------------------------------------------------------------------------
    |
    | Chosen by `php artisan larafire:install`. The WAF protects all of these;
    | the Firewall admin UI stays self-contained Blade so it works even when
    | the host app is Vue/React/Inertia.
    |
    | stack: auto | blade | vue | react | api
    |
    */
    'frontend' => [
        'stack' => env('FIREWALL_FRONTEND', 'auto'),
        // Prefer JSON (and Inertia-friendly) block responses for SPA stacks.
        'json_block_responses' => (bool) env('FIREWALL_JSON_BLOCK', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Languages (chosen by `php artisan larafire:install`)
    |--------------------------------------------------------------------------
    |
    | English is always available. Bangla (bn) is optional — never required.
    | Digits/UI only switch to Bangla when "bn" is listed and the app locale is bn.
    |
    */
    'languages' => [
        'default' => env('FIREWALL_LOCALE', 'en'),
        'available' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('FIREWALL_LOCALES', 'en'))
        ))),
        'native_digits' => (bool) env('FIREWALL_NATIVE_DIGITS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin UI layout (universal host chrome)
    |--------------------------------------------------------------------------
    |
    | layout:
    |   auto        — use Foundation / host chrome when detected, else standalone
    |   standalone  — Larafire's self-contained Blade shell (own sidebar)
    |   foundation  — force <x-module-layout> (requires laravel-foundation)
    |   host        — the host app's own <x-app-layout> (host CSS, sidebar, navbar).
    |                 larafire:install picks this when the host layout is Bootstrap-based.
    |   {view}      — any Blade view that @yields("content") (and breadcrumb)
    |
    | host_component — layout component used by "host" (default app-layout → <x-app-layout>)
    | host_slot      — its named slot for breadcrumbs: auto (detected) | breadcrumbs | header | none
    | host_view     — optional explicit yield-based layout when layout=auto
    | own_components — auto|true|false — when host chrome is used, Larafire
    |                  does not register unprefixed x-page-header etc., so the
    |                  host theme owns forms/headers/tables.
    |
    */
    'ui' => [
        'layout' => env('FIREWALL_UI_LAYOUT', 'auto'),
        'host_view' => env('FIREWALL_HOST_LAYOUT'),
        'host_component' => env('FIREWALL_HOST_COMPONENT', 'app-layout'),
        'host_slot' => env('FIREWALL_HOST_SLOT', 'auto'),
        'module_route' => env('FIREWALL_UI_MODULE_ROUTE', 'admin.firewall.dashboard'),
        'module_label' => env('FIREWALL_UI_MODULE_LABEL'),
        // Hosts whose sidebar lists module menus in config('rolepermission.customized-menu')
        // ("Customized Menus" role layout): the section Firewall is added to, or 'none'.
        'host_menu_section' => env('FIREWALL_HOST_MENU_SECTION', 'operation'),
        // "Firewall" shortcut button on the app's own pages, for apps whose menu does not list
        // LaraFire: auto (on unless Foundation / Modules/Firewall / a customized menu lists it),
        // true or false. Settings → Admin shortcut overrides this once saved.
        'launcher' => env('FIREWALL_LAUNCHER', 'auto'),
        'launcher_position' => env('FIREWALL_LAUNCHER_POSITION', 'bottom-right'),
        // Comma-separated paths to show it on, e.g. "dashboard,backoffice/*"; empty = every page.
        'launcher_paths' => env('FIREWALL_LAUNCHER_PATHS', ''),
        // LaraFire's own layout in the app's colours, radius and font, read from the shadcn-style
        // tokens in resources/css/app.css (Laravel starter kits): auto / app, or larafire for
        // LaraFire's look. Settings → Appearance overrides this once saved.
        'theme' => env('FIREWALL_UI_THEME', 'auto'),
        // Extra stylesheets to read the tokens from (absolute paths), before resources/css/app.css.
        'theme_css' => array_values(array_filter(explode(',', (string) env('FIREWALL_UI_THEME_CSS', '')))),
        // "Back to the app" link in the themed sidebar; empty = the "dashboard" route, else "/".
        'back_url' => env('FIREWALL_UI_BACK_URL', ''),
        // Inertia apps: share the pages as the "larafire" prop for the app's own sidebar.
        'inertia_share' => (bool) env('FIREWALL_INERTIA_SHARE', true),
        'own_components' => (($__fwOwnUi = env('FIREWALL_OWN_COMPONENTS')) === null
            ? 'auto'
            : (filter_var($__fwOwnUi, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $__fwOwnUi)),
        // Optional ECharts URL override. Empty = offline package asset, then public/, CDN last.
        'echarts_src' => env('FIREWALL_ECHARTS_SRC'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin UI routing
    |--------------------------------------------------------------------------
    |
    | Routes are registered as /{route_prefix}/firewall/... named admin.firewall.*
    | Set route_prefix to '' to mount at /firewall.
    |
    */
    'route_prefix' => env('FIREWALL_ROUTE_PREFIX', 'admin'),
    // Admin UI route middleware (do NOT reuse key "middleware" — that holds WAF detectors).
    'route_middleware' => ['web', 'auth'],
    'pagination' => (int) env('FIREWALL_PAGINATION', 25),
    'user_model' => env('FIREWALL_USER_MODEL'),

    /*
    |--------------------------------------------------------------------------
    | Auth mode (hybrid by default)
    |--------------------------------------------------------------------------
    |
    | hybrid      — Spatie permissions when Firewall perms exist; else any auth user
    | auth        — any authenticated user
    | permissions — require Spatie permissions always
    |
    | permissions_enabled: null = auto-detect, true/false = force
    |
    | admins: when permissions are not in use (no Spatie, or mode "auth"), only
    | these users may open the firewall admin — emails or user IDs, comma
    | separated (FIREWALL_ADMINS=you@example.com,1). Empty = any signed-in user.
    |
    */
    'auth' => [
        'mode' => env('FIREWALL_AUTH_MODE', 'hybrid'),
        'admins' => env('FIREWALL_ADMINS', ''),
        'permissions_enabled' => (($__fwPerms = env('FIREWALL_PERMISSIONS_ENABLED')) === null
            ? null
            : filter_var($__fwPerms, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Middleware groups to protect
    |--------------------------------------------------------------------------
    |
    | Any Laravel middleware group names: web, mobile, api, admin, sanctum, …
    | Comma-separated via FIREWALL_MIDDLEWARE_GROUPS, or a PHP array.
    |
    | When auto_attach is true, Larafire prepends Firewall to these groups.
    | You can still wire them manually in bootstrap/app.php if you prefer.
    |
    */
    'middleware_groups' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('FIREWALL_MIDDLEWARE_GROUPS', 'web,mobile,api'))
    ))),

    'auto_attach_middleware' => (bool) env('FIREWALL_AUTO_ATTACH', true),

    /*
    | Daily request / visitor counts for the dashboard's traffic panel, kept in the cache for 10 days.
    | Counted after the response is sent. Set FIREWALL_TRAFFIC_STATS=false to turn off.
    */
    'traffic' => [
        'track' => (bool) env('FIREWALL_TRAFFIC_STATS', true),
    ],

    // Check timing on the dashboard: measured on 1 request in "sample_every" (1 = every request).
    'performance' => [
        'sample_every' => (int) env('FIREWALL_PERF_SAMPLE', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Request channels protected by the firewall
    |--------------------------------------------------------------------------
    |
    | Not a closed list. web/mobile/api are defaults only.
    | Any channel name works via X-Client-Channel (admin, pos, kiosk, …).
    |
    | unknown_channels:
    |   protect — new/unlisted channels are still scanned (default)
    |   skip    — unlisted channels bypass the WAF
    |
    */
    'channels' => [
        'web' => (bool) env('FIREWALL_CHANNEL_WEB', true),
        'mobile' => (bool) env('FIREWALL_CHANNEL_MOBILE', true),
        'api' => (bool) env('FIREWALL_CHANNEL_API', true),
        // The MCP server endpoint (AI assistants); Settings → MCP server has the same switch.
        'mcp' => (bool) env('FIREWALL_CHANNEL_MCP', true),
        // Add more anytime, e.g.:
        // 'admin' => true,
        // 'pos' => true,
    ],

    'unknown_channels' => env('FIREWALL_UNKNOWN_CHANNELS', 'protect'),

    /*
    |--------------------------------------------------------------------------
    | Detectors to skip on specific channels (browser-oriented checks)
    |--------------------------------------------------------------------------
    */
    'skip_middleware_for_channels' => [
        'referrer' => ['mobile', 'api', 'mcp'],
        'agent' => ['mobile', 'api', 'mcp'],
        'bot' => ['mobile', 'api', 'mcp'],
        'session' => ['mobile', 'api', 'mcp'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes that should skip the firewall
    |--------------------------------------------------------------------------
    */
    'except' => [
        'up',
        'install*',
        'livewire/*',
        'livewire*',
        'horizon*',
        'telescope*',
        // Vite / SPA asset pipelines (Vue, React, Inertia).
        'vite*',
        '@vite*',
        'build/*',
        'hot',
        '_boost*',
        // Auth / SPA helpers.
        'sanctum/*',
        'broadcasting/*',
        // Never block the firewall admin UI (rules contain attack-like patterns).
        'firewall',
        'firewall/*',
        '*/firewall',
        '*/firewall/*',
        'api/firewall',
        'api/firewall/*',
    ],

    /*
    |--------------------------------------------------------------------------
    | Extra whitelist IPs (comma-separated env + DB whitelist rows)
    |--------------------------------------------------------------------------
    |
    | Loopback is whitelisted only in local/development so Herd/dev traffic is
    | not blocked. Production defaults to empty — set FIREWALL_WHITELIST explicitly
    | for office/VPN egress IPs. Behind a reverse proxy/CDN, trust it in
    | bootstrap/app.php ($middleware->trustProxies(at: '*')) so real client IPs are seen.
    |
    */
    'whitelist' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'FIREWALL_WHITELIST',
            in_array(env('APP_ENV'), ['local', 'development', 'dev'], true)
                ? '127.0.0.1,::1'
                : ''
        ))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Block response
    |--------------------------------------------------------------------------
    */
    'block' => [
        'abort' => env('FIREWALL_BLOCK_ABORT', true),
        'code' => (int) env('FIREWALL_BLOCK_CODE', 403),
        'redirect' => env('FIREWALL_BLOCK_REDIRECT'),
        'view' => env('FIREWALL_BLOCK_VIEW'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    */
    'log' => [
        'max_request_size' => 2048,
        'store_headers' => true,
        'store_body' => true,
        // Delete attack logs older than this many days (daily, with the scheduler); 0 = keep all.
        // Incidents marked Investigating are kept. Settings → Log retention overrides it.
        'retention_days' => (int) env('FIREWALL_LOG_RETENTION_DAYS', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alert channels (Slack, Microsoft Teams, Telegram, webhook)
    |--------------------------------------------------------------------------
    |
    | Usually set in Settings → Alert channels (secrets stored encrypted). Values here are the
    | defaults until then. Email alerts use notifications.mail below.
    |
    */
    'alerts' => [
        'min_level' => env('FIREWALL_ALERT_LEVEL', 'low'), // low | medium | high
        'throttle_minutes' => (int) env('FIREWALL_ALERT_THROTTLE', 15),
        'max_per_hour' => (int) env('FIREWALL_ALERT_MAX_PER_HOUR', 30),
        // auto (queue when the app has a queue worker connection, else after the response) | queue | after_response
        'delivery' => env('FIREWALL_ALERT_DELIVERY', 'auto'),
        'queue_connection' => env('FIREWALL_ALERT_QUEUE_CONNECTION'), // empty = the app's default connection
        'queue' => env('FIREWALL_ALERT_QUEUE'), // empty = that connection's default queue
        'channels' => [
            'slack' => ['enabled' => (bool) env('FIREWALL_SLACK_WEBHOOK'), 'url' => env('FIREWALL_SLACK_WEBHOOK', '')],
            'teams' => ['enabled' => (bool) env('FIREWALL_TEAMS_WEBHOOK'), 'url' => env('FIREWALL_TEAMS_WEBHOOK', '')],
            'telegram' => ['enabled' => (bool) env('FIREWALL_TELEGRAM_TOKEN'), 'token' => env('FIREWALL_TELEGRAM_TOKEN', ''), 'chat_id' => env('FIREWALL_TELEGRAM_CHAT_ID', '')],
            'webhook' => ['enabled' => (bool) env('FIREWALL_WEBHOOK_URL'), 'url' => env('FIREWALL_WEBHOOK_URL', ''), 'secret' => env('FIREWALL_WEBHOOK_SECRET', '')],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Management API
    |--------------------------------------------------------------------------
    |
    | REST endpoints under /api/firewall for scripts and other systems: status, logs, IP block /
    | unblock, lockdown. Off until a token is created in Settings → API access (or set here; send
    | it as "Authorization: Bearer <token>").
    |
    */
    'api' => [
        'enabled' => (bool) env('FIREWALL_API', true),
        'token' => env('FIREWALL_API_TOKEN'),
        // The app's own Bearer tokens are tried first, before LaraFire's token: auto (every guard
        // with a sanctum, passport, jwt or token driver), none, or guard names (sanctum,api).
        // They only work for accounts that may manage the firewall, once access is limited by
        // Firewall permissions or FIREWALL_ADMINS. Sanctum tokens need the larafire (or *) ability.
        'host_guards' => env('FIREWALL_API_GUARDS', 'auto'),
        'prefix' => env('FIREWALL_API_PREFIX', 'api/firewall'),
        'rate_limit' => (int) env('FIREWALL_API_RATE_LIMIT', 60), // requests per minute per token
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP server (AI assistants)
    |--------------------------------------------------------------------------
    |
    | A Model Context Protocol server at {api.prefix}/mcp (Streamable HTTP), with the same tokens
    | and permissions as the management API, and `php artisan larafire:mcp` for local (stdio)
    | clients. Read-only hides every tool that changes something. Settings → MCP wins over these.
    |
    */
    'mcp' => [
        'enabled' => (bool) env('FIREWALL_MCP', true),
        'read_only' => (bool) env('FIREWALL_MCP_READ_ONLY', false),
        // Channels: HTTP for assistants on other machines, stdio (php artisan larafire:mcp) on this one.
        'http' => (bool) env('FIREWALL_MCP_HTTP', true),
        'stdio' => (bool) env('FIREWALL_MCP_STDIO', true),
        // Record every MCP request and refused connection; entries are kept this many days (0 = forever).
        'monitor' => (bool) env('FIREWALL_MCP_MONITOR', true),
        'log_days' => (int) env('FIREWALL_MCP_LOG_DAYS', 30),
        // Tools assistants may not use (comma-separated names, e.g. update_settings,allow_ip). Settings → MCP server wins.
        'disabled_tools' => env('FIREWALL_MCP_DISABLED_TOOLS', ''),
        // Browser origins allowed besides the app's own (comma-separated), e.g. https://inspector.example.com
        'allowed_origins' => env('FIREWALL_MCP_ORIGINS', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications (optional)
    |--------------------------------------------------------------------------
    */
    'notifications' => [
        'mail' => [
            'enabled' => env('FIREWALL_NOTIFY_MAIL', false),
            'to' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('FIREWALL_NOTIFY_MAIL_TO', ''))
            ))),
            // What reports and alerts are sent with (also in Settings → Email delivery):
            // auto = the app's mail gateway if it has one, else the .env MAIL_* settings;
            // env = always the .env MAIL_* settings; larafire = LaraFire's own SMTP from Settings.
            'source' => env('FIREWALL_MAIL_SOURCE', 'auto'),
        ],
        // Optional digest report — off by default; enable in Firewall Settings.
        'report' => [
            'schedule_enabled' => env('FIREWALL_REPORT_SCHEDULE', false),
            'frequency' => env('FIREWALL_REPORT_FREQUENCY', 'daily'), // daily|weekly
            'time' => env('FIREWALL_REPORT_TIME', '09:00'),
            'day_of_week' => (int) env('FIREWALL_REPORT_DAY', 1), // 0=Sun … 6=Sat
            'period_days' => (int) env('FIREWALL_REPORT_DAYS', 7),
            // Look of report emails: default|executive|incident|technical|pdf (Settings can change it).
            'style' => env('FIREWALL_REPORT_STYLE', 'default'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Human-readable rule labels (short + long)
    |--------------------------------------------------------------------------
    */
    /*
    |--------------------------------------------------------------------------
    | Geo / VPN lookup
    |--------------------------------------------------------------------------
    */
    'geo' => [
        'ipinfo_token' => env('FIREWALL_IPINFO_TOKEN'),
        'cache_hours' => 12,
    ],

    /*
    |--------------------------------------------------------------------------
    | Updates
    |--------------------------------------------------------------------------
    |
    | check        — look for new LaraFire releases (Packagist) and show a notice
    | web_update   — allow "Update now" from Settings (runs Composer on the server)
    | composer     — Composer command; auto-detects `composer` on PATH or composer.phar
    | php          — PHP CLI binary used for composer.phar / artisan (auto when empty)
    | keep_backups — temporary pre-update backups kept in storage/app/larafire/updates
    |
    | CLI alternative: php artisan larafire:update
    |
    */
    'updates' => [
        'check' => (bool) env('FIREWALL_UPDATE_CHECK', true),
        'web_update' => (bool) env('FIREWALL_WEB_UPDATE', true),
        'check_interval_hours' => (int) env('FIREWALL_UPDATE_INTERVAL', 12),
        'metadata_url' => env('FIREWALL_UPDATE_URL', 'https://repo.packagist.org/p2/parthasaha880/larafire.json'),
        'composer' => env('FIREWALL_COMPOSER'),
        'php' => env('FIREWALL_PHP_BINARY'),
        'timeout' => (int) env('FIREWALL_UPDATE_TIMEOUT', 900),
        'keep_backups' => (int) env('FIREWALL_UPDATE_KEEP_BACKUPS', 3),
    ],

    'rule_labels' => [
        'ip' => 'IP (IP Address Filter)',
        'agent' => 'Agent (User-Agent Filter)',
        'bot' => 'Bot (Crawler / Bot Filter)',
        'country' => 'Country (Geo Restriction)',
        'vpn' => 'VPN (VPN / Proxy Restriction)',
        'lfi' => 'LFI (Local File Inclusion)',
        'php' => 'PHP (PHP Stream / Code Injection)',
        'referrer' => 'Referrer (HTTP Referer Filter)',
        'rfi' => 'RFI (Remote File Inclusion)',
        'session' => 'Session (Cookie / Session Attack)',
        'sqli' => 'SQLi (SQL Injection)',
        'swear' => 'Swear (Profanity Filter)',
        'url' => 'URL (Suspicious Path Scanner)',
        'xss' => 'XSS (Cross-Site Scripting)',
        'login' => 'Login (Failed Login Protection)',
        'whitelist' => 'Whitelist (Allowlisted IPs Only)',
    ],

    /*
    |--------------------------------------------------------------------------
    | Middleware stack used by firewall.all
    |--------------------------------------------------------------------------
    */
    'all_middleware' => [
        'firewall.ip',
        'firewall.country',
        'firewall.vpn',
        'firewall.agent',
        'firewall.bot',
        'firewall.lfi',
        'firewall.php',
        'firewall.referrer',
        'firewall.rfi',
        'firewall.session',
        'firewall.sqli',
        'firewall.swear',
        'firewall.url',
        'firewall.xss',
    ],

    /*
    |--------------------------------------------------------------------------
    | Per-rule configuration
    |--------------------------------------------------------------------------
    */
    'middleware' => [
        'ip' => [
            'enabled' => true,
            'methods' => ['*'],
            'auto_block' => ['attempts' => 1, 'frequency' => 60, 'period' => 86400],
        ],
        'country' => [
            'enabled' => false,
            'methods' => ['*'],
            // disabled | blocklist | allowlist
            'mode' => env('FIREWALL_COUNTRY_MODE', 'disabled'),
            'block' => array_values(array_filter(array_map(
                'strtoupper',
                array_map('trim', explode(',', (string) env('FIREWALL_COUNTRY_BLOCK', '')))
            ))),
            'allow' => array_values(array_filter(array_map(
                'strtoupper',
                array_map('trim', explode(',', (string) env('FIREWALL_COUNTRY_ALLOW', '')))
            ))),
            'block_unknown' => (bool) env('FIREWALL_COUNTRY_BLOCK_UNKNOWN', false),
            'auto_block' => ['attempts' => 1, 'frequency' => 60, 'period' => 86400],
        ],
        'vpn' => [
            'enabled' => false,
            'methods' => ['*'],
            'block_vpn' => (bool) env('FIREWALL_BLOCK_VPN', true),
            'block_proxy' => (bool) env('FIREWALL_BLOCK_PROXY', true),
            'block_hosting' => (bool) env('FIREWALL_BLOCK_HOSTING', false),
            'auto_block' => ['attempts' => 1, 'frequency' => 60, 'period' => 86400],
        ],
        'agent' => [
            'enabled' => true,
            'methods' => ['*'],
            // Empty UA is common for scanners; skipped automatically on api/mobile channels.
            'block_empty_user_agent' => true,
            'browsers' => ['allow' => [], 'block' => []],
            'platforms' => ['allow' => [], 'block' => []],
            'devices' => ['allow' => [], 'block' => []],
            'auto_block' => ['attempts' => 5, 'frequency' => 60, 'period' => 1800],
        ],
        'bot' => [
            'enabled' => true,
            'methods' => ['*'],
            'crawlers' => [
                'allow' => ['Googlebot', 'Bingbot', 'Slurp', 'DuckDuckBot', 'Baiduspider', 'YandexBot'],
                'block' => ['Holmes', 'HTTrack', 'WebCopier', 'Wget'],
            ],
            'auto_block' => ['attempts' => 3, 'frequency' => 60, 'period' => 1800],
        ],
        'lfi' => [
            'enabled' => true,
            'methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
            'patterns' => [
                '#\.\./#i',
                '#\.\.\\\#i',
                '#\.\.%2f#i',
                '#\.\.%5c#i',
                '#%2e%2e(%2f|/|%5c|\\\\)#i',
                '#%252e%252e#i',
                '#/(etc/passwd|proc/self|windows/win\.ini)#i',
                '#(c:\\\\|\\\\windows\\\\)#i',
            ],
            'auto_block' => ['attempts' => 3, 'frequency' => 300, 'period' => 1800],
        ],
        'php' => [
            'enabled' => true,
            'methods' => ['*'],
            'patterns' => [
                '#(php://|phar://|expect://|zip://|data://|file://|glob://|compress\.zlib://|rar://)#i',
                '#<\?php#i',
            ],
            'auto_block' => ['attempts' => 3, 'frequency' => 300, 'period' => 1800],
        ],
        'referrer' => [
            'enabled' => false,
            'methods' => ['*'],
            'allow' => [],
            'block' => [],
            'auto_block' => ['attempts' => 5, 'frequency' => 60, 'period' => 1800],
        ],
        'rfi' => [
            // Disabled by default — URL fields in forms often look like RFI payloads.
            'enabled' => false,
            'methods' => ['*'],
            'patterns' => [
                '#(https?|ftp)://#i',
                '#(www\.|ftp\.)#i',
            ],
            // Keep RFI disabled globally — these exceptions only matter if you enable it.
            'except_inputs' => [
                'url', 'website', 'link', 'redirect', 'callback', 'avatar', 'image', 'photo',
                'href', 'src', 'message', 'body', 'content', 'description', 'bio', 'about', 'comment',
            ],
            'auto_block' => ['attempts' => 3, 'frequency' => 300, 'period' => 1800],
        ],
        'session' => [
            'enabled' => true,
            'methods' => ['*'],
            'patterns' => [
                // Event handlers only count after an HTML-ish delimiter (never inside base64 tokens).
                '#(<script|javascript:|[\s"\'<>;]on\w+\s*=)#i',
            ],
            'auto_block' => ['attempts' => 3, 'frequency' => 300, 'period' => 1800],
        ],
        'sqli' => [
            'enabled' => true,
            'methods' => ['*'],
            'patterns' => [
                // Keyword / statement forms (space, comments, or bare paren between union/select)
                '#(union[\s/*(]+select|select\s+.+\s+from|insert\s+into|update\s+\w+\s+set|delete\s+from|drop\s+table|truncate\s+table)#is',
                // Boolean OR/AND incl. string forms + optional parens: ') OR ('1'='1'
                '#\b(or|and)\b[\s/*()]*([\'"]?\d+[\'"]?|[\'"]\w+[\'"])\s*\)?\s*=\s*\(?\s*\2?#i',
                // Time / error based helpers (WAITFOR DELAY is not a function call)
                '#\b(sleep|benchmark|pg_sleep|extractvalue|updatexml)\s*\(|\bwaitfor\s+delay\b#i',
                // Comment / stacked query right after a closing quote or paren: admin'-- , 1');--
                // (a bare trailing ";" or "#" is normal text and common at the end of passwords)
                '~[\'")]\s*(--|\#|/\*|;)~',
            ],
            // Passwords are hashed, never interpolated into SQL — don't block "P@ss#;".
            'except_inputs' => ['password', 'password_confirmation', 'current_password', 'new_password'],
            'auto_block' => ['attempts' => 3, 'frequency' => 300, 'period' => 1800],
        ],
        'swear' => [
            'enabled' => false,
            'methods' => ['POST', 'PUT', 'PATCH'],
            'words' => [],
            'auto_block' => ['attempts' => 5, 'frequency' => 300, 'period' => 1800],
        ],
        'url' => [
            'enabled' => true,
            'methods' => ['*'],
            'inspections' => [
                // Notify / log when these protected paths are hit by non-whitelisted IPs
            ],
            'protected' => [
                'admin*',
                'login',
                'register',
            ],
            'auto_block' => ['attempts' => 10, 'frequency' => 60, 'period' => 1800],
        ],
        'xss' => [
            'enabled' => true,
            'methods' => ['*'],
            'patterns' => [
                '#<\s*script\b#i',
                '#javascript\s*:#i',
                '#on(error|load|click|mouseover|focus|blur|submit)\s*=#i',
                '#<\s*iframe\b#i',
                '#<\s*object\b#i',
                '#<\s*embed\b#i',
                '#expression\s*\(#i',
            ],
            'except_inputs' => ['password', 'password_confirmation', 'current_password', 'new_password'],
            'auto_block' => ['attempts' => 3, 'frequency' => 300, 'period' => 1800],
        ],
        'login' => [
            'enabled' => true,
            // Wider fixed window so slow credential stuffing (e.g. 4/min) still trips the block.
            'auto_block' => ['attempts' => 5, 'frequency' => 900, 'period' => 3600],
        ],
    ],
];
