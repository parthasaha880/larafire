# Changelog

All notable changes to LaraFire. The in-app **What's new** window shows the sections newer than the
installed version, so write each entry for the people who run LaraFire.

Before tagging a release, rename **Unreleased** to the version and date, e.g. `## [1.0.27] - 2026-12-14`.

## Unreleased

### Added
- **MCP server for AI assistants.** Claude, Cursor, VS Code Copilot, Windsurf and other MCP clients can now look at LaraFire and run it.
  - Streamable HTTP at `/api/firewall/mcp` (same tokens, permissions and rate limit as the management API), and stdio with `php artisan larafire:mcp`.
  - 26 tools (status, settings, modes, lockdown, attack logs and incidents, top attackers, IP check, block / allow lists, rules, reports, audit log), 8 resources plus 4 templates, and 5 prompts such as a security briefing and investigating an IP.
  - Tools carry read-only and destructive hints, so assistants ask before changing things. App tokens only see the tools their account may use.
  - Settings → **MCP server** turns it on or off, sets read-only mode and shows ready-made setup for each assistant. Changes made through MCP are written to the audit log as "mcp".
  - **Only LaraFire, only what you allow:** assistants never reach the host application. Choose the tools they may use (presets Look only, Day-to-day operations, Everything; `larafire:settings set mcp.tools`). They cannot change their own access.
  - **Channels:** HTTP and stdio can be switched on or off separately, and the WAF inspects MCP traffic on its own `mcp` channel (with its own switch).
  - **Monitoring:** every MCP request and refused connection is recorded (client, account, IP, tool and arguments with secrets masked, result, time) and shown on the MCP card and by `php artisan larafire:mcp --activity`. Needs `php artisan migrate`.
  - The manual has a new MCP server section with every tool, resource and prompt.
- **Configure LaraFire through the API.** The management API now covers configuration, not only status and IPs:
  - `GET /settings` lists every setting with its value and the values it accepts; `PATCH /settings` changes several at once (all or nothing) and `PUT /settings/{key}` one. The keys are the same as `php artisan larafire:settings`, which now shares the code.
  - `GET` / `PUT /modes` for GUI mode and CLI mode.
  - Attack logs: one entry (`GET /logs/{id}`), its incident status (`PATCH`), delete; more filters on `/logs` (`status`, `search`, `days`).
  - Whitelist: `POST /ips/allow` and `/ips/unallow`; `/ips?type=all`.
  - Rules: get, create, replace and delete (`/rules`, `/rules/{id}`), with the same checks as the rule form.
  - `POST /report/send` and `GET /audit`; `GET /` lists every endpoint.
  - Answers are always JSON, including validation errors; a missing entry gives a clean 404.
- **Management API reference in the manual.** A new Management API section documents authentication, limits, errors, every endpoint with its parameters and permission, every setting key with its accepted values (generated from the code), rule fields, and copy-paste examples.
- **The management API accepts your app's own API tokens first.** A Bearer token from Sanctum, Passport or JWT is tried before the LaraFire token, so an admin can use the token they already have; the LaraFire token is the fallback for scripts. The account needs the same Firewall permission as the matching admin page, Sanctum tokens need the `larafire` (or `*`) ability, and host tokens only work once firewall access is limited by Firewall permissions or `FIREWALL_ADMINS`. `FIREWALL_API_GUARDS` chooses the guards (`auto`, `none` or names). Calls are audited under the account's name.
- **GUI mode and CLI mode.** LaraFire can be managed from the admin pages (GUI mode, the default experience), from the terminal (CLI mode), or both, which is the default.
  - `php artisan larafire:install` installs both; `--gui` installs GUI mode only and `--cli` CLI mode only.
  - `php artisan larafire:mode gui|cli|both` switches mode; `--enable` / `--disable` turn one mode on or off. `php artisan larafire:mode:status` shows which are on (`--json`).
  - With GUI mode off, admin pages show a notice with the command that turns them back on, and the menu and corner button are hidden. With CLI mode off, management commands stop with a message; mode, install, update and help always work, and scheduled tasks keep running.
  - At least one mode always stays on, and each change is written to the audit log. `FIREWALL_GUI` / `FIREWALL_CLI` set the defaults.
