# Changelog

All notable changes to LaraFire. The in-app **What's new** window shows the sections newer than the
installed version, so write each entry for the people who run LaraFire.

Before tagging a release, rename **Unreleased** to the version and date, e.g. `## [1.0.27] - 2026-12-14`.

## [1.0.32] - 2026-12-22

### Fixed
- **Updates no longer stop at "Composer cannot install".** When a package outside LaraFire's dependencies holds the update back, the updater now lets Composer update it too and tries again. For example, a locked `symfony/serializer` (pulled in by Fortify passkeys) conflicts with the newer `symfony/http-kernel` that Composer installs instead of a version with security advisories.

## [1.0.31] - 2026-12-22

### Added
- **LaraFire in your app's theme.** In apps that use shadcn-style theme colours (the Laravel Vue, React and Livewire starter kits, and many Tailwind apps), LaraFire's pages take the app's colours, corners, font and light or dark mode from `resources/css/app.css`. The layout matches too: a sidebar in the app's style, the page as an inset panel, and a "Back to" link to your app. Switch it in Settings → Appearance, or with `FIREWALL_UI_THEME=larafire`.
- **Firewall in the starter-kit sidebar.** `php artisan larafire:menu --install` adds Firewall to the sidebar of the Vue, React or Livewire Flux starter kit (only users with access see it), and `--remove` takes it out again. `larafire:install` offers it too. Vue and React apps then run `npm run build`. The corner shortcut button turns itself off once the sidebar has Firewall.

## [1.0.30] - 2026-12-22

### Added
- **Firewall shortcut button for any Laravel app.** Apps whose menu has no Firewall entry (plain Laravel, Breeze, Jetstream, Livewire, or the Vue and React starter kits) now show a small "Firewall" button in the corner of their own pages, with the LaraFire pages the signed-in user may open. Only users with Firewall access see it. Turn it off or move it to the bottom left in Settings → Admin shortcut, or with `FIREWALL_LAUNCHER` and `FIREWALL_LAUNCHER_POSITION`. `FIREWALL_LAUNCHER_PATHS` limits it to some pages (e.g. `dashboard,backoffice/*`).
- **`php artisan larafire:menu`** shows the few lines that add Firewall to your own sidebar, for your stack (Vue, React, Livewire Flux or Blade).
- Inertia apps get the Firewall pages as the `larafire` page prop (null for users without access), and links to LaraFire from an Inertia `<Link>` now open the page normally instead of showing an "invalid Inertia response" dialog.

### Fixed
- The Settings page no longer fails with "Argument #2 ($now) must be of type Carbon\Carbon" in apps that use immutable dates (`Date::use(CarbonImmutable::class)`, as the Laravel starter kits do).

## [1.0.28] - 2026-12-13

### Fixed
- **Firewall missing from the sidebar for roles on the "Customized Menus" layout.** Apps that build that sidebar from `config('rolepermission.customized-menu')` now get Firewall in the Operation section, in alphabetical order. Choose another section with `FIREWALL_HOST_MENU_SECTION` (`services`, `top_level`, or `none` to leave the menu alone).
- `php artisan view:cache` no longer fails with "Unable to locate a class or view for component [module-layout]" on apps that don't have that component. LaraFire also uses the Foundation layout only when `<x-module-layout>` really exists, and otherwise falls back to its own layout.

## [1.0.27] - 2026-12-13

### Added
- **Multiple report schedules**: add as many daily or weekly report schedules as you need, each with its own time, period, format and recipients (empty recipients use the main list). Your existing schedule is kept as the first one.
- **What's new window**: "What's new" in the update banner and in Settings → Updates opens the release notes for every version between yours and the latest, instead of leaving the app.
- **At a glance** panel on the dashboard: attacks blocked, IPs auto-blocked, countries attacking, high-severity attacks, blocks released and trusted IPs, each with a link to the details.
- **Traffic today** on the dashboard: requests and sources, assets targeted and suspected sources, prevents and detects (failed logins are counted as detects), plus a per-channel statistics table. Request counting can be switched off in Settings → WAF master & channels.

### Changed
- Print and PDF report links are signed, so changing `?days=` in the address no longer gives a different period.

## [1.0.26] - 2026-12-13

### Added
- **Attacks by country** (bar chart) and **Country share** (pie chart) on the dashboard, above "Attacks by rule".
- **Country picker** for the Block / Allow country lists: tick countries in a searchable list instead of typing codes.
- Country fields suggest names while you type and accept names as well as ISO codes ("Bangladesh" is saved as `BD`).

### Changed
- Every attack log now stores the attacker's country. Existing logs are filled in from their stored request data when the update runs its migration.
- Dashboard header: the LaraFire logo with the version badge, and the tagline underneath.

## [1.0.25] - 2026-12-13

### Fixed
- The update window no longer reports "Update failed" while Composer is replacing files and the app briefly can't answer; it waits for the real result.
- A restore is never started while an update step is still running on the server.

## [1.0.24] - 2026-12-13

### Changed
- All 19 translations reviewed and corrected by hand; command names and code stay untranslated.
- Updates run in a background worker, so a slow Composer install no longer hits the web server timeout.

### Fixed
- The Firewall menu in the Foundation sidebar now follows the LaraFire language.
- Filter panels on Foundation hosts lay the fields out side by side; on IP history the IP search sits in the filter bar.

## [1.0.23] - 2026-12-13

### Added
- **Language setting** with 20 languages, including the Manual, and right-to-left layout for Arabic and Urdu.
- **IP history**: every change to the IP lists (added, edited, deleted) with who made it.
- Rules can be limited to channels (web, API, mobile, custom).
