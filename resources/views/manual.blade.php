@extends('firewall::layouts.master')

@section('breadcrumb')
<span class="breadcrumb-item active">{{ larafire_t('Manual') }}</span>
@endsection

@section('content')
@php
    $prefix = trim((string) config('firewall.route_prefix', 'admin'), '/');
    $basePath = '/'.($prefix === '' ? 'firewall' : $prefix.'/firewall');
    $settingsUrl = $canSettings ? route('admin.firewall.settings.index') : null;
    $rulesUrl = $canRules ? route('admin.firewall.rules.index') : null;
    $ipsUrl = $canIps ? route('admin.firewall.ips.index') : null;
    $logsUrl = $canLogs ? route('admin.firewall.logs.index') : null;
    $protectionUrl = $canSettings ? route('admin.firewall.protection.index') : null;

    $state = function (?bool $on): string {
        return match ($on) {
            true => '<span class="badge bg-success-subtle text-success-emphasis">'.larafire_t('On').'</span>',
            false => '<span class="badge bg-secondary-subtle text-secondary-emphasis">'.larafire_t('Off').'</span>',
            default => '<span class="badge bg-light text-muted">'.larafire_t('Unknown').'</span>',
        };
    };

    // What each detector looks at, what it blocks, and how to tune it.
    $rules = [
        'ip' => [
            'detects' => larafire_t('Requests from IPs on the blacklist — added by hand on the IP lists page or automatically by auto-block.'),
            'examples' => [larafire_t('Any request from an IP that was auto-blocked for repeated SQL injection attempts')],
            'risk' => larafire_t('None by itself; it only enforces the blacklist.'),
            'tune' => larafire_t('Remove an IP from the blacklist to unblock it. Whitelisted IPs skip every rule.'),
            'config' => 'middleware.ip',
        ],
        'sqli' => [
            'detects' => larafire_t('SQL injection: UNION SELECT, SELECT … FROM, INSERT INTO, DROP/TRUNCATE TABLE, always-true conditions (OR 1=1), time-based functions (SLEEP, BENCHMARK, WAITFOR DELAY) and comments right after a quote (admin\'--).'),
            'examples' => ['?id=1 UNION SELECT password FROM users', "username=admin'--", "q=' OR '1'='1"],
            'risk' => larafire_t('Low. Password fields are never inspected. Free text such as "please select one from the list" can match the SELECT … FROM pattern.'),
            'tune' => larafire_t('Exclude specific input names with except_inputs, or replace the patterns with your own custom rules.'),
            'config' => 'middleware.sqli',
        ],
        'xss' => [
            'detects' => larafire_t('Cross-site scripting: <script>, javascript: URLs, inline event handlers (onerror=, onload=, …), <iframe>, <object>, <embed>, CSS expression().'),
            'examples' => ['comment=<script>alert(1)</script>', 'name=<img src=x onerror=alert(1)>'],
            'risk' => larafire_t('Low. Rich-text editors that post raw HTML with iframes/embeds will be blocked.'),
            'tune' => larafire_t('Add the editor field (e.g. "content") to except_inputs for xss and sanitize it in your app instead.'),
            'config' => 'middleware.xss',
        ],
        'lfi' => [
            'detects' => larafire_t('Local file inclusion / path traversal: ../ and its encoded forms, /etc/passwd, /proc/self, win.ini.'),
            'examples' => ['?file=../../../../etc/passwd', '?page=..%2f..%2fconfig'],
            'risk' => larafire_t('Very low.'),
            'tune' => larafire_t('Rarely needs changes.'),
            'config' => 'middleware.lfi',
        ],
        'php' => [
            'detects' => larafire_t('PHP stream wrappers and code injection: php://, phar://, data://, expect://, zip:// … and <?php.'),
            'examples' => ['?page=php://filter/convert.base64-encode/resource=index', 'body containing <?php system($_GET[c]); ?>'],
            'risk' => larafire_t('Very low.'),
            'tune' => larafire_t('Rarely needs changes.'),
            'config' => 'middleware.php',
        ],
        'url' => [
            'detects' => larafire_t('Vulnerability scanners probing well-known paths: .env, wp-admin, wp-login, phpmyadmin, vendor/phpunit, *.php.bak, xmlrpc.php.'),
            'examples' => ['GET /.env', 'GET /wp-login.php', 'GET /vendor/phpunit/phpunit/src/Util/PHP/eval-stdin.php'],
            'risk' => larafire_t('Very low (unless your app really serves one of these paths).'),
            'tune' => larafire_t('Add your own paths as custom rules in the "url" group (wildcards allowed, e.g. backup*.zip).'),
            'config' => 'middleware.url',
        ],
        'login' => [
            'detects' => larafire_t('Repeated failed logins (credential stuffing / brute force) via Laravel\'s Failed auth event.'),
            'examples' => ['10 wrong passwords from one IP within 15 minutes (Basic profile)'],
            'risk' => larafire_t('Low. Staff behind one office IP share the counter — whitelist the office IP.'),
            'tune' => larafire_t('Thresholds come from the protection profile (or config in Custom).'),
            'config' => 'middleware.login',
        ],
        'bot' => [
            'detects' => larafire_t('User-Agents that look like bots (bot, crawl, spider, curl, wget, python-requests, scrapy …) unless they are on the allow list, plus anything on the block list (HTTrack, WebCopier …).'),
            'examples' => ['User-Agent: python-requests/2.31', larafire_t('User-Agent: HTTrack Website Copier')],
            'risk' => larafire_t('Low. Uptime monitors and partner integrations using curl may be blocked — add them to the allow list. Search engines (Googlebot, Bingbot …) are allowed by default.'),
            'tune' => larafire_t('Custom rules in the "bot" group: Allow = permitted crawlers, Block = banned ones. Skipped for mobile and API channels.'),
            'config' => 'middleware.bot',
        ],
        'agent' => [
            'detects' => larafire_t('Requests without a User-Agent (typical for scripts and scanners) and browsers/platforms/devices on your block list — or not on your allow list, if you set one.'),
            'examples' => ['A request with an empty User-Agent header'],
            'risk' => larafire_t('Low for browsers. Skipped for mobile and API channels, whose clients often send no User-Agent.'),
            'tune' => larafire_t('Custom rules in the "agent" group (Allow/Block, matched against the User-Agent).'),
            'config' => 'middleware.agent',
        ],
        'session' => [
            'detects' => larafire_t('Tampered cookies carrying script payloads (<script, javascript:, event handlers). Laravel\'s own encrypted cookies are skipped.'),
            'examples' => ['Cookie: theme="><script>…'],
            'risk' => larafire_t('Low.'),
            'tune' => larafire_t('Skipped for mobile and API channels.'),
            'config' => 'middleware.session',
        ],
        'rfi' => [
            'detects' => larafire_t('Remote file inclusion: full URLs (http://, https://, ftp://, www.) in input values or the request URL.'),
            'examples' => ['?page=http://evil.example/shell.txt'],
            'risk' => larafire_t('Medium. Any form field that legitimately holds a URL is flagged — fields named url, website, link, avatar, image, message, content … are excluded by default.'),
            'tune' => larafire_t('Add your URL field names to except_inputs for rfi. The browser\'s Referer header is not inspected.'),
            'config' => 'middleware.rfi',
        ],
        'referrer' => [
            'detects' => larafire_t('Visits arriving from referring sites on your block list — or, once you set an allow list, from any site not on it (direct visits with no Referer are always allowed).'),
            'examples' => ['Referer: https://spam-site.example/…'],
            'risk' => larafire_t('Does nothing until you add a list. An allow list is strict: links from search engines and social sites are blocked unless listed.'),
            'tune' => larafire_t('Custom rules in the "referrer" group. Skipped for mobile and API channels.'),
            'config' => 'middleware.referrer',
        ],
        'swear' => [
            'detects' => larafire_t('Words from your profanity list in submitted forms (POST, PUT, PATCH).'),
            'examples' => ['A comment containing a listed word'],
            'risk' => larafire_t('Does nothing until you add words. Short words can match inside longer ones.'),
            'tune' => larafire_t('Custom rules in the "swear" group (one word per rule).'),
            'config' => 'middleware.swear',
        ],
        'country' => [
            'detects' => larafire_t('Visitors from countries you block (blocklist) or outside the countries you allow (allowlist).'),
            'examples' => [larafire_t('Allowlist BD, IN → a visitor from US is blocked')],
            'risk' => larafire_t('Depends on your list. Travelling staff and VPN users are affected.'),
            'tune' => larafire_t('Settings → Country. Country comes from CDN headers (Cloudflare CF-IPCountry, CloudFront …) or an IP lookup.'),
            'config' => 'middleware.country',
        ],
        'vpn' => [
            'detects' => larafire_t('Visitors coming through VPNs, anonymous proxies and (optionally) hosting/data-centre networks.'),
            'examples' => ['A visitor using a commercial VPN exit node'],
            'risk' => larafire_t('Medium — many legitimate users use VPNs or corporate proxies.'),
            'tune' => larafire_t('Settings → VPN. Set FIREWALL_IPINFO_TOKEN for more accurate detection.'),
            'config' => 'middleware.vpn',
        ],
    ];

    $toc = [
        'intro' => larafire_t('How LaraFire works'),
        'quick-start' => larafire_t('Quick start'),
        'modes' => larafire_t('GUI & CLI modes'),
        'profiles' => larafire_t('Protection profiles'),
        'rules' => larafire_t('Detection rules'),
        'protection' => larafire_t('Request checks, rate limits, bots, threat feeds and security headers'),
        'custom-rules' => larafire_t('Custom rules'),
        'crs' => larafire_t('OWASP Core Rule Set & rule updates'),
        'ip-lists' => larafire_t('IP lists & auto-block'),
        'channels' => larafire_t('Channels (web, mobile, API)'),
        'geo' => larafire_t('Country & VPN restrictions'),
        'logs' => larafire_t('Attack logs, reports & alerts'),
        'operations' => larafire_t('Lockdown, audit log, backup & API'),
        'api' => larafire_t('Management API'),
        'mcp' => larafire_t('MCP server'),
        'updates' => larafire_t('Updates'),
        'troubleshooting' => larafire_t('Troubleshooting'),
        'reference' => larafire_t('Reference'),
    ];

    $envVars = [
        ['FIREWALL_ENABLED', 'true', larafire_t('Master switch. Set to false to bypass the whole WAF (emergency off).')],
        ['FIREWALL_GUI / FIREWALL_CLI', 'true / true', larafire_t('GUI mode (admin pages) and CLI mode (artisan commands). A choice saved with larafire:mode wins.')],
        ['FIREWALL_PROFILE', 'empty', larafire_t('basic | standard | advanced | custom. A profile chosen in Settings wins.')],
        ['FIREWALL_WHITELIST', larafire_t(':ips (local only)', ['ips' => '127.0.0.1,::1']), larafire_t('Comma-separated IPs that skip every rule.')],
        ['FIREWALL_MIDDLEWARE_GROUPS', 'web,mobile,api', larafire_t('Laravel middleware groups the WAF is attached to.')],
        ['FIREWALL_AUTO_ATTACH', 'true', larafire_t('Attach the WAF to those groups automatically.')],
        ['FIREWALL_CHANNEL_WEB / _MOBILE / _API', 'true', larafire_t('Protect each channel.')],
        ['FIREWALL_UNKNOWN_CHANNELS', 'protect', larafire_t('protect = scan unlisted channels, skip = let them through.')],
        ['FIREWALL_BLOCK_CODE', '403', larafire_t('HTTP status returned to blocked requests.')],
        ['FIREWALL_BLOCK_REDIRECT', 'empty', larafire_t('Redirect blocked browsers to this URL instead.')],
        ['FIREWALL_BLOCK_VIEW', 'empty', larafire_t('Blade view to render for blocked requests (receives $ip).')],
        ['FIREWALL_JSON_BLOCK', 'true', larafire_t('JSON block responses for SPA/API stacks.')],
        ['FIREWALL_COUNTRY_MODE', 'disabled', larafire_t('disabled | blocklist | allowlist.')],
        ['FIREWALL_COUNTRY_BLOCK / _ALLOW', 'empty', larafire_t('ISO country codes, comma-separated (e.g. RU,CN).')],
        ['FIREWALL_COUNTRY_BLOCK_UNKNOWN', 'false', larafire_t('Block visitors whose country cannot be determined.')],
        ['FIREWALL_BLOCK_VPN / _PROXY / _HOSTING', 'true / true / false', larafire_t('What the VPN rule blocks.')],
        ['FIREWALL_IPINFO_TOKEN', 'empty', larafire_t('ipinfo.io token for better geo/VPN data.')],
        ['FIREWALL_NOTIFY_MAIL / _TO', 'false / empty', larafire_t('Email an alert for each detected attack.')],
        ['FIREWALL_MAIL_SOURCE', 'auto', larafire_t('auto | env | larafire — how LaraFire sends emails. A choice saved in Settings wins.')],
        ['FIREWALL_ALERT_LEVEL / _THROTTLE / _MAX_PER_HOUR', 'low / 15 / 30', larafire_t('Alert level, minutes between the same alert, and alerts per hour.')],
        ['FIREWALL_ALERT_DELIVERY / _QUEUE_CONNECTION / _QUEUE', 'auto / empty / empty', larafire_t('auto | queue | after_response — how alerts are sent, and the queue connection and queue name.')],
        ['FIREWALL_SLACK_WEBHOOK, _TEAMS_WEBHOOK, _TELEGRAM_TOKEN / _CHAT_ID, _WEBHOOK_URL / _SECRET', 'empty', larafire_t('Alert channels. Channels saved in Settings win.')],
        ['FIREWALL_FAIL_MODE', 'open', larafire_t('open | closed — what happens when a check itself fails.')],
        ['FIREWALL_LOG_RETENTION_DAYS', '0', larafire_t('Delete attack logs older than this many days (0 keeps all). A value saved in Settings wins.')],
        ['FIREWALL_TRUSTED_PROXIES / FIREWALL_PROXY_HEADER', 'empty / x-forwarded-for', larafire_t('Trusted proxies: empty (the app decides), *, cloudflare or IPs and ranges, and the header with the visitor IP. A choice saved in Settings wins.')],
        ['FIREWALL_ANOMALY_THRESHOLD', '5', larafire_t('Anomaly score that blocks a request (OWASP CRS rules).')],
        ['FIREWALL_CRS_PARANOIA / _MODE / _AUTO_UPDATE', '1 / score / false', larafire_t('Core Rule Set paranoia level (1–4), what a match does (score | log | block), and automatic updates. Choices saved on the Rules page win.')],
        ['FIREWALL_RULE_FEED_URL / _SECRET', 'empty', larafire_t('Rule feed URL and its signing secret.')],
        ['FIREWALL_TENANCY / _TENANT_RESOLVER / _TENANT_HEADER / _TENANT_ISOLATE_BANS', 'false / auto / X-Tenant / false', larafire_t('Multi-tenant support, how the tenant is found (auto | host | header | a class), the header name, and bans per tenant.')],
        ['FIREWALL_API / _TOKEN / _PREFIX / _RATE_LIMIT', 'true / empty / api/firewall / 60', larafire_t('Management API: on or off, a fixed token, the URL prefix, and requests per minute per token.')],
        ['FIREWALL_API_GUARDS', 'auto', larafire_t('Which of your app’s token guards the management API tries first: auto, none, or guard names such as sanctum,api.')],
        ['FIREWALL_MCP / _READ_ONLY / _ORIGINS', 'true / false / empty', larafire_t('MCP server for AI assistants: on or off, read-only, and other allowed browser origins. A choice saved in Settings wins.')],
        ['FIREWALL_MCP_HTTP / _STDIO / FIREWALL_CHANNEL_MCP', 'true / true / true', larafire_t('MCP channels: HTTP, stdio (larafire:mcp), and whether the WAF inspects MCP requests. A choice saved in Settings wins.')],
        ['FIREWALL_MCP_DISABLED_TOOLS', 'empty', larafire_t('MCP tools assistants may not use, comma-separated. The choice in Settings wins.')],
        ['FIREWALL_MCP_MONITOR / _LOG_DAYS', 'true / 30', larafire_t('Record MCP requests and refused connections, and for how many days (0 keeps them).')],
        ['FIREWALL_REPORT_SCHEDULE, _FREQUENCY, _TIME, _DAY, _DAYS', 'false, daily, 09:00, 1, 7', larafire_t('Scheduled security report.')],
        ['FIREWALL_REPORT_STYLE', 'default', larafire_t('Email report style: default | executive | incident | technical | pdf. A choice saved in Settings wins.')],
        ['FIREWALL_ROUTE_PREFIX', 'admin', larafire_t('Admin UI is served at /{prefix}/firewall.')],
        ['FIREWALL_UI_THEME', 'auto', larafire_t('auto uses your app\'s theme colours; larafire uses LaraFire\'s own look.')],
        ['FIREWALL_LAUNCHER / _POSITION / _PATHS', 'auto / bottom-right / empty', larafire_t('Corner shortcut button on your app\'s pages, where it sits, and on which pages.')],
        ['FIREWALL_AUTH_MODE', 'hybrid', larafire_t('hybrid | auth | permissions — who may open the admin UI.')],
        ['FIREWALL_UPDATE_CHECK', 'true', larafire_t('Look for new LaraFire releases.')],
        ['FIREWALL_WEB_UPDATE', 'true', larafire_t('Allow "Update now" from the browser.')],
        ['FIREWALL_COMPOSER / FIREWALL_PHP_BINARY', 'auto', larafire_t('Paths used by the updater.')],
    ];

    $commands = [
        ['php artisan larafire:install', larafire_t('Installer: runtime, frontend, languages, migrations. Both modes by default; --gui or --cli installs one.')],
        ['php artisan larafire:mode gui|cli|both', larafire_t('Switch to GUI mode, CLI mode or both; --enable / --disable turn one mode on or off.')],
        ['php artisan larafire:mode:status', larafire_t('Show whether GUI mode and CLI mode are on (--json).')],
        ['php artisan larafire:settings', larafire_t('Show every setting; get <key> reads one, set <key> <value> changes it (--json).')],
        ['php artisan larafire:logs', larafire_t('Attack logs: list (--ip=, --level=, --rule=, --days=), show, status, export to CSV, delete, clear.')],
        ['php artisan larafire:iplist', larafire_t('List blocked and whitelisted IPs (--type=, --search=, --expired, --json).')],
        ['php artisan larafire:ipunallow {ip}', larafire_t('Remove an IP from the whitelist.')],
        ['php artisan larafire:report', larafire_t('Email the report (send), save it (html, pdf) or choose the email style (style); --days=, --format=, --style=, --to=, --path=.')],
        ['php artisan larafire:mcp', larafire_t('Run the MCP server over stdio for an AI assistant on this server; --activity shows MCP requests and clients (--limit=, --status=, --json).')],
        ['php artisan larafire:help', larafire_t('Show commands, options and the current configuration.')],
        ['php artisan larafire:status', larafire_t('Is the firewall running? Shows the master switch and where it is set, the profile, engine, active rules, blocked IPs and today\'s attacks (--json).')],
        ['php artisan larafire:start', larafire_t('Turn the firewall on (the same master switch as in Settings; wins over FIREWALL_ENABLED, no config:clear needed).')],
        ['php artisan larafire:stop', larafire_t('Turn the firewall off: requests are not checked, blocked or logged until larafire:start. Asks for confirmation in production (--force to skip).')],
        ['php artisan larafire:restart', larafire_t('Clear the settings, rules and IP-list caches and turn the firewall on, so every change takes effect at once.')],
        ['php artisan larafire:dashboard', larafire_t('Dashboard summary and Firewall Health checks in the terminal (--json).')],
        ['php artisan larafire:ipsearch {ip}', larafire_t('Is an IP allowed, blocked or not listed? Includes its attack history.')],
        ['php artisan larafire:ipblock {ip}', larafire_t('Block an IP (--hours= for a temporary block, --reason=, --force to take it off the whitelist).')],
        ['php artisan larafire:ipunblock {ip}', larafire_t('Remove an IP from the blocklist.')],
        ['php artisan larafire:ipallow {ip}', larafire_t('Whitelist an IP so it skips every rule (--hours= for a temporary whitelist, --reason=).')],
        ['php artisan larafire:menu', larafire_t('Show how to add Firewall to your app\'s menu; --install / --remove change the starter-kit sidebar and rebuild assets (--build, --no-build).')],
        ['php artisan larafire:feeds', larafire_t('Download the threat feeds now (--status, --force). The scheduler runs it every night.')],
        ['php artisan larafire:lockdown', larafire_t('Emergency lockdown: on, off or status (--minutes=, --reason=, --challenge).')],
        ['php artisan larafire:rules', larafire_t('List, export, import, enable or disable rules (--group=, --id=).')],
        ['php artisan larafire:rules update', larafire_t('Install new CRS releases and pull the rule feed (--force). The scheduler runs it every day.')],
        ['php artisan larafire:crs', larafire_t('OWASP Core Rule Set: status, update (download the newest release), import a folder or archive, paranoia, mode, remove.')],
        ['php artisan larafire:backup', larafire_t('Create or restore a backup of settings, rules and IP lists (--force).')],
        ['php artisan larafire:audit', larafire_t('Show the audit log; --verify checks that no entry was changed.')],
        ['php artisan larafire:prune', larafire_t('Delete old attack logs (--days=, --dry-run). Runs every night when retention is set.')],
        ['php artisan larafire:topips', larafire_t('Top 20 IPs by blocked requests (--limit=, --days=).')],
        ['php artisan larafire:update', larafire_t('Check for and install updates (--check, --force, --rollback).')],
        ['php artisan firewall:send-report', larafire_t('Email the security report now (--days=, --format=html|pdf|both, --scheduled).')],
        ['php artisan larafire:loadfakedata', larafire_t('Load demo IP lists and attack logs (--force).')],
        ['php artisan larafire:removefakedata', larafire_t('Remove only the demo data (--force).')],
        ['php artisan larafire:uninstall', larafire_t('Remove LaraFire (--keep-data, --keep-config, --remove-foundation).')],
    ];
    $link = fn (?string $url, string $label, string $fragment = '') => $url
        ? '<a href="'.e($url.$fragment).'">'.e(larafire_t($label)).'</a>'
        : e(larafire_t($label));
