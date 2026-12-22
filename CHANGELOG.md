# Changelog

All notable changes to LaraFire. The in-app **What's new** window shows the sections newer than the
installed version, so write each entry for the people who run LaraFire.

Before tagging a release, rename **Unreleased** to the version and date, e.g. `## [1.0.27] - 2026-12-14`.

## Unreleased

### Added
- **Choose how LaraFire sends email.** Settings → Email notifications has a new **Send emails with** choice for reports, attack alerts and test emails:
  - **Automatic** (default): your app's mail gateway when it has one (the mailers in Foundation's settings, for example), otherwise the app's `.env` mail settings exactly as they are (`MAIL_MAILER` log, smtp, ses, …).
  - **The app's .env mail settings**: always `MAIL_*` from `.env`, even when the app has a gateway.
  - **LaraFire SMTP**: LaraFire's own SMTP server (host, port, encryption, login, sender). The password is stored encrypted with your app key.
  
  **Send test email** tries the choice in the form before you save it. The Send report window shows what the report will be sent with, and warns when that mailer only writes to the log. `FIREWALL_MAIL_SOURCE` sets the default.
- **Many new attack checks.** LaraFire now also stops command and code execution (including template injection and Log4Shell), path traversal, XXE, CRLF / header injection, unsafe deserialization, SSRF to internal addresses and cloud metadata, malicious file uploads, malformed HTTP requests (smuggling, huge URLs or headers), Host header spoofing and cross-site form posts. Values are checked after decoding (URL, HTML entities, Unicode, base64), so encoded attacks no longer slip through. A heuristic score catches payloads no pattern knows yet.
- **Rate limiting and account protection.** Limits per IP, stricter on sign-in, password reset, codes and sign-up, and detection of credential stuffing and account enumeration (one IP trying many accounts or emails).
- **Smarter bot handling.** Detects scripts, headless browsers and fake browsers. Search-engine crawlers are verified, so a fake Googlebot is blocked. An optional browser check (built-in proof of work, or Turnstile, hCaptcha, reCAPTCHA) can be shown to risky visitors instead of blocking them, or to everyone while you are under attack.
- **Threat intelligence.** Public lists of malicious IPs (FireHOL level 1, Spamhaus DROP, Tor exits), updated nightly or with `php artisan larafire:feeds`; allow or block whole networks by ASN; a risk score per IP that grows with each attack, fades over time and spots multi-stage attacks; and limits on "not found" pages, refused requests and errors per IP, so scanners are blocked.
- **Security headers.** CSP (or report-only), HSTS, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, COOP and CORS, and removal of headers that reveal your server. The Basic profile sends only the headers that cannot break a page until you set them up.
- **New Protection page** (Firewall → Protection): the options of every check, **Block** or **Monitor only** per check (log and let the request through, to try a rule safely), auto-block limits, feed status and keys for the browser check. The profiles switch the new checks on in steps, as the README table shows.
- **Riskiest IPs and attack campaigns** on the dashboard and the Protection page. A campaign is the same attack from several IPs; **Block all** blocks its IPs for the time you choose.
- **IP ranges.** The IP lists, `larafire:ipblock` and `larafire:ipallow` accept CIDR ranges such as `203.0.113.0/24` (IPv4 and IPv6).
- Logs show **Monitor** entries and what each check found.
- **Firewall in the sidebar with one command.** `larafire:menu --install` (and `larafire:install`) now offer to rebuild your assets themselves, with your package manager (npm, pnpm, yarn or bun). They show whether your build uses Rust tools (Vite+, Rolldown, Tailwind CSS 4, Lightning CSS). If those cannot start their thread pool on your machine, the build runs again with one thread automatically, so you never need to type `RAYON_NUM_THREADS=1`, which does not work in PowerShell or cmd anyway. `--build` builds without asking and `--no-build` skips it.
- **Saving Settings shows its progress.** A window lists each step (checking, saving, refreshing caches, loading the new rules) with a progress meter, and finishes only when LaraFire answers again with the new settings: profile, number of checks on, and version. Mistakes in the form are listed in the window, and nothing is lost.

- **The manual covers the new features**: Monitor mode, every check on the Protection page, IP ranges, attack campaigns, how emails are sent, the save progress window, rebuilding the starter-kit sidebar, update troubleshooting, and the new commands and environment variables. In all 20 languages.

### Fixed
- **Clearer help when the website cannot write its own files.** When an update stops at "composer.json is not writable", it now lists every file it cannot write, the user the website runs as and the file's owner, and the two ways to fix it: run `php artisan larafire:update` over SSH, or the exact `chown` command that lets the website update itself.
- **Updates on Windows no longer fail with "rename(…bootstrap\cache\packages.php): Access is denied".** Windows refuses to replace that file while another PHP process (a page request, or the update window checking progress) has it open. The packages are already installed at that point, so the updater, and the automatic restore, now run package discovery again after short waits instead of failing, and remove the temporary files the failed attempts left behind.
- Requests with invalid UTF-8 or uploaded files no longer cause a server error when LaraFire logs them.
- The firewall uses less time per request: settings and rules are read once per request instead of once per check.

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
