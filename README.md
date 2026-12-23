<p align="center">
  <img src="https://raw.githubusercontent.com/parthasaha880/larafire/main/resources/assets/image/LaraFireLogoBack.jpg" alt="LaraFire" width="150">
</p>

# Larafire

Standalone Web Application Firewall (WAF) package for **Laravel 11+** (11 / 12 / 13 / 14) on **PHP 8.2+**.

Works as pure Laravel PHP, or with optional **Go** / **Rust** sidecar engines. Includes its own **Firewall** admin menu and hybrid auth (Spatie optional).

## Install

```bash
composer require parthasaha880/larafire
php artisan larafire:install          # GUI mode + CLI mode (default)
# php artisan larafire:install --gui  # admin pages only
# php artisan larafire:install --cli  # terminal commands only
php artisan larafire:help        # commands & current status
php artisan larafire:status      # running or stopped? switch, profile, rules, counts (--json)
php artisan larafire:stop        # turn the firewall off (asks in production; --force to skip)
php artisan larafire:start       # turn it back on
php artisan larafire:restart     # clear settings/rules/IP-list caches and turn it on
php artisan larafire:dashboard   # dashboard summary + Firewall Health in the terminal (--json)
php artisan larafire:topips      # top 20 IPs by blocked requests (--limit=, --days=)
php artisan larafire:ipsearch 203.0.113.10            # allowed, blocked or not listed? + attack history
php artisan larafire:ipblock 203.0.113.10 --hours=24  # omit --hours to block permanently (--reason=, --force)
php artisan larafire:ipunblock 203.0.113.10
php artisan larafire:ipallow 198.51.100.7 --reason="Office"   # whitelist: skips every rule (--hours= for a temporary whitelist)
php artisan larafire:ipunallow 198.51.100.7                   # remove from the whitelist
php artisan larafire:iplist --type=blocked                    # blocked and whitelisted IPs (--search=, --expired, --json)
php artisan larafire:logs --level=high                        # attack logs: list, show, status, export, delete, clear
php artisan larafire:settings                                 # every setting; get <key>, set <key> <value>
php artisan larafire:report send --to=ops@example.com         # send, html, pdf, style (--days=, --style=)
php artisan larafire:mcp                                      # MCP server over stdio for an AI assistant here (--activity: MCP monitor)
php artisan larafire:loadfakedata    # seed exact demo IPs + attack logs
php artisan larafire:removefakedata  # remove only those exact fake rows
php artisan larafire:uninstall   # remove config, env keys, tables, Foundation bridge and the Composer package
php artisan larafire:uninstall --keep-package   # same, but leave parthasaha880/larafire in composer.json
php artisan larafire:uninstall --restore-legacy-module   # also put back an old Modules/Firewall that install replaced
```

### GUI mode and CLI mode

LaraFire can be managed in two ways: **GUI mode** (the admin pages, the default experience) and **CLI mode** (the `php artisan larafire:*` commands, for server administrators). Both are on by default. The firewall protects your site in every mode; the modes only decide where it is managed.

```bash
php artisan larafire:mode gui            # GUI mode only
php artisan larafire:mode cli            # CLI mode only
php artisan larafire:mode both           # both
php artisan larafire:mode gui --enable   # turn one mode on or off (--disable)
php artisan larafire:mode:status         # which modes are on (--json)
```

- With GUI mode off, the admin pages show a short notice with the command that turns them back on, and the Firewall menu and corner button are hidden.
- With CLI mode off, management commands stop with a message. `larafire:mode`, `mode:status`, `install`, `update` and `help` always work, and scheduled tasks (feeds, rule updates, pruning, scheduled reports) keep running.
- At least one mode always stays on. `FIREWALL_GUI` / `FIREWALL_CLI` set the defaults; a choice saved with `larafire:mode` wins.

### Universal UI (any host theme)

Firewall admin pages are built to look native on **any** Blade host:

```env
FIREWALL_UI_LAYOUT=auto          # Foundation module-layout, else standalone
# FIREWALL_UI_LAYOUT=standalone  # Larafire's own shell
# FIREWALL_HOST_LAYOUT=layouts.app   # any Blade view that @yields content
```

- Layout: host chrome when detected (`<x-module-layout>` on Foundation)
- Components: host `x-page-header` / `x-stat-card` / forms when present; package fallbacks otherwise
- Grids: `larafire_grid()` / `larafire_col()` ship dual CSS-grid + Bootstrap classes
- Icons/tiles: `<x-firewall::icon-tile>` + `larafire_icon()` — no host-specific `fd-*` classes