@endphp

<div class="lf-manual-header d-flex align-items-center gap-3 mb-3">
    @if ($lfLogo = larafire_logo_src())
        <img src="{{ $lfLogo }}" alt="{{ larafire_t('LaraFire') }}" class="lf-manual-logo flex-shrink-0" width="200" height="66">
    @endif
    <div class="min-w-0">
        <h5 class="mb-0 fw-bold lh-sm">{{ larafire_t('LaraFire Manual') }} <span class="lf-manual-version">v{{ $version }}</span></h5>
        <div class="text-muted fs-xs mt-1">{{ larafire_t('Everything you need to understand and configure the firewall') }}</div>
    </div>
</div>

<div class="{{ larafire_grid() }} lf-manual">
    {{-- Table of contents --}}
    <div class="{{ larafire_col(3) }}">
        <div class="card mb-4 lf-manual-toc">
            <div class="card-body">
                <input type="search" class="form-control form-control-sm mb-3" id="lf-manual-search"
                    placeholder="{{ larafire_t('Search the manual…') }}" aria-label="{{ larafire_t('Search the manual') }}">
                <nav class="nav flex-column fs-sm" aria-label="{{ larafire_t('Manual sections') }}">
                    @foreach ($toc as $id => $label)
                        <a class="nav-link px-0 py-1" href="#{{ $id }}" data-toc="{{ $id }}">{{ $label }}</a>
                    @endforeach
                </nav>
                <hr>
                <div class="fs-xs text-muted">
                    {{ larafire_t('Firewall:') }} {!! $state($enabled) !!}<br>
                    {{ larafire_t('Profile:') }} <strong>{{ $profiles[$profile]['label'] ?? ucfirst($profile) }}</strong>
                </div>
            </div>
        </div>
    </div>

    {{-- Content --}}
    <div class="{{ larafire_col(9) }}">
        <div id="lf-manual-empty" class="alert alert-light border d-none">{{ larafire_t('No section matches your search.') }}</div>

        {{-- 1. Intro --}}
        <section id="intro" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('How LaraFire works') }}</h2>
                <p>{{ larafire_t('LaraFire is a Web Application Firewall (WAF) that runs inside your Laravel app. Every request on the protected middleware groups passes through these checks, in order:') }}</p>
                <ol class="mb-3">
                    <li>{!! larafire_t('<strong>Skip lists</strong> — paths in <code>firewall.except</code> (health checks, Livewire, Horizon, the firewall admin itself …) and disabled channels pass straight through.') !!}</li>
                    <li>{!! larafire_t('<strong>Whitelist</strong> — allowlisted IPs skip every rule.') !!}</li>
                    <li>{!! larafire_t('<strong>Blacklist</strong> — blocked IPs are rejected immediately.') !!}</li>
                    <li>{!! larafire_t('<strong>Detection rules</strong> — each enabled rule inspects the request: form and query values, the URL, the User-Agent and (except for RFI) the Referer.') !!}</li>
                    <li>{!! larafire_t('<strong>Monitor or block</strong> — a check set to <em>Monitor only</em> logs what it finds and lets the request through, so you can try it safely. Risky visitors can get a short browser check instead of a block.') !!}</li>
                    <li>{!! larafire_t('<strong>Block &amp; log</strong> — a match returns <code>403</code> (or your redirect/view/JSON), is written to the attack log, and counts towards <strong>auto-block</strong>. Too many hits in a short window put the IP on the blacklist for a while.') !!}</li>
                </ol>
                <div class="alert alert-info fs-sm mb-0">
                    {!! larafire_t('<strong>Golden rule:</strong> start with the <em>Basic</em> profile, watch the attack logs for a few days, then tighten. A firewall that blocks real visitors does more harm than good.') !!}
                </div>
            </div>
        </section>

        {{-- 2. Quick start --}}
        <section id="quick-start" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Quick start') }}</h2>
                <ol class="mb-0">
                    <li class="mb-2"><strong>{{ larafire_t('Pick a protection profile.') }}</strong> {!! larafire_t(':settings → Protection profile.', ['settings' => $link($settingsUrl, 'Settings')]) !!} {!! larafire_t(':basic is safest; move to :standard once logs look clean.', ['basic' => '<em>'.e(larafire_t('Basic')).'</em>', 'standard' => '<em>'.e(larafire_t('Standard')).'</em>']) !!}</li>
                    <li class="mb-2"><strong>{{ larafire_t('Behind Cloudflare, a load balancer or nginx?') }}</strong> {!! larafire_t('Trust the proxy, otherwise every visitor looks like the proxy\'s IP and one auto-block locks everyone out. In :file:', ['file' => '<code>bootstrap/app.php</code>']) !!}
                        <pre class="bg-body-tertiary border rounded p-2 mt-2 mb-0 fs-xs">-&gt;withMiddleware(function (Middleware $middleware) {
    $middleware-&gt;trustProxies(at: '*'); // or your proxy IPs
})</pre>
                        <div class="fs-sm mt-2">{!! larafire_t('Or set it in :settings → Reliability & retention → Trusted proxies (Cloudflare, or your proxy IPs and header). The page shows the IP LaraFire sees for your own request.', ['settings' => $link($settingsUrl, 'Settings')]) !!}</div></li>
                    <li class="mb-2"><strong>{{ larafire_t('Whitelist your own IPs') }}</strong> {!! larafire_t('(office, VPN, monitoring) on :page or with :env, so you can never lock yourself out.', ['page' => $link($ipsUrl, 'IP lists'), 'env' => '<code>FIREWALL_WHITELIST</code>']) !!}</li>
                    <li class="mb-2">{!! larafire_t('<strong>Turn on alerts</strong> — email notifications and the scheduled report in Settings.') !!}</li>
                    <li><strong>{{ larafire_t('Review the logs') }}</strong> — {!! larafire_t(':page show what was blocked and why. Unblock and tune anything that is a false positive.', ['page' => $link($logsUrl, 'Attack logs')]) !!}</li>
                </ol>
            </div>
        </section>

        {{-- GUI & CLI modes --}}
        <section id="modes" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('GUI & CLI modes') }}</h2>
                <p>{!! larafire_t('LaraFire can be managed in two ways. <strong>GUI mode</strong> is the admin pages in your browser; <strong>CLI mode</strong> is the <code>php artisan larafire:*</code> commands, for server administrators. Both are on by default. The firewall protects your site in every mode; the modes only decide where it is managed.') !!}</p>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">php artisan larafire:install              # both modes (default)
