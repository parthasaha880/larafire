# Larafire

Standalone Web Application Firewall (WAF) package for **Laravel 11+** (11 / 12 / 13 / 14) on **PHP 8.2+**.

Works as pure Laravel PHP, or with optional **Go** / **Rust** sidecar engines. Includes its own **Firewall** admin menu and hybrid auth (Spatie optional).

## Install

```bash
composer require parthasaha880/larafire
php artisan larafire:install
php artisan larafire:help        # commands & current status
php artisan larafire:loadfakedata    # seed exact demo IPs + attack logs
php artisan larafire:removefakedata  # remove only those exact fake rows
php artisan larafire:uninstall   # remove published assets / env keys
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

See [docs/foundation.md](docs/foundation.md) for sidebar parent, seeding, Gate/`can()` rules, layout inheritance, and config collision notes.

The installer asks for **runtime** and **frontend**:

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

**Languages** (asked during install; English is always default):

- `en` — English (required / default)
- `bn` — Bangla (optional; native digits only when enabled and app locale is `bn`)

Bangla is never assumed. Hosts without Bangla helpers still work.

Non-interactive / CI:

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
- Top-level **Firewall** sidebar: Dashboard, Rules, IPs, Logs, Report, Settings

```bash
php artisan vendor:publish --tag=larafire-views
```

## Auth (hybrid)

| Mode | Behavior |
|------|----------|
| `hybrid` (default) | If Spatie is installed **and** Firewall permissions exist → enforce them. Otherwise any authenticated user. |
| `auth` | Any authenticated user |
| `permissions` | Always require Spatie Firewall permissions |

```env
FIREWALL_AUTH_MODE=hybrid
FIREWALL_ROUTE_PREFIX=admin
```

## Config highlights

```env
FIREWALL_ENABLED=true
FIREWALL_WHITELIST=
TRUSTED_PROXIES=*
FIREWALL_IPINFO_TOKEN=
FIREWALL_NOTIFY_MAIL=false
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