Avoid `vendor:publish --tag=larafire-views` unless you need local overrides.

### Foundation apps (`mrjthedifferent/laravel-foundation`)

If Foundation is installed, `larafire:install` **auto-detects** it and creates a thin `Modules/Firewall` bridge (menu + permissions only) so the Firewall group appears in the Foundation sidebar and Role Permission UI.

```bash
php artisan larafire:install
# or skip the bridge:
php artisan larafire:install --skip-foundation
```

**Host layout and CSS (Auto install):** without Foundation, `larafire:install` looks for your `<x-app-layout>` component.
If your layout is Bootstrap-based (a `bootstrap` npm dependency, or Bootstrap theme assets / `data-bs-*` in `resources/views/layouts`),
it sets `FIREWALL_UI_LAYOUT=host`. The admin pages then render inside your layout, with your CSS, sidebar, navbar and
breadcrumb slot (`$breadcrumbs` / `$header` are detected). Your own components such as `<x-page-header>` are used wherever they
exist. Tailwind and other non-Bootstrap hosts keep LaraFire's standalone shell, because LaraFire's pages are Bootstrap 5.
Override with `php artisan larafire:install --ui=host|standalone`, or with `FIREWALL_UI_LAYOUT`, `FIREWALL_HOST_COMPONENT`
and `FIREWALL_HOST_SLOT`.

**nwidart/laravel-modules apps (without Foundation):** `larafire:install` adds a code-free, enabled `Modules/Firewall`
(module.json + `config/permissions.php`). Sidebars that include `{module}::partials.menu` for every enabled module then show
the Firewall group (Bootstrap/Limitless `nav-item-submenu` markup), and permission seeders that read
`Modules/*/config/permissions.php` pick up the Firewall permissions.

**Upgrading from the old in-app `Modules/Firewall` module** (the full module with its own controllers and routes):
while that module is enabled, the package stays dormant (commands only), so the two never register the same
`admin.firewall.*` routes and `php artisan route:cache` keeps working. Run `php artisan larafire:install` to switch:
it backs the old module up to `storage/app/larafire/legacy-module-<date>/`, removes it from `Modules/`, removes
its middleware lines from `bootstrap/app.php` (LaraFire attaches itself to the middleware groups), keeps your firewall tables, and selects the
**Custom** profile so the old rule settings stay in force. `larafire:update` and `larafire:uninstall` never write into or
delete a full module; `php artisan larafire:uninstall --restore-legacy-module` puts the old module back.

See [docs/foundation.md](docs/foundation.md) for sidebar parent, seeding, Gate/`can()` rules, layout inheritance, and config collision notes.

`php artisan larafire:install` installs with **Auto** settings and asks no questions:
Runtime **Auto detect**, Frontend **Auto detect**, Languages **English**.

To choose each option yourself, run the installer in **Custom** mode:

```bash
php artisan larafire:install            # Auto (default) — no questions
php artisan larafire:install --custom   # Custom — asks runtime, frontend, languages, views
```

In **Custom** you choose:

**Runtime**
1. Auto detect (default) — Rust/Go binary when present, otherwise Laravel PHP  
2. Laravel — pure PHP WAF  
3. Laravel with GO  
4. Laravel with RUST  

**Frontend** (host app — WAF works with all of these)
1. Auto detect (default)  
2. Blade  
3. Vue (Inertia / SPA)  
4. React (Inertia / SPA)  
5. API only  

The Firewall **admin UI is Blade** (host layout when available, otherwise self-contained), so it works even when your app is Vue/React/Inertia. Blocked SPA/API requests get JSON (`{"error":"firewall_blocked"}`).

**Languages** (English is always included as the fallback). The admin language can be chosen at install and later in Settings → Language:

| Code | Language | Native name |
|------|----------|-------------|
| `en` | English | English |
| `zh-CN` | Chinese (Simplified) | 简体中文 |
| `es` | Spanish | Español |
| `ar` | Arabic | العربية |
| `fr` | French | Français |
| `pt` | Portuguese | Português |
| `de` | German | Deutsch |
| `ja` | Japanese | 日本語 |
| `ru` | Russian | Русский |
| `hi` | Hindi | हिन्दी |
| `bn` | Bengali | বাংলা |
| `ur` | Urdu | اردو |
| `id` | Indonesian | Bahasa Indonesia |
| `ko` | Korean | 한국어 |
| `it` | Italian | Italiano |
| `tr` | Turkish | Türkçe |
| `vi` | Vietnamese | Tiếng Việt |
| `th` | Thai | ไทย |
| `nl` | Dutch | Nederlands |
| `pl` | Polish | Polski |