php artisan larafire:install --gui        # GUI mode only
php artisan larafire:install --cli        # CLI mode only

php artisan larafire:mode gui             # switch to GUI mode only
php artisan larafire:mode cli             # switch to CLI mode only
php artisan larafire:mode both            # use both again
php artisan larafire:mode gui --enable    # turn one mode on or off,
php artisan larafire:mode cli --disable   # keeping the other as it is
php artisan larafire:mode:status</pre>
                <ul class="mb-3">
                    <li>{!! larafire_t('<strong>GUI mode off</strong> — the admin pages show a short notice with the command that turns them back on, and the Firewall menu and corner button disappear. Signed-out visitors still go to the login page.') !!}</li>
                    <li>{!! larafire_t('<strong>CLI mode off</strong> — management commands stop with a message. <code>larafire:mode</code>, <code>larafire:mode:status</code>, <code>larafire:install</code>, <code>larafire:update</code> and <code>larafire:help</code> always work, and the scheduler still refreshes threat feeds, updates rules, prunes logs and sends scheduled reports.') !!}</li>
                    <li>{{ larafire_t('At least one mode stays on, so LaraFire can always be managed. Every mode change is written to the audit log.') }}</li>
                </ul>
                <h3 class="h6 fw-semibold">{{ larafire_t('Everything from the terminal') }}</h3>
                <p class="fs-sm">{{ larafire_t('With CLI mode on, most of the admin works from the terminal:') }}</p>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">php artisan larafire:settings                         # every setting and its value
