<p align="center">
  <img src="https://raw.githubusercontent.com/parthasaha880/larafire/main/resources/assets/image/LaraFireLogoBack.jpg" alt="LaraFire" width="150">
</p>

# Larafire

Standalone Web Application Firewall (WAF) package for **Laravel 11+** (11 / 12 / 13 / 14) on **PHP 8.2+**.

Works as pure Laravel PHP, or with optional **Go** / **Rust** sidecar engines. Includes its own **Firewall** admin menu and hybrid auth (Spatie optional).

## Install

```bash
composer require parthasaha880/larafire
php artisan larafire:install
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
php artisan larafire:loadfakedata    # seed exact demo IPs + attack logs
php artisan larafire:removefakedata  # remove only those exact fake rows
php artisan larafire:uninstall   # remove config, env keys, tables, Foundation bridge and the Composer package
php artisan larafire:uninstall --keep-package   # same, but leave parthasaha880/larafire in composer.json
php artisan larafire:uninstall --restore-legacy-module   # also put back an old Modules/Firewall that install replaced
```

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
- Top-level **Firewall** sidebar: Dashboard, Rules, IPs, Logs, Report, Protection, Settings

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
- **Using `spatie/laravel-permission` without Foundation?** Run `php artisan larafire:install --permissions` to create the 13 Firewall permissions, then give them to your admin role. From then on only users with them can open the admin.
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
# Behind a proxy/CDN, trust it in bootstrap/app.php: $middleware->trustProxies(at: '*');
FIREWALL_IPINFO_TOKEN=
FIREWALL_NOTIFY_MAIL=false
FIREWALL_MAIL_SOURCE=auto  # auto (app mail gateway, else .env MAIL_*) | env | larafire (SMTP set in Settings)
FIREWALL_CHANNEL_WEB=true
FIREWALL_CHANNEL_MOBILE=true
FIREWALL_CHANNEL_API=true
```

## Middleware aliases

`firewall.all`, `firewall.ip`, `firewall.country`, `firewall.vpn`, `firewall.agent`, `firewall.bot`, `firewall.lfi`, `firewall.php`, `firewall.referrer`, `firewall.rfi`, `firewall.session`, `firewall.sqli`, `firewall.swear`, `firewall.url`, `firewall.xss`, `firewall.whitelist`, `firewall.login`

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