Arabic and Urdu use a right-to-left layout. Bengali can show native digits when `FIREWALL_NATIVE_DIGITS` is enabled. A missing translation falls back to English.

Set options directly (no prompts; unset ones use the Auto defaults):

```bash
php artisan larafire:install --flavor=auto --frontend=auto --locales=en
php artisan larafire:install --flavor=laravel --frontend=blade --locales=en,bn
php artisan larafire:install --flavor=laravel --frontend=vue
php artisan larafire:install --flavor=laravel --frontend=react
php artisan larafire:install --flavor=go --frontend=api
```

### Attach the WAF to HTTP groups (Laravel 11+)

By default Larafire auto-attaches to **`web`**, **`mobile`**, and **`api`** (and any other groups you list).

```env
FIREWALL_MIDDLEWARE_GROUPS=web,mobile,api
# FIREWALL_MIDDLEWARE_GROUPS=web,mobile,api,admin,pos
FIREWALL_AUTO_ATTACH=true
```

No `bootstrap/app.php` lines are needed: LaraFire attaches itself to the configured groups. `larafire:uninstall`
removes any `Larafire\...` lines it finds there before running `composer remove`, so the app never points at a class
that no longer exists.

Or wire groups yourself in `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    foreach (config('firewall.middleware_groups', ['web', 'mobile', 'api']) as $group) {
        $middleware->prependToGroup($group, \Larafire\Http\Middleware\Firewall::class);
    }
})
```

Request channels are **not a closed list**. `web` / `mobile` / `api` are defaults only.

Any new channel works via header:

```http
X-Client-Channel: admin
X-Client-Channel: pos
```

- Listed channels can be enabled/disabled in config or Firewall Settings
- Unlisted channels are still protected by default (`FIREWALL_UNKNOWN_CHANNELS=protect`)
- Set `FIREWALL_UNKNOWN_CHANNELS=skip` if unlisted channels should bypass the WAF

### Native binaries (Go / Rust)

Place the engine in the app `bin/` folder (or set env paths):

| Flavor | Binary |
|--------|--------|
| Go | `bin/larafire-go` (or `.exe`) |
| Rust | `bin/larafire-rust` (or `.exe`) |

```env
FIREWALL_RUNTIME=auto
FIREWALL_RUNTIME_BINARY_GO=bin/larafire-go
FIREWALL_RUNTIME_BINARY_RUST=bin/larafire-rust
FIREWALL_RUNTIME_FALLBACK=true
```

If the native binary is missing, Larafire falls back to Laravel PHP middleware.

## Admin UI

- URL: `/{FIREWALL_ROUTE_PREFIX}/firewall` (default `/admin/firewall`)
- Route names: `admin.firewall.*`
- Top-level **Firewall** sidebar: Dashboard, Rules, IPs, Logs, Report, Protection, Settings, Audit log

```bash
php artisan vendor:publish --tag=larafire-views
```

## Auth (hybrid)

| Mode | Behavior |
|------|----------|
| `hybrid` (default) | If Spatie is installed **and** Firewall permissions exist → enforce them. Otherwise any authenticated user (or only `FIREWALL_ADMINS`, when set). |
| `auth` | Any authenticated user (or only `FIREWALL_ADMINS`, when set) |
| `permissions` | Always require Spatie Firewall permissions |

```env
FIREWALL_AUTH_MODE=hybrid
FIREWALL_ROUTE_PREFIX=admin
FIREWALL_ADMINS=you@example.com,1   # emails or user IDs; empty = any signed-in user
```

### Plain Laravel apps (no Foundation, modules or Spatie)

LaraFire works on a fresh `laravel new` project: the WAF protects your routes right after `larafire:install`, and the admin uses LaraFire's own layout and menu.

- **No login page yet?** The admin needs a signed-in user. Until your app has a route named `login` (a starter kit or `laravel/fortify`), `/admin/firewall` shows a short "sign in required" page instead of an error.
- **No roles package?** Every signed-in user could manage the firewall. Set `FIREWALL_ADMINS` to limit it to you.
- **Using `spatie/laravel-permission` without Foundation?** Run `php artisan larafire:install --permissions` to create the 16 Firewall permissions, then give them to your admin role. From then on only users with them can open the admin.
- **Go / Rust runtimes** are not implemented yet: whichever you choose, requests are inspected by the PHP engine.

## Protection profiles

Pick one in **Settings → Protection profile** (or `FIREWALL_PROFILE`). Settings saved in the UI win over the env value.