php artisan larafire:settings set profile standard    # change one (on/off, a choice, a list)
php artisan larafire:logs --level=high --days=7       # attack logs; also show, status, export, clear
php artisan larafire:iplist                           # blocked and whitelisted IPs
php artisan larafire:report send --style=executive    # email the report; also html, pdf, style</pre>
                <p class="fs-sm mb-0">{!! larafire_t('Run :command for the full list.', ['command' => '<code>php artisan larafire:help</code>']) !!}</p>
            </div>
        </section>

        {{-- 3. Profiles --}}
        <section id="profiles" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Protection profiles') }}</h2>
                <p>{!! larafire_t('A profile is a one-click preset: it decides which detection rules run and how quickly offenders are auto-blocked. Your current profile is :profile.', ['profile' => '<strong>'.e($profiles[$profile]['label'] ?? $profile).'</strong>']) !!}</p>
                <ul>
                    @foreach ($profiles as $key => $meta)
                        <li><strong>{{ $meta['label'] }}</strong> — {{ $meta['tagline'] }}. {{ $meta['description'] }}</li>
                    @endforeach
                </ul>
                <p class="fs-sm">{!! larafire_t('In <em>Basic</em>, <em>Standard</em> and <em>Advanced</em> the rule switches in Settings are locked. Choose <em>Custom</em> to set each rule yourself — your custom choices are kept even while a preset is active. Country and VPN restrictions are configured separately and apply in every profile.') !!}</p>
                @include('firewall::partials.profile-matrix', ['profiles' => $profiles, 'ruleLabels' => $ruleLabels])
            </div>
        </section>

        {{-- 4. Detection rules --}}
        <section id="rules" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Detection rules') }}</h2>
                <p class="fs-sm">{!! larafire_t('The badge shows whether each rule is active right now. Change them in :settings (Custom profile) or via the profile.', ['settings' => $link($settingsUrl, 'Settings')]) !!}</p>

                @foreach ($rules as $name => $rule)
                    <div class="border rounded p-3 mb-3 lf-manual-rule" id="rule-{{ $name }}">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <h3 class="h6 fw-semibold mb-0">{{ $ruleLabels[$name] ?? strtoupper($name) }}</h3>
                            {!! $state($ruleState[$name] ?? null) !!}
                            @if (! empty($customRuleGroups[$name]))
                                <span class="badge bg-warning-subtle text-warning-emphasis">{{ larafire_t(':count custom rule(s) active', ['count' => locale_number($customRuleGroups[$name])]) }}</span>
                            @endif
                        </div>
                        <p class="fs-sm mb-2">{{ $rule['detects'] }}</p>
                        <div class="fs-xs text-muted mb-1">{{ larafire_t('Blocked examples:') }}</div>
                        <ul class="fs-xs mb-2">
                            @foreach ($rule['examples'] as $example)
                                <li><code>{{ $example }}</code></li>
                            @endforeach
                        </ul>
                        <div class="fs-sm"><strong>{{ larafire_t('Risk of blocking real users:') }}</strong> {{ $rule['risk'] }}</div>
                        <div class="fs-sm"><strong>{{ larafire_t('Tuning:') }}</strong> {{ $rule['tune'] }}</div>
                        <div class="fs-xs text-muted mt-1">{{ larafire_t('Config key:') }} <code>firewall.{{ $rule['config'] }}</code></div>
                    </div>
                @endforeach

                <div class="border rounded p-3 mb-0">
                    <h3 class="h6 fw-semibold">{!! larafire_t('Whitelist-only routes (<code>firewall.whitelist</code>)') !!}</h3>
                    <p class="fs-sm mb-2">{{ larafire_t('Not a detector: a middleware you add to sensitive route groups so only allowlisted IPs can reach them.') }}</p>
                    <pre class="bg-body-tertiary border rounded p-2 mb-0 fs-xs">Route::middleware(['web', 'auth', 'firewall.whitelist'])-&gt;prefix('backoffice')-&gt;group(…);</pre>
                </div>
            </div>
        </section>

        {{-- 4b. Protection page --}}
        <section id="protection" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Request checks, rate limits, bots, threat feeds and security headers') }}</h2>
                <p>{!! larafire_t('These checks are set up on :page: command execution, path traversal, XXE, SSRF, file uploads, rate limits, credential stuffing, bots and the browser check, threat feeds, the risk score and security headers. Each one can block, or only log as Monitor so you can try it first. IP lists accept whole ranges such as 203.0.113.0/24.', ['page' => $link($protectionUrl, 'Protection')]) !!}</p>
                <ul class="mt-3">
                    <li>{!! larafire_t('<strong>Request checks</strong> — command and code execution (including template injection and Log4Shell), path traversal, XXE, header injection (CRLF), unsafe deserialization, SSRF to internal addresses and cloud metadata, malicious uploads, malformed HTTP, Host header spoofing and cross-site form posts. Values are checked after decoding (URL, HTML entities, Unicode, base64), so encoded attacks are caught too.') !!}</li>
                    <li>{!! larafire_t('<strong>Rate limits</strong> — requests per IP, with stricter limits on sign-in, password reset, codes and sign-up, plus credential stuffing and account enumeration (one IP trying many accounts or emails).') !!}</li>
                    <li>{!! larafire_t('<strong>Bots</strong> — scripts, headless browsers and fake browsers. Search engines are verified by reverse DNS, so a fake Googlebot is blocked. The browser check (built-in proof of work, Turnstile, hCaptcha or reCAPTCHA) can be shown to risky visitors, or to everyone while you are under attack.') !!}</li>
                    <li>{!! larafire_t('<strong>Threat intelligence</strong> — public lists of malicious IPs (FireHOL level 1, Spamhaus DROP, Tor exits) updated nightly, allow or block lists of networks (ASN), and a risk score per IP that grows with each attack, fades over time and spots multi-stage attacks. Scanners that cause many “not found” pages, refused requests or errors are blocked.') !!}</li>
                    <li>{!! larafire_t('<strong>Security headers</strong> — CSP (or report-only), HSTS on HTTPS, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, COOP and CORS, and removal of headers that reveal your server. Basic and Custom send only the headers that cannot break a page until you save the Security headers card.') !!}</li>
                </ul>
                <p class="fs-sm">{!! larafire_t('The profile decides which of these checks are on and, for attack checks, when an IP is blocked; rate limits, stuffing, bots, behaviour and the risk score keep their own limits in every profile. Start a new check with <em>Monitor only</em>, watch the logs for a few days, then switch it to <em>Block</em>.') !!}</p>
                <p class="fs-sm mb-0">{!! larafire_t('<strong>Riskiest IPs and attack campaigns</strong> appear on the dashboard and the Protection page. A campaign is the same attack from several IPs; <em>Block all</em> blocks its IPs for the time you choose.') !!}</p>
            </div>
        </section>

        {{-- 5. Custom rules --}}
        <section id="custom-rules" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Custom rules') }}</h2>
                <p>{!! larafire_t('On :page you can manage the patterns each detector uses without editing code. Every rule has:', ['page' => $link($rulesUrl, 'Rules')]) !!}</p>
                <ul>
                    <li>{!! larafire_t('<strong>Group</strong> — the detector it belongs to (sqli, xss, bot, url …).') !!}</li>
                    <li>{!! larafire_t('<strong>Action</strong> — <em>Block</em>, or <em>Allow</em> for groups with allow lists (bot, agent, referrer).') !!}</li>
                    <li>{!! larafire_t('<strong>Match type</strong> — <em>Contains</em> (plain text, case-insensitive), <em>Wildcard</em> (<code>*</code> any text, <code>?</code> one character) or <em>Regex</em> (full PCRE with delimiters, e.g. <code>#union\\s+select#i</code>).') !!}</li>
                </ul>
                <div class="alert alert-warning fs-sm">
                    {!! larafire_t('<strong>Important:</strong> once a group has at least one enabled custom rule, those rules <em>replace</em> the built-in patterns of that group — they are not added on top. Use <strong>Generate defaults</strong> first to copy the built-in patterns, then edit or extend them.') !!}
                </div>
                <h3 class="h6 fw-semibold">{{ larafire_t('Rules per channel') }}</h3>
                <p class="fs-sm">{!! larafire_t('Every rule is <strong>common</strong> by default: it checks requests on all channels (web, mobile, api and any custom channel). Generated defaults are always common. To use separate rules for some channels, edit a rule and choose <em>Only selected channels</em>, then tick one or more channels. For each request LaraFire uses the group\'s common rules plus the rules limited to that request\'s channel. If a channel ends up with no rules of a group at all, that channel falls back to the built-in patterns, so limiting rules never leaves a channel unprotected. The Rules list shows each rule\'s channels.') !!}</p>
                <p class="fs-sm">{{ larafire_t('Invalid regular expressions are skipped (and logged) instead of breaking requests. Changes apply immediately.') }}</p>
                <h3 class="h6 fw-semibold">{{ larafire_t('Rules with your own conditions') }}</h3>
                <ul class="fs-sm mb-0">
                    <li>{!! larafire_t('<strong>Custom rules (Your Own Conditions)</strong> is a group of its own: instead of a pattern, a rule has up to 20 conditions on the IP or range, country, path, URL, query string, method, host, user agent, referrer, a header, parameter or cookie, route name, channel or signed-in state. It matches when all, or any, of them are true. Custom rules run right after the IP lists.') !!}</li>
                    <li>{!! larafire_t('<strong>Actions</strong> — <em>Allow</em> skips every check, some checks, or only some inputs; <em>Block</em>; <em>Log only</em>; <em>Browser check</em> or <em>CAPTCHA</em>; <em>Rate limit</em> (requests per IP per period, then 429); <em>Temporary ban</em> of the IP.') !!}</li>
                    <li>{!! larafire_t('<strong>Priority, schedule and severity</strong> — lower numbers run first; a rule can start and expire at set times; severity and notes help your team.') !!}</li>
                    <li>{!! larafire_t('<strong>Hits, history, import and export</strong> — the Rules page shows how often each rule matched and turns a whole group on or off. Every change is kept as a version you can restore, and rules move between sites with Export / Import (or <code>php artisan larafire:rules</code>).') !!}</li>
                    <li>{!! larafire_t('<strong>Whole-request checks and anomaly scores</strong> — conditions can also check every parameter, header or cookie at once, their names, the request body, uploaded file names and the raw URI, after decoding steps. <em>Add to anomaly score</em> adds points instead of blocking; the request is blocked once all matching rules together reach the threshold.') !!}</li>
                </ul>
            </div>
        </section>

        <section id="crs" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('OWASP Core Rule Set & rule updates') }}</h2>
                <p>{!! larafire_t('The OWASP Core Rule Set (CRS) is the community rule set of ModSecurity and Coraza. On :page → <em>Core Rule Set</em>, <em>Download from GitHub</em> installs the newest release, or upload its rule files or a release .zip / .tar.gz.', ['page' => $link($rulesUrl, 'Rules')]) !!}</p>
                <ul class="fs-sm mb-0">
                    <li>{!! larafire_t('<strong>What comes over</strong> — about 210 request rules (SQL injection, XSS, command execution, PHP and Java attacks, file access, scanners, protocol abuse) become custom rules, with their decoding steps. Rules that need ModSecurity internals are left out and counted.') !!}</li>
                    <li>{!! larafire_t('<strong>Paranoia level</strong> — 1 (few false positives) to 4 (strict). Rules above the level are off; changing it switches only the levels in between, so rules you turned off stay off.') !!}</li>
                    <li>{!! larafire_t('<strong>When a rule matches</strong> — <em>Anomaly score</em> adds the rule\'s points (critical 5, error 4, warning 3, notice 2) and blocks at the threshold (5: one critical match, as in CRS); <em>Log only</em> to try the rules first; or <em>Block on any match</em>.') !!}</li>
                    <li>{!! larafire_t('<strong>Exceptions</strong> — CRS rules run after your own, so an Allow rule still wins. <em>Mark as false positive</em> on a CRS block adds an Allow rule that skips just the rules that fired.') !!}</li>
                    <li>{!! larafire_t('<strong>Automatic updates</strong> — tick <em>Install new CRS releases automatically</em>, or set a rule feed: a URL serving a LaraFire rules export (from the site where you keep your rules), optionally signed. <code>php artisan larafire:rules update</code> runs daily with the scheduler; new rules are added, changed ones updated, dropped ones turned off.') !!}</li>
                </ul>
            </div>
        </section>

        {{-- 6. IP lists --}}
        <section id="ip-lists" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('IP lists & auto-block') }}</h2>
                <ul>
                    <li>{!! larafire_t('<strong>Whitelist</strong> — always allowed, never scanned, never auto-blocked. Use for your office, VPN, CI and monitoring IPs. Also settable with <code>FIREWALL_WHITELIST</code>. Entries can be permanent or temporary (<em>whitelisted until</em>): after that date the IP is no longer trusted and is checked by the rules like any visitor — it is not blocked.') !!}</li>
                    <li>{!! larafire_t('<strong>Blacklist</strong> — always rejected. Entries can be permanent or expire (<em>blocked until</em>).') !!}</li>
                    <li>{!! larafire_t('<strong>Ranges</strong> — every list, and <code>larafire:ipblock</code> / <code>larafire:ipallow</code>, accepts whole ranges in CIDR form, such as <code>203.0.113.0/24</code> or <code>2001:db8::/32</code>.') !!}</li>
                    <li>{!! larafire_t('<strong>Quick block</strong> — block an IP straight from the dashboard\'s recent-attacks list.') !!}</li>
                </ul>
                <p>{!! larafire_t('<strong>Auto-block</strong> adds an IP to the blacklist when it triggers the same rule too often. Example (Standard profile): 3 attack hits within 5 minutes → blocked for 30 minutes. Each profile\'s thresholds are listed in the <a href="#profiles">comparison</a>. Auto-blocked entries are marked as automatic and expire on their own.') !!}</p>
                <p class="fs-sm"><strong>{{ larafire_t('Unblock someone:') }}</strong> {!! larafire_t(':page → Blacklist → delete the entry. It takes effect within a minute (cached).', ['page' => $link($ipsUrl, 'IP lists')]) !!}</p>
                <p class="fs-sm mb-0">{!! larafire_t('<strong>IP history</strong> records every change to the lists — entries added, edited (each changed field, old → new) and deleted — with who made it: an admin (and from which IP), the command line, or auto-block. Deleting an entry only soft-deletes it, so it stays in the history. History can\'t be edited or deleted. Open it from the menu or an entry\'s <em>History</em> action, and search by IP to see where that IP stands now and everything that happened to it.') !!}</p>
            </div>
        </section>

        {{-- 7. Channels --}}
        <section id="channels" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Channels (web, mobile, API)') }}</h2>
                <p>{{ larafire_t('LaraFire sorts each request into a channel so browser-only checks don\'t break apps and API clients:') }}</p>
                <ul>
                    <li>{!! larafire_t('The <code>X-Client-Channel</code> header wins (any name: <code>mobile</code>, <code>pos</code>, <code>kiosk</code> …).') !!}</li>
                    <li>{!! larafire_t('Otherwise <code>/api/*</code> is <strong>api</strong>, <code>/mobile/*</code> is <strong>mobile</strong>, everything else is <strong>web</strong>.') !!}</li>
                </ul>
                <p>{!! larafire_t('Bot, User-Agent, Referrer and Session checks are skipped for <strong>mobile</strong> and <strong>api</strong>. Blocked SPA/API requests get JSON: <code>{"error":"firewall_blocked"}</code>.') !!}</p>
                <div class="fs-sm">{{ larafire_t('Current channels:') }}
                    @foreach ($channels as $name => $on)
                        <span class="me-2"><code>{{ $name }}</code> {!! $state($on) !!}</span>
                    @endforeach
                </div>
                <p class="fs-sm mt-2 mb-0">{{ config('firewall.unknown_channels', 'protect') === 'skip' ? larafire_t('Unlisted channels are skipped (Settings → Unlisted channels).') : larafire_t('Unlisted channels are protected (Settings → Unlisted channels).') }}</p>
            </div>
        </section>

        {{-- 8. Geo --}}
        <section id="geo" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Country & VPN restrictions') }}</h2>
                <p>{!! larafire_t('<strong>Country</strong> has three modes: <em>disabled</em>, <em>blocklist</em> (block listed countries) and <em>allowlist</em> (only listed countries may visit). Use two-letter ISO codes such as <code>BD, IN, US</code>. The country is read from CDN headers when present (Cloudflare <code>CF-IPCountry</code>, CloudFront, App Engine) and otherwise looked up by IP and cached.') !!}</p>
                <p>{!! larafire_t('<strong>VPN</strong> blocks VPNs and anonymous proxies, and optionally hosting/data-centre ranges (off by default — many legitimate services run there).') !!}</p>
                <p class="fs-sm mb-0">{!! larafire_t('Both are configured in :settings and are independent of the protection profile. For accurate data set :env.', ['settings' => $link($settingsUrl, 'Settings'), 'env' => '<code>FIREWALL_IPINFO_TOKEN</code>']) !!}</p>
            </div>
        </section>

        {{-- 9. Logs --}}
        <section id="logs" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Attack logs, reports & alerts') }}</h2>
                <ul>
                    <li>{!! larafire_t('<strong>Attack logs</strong> record the IP, rule, level, channel, URL, user agent and (trimmed) request data of every block. Blacklist and whitelist-only hits are <em>high</em> level.') !!}</li>
                    <li>{!! larafire_t('<strong>Dashboard</strong> shows trends, top attacking IPs, rules triggered and live attacks.') !!}</li>
                    <li>{!! larafire_t('<strong>Monitor entries</strong> — checks in <em>Monitor only</em> are logged with the level <em>monitor</em> and were not blocked. Each entry shows what the check found.') !!}</li>
                    <li>{!! larafire_t('<strong>Incidents</strong> — mark entries <em>Investigating</em>, <em>Resolved</em> or <em>False positive</em>, with a note, one by one or for a selection. Filter by status, country, dates and rule, and export the list as CSV.') !!}</li>
                    <li>{!! larafire_t('<strong>False positives</strong> — when a real visitor was refused, <em>Mark as false positive</em> can add a custom Allow rule for that path, parameter or IP that skips only the check that fired.') !!}</li>
                    <li>{!! larafire_t('<strong>Retention</strong> — Settings → Reliability & retention deletes attack logs older than the days you choose, every night; entries marked <em>Investigating</em> are kept.') !!}</li>
                    <li>{!! larafire_t('<strong>Email alerts</strong> — Settings → Notifications emails detected attacks, within the limits set under Alert channels.') !!}</li>
                    <li>{!! larafire_t('<strong>Alert channels</strong> — Settings → Alert channels sends alerts to Slack, Microsoft Teams, Telegram or any webhook (signed with a secret), for attacks from a chosen level, IP bans, check failures and lockdown. The same alert repeats at most every few minutes, with a cap per hour.') !!}</li>
                    <li>{!! larafire_t('<strong>Sending alerts</strong> — with a queue worker, alerts go through the queue and are retried if a channel is down, so they never slow a request; without one they are sent right after the response. Settings → Alert channels → <em>Send alerts</em> changes it.') !!}</li>
                    <li>{!! larafire_t('<strong>How emails are sent</strong> — Settings → Email notifications → <em>Send emails with</em>: <em>Automatic</em> uses your app\'s mail gateway when it has one, otherwise the <code>MAIL_*</code> settings in <code>.env</code>; or choose the <code>.env</code> settings, or LaraFire\'s own SMTP server. <em>Send test email</em> tries the choice before you save it.') !!}</li>
                    <li>{!! larafire_t('<strong>Security report</strong> — view, print or download as PDF from <em>Report</em>, send it on demand, or schedule it daily/weekly in Settings.') !!}</li>
                </ul>
                <p class="fs-sm mb-0">{!! larafire_t('Scheduled reports need Laravel\'s scheduler running (<code>php artisan schedule:run</code> every minute via cron), or call <code>php artisan firewall:send-report --scheduled</code> from your own cron.') !!}</p>
            </div>
        </section>

        <section id="operations" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Lockdown, audit log, backup & API') }}</h2>
                <ul>
                    <li>{!! larafire_t('<strong>Emergency lockdown</strong> — the dashboard button, <code>php artisan larafire:lockdown on</code> or the API makes every check block, ignores <em>Monitor only</em> and applies the Advanced profile, for a set time or until you end it. Optionally every visitor gets the browser check.') !!}</li>
                    <li>{!! larafire_t('<strong>If a check fails</strong> — Settings → Reliability & retention: <em>Fail open</em> lets requests through and logs the error (recommended); <em>Fail closed</em> refuses them with 503. The dashboard shows check failures and the time the WAF adds to a request.') !!}</li>
                    <li>{!! larafire_t('<strong>Audit log</strong> — every change to rules, settings, IP lists, incidents, lockdown, backups and API tokens: who, when, from which IP, before and after. Entries are signed in a chain, so <em>Verify integrity</em> or <code>php artisan larafire:audit --verify</code> shows any edit made directly in the database.') !!}</li>
                    <li>{!! larafire_t('<strong>Backup & restore</strong> — Settings downloads one JSON file with your settings, rules and IP lists; restoring replaces the settings and adds what is missing. Also <code>php artisan larafire:backup</code>.') !!}</li>
                    <li>{!! larafire_t('<strong>Trusted proxies</strong> — Settings → Reliability & retention: trust Cloudflare, a list of proxy IPs and ranges (with the header carrying the visitor IP), everyone, or leave it to the app. A forwarded header is only believed when the request comes from a trusted proxy.') !!}</li>
                    <li>{!! larafire_t('<strong>Multi-tenant apps</strong> — with <code>FIREWALL_TENANCY=true</code> (and <code>php artisan migrate</code>), each tenant gets the shared rules and IP lists plus its own, sees only its own logs and audit entries, and its admins change only its own rules and IPs. The central admin sees everything and changes the shared settings. Tenants are found with stancl/tenancy or Spatie multitenancy, the host, a header or your own resolver.') !!}</li>
                    <li>{!! larafire_t('<strong>Management API</strong> — configure and run LaraFire from scripts and other systems: see :link.', ['link' => '<a href="#api">'.e(larafire_t('Management API')).'</a>']) !!}</li>
                </ul>
                <h3 class="h6 fw-semibold">{{ larafire_t('In your code') }}</h3>
                <p class="fs-sm mb-0">{!! larafire_t('<code>->withoutFirewall()</code> on a route skips every check except the IP block list; <code>->withoutFirewall([\'xss\'])</code> skips only those checks, and <code>->withoutFirewallInputs([\'body\'], [\'xss\'])</code> leaves those inputs out. The <code>AttackDetected</code> and <code>IpBanned</code> events let you react in your app.') !!}</p>
            </div>
        </section>

        {{-- Management API reference --}}
        @php
            $apiBase = url(trim((string) config('firewall.api.prefix', 'api/firewall'), '/'));
            $apiPerms = \Larafire\Support\HostApiTokens::permissions();
            $apiCatalog = \Larafire\Support\SettingsCatalog::make();
            $apiGroups = [];
            foreach ($apiCatalog->definitions() as $apiKey => $apiDef) {
                $apiGroups[$apiDef['group']][$apiKey] = $apiDef;
            }
            $apiShow = static fn ($v): string => match (true) {
                is_bool($v) => $v ? 'true' : 'false',
                is_array($v) => $v === [] ? '[]' : json_encode(array_values($v)),
                $v === null || $v === '' => '—',
                default => (string) $v,
            };
            $apiAccepts = static fn (array $d): string => match ($d['type']) {
                'bool' => 'true | false',
                'choice' => count($d['choices']) > 8 ? larafire_t('a language code, or auto') : implode(' | ', $d['choices']),
                'int' => $d['min'].'–'.$d['max'],
                'emails' => larafire_t('list of email addresses'),
                'countries' => larafire_t('list of country codes'),
                'ips' => larafire_t('list of IPs or ranges'),
                'tools' => larafire_t('list of tool names, or look | operations | all'),
                default => $d['type'],
            };
            // [method, path, route name, parameters, description]
            $apiEndpoints = [
                larafire_t('Overview') => [
                    ['GET', '/', 'index', '', larafire_t('Every endpoint and the LaraFire version. A quick way to test a token.')],
                    ['GET', '/status', 'status', '', larafire_t('Firewall switch, profile, lockdown, fail mode, version, today\'s requests, attacks and check time, blocked IPs and enabled rules.')],
                ],
                larafire_t('Settings') => [
                    ['GET', '/settings', 'settings', '', larafire_t('Every setting: its value, group, type, the values it accepts and a short help text.')],
                    ['GET', '/settings/{key}', 'settings.show', '', larafire_t('One setting.')],
                    ['PATCH', '/settings', 'settings.update', '{"key": value, …}', larafire_t('Change several settings at once. Every value is checked first: one bad value saves nothing.')],
                    ['PUT', '/settings/{key}', 'settings.set', '{"value": …}', larafire_t('Change one setting.')],
                ],
                larafire_t('Modes & lockdown') => [
                    ['GET', '/modes', 'modes', '', larafire_t('Whether GUI mode and CLI mode are on.')],
                    ['PUT', '/modes', 'modes.update', 'gui, cli', larafire_t('Turn GUI mode and CLI mode on or off (true / false). At least one stays on.')],
                    ['POST', '/lockdown', 'lockdown', 'state, minutes, reason, challenge', larafire_t('Emergency lockdown: state on or off; minutes (1–10080) ends it on its own; challenge sends every visitor through the browser check.')],
                ],
                larafire_t('Attack logs') => [
                    ['GET', '/logs', 'logs', 'since_id, level, ip, rule, status, search, days, limit', larafire_t('Attack logs, newest first (limit 1–500, default 100). With since_id, only newer entries, oldest first: poll it to forward attacks to another system.')],
                    ['GET', '/logs/{id}', 'logs.show', '', larafire_t('One entry with its user agent, request data, headers and incident note.')],
                    ['PATCH', '/logs/{id}', 'logs.update', 'status, note', larafire_t('Set the incident status: open, investigating, resolved or false_positive, with an optional note.')],
                    ['DELETE', '/logs/{id}', 'logs.delete', '', larafire_t('Delete one entry.')],
                ],
                larafire_t('IP lists') => [
                    ['GET', '/ips', 'ips', 'type, search', larafire_t('Blocked IPs; type=whitelist for allowed ones, type=all for both. Expired entries are left out.')],
                    ['POST', '/ips/block', 'ips.block', 'ip, minutes, reason', larafire_t('Block an IP or range. Without minutes the block is permanent. A whitelisted IP gives 409.')],
                    ['POST', '/ips/unblock', 'ips.unblock', 'ip', larafire_t('Remove an IP from the blocklist.')],
                    ['POST', '/ips/allow', 'ips.allow', 'ip, minutes, reason', larafire_t('Whitelist an IP or range: it skips every rule. Any block on it is removed.')],
                    ['POST', '/ips/unallow', 'ips.unallow', 'ip', larafire_t('Remove an IP from the whitelist.')],
                ],
                larafire_t('Rules') => [
                    ['GET', '/rules', 'rules', 'group, enabled', larafire_t('Detection rules, by group.')],
                    ['GET', '/rules/{id}', 'rules.show', '', larafire_t('One rule with all its fields.')],
                    ['POST', '/rules', 'rules.store', larafire_t('rule fields'), larafire_t('Create a rule (fields below).')],
                    ['PUT', '/rules/{id}', 'rules.update', larafire_t('rule fields'), larafire_t('Replace a rule: send every field, as when creating it.')],
                    ['POST', '/rules/{id}/toggle', 'rules.toggle', 'enabled', larafire_t('Turn a rule on or off; without enabled it flips.')],
                    ['DELETE', '/rules/{id}', 'rules.delete', '', larafire_t('Delete a rule.')],
                ],
                larafire_t('Reports & audit') => [
                    ['POST', '/report/send', 'report.send', 'to, days, style, format', larafire_t('Email the firewall report now. to defaults to the notify.to setting; style is default, executive, incident, technical or pdf; format is html, pdf or both.')],
                    ['GET', '/audit', 'audit', 'since_id, action, limit', larafire_t('The audit log: who changed what and when, with the values before and after.')],
                ],
            ];
        @endphp
        <section id="api" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Management API') }}</h2>
                <p>{!! larafire_t('A JSON REST API to configure and run LaraFire from scripts, deployment tools and other systems: settings, modes, lockdown, attack logs, IP lists, rules, reports and the audit log. Everything it changes is written to the audit log.') !!}</p>
                <p class="fs-sm">{{ larafire_t('Base URL') }}: <code>{{ $apiBase }}</code>@unless (config('firewall.api.enabled', true)) · <span class="text-warning">{!! larafire_t('Off: <code>FIREWALL_API=false</code> in .env.') !!}</span>@endunless</p>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Authentication') }}</h3>
                <p class="fs-sm">{!! larafire_t('Send a token in the <code>Authorization: Bearer …</code> header. Two kinds of token work, tried in this order:') !!}</p>
                <ol class="fs-sm">
                    <li>{!! larafire_t('<strong>Your app’s own API token</strong> (Sanctum, Passport, JWT). It works for accounts that may manage the firewall, with the permission shown for each endpoint below, once firewall access is limited by Firewall permissions or <code>FIREWALL_ADMINS</code>. Sanctum tokens need the <code>larafire</code> or <code>*</code> ability. The audit log names the account.') !!}</li>
                    <li>{!! larafire_t('<strong>The LaraFire token</strong> from Settings → Management API (shown once, stored as a hash), or <code>FIREWALL_API_TOKEN</code> in .env. It can call every endpoint; the audit log shows “api”.') !!}</li>
                </ol>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">TOKEN=lf_…   # or a Sanctum token: $user-&gt;createToken('ops', ['larafire'])-&gt;plainTextToken