- **More of the admin from the terminal.**
  - `larafire:settings`: show every setting, or `get` / `set` one (firewall switch, profile, fail mode, channels, rules, country and VPN blocking, email and reports, interface, trusted proxies).
  - `larafire:logs`: list attack logs with filters, show one, set its status, export to CSV, delete or clear.
  - `larafire:iplist` lists blocked and whitelisted IPs; `larafire:ipunallow` removes an IP from the whitelist.
  - `larafire:report`: send the report, save it as HTML or PDF, or choose the email style.
- **Five email report styles.** Settings → **Email report style** lets you pick how report emails look, both scheduled and sent now. Each card has a **Preview** that opens the style with your current data.
  - **Default report**: the report you have today, unchanged.
  - **Executive report**: a briefing for management, with the risk level, four headline numbers, an attack trend chart, top rules and a plain-language summary.
  - **Incident report**: what needs attention, with the threat level, each recent high-severity attack, attacking IPs and whether they are blocked yet, and recommended next steps.
  - **Detailed (technical) report**: every number, with request totals, severity, rule triggers with their IDs, channels, IPs with first and last seen, the most targeted URLs, a daily breakdown and the recent log.
  - **PDF summary report**: a short email with a print-ready, branded PDF attached, with an attacks-by-day chart and page numbers.

  The PDF attachment, when the delivery format includes one, uses the same style. `FIREWALL_REPORT_STYLE` sets the default.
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
- **Custom rules with your own conditions.** Rules → Add rule → **Custom rules**: match on IP or range, country, path, URL, query, method, host, user agent, referrer, a header, parameter or cookie, route name, channel or signed-in state, with equals, contains, starts / ends with, wildcard, regex, lists and their negations (all or any condition). Actions: **Allow** (skip every check, some checks, or only some inputs), **Block**, **Log only**, **Browser check**, **CAPTCHA**, **Rate limit** and **Temporary ban**. Each rule has a priority, severity, notes, Monitor only, and can start and expire at set times.
- **Rule management.** The Rules page shows how often each rule matched, turns a whole group or every rule on or off at once, and **exports and imports** rules as JSON (also `php artisan larafire:rules`). Every rule keeps a **version history** you can restore from.
- **Incidents.** Attack log entries can be marked **Investigating**, **Resolved** or **False positive**, with a note, one by one or for a selection. Filter the logs by status, country, dates and rule, and **export to CSV**. Marking a false positive can add the exception for you, for that path, parameter or IP, so the same check stops refusing it. Each entry shows the recent activity of its IP.
- **Log retention.** Settings → Reliability & retention deletes attack logs older than the days you choose, every night (`php artisan larafire:prune`). Entries you are investigating are kept.
- **Alerts in Slack, Microsoft Teams, Telegram and any webhook**, next to email. Choose the events (attacks from a level, IP bans, check failures, lockdown), how often the same alert may repeat and the most alerts per hour. Webhooks can be signed with a secret. **Send test alert** tries every channel.
- **Emergency lockdown.** One button on the dashboard (or `php artisan larafire:lockdown on`) makes every check block, ignores Monitor only and applies the Advanced profile, for a set time or until you end it, optionally with the browser check for every visitor.
- **Fail open or fail closed.** Choose what happens when a check itself fails (database or cache unreachable): let requests through and log the error, or refuse them with 503.
- **Audit log** (Firewall → Audit log): every change to rules, settings, IP lists, incidents, lockdown, backups and API tokens, by whom, when and from where, with the values before and after. Entries are chained and signed, so **Verify integrity** (or `php artisan larafire:audit --verify`) shows whether someone edited the table in the database.
- **Backup and restore** of settings, rules and IP lists in one JSON file, in Settings or with `php artisan larafire:backup`.
- **Management REST API** for scripts and other systems: status, logs, block and unblock IPs, lockdown, list and toggle rules. Create the token in Settings → Management API.
- **Dashboard**: requests allowed and blocked today, open incidents, the average time the WAF adds to a request, check failures and the most effective rules.
- **For developers**: `->withoutFirewall()` and `->withoutFirewallInputs()` on routes, and a new `IpBanned` event.
- Three new permissions: **Manage Firewall Incidents**, **View Firewall Audit Log** and **Use Firewall Lockdown**. Run `php artisan migrate` after updating.
- **OWASP Core Rule Set.** Rules → **Core Rule Set** downloads the newest CRS release from GitHub (or takes the uploaded rule files or a release .zip / .tar.gz) and turns its request rules into custom rules: about 210 rules covering SQL injection, XSS, remote command execution, PHP and Java attacks, file access, scanners and protocol abuse. Choose the paranoia level (1–4) and what a match does: add to an **anomaly score** and block at the threshold, as CRS does (default), only log, or block on any match. Imported rules run after your own, so an Allow rule still makes an exception, and **Mark as false positive** on a CRS block skips only the rules that fired. Also `php artisan larafire:crs`.
- **Automatic rule updates.** New CRS releases can install themselves, and a **rule feed** (a URL serving a LaraFire rules export, optionally signed) keeps the rules of several sites in step. Runs daily or weekly with the scheduler (`php artisan larafire:rules update`): new rules are added, changed ones updated, dropped ones turned off, and rules you turned off stay off.
- **New rule conditions and actions.** Custom rules can check every parameter, header or cookie at once, their names, the request body, uploaded file names and the raw URI, after decoding steps (URL and HTML decoding, comment removal, command-line and path normalisation …). The new **Add to anomaly score** action adds points instead of blocking at once. An Allow rule can skip single rules.
- **Multi-tenant apps.** With `FIREWALL_TENANCY=true` (and stancl/tenancy, Spatie multitenancy, the host, a header or your own resolver), each tenant gets the shared rules and IP lists plus its own, sees only its own logs and audit entries, and its admins change only its own rules and IPs. The central admin sees everything and keeps the shared settings. Bans are shared, or per tenant with `FIREWALL_TENANT_ISOLATE_BANS=true`. Run `php artisan migrate`.
- **Trusted proxies setting.** Settings → Reliability → **Trusted proxies** (or `FIREWALL_TRUSTED_PROXIES`): Cloudflare, a list of proxy IPs and ranges with the header that carries the visitor IP, everyone, or the app's own setting. The page shows the IP LaraFire sees for your own request and warns when an untrusted proxy makes every visitor look the same, which would let one auto-block lock everyone out.
- **Alerts go through the queue.** Slack, Teams, Telegram and webhook alerts are sent by a queued job when the app has a queue worker (retried up to four times if a channel is down), so a slow channel never holds up a request. Settings → Alert channels → **Send alerts** can force the queue or sending right after the response. `FIREWALL_ALERT_DELIVERY`, `FIREWALL_ALERT_QUEUE_CONNECTION`, `FIREWALL_ALERT_QUEUE`.