| | Basic *(default)* | Standard | Advanced | Custom |
|---|---|---|---|---|
| | Essential protection | Balanced protection | Enhanced protection | Full control |
| IP blacklist, SQLi, XSS, LFI, PHP, URL scanner, failed logins | ✓ | ✓ | ✓ | Your choice |
| RCE, path traversal, XXE, CRLF, deserialization, file uploads, HTTP protocol, credential stuffing, risk score | ✓ | ✓ | ✓ | Your choice |
| Bot, User-Agent, Session/cookie | — | ✓ | ✓ | Your choice |
| SSRF, rate limiting, automation, behaviour | — | ✓ | ✓ | Your choice |
| RFI, Referrer\*, Swear\* | — | — | ✓ | Your choice |
| Host header, cross-site posts (CSRF), heuristic scoring | — | — | ✓ | Your choice |
| Security headers | Safe set\*\* | Full set | Full set | Safe set\*\* |
| Auto-block (attack detectors) | 5 hits / 5m → 15m | 3 hits / 5m → 30m | 2 hits / 10m → 1d | From config |
| Auto-block (failed logins) | 10 / 15m → 15m | 5 / 15m → 1h | 3 / 15m → 1d | From config |
| Risk of blocking real visitors | Very low | Low | Medium | Depends |
| Best for | Most sites | Business sites, logged-in users | Admin panels, high-risk apps | Security admins |

\* Referrer and Swear only act once you add a list. Country / VPN restrictions, the browser check, ASN filtering and threat feeds are configured separately and apply in every profile.
Rate limiting, credential stuffing, automation, behaviour, host, CSRF, heuristic and the risk score keep their own limits in every profile.
\*\* Only nosniff, Referrer-Policy and removing server headers, until you save the Security headers card on the Protection page.
Presets live in `Larafire\Support\ProtectionProfiles`.

**Upgrading keeps your settings.** If an install already has saved Firewall settings (or a
`config/firewall.php` published before profiles existed), it starts on **Custom**, so every rule
toggle and threshold behaves exactly as before. Fresh installs start on **Basic**. Choosing a preset
never deletes saved toggles: switch back to **Custom** and they return. Only an explicit
`FIREWALL_PROFILE` value overrides this.

## Protection page

**Firewall → Protection** holds the options of every check, grouped as request checks, rate limits, bots, threat
intelligence and security headers. Each card has an on/off switch (set by the profile unless you choose Custom),
**Block** or **Monitor only** (log and let the request through, to try a rule safely), its options and its auto-block
limits.

| Area | What it stops |
|---|---|
| Request checks | Command and code execution (including template injection and Log4Shell), path traversal, XXE, CRLF / header injection, unsafe deserialization, SSRF to internal addresses and cloud metadata, malicious uploads (double extensions, fake images, SVG with scripts), malformed HTTP (smuggling, huge URLs or headers), Host header spoofing, cross-site form posts, and a heuristic score for payloads no pattern knows. Values are checked after URL, HTML-entity, Unicode and base64 decoding. |
| Rate limits | Requests per IP, with stricter limits on sign-in, password reset, codes and sign-up; credential stuffing and account enumeration. |
| Bots | Scripts, headless browsers and fake browsers; search-engine crawlers are verified by reverse DNS. An optional browser check (built-in proof of work, Turnstile, hCaptcha or reCAPTCHA) for risky visitors, or for everyone while under attack. |
| Threat intelligence | Public IP feeds (FireHOL level 1, Spamhaus DROP, Tor exits) refreshed nightly, ASN allow/block lists, a decaying risk score per IP that spots multi-stage attacks, and behaviour limits (404s, 401/403s, server errors). |
| Security headers | CSP (or report-only), HSTS on HTTPS, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, COOP, CORS, and removal of server headers. |

The dashboard and Protection page list the riskiest IPs and **attack campaigns** (the same attack from several
IPs); **Block all** blocks a campaign's IPs for a chosen time.

```bash
php artisan larafire:feeds            # download the threat feeds now; the scheduler runs it nightly once the Threat feed check is on
php artisan larafire:ipblock 203.0.113.0/24    # IP lists accept CIDR ranges (IPv4 and IPv6)
```

## Rules, incidents and operations

### Custom rules

**Firewall → Rules → Add rule → Custom rules** builds a rule from conditions instead of a pattern:

- **Fields**: IP (with CIDR ranges), country, path, full URL, query string, method, host, user agent, referrer, a header, a parameter, a cookie, route name, channel, signed in;
  and for whole-request checks: any parameter, parameter names, any header, header names, any cookie, cookie names, the request body, uploaded file names, the raw URI and path.