curl -H "Authorization: Bearer $TOKEN" {{ $apiBase }}/status</pre>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Requests and responses') }}</h3>
                <ul class="fs-sm">
                    <li>{!! larafire_t('Send bodies as JSON with <code>Content-Type: application/json</code> (form fields work too). Every answer is JSON, errors included.') !!}</li>
                    <li>{!! larafire_t('Times are ISO 8601. Lists come under <code>data</code>.') !!}</li>
                    <li>{!! larafire_t('Rate limits: :limit requests a minute per token (<code>FIREWALL_API_RATE_LIMIT</code>); 10 wrong tokens from one IP lock it out for 5 minutes.', ['limit' => '<strong>'.(int) config('firewall.api.rate_limit', 60).'</strong>']) !!}</li>
                    <li>{!! larafire_t('Settings, modes, lockdown and reports belong to the central admin in a multi-tenant app.') !!}</li>
                </ul>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Errors') }}</h3>
                <div class="table-responsive mb-2">
                    <table class="table table-sm fs-xs align-middle">
                        <thead><tr><th>{{ larafire_t('Status') }}</th><th>{{ larafire_t('Meaning') }}</th></tr></thead>
                        <tbody>
                            <tr><td><code>401</code></td><td>{{ larafire_t('No token, or a token that is not valid.') }}</td></tr>
                            <tr><td><code>403</code></td><td>{{ larafire_t('The app token’s account lacks the permission, or app tokens are not accepted yet.') }}</td></tr>
                            <tr><td><code>404</code></td><td>{{ larafire_t('Unknown entry or setting, or the API is off.') }}</td></tr>
                            <tr><td><code>409</code></td><td>{{ larafire_t('Not possible right now, e.g. blocking a whitelisted IP, or no way to send email.') }}</td></tr>
                            <tr><td><code>422</code></td><td>{!! larafire_t('A value was refused: <code>errors</code> lists the problem per field or setting key.') !!}</td></tr>
                            <tr><td><code>429</code></td><td>{!! larafire_t('Rate limit reached: wait the seconds in <code>Retry-After</code>.') !!}</td></tr>
                        </tbody>
                    </table>
                </div>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">{"message": "Nothing was saved: 1 value was refused.",
 "errors": {"fail_mode": ["\"maybe\" is not one of: open, closed."]}}</pre>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Endpoints') }}</h3>
                <p class="fs-sm">{!! larafire_t('Paths are relative to the base URL. The permission column applies to app tokens; the LaraFire token may call everything.') !!}</p>
                @foreach ($apiEndpoints as $apiGroup => $apiRows)
                    <div class="fw-semibold fs-sm mt-2">{{ $apiGroup }}</div>
                    <div class="table-responsive mb-2">
                        <table class="table table-sm fs-xs align-middle lf-api-table">
                            <colgroup><col style="width:9%"><col style="width:15%"><col style="width:21%"><col style="width:19%"><col></colgroup>
                            <thead><tr><th>{{ larafire_t('Method') }}</th><th>{{ larafire_t('Path') }}</th><th>{{ larafire_t('Parameters') }}</th><th>{{ larafire_t('Permission') }}</th><th>{{ larafire_t('What it does') }}</th></tr></thead>
                            <tbody>
                                @foreach ($apiRows as [$apiMethod, $apiPath, $apiRoute, $apiParams, $apiWhat])
                                    <tr>
                                        <td><span class="badge bg-body-secondary text-body border">{{ $apiMethod }}</span></td>
                                        <td><code>{{ $apiPath }}</code></td>
                                        <td>@if ($apiParams !== '')<code>{{ $apiParams }}</code>@else — @endif</td>
                                        <td>{{ ($apiPerms[$apiRoute] ?? []) === [] ? larafire_t('any valid token') : implode(' / ', $apiPerms[$apiRoute]) }}</td>
                                        <td>{{ $apiWhat }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Setting keys') }}</h3>
                <p class="fs-sm">{!! larafire_t('The keys for <code>/settings</code>, the same as <code>php artisan larafire:settings</code>. Lists take a JSON array or a comma-separated string; an empty list clears them. The current value is from this app.') !!}</p>
                <div class="table-responsive mb-2">
                    <table class="table table-sm fs-xs align-middle">
                        <thead><tr><th>{{ larafire_t('Key') }}</th><th>{{ larafire_t('Accepts') }}</th><th>{{ larafire_t('Current value') }}</th><th>{{ larafire_t('What it does') }}</th></tr></thead>
                        <tbody>
                            @foreach ($apiGroups as $apiGroupName => $apiDefs)
                                <tr class="table-light"><td colspan="4" class="fw-semibold">{{ $apiGroupName }}</td></tr>
                                @foreach ($apiDefs as $apiKey => $apiDef)
                                    @php $apiValue = rescue(fn () => ($apiDef['get'])(), null, false); @endphp
                                    <tr>
                                        <td class="text-nowrap"><code>{{ $apiKey }}</code></td>
                                        <td>{{ $apiAccepts($apiDef) }}</td>
                                        <td class="text-break"><code>{{ \Illuminate\Support\Str::limit($apiShow($apiValue), 60) }}</code></td>
                                        <td>{{ $apiDef['help'] }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="fs-sm">{!! larafire_t('Rule switches (<code>rule.*</code>) only take effect in the Custom profile: set <code>profile</code> to <code>custom</code> in the same call. The answer then carries a note.') !!}</p>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Rule fields') }}</h3>
                <div class="table-responsive mb-2">
                    <table class="table table-sm fs-xs align-middle">
                        <thead><tr><th>{{ larafire_t('Field') }}</th><th>{{ larafire_t('What it holds') }}</th></tr></thead>
                        <tbody>
                            <tr><td><code>group</code> *</td><td>{{ implode(', ', \Larafire\Http\Requests\FirewallRuleRequest::groups()) }}. {{ larafire_t('custom has conditions; the others feed a built-in check with a pattern.') }}</td></tr>
                            <tr><td><code>name</code> *</td><td>{{ larafire_t('A name, up to 255 characters.') }}</td></tr>
                            <tr><td><code>action</code> *</td><td>{{ larafire_t('block or allow; custom rules also log, challenge, captcha, rate_limit, ban or score.') }}</td></tr>
                            <tr><td><code>match_type</code>, <code>pattern</code></td><td>{{ larafire_t('For pattern rules (required there): regex, contains or wildcard, and the pattern.') }}</td></tr>
                            <tr><td><code>conditions</code></td><td>{!! larafire_t('For custom rules: <code>{"match": "all" | "any", "items": [{"field", "key", "operator", "value"}]}</code>.') !!}<br>
                                <span class="text-muted">field:</span> {{ implode(', ', array_keys(\Larafire\Support\RuleConditions::FIELDS)) }}<br>
                                <span class="text-muted">operator:</span> {{ implode(', ', \Larafire\Support\RuleConditions::OPERATORS) }}</td></tr>
                            <tr><td><code>options</code></td><td>{!! larafire_t('rate_limit: <code>limit</code>, <code>window</code> (seconds); ban: <code>ban_minutes</code>; score: <code>score</code> (1–100); allow: <code>skip</code> (checks) and <code>skip_inputs</code>.') !!}</td></tr>
                            <tr><td><code>channels</code></td><td>{{ larafire_t('Only on these channels, e.g. ["api"]. Leave it out for every channel.') }}</td></tr>
                            <tr><td><code>severity</code>, <code>description</code>, <code>sort_order</code>, <code>starts_at</code>, <code>expires_at</code>, <code>is_enabled</code></td><td>{{ larafire_t('Optional. is_enabled defaults to true.') }}</td></tr>
                        </tbody>
                    </table>
                </div>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Examples') }}</h3>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">API={{ $apiBase }}
H=(-H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json")

# Configure several settings in one call (all or nothing)
curl -X PATCH "${H[@]}" $API/settings -d '{
  "profile": "standard",
  "fail_mode": "open",
  "country.mode": "blocklist",
  "country.block": ["CN", "RU"],
  "notify.mail": true,
  "notify.to": ["security@example.com"],
  "report.style": "executive",
  "proxies.mode": "cloudflare"
}'
# =&gt; {"data": {"profile": {"old": "custom", "new": "standard"}, …}, "notes": []}

# Change one setting, read one back
curl -X PUT "${H[@]}" $API/settings/log.retention -d '{"value": 90}'
curl "${H[@]}" $API/settings/profile

# Block an IP for a day, whitelist the office
curl -X POST "${H[@]}" $API/ips/block -d '{"ip": "203.0.113.7", "minutes": 1440, "reason": "Scanner"}'
curl -X POST "${H[@]}" $API/ips/allow -d '{"ip": "198.51.100.0/24", "reason": "Office"}'

# A custom rule: rate-limit the login form
curl -X POST "${H[@]}" $API/rules -d '{
  "group": "custom", "name": "Login rate limit", "action": "rate_limit",
  "conditions": {"match": "all", "items": [
    {"field": "path", "operator": "equals", "value": "login"},
    {"field": "method", "operator": "equals", "value": "POST"}]},
  "options": {"limit": 10, "window": 60}
}'

# A pattern rule for the SQL injection check
curl -X POST "${H[@]}" $API/rules -d '{"group": "sqli", "name": "Stacked queries", "action": "block", "match_type": "contains", "pattern": "; drop "}'

# Turn a rule off, lockdown for 30 minutes, back to normal
curl -X POST "${H[@]}" $API/rules/12/toggle -d '{"enabled": false}'
curl -X POST "${H[@]}" $API/lockdown -d '{"state": "on", "minutes": 30, "reason": "Incident 42"}'
curl -X POST "${H[@]}" $API/lockdown -d '{"state": "off"}'

# Forward new high-severity attacks; mark one resolved
curl "${H[@]}" "$API/logs?since_id=1200&amp;level=high"
curl -X PATCH "${H[@]}" $API/logs/1234 -d '{"status": "resolved", "note": "False alarm from the monitor"}'

# Manage from the API only: turn the admin pages off
curl -X PUT "${H[@]}" $API/modes -d '{"gui": false, "cli": true}'

# Send the report now
curl -X POST "${H[@]}" $API/report/send -d '{"to": ["ops@example.com"], "days": 7, "style": "pdf"}'</pre>
                <p class="fs-sm mb-0">{!! larafire_t('The firewall does not inspect requests to its own API (<code>api/firewall/*</code> is in <code>except</code>), so rules with attack-like patterns such as <code>union select</code> can be sent. The token, its rate limit and the lockout after wrong tokens protect it.') !!}</p>
            </div>
        </section>

        {{-- 9b. MCP server --}}
        @php
            $mcpUrl = \Larafire\Support\LarafireMcp::url();
            $mcpTools = \Larafire\Mcp\McpTools::all();
            $mcpPrompts = \Larafire\Mcp\McpPrompts::all();
            $mcpState = \Larafire\Support\LarafireMcp::state();
            $mcpResources = [
                ['larafire://status', larafire_t('Switch, profile, lockdown and today’s counts.')],
                ['larafire://settings', larafire_t('Every setting with its value and the values it accepts.')],
                ['larafire://attacks/recent', larafire_t('The 50 newest attack log entries.')],
                ['larafire://attackers/top', larafire_t('The IPs with the most attacks in the last 7 days.')],
                ['larafire://ips/blocked', larafire_t('Every active block.')],
                ['larafire://ips/whitelisted', larafire_t('Every whitelisted IP.')],
                ['larafire://rules', larafire_t('Every detection rule.')],
                ['larafire://audit/recent', larafire_t('The 50 newest audit log entries.')],
                ['larafire://attacks/{id}', larafire_t('One attack log entry.')],
                ['larafire://rules/{id}', larafire_t('One detection rule.')],
                ['larafire://settings/{key}', larafire_t('One setting.')],
                ['larafire://ips/{ip}', larafire_t('Whether an IP is listed, with its attack history.')],
            ];
        @endphp
        <section id="mcp" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('MCP server') }}</h2>
                <p>{!! larafire_t('LaraFire has a built-in <strong>Model Context Protocol</strong> (MCP) server, so AI assistants such as Claude, Cursor, VS Code Copilot and Windsurf can look at the firewall and run it for you: “What attacked us last night?”, “Block that IP for a day”, “Turn on the SQL injection check”. It offers tools, resources and prompts, and covers LaraFire only.') !!}</p>
                <p class="fs-sm">{{ larafire_t('Endpoint') }}: <code>{{ $mcpUrl }}</code> ·
                    @if ($mcpState === 'on')<span class="text-success">{{ larafire_t('On') }}</span>
                    @elseif ($mcpState === 'read_only')<span class="text-warning">{{ larafire_t('Read-only') }}</span>
                    @else<span class="text-muted">{{ larafire_t('Off') }}</span>@endif
                    · {!! $link($settingsUrl, 'Settings → MCP server', '#lf-mcp') !!}</p>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('How it works') }}</h3>
                <ul class="fs-sm">
                    <li>{!! larafire_t('<strong>Streamable HTTP</strong>: assistants send JSON-RPC messages with <code>POST</code> to the endpoint. It is stateless (no session, no event stream); protocol versions :versions.', ['versions' => '<code>'.implode('</code>, <code>', \Larafire\Support\LarafireMcp::PROTOCOL_VERSIONS).'</code>']) !!}</li>
                    <li>{!! larafire_t('<strong>stdio</strong>: <code>php artisan larafire:mcp</code> runs the same server in the terminal, for an assistant on this server. It needs CLI mode and no token.') !!}</li>
                    <li>{!! larafire_t('Every tool goes through the Management API, with the same checks and validation. Changes are written to the audit log as “mcp”, or with the account name for an app token.') !!}</li>
                </ul>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Authentication') }}</h3>
                <p class="fs-sm">{!! larafire_t('The same tokens as the Management API, in the <code>Authorization: Bearer …</code> header: your app’s own API token (the assistant only sees the tools that account may use) or the LaraFire token (every tool). The rate limit of the API applies.') !!}</p>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('What assistants can reach') }}</h3>
                <ul class="fs-sm">
                    <li>{!! larafire_t('<strong>Only LaraFire.</strong> MCP has no tool for your application: not its code, database, files, users, other pages or the server. Every tool is a LaraFire action that goes through the Management API.') !!}</li>
                    <li>{!! larafire_t('<strong>Only the tools you choose.</strong> Settings → MCP server lists every tool; turn off what assistants should not do. Presets: <em>Look only</em>, <em>Day-to-day operations</em> (look, plus incident status, block and unblock IPs, rules on or off, lockdown, reports) and <em>Everything</em>. Turned-off tools are hidden from assistants, with their resources. In the terminal: <code>php artisan larafire:settings set mcp.tools operations</code>.') !!}</li>
                    <li>{!! larafire_t('<strong>Never their own access.</strong> <code>update_settings</code> refuses the <code>mcp.*</code> settings and <code>channel.mcp</code>: only an administrator turns tools, channels or read-only mode on or off.') !!}</li>
                    <li>{!! larafire_t('<strong>Read-only</strong> hides every tool that changes something, whatever is selected.') !!}</li>
                </ul>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Channels') }}</h3>
                <ul class="fs-sm">
                    <li>{!! larafire_t('<strong>HTTP</strong>: assistants on other machines, at the endpoint. Off: it answers 404.') !!}</li>
                    <li>{!! larafire_t('<strong>stdio</strong>: <code>php artisan larafire:mcp</code> on this server. Off: the command stops.') !!}</li>
                    <li>{!! larafire_t('<strong>WAF inspection</strong>: the firewall checks MCP requests like other traffic, on its own <code>mcp</code> channel (also in Settings → Channels). Attacks are logged under that channel and counted on the MCP card. If it blocks a rule an assistant sends on purpose, turn this off for a moment or whitelist the assistant’s IP.') !!}</li>
                    <li>{!! larafire_t('<code>FIREWALL_MCP</code>, <code>FIREWALL_MCP_READ_ONLY</code>, <code>FIREWALL_MCP_HTTP</code>, <code>FIREWALL_MCP_STDIO</code> and <code>FIREWALL_CHANNEL_MCP</code> are the defaults; a choice saved in Settings wins. <code>FIREWALL_API=false</code> also closes the HTTP channel.') !!}</li>
                    <li>{!! larafire_t('Browsers may only call it from this site, against DNS rebinding. <code>FIREWALL_MCP_ORIGINS</code> lists other allowed origins, comma-separated. Assistants that do not send an Origin header are not affected.') !!}</li>
                </ul>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Monitoring') }}</h3>
                <p class="fs-sm">{!! larafire_t('LaraFire records every MCP request: when, the channel, the client (its name and version from the handshake), the account or token, the IP, the method, the tool with its arguments (secrets masked), the result and how long it took. Refused connections are recorded too: a wrong token, a closed channel, a foreign origin, a tool that is off. Settings → MCP server shows the last 24 hours, the clients of the last 7 days and the newest requests; <code>php artisan larafire:mcp --activity</code> shows more. Entries are kept <code>FIREWALL_MCP_LOG_DAYS</code> days (30); monitoring can be turned off.') !!}</p>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Connect an assistant') }}</h3>
                <p class="fs-sm">{!! larafire_t('Replace <code>TOKEN</code> with the LaraFire token or an app token. Settings → MCP server has these snippets with your address filled in.') !!}</p>
                <div class="fw-semibold fs-sm mt-2">Claude Code</div>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">claude mcp add --transport http larafire {{ $mcpUrl }} --header "Authorization: Bearer TOKEN"</pre>
                <div class="fw-semibold fs-sm mt-2">Claude Desktop <span class="fw-normal text-muted">({{ larafire_t('claude_desktop_config.json, needs Node.js') }})</span></div>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">{
  "mcpServers": {
    "larafire": {
      "command": "npx",
      "args": ["-y", "mcp-remote", "{{ $mcpUrl }}", "--header", "Authorization:${LARAFIRE_AUTH}"],
      "env": { "LARAFIRE_AUTH": "Bearer TOKEN" }
    }
  }
}</pre>
                <div class="fw-semibold fs-sm mt-2">Cursor <span class="fw-normal text-muted">(.cursor/mcp.json)</span> · Windsurf <span class="fw-normal text-muted">({{ larafire_t('“serverUrl” instead of “url”') }})</span></div>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">{
  "mcpServers": {
    "larafire": {
      "url": "{{ $mcpUrl }}",
      "headers": { "Authorization": "Bearer TOKEN" }
    }
  }
}</pre>
                <div class="fw-semibold fs-sm mt-2">VS Code <span class="fw-normal text-muted">(.vscode/mcp.json)</span></div>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">{
  "servers": {
    "larafire": {
      "type": "http",
      "url": "{{ $mcpUrl }}",
      "headers": { "Authorization": "Bearer TOKEN" }
    }
  }
}</pre>
                <div class="fw-semibold fs-sm mt-2">{{ larafire_t('On this server (stdio)') }}</div>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">claude mcp add larafire -- php {{ base_path('artisan') }} larafire:mcp</pre>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Tools') }}</h3>
                <p class="fs-sm">{!! larafire_t('The permission column applies to app tokens. “Change” tools are hidden in read-only mode; assistants ask before running the ones marked as destructive. The last column shows whether a tool is on here.') !!}</p>
                <div class="table-responsive mb-2">
                    <table class="table table-sm fs-xs align-middle lf-api-table">
                        <colgroup><col style="width:20%"><col style="width:11%"><col style="width:20%"><col><col style="width:7%"></colgroup>
                        <thead><tr><th>{{ larafire_t('Tool') }}</th><th>{{ larafire_t('Kind') }}</th><th>{{ larafire_t('Permission') }}</th><th>{{ larafire_t('What it does') }}</th><th>{{ larafire_t('Here') }}</th></tr></thead>
                        <tbody>
                            @foreach ($mcpTools as $mcpName => $mcpTool)
                                <tr>
                                    <td><code>{{ $mcpName }}</code></td>
                                    <td>
                                        @if ($mcpTool['write'])
                                            <span class="badge {{ $mcpTool['destructive'] ? 'bg-danger-subtle text-danger-emphasis' : 'bg-warning-subtle text-warning-emphasis' }} border">{{ $mcpTool['destructive'] ? larafire_t('Destructive') : larafire_t('Change') }}</span>
                                        @else
                                            <span class="badge bg-body-secondary text-body border">{{ larafire_t('Look') }}</span>
                                        @endif
                                    </td>
                                    <td>{{ ($apiPerms[$mcpTool['route']] ?? []) === [] ? larafire_t('any valid token') : implode(' / ', $apiPerms[$mcpTool['route']]) }}</td>
                                    <td>{{ $mcpTool['description'] }}</td>
                                    <td>@if (\Larafire\Support\LarafireMcp::toolAllowed($mcpName))<span class="text-success">{{ larafire_t('On') }}</span>@else<span class="text-muted">{{ larafire_t('Off') }}</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Resources') }}</h3>
                <p class="fs-sm">{{ larafire_t('Read-only data an assistant can attach as context. The last four are templates.') }}</p>
                <div class="table-responsive mb-2">
                    <table class="table table-sm fs-xs align-middle">
                        <thead><tr><th>URI</th><th>{{ larafire_t('What it holds') }}</th></tr></thead>
                        <tbody>
                            @foreach ($mcpResources as [$mcpUri, $mcpWhat])
                                <tr><td class="text-nowrap"><code>{{ $mcpUri }}</code></td><td>{{ $mcpWhat }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Prompts') }}</h3>
                <p class="fs-sm">{{ larafire_t('Ready-made tasks, shown as slash commands in most assistants.') }}</p>
                <div class="table-responsive mb-2">
                    <table class="table table-sm fs-xs align-middle">
                        <thead><tr><th>{{ larafire_t('Prompt') }}</th><th>{{ larafire_t('Arguments') }}</th><th>{{ larafire_t('What it does') }}</th></tr></thead>
                        <tbody>
                            @foreach ($mcpPrompts as $mcpName => $mcpPrompt)
                                <tr>
                                    <td class="text-nowrap"><code>{{ $mcpName }}</code></td>
                                    <td>@forelse ($mcpPrompt['arguments'] as $mcpArg)<code>{{ $mcpArg['name'] }}</code>{{ $mcpArg['required'] ? ' *' : '' }}@if (! $loop->last), @endif @empty — @endforelse</td>
                                    <td>{{ $mcpPrompt['description'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <h3 class="h6 fw-semibold mt-3">{{ larafire_t('Testing') }}</h3>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs"># {{ larafire_t('A visual tester: choose Streamable HTTP, enter the URL and the Authorization header') }}
npx @modelcontextprotocol/inspector

# {{ larafire_t('Or by hand') }}
curl -X POST {{ $mcpUrl }} -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"get_status","arguments":{}}}'</pre>
                <p class="fs-sm mb-0">{!! larafire_t('Give an assistant the smallest access it needs: only the tools it needs, read-only mode, or an app token for an account with only the view permissions. Check the activity now and then.') !!}</p>
            </div>
        </section>

        {{-- 10. Updates --}}
        <section id="updates" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Updates') }}</h2>
                <p>{!! larafire_t('LaraFire checks for new releases every :hours hours and shows a notice on the Overview. :page has :check and :update.', ['hours' => (int) config('firewall.updates.check_interval_hours', 12), 'page' => $link($settingsUrl, 'Settings → Updates', '#larafire-updates'), 'check' => '<em>'.e(larafire_t('Check for updates')).'</em>', 'update' => '<em>'.e(larafire_t('Update now')).'</em>']) !!}</p>
                <ol>
                    <li>{!! larafire_t('<strong>Compatibility check</strong> — the new release must support your PHP and Laravel versions and required PHP extensions, and must not be a new major version. Composer then does a dry run of the whole dependency tree. If anything fails, the update is refused and nothing is changed.') !!}</li>
                    <li>{!! larafire_t('<strong>Backup</strong> — settings, custom rules, <code>composer.json</code>/<code>composer.lock</code> and a published <code>config/firewall.php</code> are saved to <code>storage/app/larafire/updates</code>.') !!}</li>
                    <li>{!! larafire_t('<strong>Install</strong> — Composer installs the new version, new LaraFire migrations run and caches are refreshed, with live progress.') !!}</li>
                    <li>{!! larafire_t('<strong>Verify or restore</strong> — the app is booted with the new code. If any step fails, the previous version and settings are restored automatically.') !!}</li>
                </ol>
                <p class="fs-sm mb-0">{!! larafire_t('The web server needs write access to <code>composer.json</code>, <code>composer.lock</code> and <code>vendor/</code>. If it doesn\'t, the check stops before anything changes and names the files, the user the site runs as and the fix; the simplest is <code>php artisan larafire:update</code> over SSH. On Windows, if another program has <code>bootstrap/cache/packages.php</code> open, the updater waits and tries again. Major versions must be upgraded manually following the release notes.') !!}</p>
            </div>
        </section>

        {{-- 11. Troubleshooting --}}
        <section id="troubleshooting" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Troubleshooting') }}</h2>

                <h3 class="h6 fw-semibold">{{ larafire_t('Real visitors are being blocked') }}</h3>
                <ol class="fs-sm">
                    <li>{!! larafire_t('Open :page and find their requests — the :column column says which detector fired.', ['page' => $link($logsUrl, 'Attack logs'), 'column' => '<em>'.e(larafire_t('rule')).'</em>']) !!}</li>
                    <li>{{ larafire_t('Unblock their IP on the IP lists page (auto-block may have blacklisted it).') }}</li>
                    <li>{!! larafire_t('Or open the log entry and choose <em>Mark as false positive</em>: LaraFire adds an exception for that path, parameter or IP.') !!}</li>
                    <li>{!! larafire_t('Switch to the <em>Basic</em> profile, or turn that one rule off in <em>Custom</em>.') !!}</li>
                    <li>{!! larafire_t('If one of the newer checks causes it, set that check to <em>Monitor only</em> on the Protection page while you look into it.') !!}</li>
                    <li>{!! larafire_t('If a specific form field triggers it, add the field name to that rule\'s <code>except_inputs</code>.') !!}</li>
                </ol>

                <h3 class="h6 fw-semibold">{{ larafire_t('Everyone is blocked at once') }}</h3>
                <p class="fs-sm">{!! larafire_t('Almost always a reverse proxy that isn\'t trusted: every request appears to come from the proxy IP, so one auto-block hits everybody. Configure <code>trustProxies</code> (see <a href="#quick-start">Quick start</a>), then remove the proxy IP from the blacklist.') !!}</p>

                <h3 class="h6 fw-semibold">{{ larafire_t('I locked myself out') }}</h3>
                <p class="fs-sm">{{ larafire_t('From the server, unblock and whitelist your IP:') }}</p>
                <pre class="bg-body-tertiary border rounded p-2 fs-xs">php artisan larafire:ipunblock YOUR.IP
php artisan larafire:ipallow YOUR.IP --reason="Admin"</pre>
                <p class="fs-sm">{!! larafire_t('Or switch the whole firewall off with <code>php artisan larafire:stop</code>, log in and fix the cause, then <code>php artisan larafire:start</code>. <code>FIREWALL_ENABLED=false</code> in <code>.env</code> only works while the switch has never been saved in Settings; the switch wins, and <code>larafire:status</code> shows which one is in charge.') !!}</p>

                <h3 class="h6 fw-semibold">{{ larafire_t('Mobile app or API clients are blocked') }}</h3>
                <p class="fs-sm">{!! larafire_t('Send <code>X-Client-Channel: mobile</code> (or <code>api</code>) so browser-only checks are skipped, or serve them under <code>/api</code>. Partner servers with fixed IPs can be whitelisted.') !!}</p>

                <h3 class="h6 fw-semibold">{!! larafire_t('<code>route:cache</code> fails: "Another route has already been assigned name [admin.firewall.…]"') !!}</h3>
                <p class="fs-sm">{!! larafire_t('An older full <code>Modules/Firewall</code> module (with its own routes) is still in the app. LaraFire stays inactive while it is enabled; run <code>php artisan larafire:install</code> to back it up to <code>storage/app/larafire/</code> and replace it. Your rules, IP lists and logs are kept. To go back: <code>php artisan larafire:uninstall --restore-legacy-module</code>.') !!}</p>

                <h3 class="h6 fw-semibold">{{ larafire_t('A change doesn\'t take effect') }}</h3>
                <p class="fs-sm">{!! larafire_t('Settings and rules are cached for up to 5 minutes and IP lists for 1 minute; saving in the admin clears them, and so does <code>php artisan larafire:restart</code>. If you edited <code>.env</code> or <code>config/firewall.php</code> with config caching on, run <code>php artisan config:clear</code>.') !!}</p>
                <p class="fs-sm">{!! larafire_t('Saving Settings shows each step and finishes only when LaraFire answers again with the new settings. If it ends with “Saved, check needed”, reload the page.') !!}</p>

                <h3 class="h6 fw-semibold">{{ larafire_t('Firewall is not in the starter-kit sidebar') }}</h3>
                <p class="fs-sm mb-0">{!! larafire_t('After <code>php artisan larafire:menu --install</code>, the app\'s assets must be rebuilt. The command offers to do it with your package manager, or pass <code>--build</code>. If the Rust tools in the build (Vite+, Rolldown, Tailwind CSS 4) cannot start their thread pool, LaraFire builds again with one thread by itself; there is no need to type <code>RAYON_NUM_THREADS=1</code>.') !!}</p>
            </div>
        </section>

        {{-- 12. Reference --}}
        <section id="reference" class="card mb-4 lf-manual-section">
            <div class="card-body">
                <h2 class="h5 fw-semibold mb-3">{{ larafire_t('Reference') }}</h2>

                <h3 class="h6 fw-semibold">{{ larafire_t('Environment variables') }}</h3>
                <div class="table-responsive mb-3">
                    <table class="table table-sm fs-xs align-middle">
                        <thead><tr><th>{{ larafire_t('Variable') }}</th><th>{{ larafire_t('Default') }}</th><th>{{ larafire_t('Purpose') }}</th></tr></thead>
                        <tbody>
                            @foreach ($envVars as [$var, $default, $purpose])
                                <tr><td><code>{{ $var }}</code></td><td class="text-nowrap">{{ $default }}</td><td>{{ $purpose }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="fs-sm">{!! larafire_t('Every option, including patterns and thresholds, is documented in <code>config/firewall.php</code>. Publish it with <code>php artisan vendor:publish --tag=larafire-config</code>.') !!}</p>

                <h3 class="h6 fw-semibold">{{ larafire_t('Artisan commands') }}</h3>
                <div class="table-responsive mb-3">
                    <table class="table table-sm fs-xs align-middle">
                        <tbody>
                            @foreach ($commands as [$cmd, $what])
                                <tr><td class="text-nowrap"><code>{{ $cmd }}</code></td><td>{{ $what }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <h3 class="h6 fw-semibold">{{ larafire_t('Middleware') }}</h3>
                <p class="fs-sm">{!! larafire_t(':all runs every enabled detector and is attached to :groups automatically. Individual detectors are available as :detectors … and :whitelist for allowlist-only route groups.', ['all' => '<code>firewall.all</code>', 'groups' => '<code>'.e(implode(', ', (array) config('firewall.middleware_groups', []))).'</code>', 'detectors' => '<code>firewall.sqli</code>, <code>firewall.xss</code>, <code>firewall.ip</code>', 'whitelist' => '<code>firewall.whitelist</code>']) !!}</p>

                <h3 class="h6 fw-semibold">{{ larafire_t('Permissions') }}</h3>
                <p class="fs-sm mb-0">{!! larafire_t('With Spatie permissions installed and the Firewall permissions seeded, access is controlled per action: :permissions. Without them, any logged-in user can open the admin (auth mode :mode). The admin UI lives at :path.', ['permissions' => e(implode(', ', \Larafire\Http\Controllers\FirewallManualController::PERMISSIONS)), 'mode' => '<code>'.e(config('firewall.auth.mode', 'hybrid')).'</code>', 'path' => '<code>'.e($basePath).'</code>']) !!}</p>
            </div>
        </section>
    </div>
</div>

<style>
    .lf-manual-toc { position: sticky; top: 1rem; }
    .lf-manual-toc .nav-link.active { font-weight: 600; color: var(--bs-primary, #0d6efd); }
    .lf-manual-section { scroll-margin-top: 1rem; }
    .lf-api-table { table-layout: fixed; min-width: 720px; }
    .lf-api-table td { overflow-wrap: anywhere; }
    .lf-manual mark { padding: 0 .1em; }
    .lf-manual-logo { height: 44px; width: auto; }
    .lf-manual-header h5 { font-size: 1.15rem; }
    .lf-manual-version { display: inline-block; margin-left: .4rem; padding: .1rem .5rem; border-radius: 999px; font-size: .7rem; font-weight: 600; vertical-align: middle; color: #c2410c; background: rgba(249, 115, 22, .12); }
    @media (max-width: 575.98px) { .lf-manual-logo { height: 34px; } }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const sections = Array.from(document.querySelectorAll('.lf-manual-section'));
    const links = Array.from(document.querySelectorAll('[data-toc]'));
    const search = document.getElementById('lf-manual-search');
    const empty = document.getElementById('lf-manual-empty');

    // Highlight the section in view.
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    links.forEach((a) => a.classList.toggle('active', a.dataset.toc === entry.target.id));
                }
            });
        }, { rootMargin: '-20% 0px -70% 0px' });
        sections.forEach((s) => observer.observe(s));
    }

    // Filter sections (and individual rule cards) by text.
    search?.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        sections.forEach((section) => {
            const match = q === '' || section.textContent.toLowerCase().includes(q);
            const headingHit = section.querySelector('h2').textContent.toLowerCase().includes(q);
            // Inside "Detection rules", show only the matching rule cards.
            section.querySelectorAll('.lf-manual-rule').forEach((card) => {
                card.classList.toggle('d-none', q !== '' && ! headingHit && ! card.textContent.toLowerCase().includes(q));
            });
            section.classList.toggle('d-none', ! match);
            links.find((a) => a.dataset.toc === section.id)?.classList.toggle('d-none', ! match);
            if (match) { shown++; }
        });
        empty.classList.toggle('d-none', shown > 0);
    });
});
</script>
@endsection
