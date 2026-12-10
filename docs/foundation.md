# Larafire + `mrjthedifferent/laravel-foundation`

## Why install alone may not show the sidebar

`composer require` + `larafire:install` registers WAF middleware, migrations, config, and routes (`admin.firewall.*` → `/admin/firewall`).

On a Foundation app that is **not** enough for the left chrome:

1. Foundation sidebar only collects items from **enabled nwidart modules** via `Modules/{Name}/config/menu.php`.
2. Spatie permissions for Role Permission are seeded from **enabled modules’** `config/permissions.php`, not vendor packages.
3. Larafire’s internal Blade nav never appears in Foundation’s left sidebar.

## Two surfaces

| Layer | Owner | How it appears |
|-------|--------|----------------|
| WAF runtime | Larafire | Middleware on `web` / `mobile` / `api` / … |
| Admin pages | Larafire | Routes `admin.firewall.*`, Blade UI |
| App chrome sidebar | **Host Foundation** | Enabled module `config/menu.php` |
| Role UI permissions | **Host Foundation** | Module `config/permissions.php` + seeder |

Standalone Blade apps keep Larafire’s internal `lf-nav`. Foundation apps use the **module menu only**.

| Install | Menu source | Blade `firewall::partials.menu` |
|---------|-------------|----------------------------------|
| Foundation + `Modules/Firewall` | `Modules/Firewall/config/menu.php` | Empty (skipped) |
| Standalone / no Foundation | Larafire `lf-nav` | Full nav |

`larafire:install` also ships an empty `Modules/Firewall/resources/views/partials/menu.blade.php` so Foundation’s `@include('{module}::partials.menu')` cannot double-render the package nav.

## Universal UI layout

By default (`FIREWALL_UI_LAYOUT=auto`) Firewall pages use the **host admin chrome**:

| Host | What happens |
|------|----------------|
| `mrjthedifferent/laravel-foundation` | Pages render inside `<x-module-layout>` (same as Organization / Visit) |
| Custom Blade layout | Set `FIREWALL_HOST_LAYOUT=your.layout.view` (must `@yield('content')`) |
| No host chrome | Larafire standalone shell (`layouts/standalone`) |

On Foundation hosts Larafire **does not** register unprefixed `x-page-header` / `x-form-section` / etc., so Foundation theme components and forms stay in control.

```env
FIREWALL_UI_LAYOUT=auto
# FIREWALL_UI_LAYOUT=standalone
# FIREWALL_UI_LAYOUT=foundation
# FIREWALL_HOST_LAYOUT=layouts.admin
# FIREWALL_OWN_COMPONENTS=false
```

### Universal UI contract

Firewall admin markup is host-agnostic:

| Concern | Approach |
|---------|----------|
| Chrome | `FIREWALL_UI_LAYOUT=auto` → Foundation `<x-module-layout>` or standalone |
| Shared widgets | Host owns unprefixed `x-page-header` / `x-stat-card` / … when present |
| Package primitives | Always `<x-firewall::icon-tile>` (no Foundation-only `fd-*`) |
| Grids | `larafire_grid()` / `larafire_col()` emit **both** CSS-grid and Bootstrap classes |
| Icons | `larafire_icon('ph-name')` → `ph ph-name` |
| Skin | Standard `card` / `badge` / `btn` / `progress` only |

Do **not** publish Larafire views on Foundation hosts unless you need local overrides — published copies freeze old markup.

## Automatic bridge (`larafire:install`)

When `mrjthedifferent/laravel-foundation` is detected, install:

1. Creates/refreshes thin `Modules/Firewall` from `stubs/foundation`
2. Enables `Firewall` in `modules_statuses.json`
3. Ensures a `firewall` parent in project `config/sidebar.php`
4. Runs `composer dump-autoload`
5. Seeds `RolePermissionPermissionsSeeder` when available
6. Runs `optimize:clear`

Skip with `--skip-foundation`. Force stub overwrite with `--force`.

Manual publish:

```bash
php artisan vendor:publish --tag=larafire-foundation
```

## Host `config/sidebar.php`

```php
'firewall' => [
    'label' => 'Firewall',
    'icon' => 'ph ph-shield-warning',
],
```

## Auth / Gate

Larafire authorization uses `$user->can()` / `$user->canAny()` so Foundation `Gate::before` (Super Admin) works.

Do **not** rely on `hasPermissionTo()` for UI authorization.

With `FIREWALL_AUTH_MODE=hybrid`, once Firewall permissions are seeded, Spatie/Gate enforcement applies.

### Obsolete host patches

Do **not** keep Composer `post-autoload-dump` scripts that rewrite `vendor/parthasaha880/larafire/.../FirewallAccess.php` (e.g. `scripts/patch-larafire-super-admin.php`). Those break when Larafire’s file layout changes, and Super Admin support is built-in now.

Remove the script from the host `composer.json` `scripts` section, then:

```bash
composer dump-autoload -o
php artisan optimize:clear
```

## Config collision

Larafire owns `firewall.*` WAF settings. The thin module only merges:

- `firewall.name`
- `firewall.menu`
- permissions for the seeder

Never publish a full WAF `firewall.php` from the module.

## Verify

```bash
php artisan module:list
php artisan route:list --name=admin.firewall.dashboard
php artisan optimize:clear
```

Hard-refresh admin. Expected: **Firewall** → Dashboard, Rules, IP lists, Attack logs, Report, Settings.

## What not to do on Foundation hosts

- Publish Larafire views into the Foundation sidebar
- Assign all permissions to Super Admin
- Register menu in `AppServiceProvider`
- `@include` Larafire’s Blade sidebar into Foundation

Correct story: **enable a Firewall module that only declares `menu` + `permissions`; Larafire owns the WAF and admin routes.**