- **The manual covers the new features**: Monitor mode, every check on the Protection page, IP ranges, attack campaigns, how emails are sent, the save progress window, rebuilding the starter-kit sidebar, update troubleshooting, custom rules, incidents, alert channels, lockdown, the audit log, backups, the REST API, the OWASP Core Rule Set, rule updates, multi-tenant apps, trusted proxies, queued alerts, and the new commands and environment variables. In all 20 languages.

### Changed
- **Attack emails no longer arrive for every blocked request.** They now follow the alert level, the repeat interval and the hourly limit set under Alert channels.
- **Alerts no longer wait until the response is sent when the app has a queue.** Before, every alert was sent after the response, in the same PHP process; with a queue worker they now go through the queue (see Send alerts).
- **The firewall menu is grouped into Monitoring, Security and Administration**, with a badge on Attack logs counting the attacks of the last 24 hours. LaraFire's own sidebar, the host submenu, the Foundation sidebar, the shortcut button and the Inertia `larafire` prop list the pages in the same order; each item now also carries its `group`. The Foundation sidebar now includes the Audit log.
- **Confirmations use LaraFire's own dialog instead of the browser's.** Emergency lockdown, campaign blocks, turning every rule on or off, removing the Core Rule Set, restoring a backup and replacing the API token now ask in a styled dialog with a title, an icon and a clear button. Delete buttons use it too when the host app has no SweetAlert of its own.
- **New look for the dashboard's status cards.** Requests today, WAF check time, Open incidents and Emergency lockdown now have icons, a coloured top edge and status pills (Fast / Normal / Slow, All clear / Needs review, On / Off). The allowed and blocked split shows as a bar with counts. Lockdown has duration chips, a switch for the browser check and, while it is on, its end time and an End lockdown button.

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