- **Operators**: equals, contains, starts / ends with, wildcard, regex, is one of (lists), is present, and their negations. Match **all** or **any** condition (up to 20).
- **Actions**: Allow (skip all checks, some checks, single rules, or only some inputs), Block, Log only, Browser check (proof of work), CAPTCHA, Rate limit (requests per IP per period, then 429), Temporary ban,
  **Add to anomaly score** (the request is blocked once the points of all matching rules reach the threshold, 5 by default).
- **Priority** (lower runs first), **severity**, **active from / expires at**, notes and **Monitor only**.

Custom rules run right after the IP lists. Pattern rules for the built-in checks stay as before.
The Rules page shows hits per rule, turns a whole group (or every rule) on or off, and **exports / imports** rules as JSON.
Each rule keeps a **version history**: any earlier version can be restored.

### OWASP Core Rule Set

**Rules → Core Rule Set** imports the [OWASP CRS](https://coreruleset.org) (the rule set of ModSecurity and Coraza):
**Download from GitHub**, or upload the `rules` folder (`REQUEST-*.conf` with the `.data` files) or a release `.zip` / `.tar.gz`.

- Request rules become custom rules (about 210 of CRS 4's request rules). Rules that need ModSecurity internals (TX variables, macros, libinjection, numeric checks) are left out and counted.
  Transformations (URL / HTML decoding, comment removal, command-line and path normalisation …) are kept.
- **Paranoia level** 1–4: rules above it are off. **When a rule matches**: anomaly score (default; CRS scores critical 5, error 4, warning 3, notice 2), log only (to try it first), or block on any match.
- They run after your own rules, so an Allow rule makes an exception; **Mark as false positive** on a CRS block adds one that skips just the rules that fired.
- Importing again (or a new release) updates the rules and keeps the ones you turned off. Rules dropped upstream are turned off.

```bash
php artisan larafire:crs update            # download and install the newest release
php artisan larafire:crs import ./rules    # a folder, .zip, .tar.gz or .conf
php artisan larafire:crs paranoia 2|mode log|status|remove
```

### Automatic rule updates

Tick **Install new CRS releases automatically**, and/or set a **rule feed**: a URL serving a LaraFire rules export (Export on the Rules page, from the site where you keep your rules).
`larafire:rules update` runs daily with the scheduler (or weekly): new rules are added, changed ones updated, dropped ones turned off; your on / off choices stay.
With a signing secret the feed must send `X-Larafire-Signature: sha256=<HMAC of the body>`, or nothing changes.

### Multi-tenant apps

```env
FIREWALL_TENANCY=true
FIREWALL_TENANT_RESOLVER=auto   # auto (stancl/tenancy, spatie/laravel-multitenancy) | host | header | App\Firewall\TenantResolver
```

Run `php artisan migrate` (adds `tenant_id`). With a tenant, rules and IP list entries are the shared ones plus the tenant's own,
logs and audit entries only the tenant's, and new ones belong to the tenant; its admins change only its own rules and IPs.
The central admin (no tenant) sees everything and changes the shared settings, Core Rule Set and lockdown.
Automatic bans are shared unless `FIREWALL_TENANT_ISOLATE_BANS=true`. A resolver class has `resolve(Request $request): ?string`;
or call `Larafire\Support\Tenancy::resolveUsing(fn ($request) => …)`. Use `header` only behind a proxy that sets the header.

### Trusted proxies

Behind Cloudflare, a load balancer or nginx every request comes from the proxy. Settings → **Reliability → Trusted proxies**
(or `FIREWALL_TRUSTED_PROXIES`) tells LaraFire and the app which proxy to believe: Cloudflare (its ranges and `CF-Connecting-IP`),
a list of IPs / ranges (with the header: `X-Forwarded-For`, `X-Real-IP`, `True-Client-IP`), everyone, or the app's own `trustProxies()`.
A forwarded header is only believed when the request comes from a trusted proxy. The page shows what the current request looks like
and warns when an untrusted proxy makes every visitor look the same.

### Incidents and false positives

Attack log entries have a status: **Open**, **Investigating**, **Resolved** or **False positive**, with a note, who set it and when (one by one or for a selection).
The log page filters by status, country, date range, check and rule, and exports the filtered list as CSV.
**Mark as false positive** can add the exception for you: a custom Allow rule for that path, that parameter or that IP, skipping only the check that refused it.

`log.retention_days` (or Settings → Reliability & retention) deletes older log entries each night; entries marked Investigating are kept.

### Alerts

Settings → **Alert channels**: Slack, Microsoft Teams, Telegram and any webhook (JSON, signed with
`X-Larafire-Signature: sha256=<HMAC of the body>` when you set a secret), next to the existing email alerts.
Choose which events send an alert (attacks from a level, IP bans, check failures, lockdown), how often the same alert may repeat, and a cap per hour.
URLs, tokens and secrets are stored encrypted with your app key. **Send test alert** tries every channel that is on.
**Send alerts**: through the queue (retried, never slows a request; needs `php artisan queue:work`), right after the response, or automatic (the queue when the app has one).

### Emergency lockdown and reliability

- **Emergency lockdown** (dashboard, `larafire:lockdown`, or the API): every check blocks, Monitor only is ignored and the Advanced profile applies, for a set time or until you end it; optionally the browser check for every visitor.
- **If a check itself fails** (database or cache down, a broken setting): **fail open** lets requests through and logs the error (default), **fail closed** refuses them with 503.
- The dashboard shows requests allowed and blocked today, open incidents, the average WAF check time and rule effectiveness.

### Audit log

**Firewall → Audit log** records every change to rules, settings, IP lists, incidents, lockdown, backups and API tokens: who, when, from which IP, and what changed.
Each entry is signed (HMAC with your `APP_KEY`) together with the one before it, so **Verify integrity**
(or `php artisan larafire:audit --verify`) shows whether anyone edited the table directly.

### Backup and REST API

Settings → **Backup & restore** downloads one JSON file with your settings, rules and IP lists, and restores it.

The **management API** configures and runs LaraFire from scripts, deployment tools and other systems. The full reference, with every endpoint, parameter, permission, setting key and example, is in the manual (**Firewall → Manual → Management API**). Settings → **Management API** creates a token (shown once, stored as a hash):

```bash
API=https://example.com/api/firewall
H=(-H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json")

curl "${H[@]}" $API                      # every endpoint + version
curl "${H[@]}" $API/settings             # every setting, its value and what it accepts
curl -X PATCH "${H[@]}" $API/settings -d '{"profile": "standard", "country.mode": "blocklist", "country.block": ["CN", "RU"]}'
curl -X PUT "${H[@]}" $API/settings/log.retention -d '{"value": 90}'
```

| Method | Path | |
|---|---|---|
| GET | `/api/firewall` | Every endpoint and the version |
| GET | `/api/firewall/status` | Enabled, profile, lockdown, today's counts |
| GET | `/api/firewall/settings` | Every setting: value, type, accepted values |
| GET | `/api/firewall/settings/{key}` | One setting |
| PATCH | `/api/firewall/settings` | `{"key": value, …}`: several at once, all or nothing |
| PUT | `/api/firewall/settings/{key}` | `{"value": …}` |
| GET / PUT | `/api/firewall/modes` | GUI mode and CLI mode (`gui`, `cli`) |
| POST | `/api/firewall/lockdown` | `state` on/off, `minutes`, `reason`, `challenge` |
| GET | `/api/firewall/logs` | `since_id`, `level`, `ip`, `rule`, `status`, `search`, `days`, `limit` |
| GET / PATCH / DELETE | `/api/firewall/logs/{id}` | One entry; PATCH sets `status` and `note` |
| GET | `/api/firewall/ips` | `type` blacklist / whitelist / all, `search` |
| POST | `/api/firewall/ips/block`, `/ips/unblock` | `ip`, `minutes`, `reason` |
| POST | `/api/firewall/ips/allow`, `/ips/unallow` | `ip`, `minutes`, `reason` |
| GET / POST | `/api/firewall/rules` | List (`group`, `enabled`) or create a rule |
| GET / PUT / DELETE | `/api/firewall/rules/{id}` | One rule |
| POST | `/api/firewall/rules/{id}/toggle` | `enabled`, or flip |
| POST | `/api/firewall/report/send` | `to`, `days`, `style`, `format` |
| GET | `/api/firewall/audit` | `since_id`, `action`, `limit` |

Every answer is JSON; a refused value gives 422 with `errors` per field or setting key. The setting keys are the same as `php artisan larafire:settings`. Every change is written to the audit log.

**Your app's own API tokens come first.** If the app already issues Bearer tokens (Sanctum, Passport, JWT), LaraFire tries them before its own token, so an admin can call the API with the token they already have. The LaraFire token remains for scripts and other systems.

- The account must be allowed to manage that part of the firewall (the same permissions as the admin pages, e.g. `View Firewall Logs` for `/logs`, `Create Firewall IP` for `/ips/block`).
- Host tokens are accepted only once firewall access is limited to chosen accounts: Firewall permissions (Spatie) or `FIREWALL_ADMINS`. Until then every app user's token, a mobile customer's included, would count as an admin, so only the LaraFire token works.
- Sanctum tokens need the `larafire` ability, or `*`.
- `FIREWALL_API_GUARDS=auto` (default) tries every guard with a sanctum, passport, jwt or token driver; `none` turns this off; or list guards: `sanctum,api`.
- Calls made with a host token are written to the audit log under that account's name.

### MCP server for AI assistants

LaraFire has a built-in [Model Context Protocol](https://modelcontextprotocol.io) server, so assistants such as Claude, Cursor, VS Code Copilot and Windsurf can look at the firewall and run it ("What attacked us last night?", "Block that IP for a day"). It covers LaraFire only.

- **Endpoint:** `https://example.com/api/firewall/mcp`, Streamable HTTP (stateless `POST`, protocol versions 2025-06-18, 2025-03-26, 2024-11-05). It uses the same tokens, permissions and rate limit as the management API.
- **stdio:** `php artisan larafire:mcp` runs the same server for an assistant on the server itself.
- **26 tools** (12 to look, 14 to change: settings, modes, lockdown, incidents, IP lists, rules, reports), **8 resources + 4 templates** (`larafire://status`, `larafire://attacks/{id}`, …) and **5 prompts** (security briefing, investigate an IP, triage incidents, review the configuration, block an attacker).
- Every tool goes through the management API, so the same validation applies and every change is written to the audit log (as `mcp`, or the account's name for an app token).
- **Only LaraFire, only what you allow.** There is no tool for the host application (its code, database, files or users). Settings → **MCP server** chooses which tools assistants may use (presets: *Look only*, *Day-to-day operations*, *Everything*; or `php artisan larafire:settings set mcp.tools operations`). Assistants can never change their own access: `update_settings` refuses the `mcp.*` settings.
- **Channels:** switch HTTP and stdio on or off separately, and choose whether the WAF inspects MCP traffic (its own `mcp` channel; attacks are logged under it).
- **Monitoring:** every MCP request is recorded (client, account, IP, tool and arguments with secrets masked, result, time), and so is every refused connection. Settings → MCP server shows the last 24 hours, connected clients and recent requests; `php artisan larafire:mcp --activity` shows more. Kept 30 days (`FIREWALL_MCP_LOG_DAYS`).
- Settings → **MCP server** also turns it on or off, sets **read-only** (assistants can only look) and has copy-paste setup for each assistant. `FIREWALL_MCP`, `_READ_ONLY`, `_HTTP`, `_STDIO`, `_MONITOR`, `_DISABLED_TOOLS`, `_ORIGINS` and `FIREWALL_CHANNEL_MCP` set the defaults; `FIREWALL_API=false` also closes the HTTP channel.

```bash
claude mcp add --transport http larafire https://example.com/api/firewall/mcp --header "Authorization: Bearer $TOKEN"
```

The manual (**Firewall → Manual → MCP server**) lists every tool with its permission, and the setup for Claude Desktop, Cursor, VS Code and Windsurf.

### In your code

```php
// Leave the firewall out of a route, or only some checks / some inputs
Route::post('/webhooks/stripe', StripeController::class)->withoutFirewall();
Route::post('/posts', [PostController::class, 'store'])->withoutFirewall(['xss']);
Route::post('/pages', [PageController::class, 'store'])->withoutFirewallInputs(['body'], ['xss', 'sqli']);
```

`withoutFirewall()` without arguments skips every check except the IP block list. Events:
`Larafire\Events\AttackDetected` and `Larafire\Events\IpBanned` (ip, reason, until, source).

### Commands

```bash
php artisan larafire:lockdown on --minutes=60 --reason="credential stuffing" [--challenge]
php artisan larafire:lockdown off|status
php artisan larafire:rules list|export|import|enable|disable [file] [--group=sqli] [--id=*]
php artisan larafire:rules update [--force]          # CRS releases and the rule feed; scheduled daily
php artisan larafire:crs status|update|import|paranoia|mode|remove [value]
php artisan larafire:backup create|restore [file] [--force]
php artisan larafire:audit [--verify] [--limit=20]
php artisan larafire:prune [--days=90] [--dry-run]   # scheduled daily when retention is set
```

## Updates

LaraFire checks Packagist for new releases (cached, every 12h) and shows a notice on the
Overview page. **Settings → Updates** has **Check for updates** and **Update now**:

1. Shows exactly what will change (package version, composer files, migrations, caches).
2. Backs up `firewall_settings`, `firewall_rules`, `composer.json`/`.lock` and a published
   `config/firewall.php` to `storage/app/larafire/updates/backup-*` (last 3 kept).
3. Runs `composer require parthasaha880/larafire:^X.Y.Z`, the new LaraFire migrations and
   cache refresh, then verifies the app boots, with a live step-by-step progress view.
4. On any failure it restores the previous package version and settings automatically.

```bash
php artisan larafire:update --check     # is a new version available?
php artisan larafire:update             # same flow from the terminal
php artisan larafire:update --rollback  # restore after an interrupted update
```

```env
FIREWALL_UPDATE_CHECK=true     # look for new releases
FIREWALL_WEB_UPDATE=true       # allow "Update now" in the browser
FIREWALL_COMPOSER=             # path to composer / composer.phar (auto-detected)
FIREWALL_PHP_BINARY=           # PHP CLI binary (auto-detected; needed under some PHP-FPM setups)
```

The web server user needs write access to `composer.json`, `composer.lock` and `vendor/`.
If it doesn't have it (common in production), use `php artisan larafire:update` over SSH.

## Config highlights

```env
FIREWALL_PROFILE=         # optional: basic | standard | advanced | custom
FIREWALL_ENABLED=true
FIREWALL_WHITELIST=
FIREWALL_TRUSTED_PROXIES=         # empty: the app's trustProxies() | * | cloudflare | 10.0.0.0/8,192.168.1.10
FIREWALL_PROXY_HEADER=x-forwarded-for  # x-forwarded-for | x-real-ip | true-client-ip | cf-connecting-ip
FIREWALL_IPINFO_TOKEN=
FIREWALL_NOTIFY_MAIL=false
FIREWALL_MAIL_SOURCE=auto  # auto (app mail gateway, else .env MAIL_*) | env | larafire (SMTP set in Settings)
FIREWALL_CHANNEL_WEB=true
FIREWALL_CHANNEL_MOBILE=true
FIREWALL_CHANNEL_API=true
FIREWALL_FAIL_MODE=open           # open | closed: when a check itself fails
FIREWALL_LOG_RETENTION_DAYS=0     # 0 keeps every log
FIREWALL_ALERT_LEVEL=low          # low | medium | high
FIREWALL_ALERT_THROTTLE=15        # minutes between the same alert
FIREWALL_ALERT_MAX_PER_HOUR=30
FIREWALL_ALERT_DELIVERY=auto      # auto | queue | after_response
FIREWALL_ALERT_QUEUE_CONNECTION=  # default: the app's queue connection
FIREWALL_ALERT_QUEUE=             # queue name
FIREWALL_SLACK_WEBHOOK=
FIREWALL_TEAMS_WEBHOOK=
FIREWALL_TELEGRAM_TOKEN=
FIREWALL_TELEGRAM_CHAT_ID=
FIREWALL_WEBHOOK_URL=
FIREWALL_WEBHOOK_SECRET=
FIREWALL_API=true                 # REST API on/off
FIREWALL_API_TOKEN=               # optional fixed token (else create one in Settings)
FIREWALL_API_PREFIX=api/firewall
FIREWALL_API_RATE_LIMIT=60        # requests per minute per token
FIREWALL_ANOMALY_THRESHOLD=5      # anomaly score that blocks (OWASP CRS)
FIREWALL_CRS_PARANOIA=1           # 1–4
FIREWALL_CRS_MODE=score           # score | log | block
FIREWALL_CRS_AUTO_UPDATE=false
FIREWALL_RULE_FEED_URL=
FIREWALL_RULE_FEED_SECRET=
FIREWALL_TENANCY=false
FIREWALL_TENANT_RESOLVER=auto     # auto | host | header | a class
FIREWALL_TENANT_HEADER=X-Tenant
FIREWALL_TENANT_ISOLATE_BANS=false
```

## Middleware aliases

`firewall.all`, `firewall.ip`, `firewall.custom`, `firewall.country`, `firewall.vpn`, `firewall.agent`, `firewall.bot`, `firewall.lfi`, `firewall.php`, `firewall.referrer`, `firewall.rfi`, `firewall.session`, `firewall.sqli`, `firewall.swear`, `firewall.url`, `firewall.xss`, `firewall.whitelist`, `firewall.login`

## Local path develop

```json
{
  "repositories": [
    { "type": "path", "url": "../larafire", "options": { "symlink": true } }
  ],
  "require": {
    "parthasaha880/larafire": "*"
  }
}
```
