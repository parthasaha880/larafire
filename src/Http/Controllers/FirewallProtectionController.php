<?php

namespace Larafire\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use Larafire\Models\FirewallIp;
use Larafire\Models\FirewallIpHistory;
use Larafire\Models\FirewallSetting;
use Larafire\Services\CampaignAnalyzer;
use Larafire\Services\FirewallConfig;
use Larafire\Services\FirewallService;
use Larafire\Services\ReputationService;
use Larafire\Services\ThreatFeeds;
use Larafire\Support\FirewallAccess;
use Larafire\Support\ProtectionProfiles;

/**
 * Settings → Protection: options of the request checks, rate limits, bot checks, threat feeds,
 * reputation and security headers. Patterns stay in config/firewall.php.
 */
class FirewallProtectionController extends Controller
{
    /**
     * Sections → rules → editable fields (setting path => [type, label, help]).
     * Types: bool, int, float, list (comma or one per line), text, secret, select:a|b|c,
     * routes (rate-limit table), feeds (threat feed switches).
     *
     * @return array<string, array{title: string, icon: string, rules: array<string, array<string, array{0: string, 1: string, 2?: string}>>}>
     */
    public static function schema(): array
    {
        return [
            'requests' => [
                'title' => 'Request checks',
                'icon' => 'ph-bug-beetle',
                'rules' => [
                    'rce' => [],
                    'traversal' => [],
                    'xxe' => [],
                    'crlf' => [],
                    'deserialize' => [],
                    'ssrf' => [
                        'block_private' => ['bool', 'Block internal and private addresses'],
                        'allow_hosts' => ['list', 'Hosts users may link to anyway', 'Your own host is always allowed. Wildcards allowed: *.example.com'],
                    ],
                    'upload' => [
                        'allowed_extensions' => ['list', 'Allowed file types only', 'Empty: any type that is not blocked. Example: jpg, png, pdf'],
                        'max_file_kb' => ['int', 'Largest file (KB)', '0 = no limit'],
                        'check_mime' => ['bool', 'Check that images are real images'],
                        'scan_content' => ['bool', 'Look for code inside uploaded files'],
                        'block_svg_scripts' => ['bool', 'Block SVG images with scripts'],
                    ],
                    'protocol' => [
                        'max_uri_length' => ['int', 'Longest URL (characters)'],
                        'max_header_count' => ['int', 'Most request headers'],
                        'max_params' => ['int', 'Most request fields'],
                        'max_body_kb' => ['int', 'Largest request body (KB)', '0 = no limit'],
                        'allowed_methods' => ['list', 'Allowed HTTP methods'],
                    ],
                    'host' => [
                        'allowed_hosts' => ['list', 'Other allowed host names', 'Besides the host of APP_URL. Wildcards allowed: *.example.com'],
                        'block_ip_hosts' => ['bool', 'Block requests addressed to a bare IP'],
                    ],
                    'csrf' => [
                        'trusted_origins' => ['list', 'Other sites allowed to post here', 'Payment gateways or single sign-on, e.g. https://pay.example.com'],
                        'api_origins' => ['list', 'Browser origins allowed to call the API', 'Empty: not checked.'],
                    ],
                    'heuristic' => [
                        'threshold' => ['float', 'How suspicious a value must look (0–1)', 'Higher is stricter about what counts. 0.7 is a good start.'],
                        'min_length' => ['int', 'Shortest value checked'],
                    ],
                ],
            ],
            'rate' => [
                'title' => 'Rate limits and account abuse',
                'icon' => 'ph-gauge',
                'rules' => [
                    'rate' => [
                        'global.limit' => ['int', 'Requests per IP (all pages)', '0 = no overall limit'],
                        'global.window' => ['int', 'Per this many seconds'],
                        'routes' => ['routes', 'Limits for sensitive pages'],
                    ],
                    'stuffing' => [
                        'max_accounts' => ['int', 'Different accounts one IP may fail to sign in to'],
                        'max_identifiers' => ['int', 'Different emails or phone numbers one IP may ask a code or reset for'],
                        'window' => ['int', 'Within this many seconds'],
                    ],
                ],
            ],
            'bots' => [
                'title' => 'Bots and browser check',
                'icon' => 'ph-robot',
                'rules' => [
                    'automation' => [
                        'check_browser_headers' => ['bool', 'Catch fake browsers that miss browser headers'],
                        'pages_per_minute' => ['int', 'Different pages one IP may open per minute', '0 = no scraping check'],
                    ],
                    'challenge' => [
                        'provider' => ['select:pow|turnstile|hcaptcha|recaptcha', 'Check type', 'Proof of work runs in the browser and needs no account. The others need keys from the provider.'],
                        'site_key' => ['text', 'Site key'],
                        'secret_key' => ['secret', 'Secret key'],
                        'difficulty' => ['int', 'Proof-of-work difficulty (3–6)', '4 takes under a second on a phone.'],
                        'valid_hours' => ['int', 'Hours a passed check lasts'],
                        'score' => ['int', 'Risk score that asks for the check'],
                        'paths' => ['list', 'Pages that always ask for the check', 'Example: register, contact'],
                        'everyone' => ['bool', 'Under attack: check every visitor once'],
                    ],
                ],
            ],
            'network' => [
                'title' => 'Threat intelligence and reputation',
                'icon' => 'ph-globe-hemisphere-west',
                'rules' => [
                    'threat' => [
                        'feeds' => ['feeds', 'Feeds'],
                        'block_ips' => ['bool', 'Block IPs on the IP feeds'],
                        'block_tor' => ['bool', 'Block Tor exit nodes'],
                        'block_domains' => ['bool', 'Block links to domains on the domain feeds'],
                    ],
                    'asn' => [
                        'block' => ['list', 'Blocked networks (AS numbers)', 'Example: AS14061, 16276'],
                        'allow' => ['list', 'Only these networks', 'Empty: every network not blocked.'],
                    ],
                    'reputation' => [
                        'block_score' => ['int', 'Score that bans an IP'],
                        'half_life' => ['int', 'Seconds until a score halves'],
                        'ban_seconds' => ['int', 'Ban length (seconds)'],
                        'multistage.stages' => ['int', 'Attack stages that make a multi-stage attack'],
                    ],
                    'behavior' => [
                        'not_found.limit' => ['int', '“Not found” pages per IP'],
                        'forbidden.limit' => ['int', 'Refused requests (401/403) per IP'],
                        'errors.limit' => ['int', 'Server errors per IP'],
                        'not_found.window' => ['int', 'Within this many seconds'],
                    ],
                ],
            ],
            'headers' => [
                'title' => 'Security headers',
                'icon' => 'ph-file-lock',
                'rules' => [
                    'headers' => [
                        'hsts.enabled' => ['bool', 'Strict-Transport-Security (HTTPS only)'],
                        'hsts.include_subdomains' => ['bool', 'Include subdomains in HSTS'],
                        'nosniff' => ['bool', 'X-Content-Type-Options: nosniff'],
                        'frame_options' => ['select:SAMEORIGIN|DENY|', 'X-Frame-Options', 'Empty lets other sites embed your pages.'],
                        'referrer_policy' => ['text', 'Referrer-Policy'],
                        'permissions_policy' => ['text', 'Permissions-Policy'],
                        'cross_origin_opener_policy' => ['text', 'Cross-Origin-Opener-Policy'],
                        'csp' => ['text', 'Content-Security-Policy', 'Empty: not sent. Test a policy in report-only mode first.'],
                        'csp_report_only' => ['bool', 'Send the policy as report-only'],
                        'remove' => ['list', 'Headers to remove'],
                        'cors.enabled' => ['bool', 'Answer cross-origin (CORS) requests'],
                        'cors.origins' => ['list', 'CORS allowed origins', 'Wildcards allowed: https://*.example.com'],
                        'cors.credentials' => ['bool', 'CORS: allow cookies'],
                    ],
                ],
            ],
        ];
    }

    public function index(FirewallConfig $config, ThreatFeeds $feeds, ReputationService $reputation, CampaignAnalyzer $campaigns): View
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $profile = $config->profile();
        $rules = [];

        foreach (self::schema() as $section) {
            foreach (array_keys($section['rules']) as $rule) {
                $rules[$rule] = $config->middleware($rule);
            }
        }

        return view('firewall::protection', [
            'schema' => self::schema(),
            'rules' => $rules,
            'ruleLabels' => $config->ruleLabels(),
            'profile' => $profile,
            'profileLabel' => ProtectionProfiles::get($profile)['label'] ?? '',
            'isPreset' => ProtectionProfiles::isPreset($profile),
            'managedRules' => ProtectionProfiles::MANAGED_RULES,
            'ownAutoBlock' => ProtectionProfiles::OWN_AUTO_BLOCK,
            'headersMinimal' => in_array($profile, [ProtectionProfiles::BASIC, ProtectionProfiles::CUSTOM], true)
                && ! is_array(FirewallSetting::getValue('middleware.headers')),
            'feedStatus' => $feeds->status(),
            'feedsUpdated' => $feeds->lastUpdated(),
            'feedsNeeded' => $feeds->needed(),
            'riskyIps' => $reputation->top(10),
            'campaigns' => $campaigns->recent(24, 3, 10),
        ]);
    }

    public function update(Request $request, FirewallConfig $config): RedirectResponse
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $rule = (string) $request->input('rule');
        $fields = null;

        foreach (self::schema() as $section) {
            $fields = $section['rules'][$rule] ?? $fields;
        }

        abort_if($fields === null, 404);

        $current = $config->middleware($rule);
        $isPreset = ProtectionProfiles::isPreset($config->profile());
        $values = [];
        $errors = [];

        if (! ($isPreset && in_array($rule, ProtectionProfiles::MANAGED_RULES, true))) {
            $values['enabled'] = $request->boolean('enabled');
        }

        if (array_key_exists('mode', $current) && in_array($request->input('mode'), ['block', 'monitor'], true)) {
            $values['mode'] = (string) $request->input('mode');
        }

        foreach ($fields as $path => [$type, $label]) {
            $input = $request->input('f.'.str_replace('.', '__', $path));
            $value = $this->parse($type, $input, $current, $path, $request, $errors, larafire_t($label));

            if ($value !== null) {
                data_set($values, $path, $value);
            }
        }

        if (isset($current['auto_block']) && ! $this->presetOwnsAutoBlock($rule, $isPreset)) {
            foreach (['attempts' => [0, 10000], 'frequency' => [1, 604800], 'period' => [1, 31536000]] as $key => [$min, $max]) {
                $input = $request->input('auto_block.'.$key);

                if ($input !== null && $input !== '') {
                    if (! is_numeric($input) || (int) $input < $min || (int) $input > $max) {
                        $errors['auto_block.'.$key] = larafire_t('Enter a number from :min to :max.', ['min' => $min, 'max' => $max]);
                    } else {
                        $values['auto_block'][$key] = (int) $input;
                    }
                }
            }
        }

        if ($errors !== []) {
            return back()->withErrors($errors)->withInput()->with('lf_rule', $rule);
        }

        $saved = \Larafire\Models\FirewallSetting::getValue('middleware.'.$rule);
        FirewallSettingsController::saveRule($rule, $values);
        [$was, $now] = \Larafire\Models\FirewallAuditLog::diff(is_array($saved) ? $saved : [], (array) \Larafire\Models\FirewallSetting::getValue('middleware.'.$rule));
        if ($was !== [] || $now !== []) {
            \Larafire\Models\FirewallAuditLog::record('protection.updated', 'Protection changed: '.$config->ruleLabel($rule), 'settings', 'middleware.'.$rule, $was, $now);
        }

        if ($rule === 'threat' && ($values['enabled'] ?? false) && app(ThreatFeeds::class)->lastUpdated() === null) {
            return redirect()->to(route('admin.firewall.protection.index').'#rule-'.$rule)
                ->with('success', larafire_t(':rule saved. Download the feeds now with “Update feeds”, or wait for the nightly update.', ['rule' => $config->ruleLabel($rule)]));
        }

        return redirect()->to(route('admin.firewall.protection.index').'#rule-'.$rule)
            ->with('success', larafire_t(':rule saved.', ['rule' => $config->ruleLabel($rule)]));
    }

    public function updateFeeds(ThreatFeeds $feeds): RedirectResponse
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        @set_time_limit(300);
        $status = $feeds->update();
        $failed = array_filter($status, static fn (array $feed): bool => ! empty($feed['error']));
        $back = redirect()->to(route('admin.firewall.protection.index').'#rule-threat');

        if ($failed !== []) {
            return $back->with('error', larafire_t('Some feeds could not be downloaded: :feeds', [
                'feeds' => implode('; ', array_map(static fn (array $feed): string => $feed['name'].' ('.$feed['error'].')', $failed)),
            ]));
        }

        return $back->with('success', larafire_t('Threat feeds updated: :count entries.', [
            'count' => number_format(array_sum(array_column($status, 'entries'))),
        ]));
    }

    public function blockCampaign(Request $request, CampaignAnalyzer $campaigns, FirewallService $firewall): RedirectResponse
    {
        abort_unless(FirewallAccess::check(auth()->user(), 'Edit Firewall Settings'), 403);

        $data = $request->validate([
            'fingerprint' => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'],
            'hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ]);

        $hours = (int) ($data['hours'] ?? 24);
        $blocked = 0;

        foreach ($campaigns->ipsOf($data['fingerprint']) as $ip) {
            if ($firewall->isWhitelisted($ip)) {
                continue;
            }

            FirewallIpHistory::withSource(FirewallIpHistory::SOURCE_ADMIN, fn () => FirewallIp::query()->updateOrCreate(
                ['ip' => $ip, 'type' => FirewallIp::TYPE_BLACKLIST],
                [
                    'reason' => 'Attack campaign '.substr($data['fingerprint'], 0, 8),
                    'blocked_until' => now()->addHours($hours),
                    'is_manual' => true,
                    'created_by' => auth()->id(),
                ],
            ));
            $firewall->clearIpCache($ip);
            $blocked++;
        }

        \Larafire\Models\FirewallAuditLog::record('campaign.blocked', sprintf('Attack campaign %s: %d IPs blocked for %d hours', substr($data['fingerprint'], 0, 8), $blocked, $hours), 'campaign', substr($data['fingerprint'], 0, 40));

        return back()->with('success', larafire_t(':count IPs blocked for :hours hours.', ['count' => $blocked, 'hours' => $hours]));
    }

    private function presetOwnsAutoBlock(string $rule, bool $isPreset): bool
    {
        return $isPreset
            && in_array($rule, ProtectionProfiles::MANAGED_RULES, true)
            && ! in_array($rule, ProtectionProfiles::OWN_AUTO_BLOCK, true);
    }

    /**
     * One field from the form; null keeps what is saved.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, string>  $errors
     */
    private function parse(string $type, mixed $input, array $current, string $path, Request $request, array &$errors, string $label): mixed
    {
        $key = 'f.'.str_replace('.', '__', $path);

        if (str_starts_with($type, 'select:')) {
            $options = explode('|', substr($type, 7));

            return in_array((string) $input, $options, true) ? (string) $input : null;
        }

        switch ($type) {
            case 'bool':
                return $request->boolean($key);

            case 'int':
                if ($input === null || $input === '') {
                    return null;
                }
                if (! is_numeric($input) || (int) $input < 0 || (int) $input > 1000000000) {
                    $errors[$key] = larafire_t(':field: enter a whole number of 0 or more.', ['field' => $label]);

                    return null;
                }

                return (int) $input;

            case 'float':
                if ($input === null || $input === '') {
                    return null;
                }
                if (! is_numeric($input) || (float) $input < 0 || (float) $input > 1) {
                    $errors[$key] = larafire_t(':field: enter a number from 0 to 1.', ['field' => $label]);

                    return null;
                }

                return round((float) $input, 2);

            case 'list':
                return self::parseList((string) $input);

            case 'text':
                return mb_substr(trim(str_replace(["\r", "\n"], ' ', (string) $input)), 0, 4000);

            case 'secret':
                $input = trim((string) $input);

                return $input === '' ? null : 'enc:'.Crypt::encryptString($input);

            case 'routes':
                $routes = (array) data_get($current, $path, []);
                foreach ($routes as $i => $route) {
                    foreach (['limit', 'window'] as $part) {
                        $value = $request->input("routes.$i.$part");
                        if (is_numeric($value) && (int) $value >= 0 && (int) $value <= 1000000) {
                            $routes[$i][$part] = (int) $value;
                        }
                    }
                }

                return array_values($routes);

            case 'feeds':
                $feeds = (array) data_get($current, $path, []);
                foreach ($feeds as $i => $feed) {
                    $feeds[$i]['enabled'] = $request->boolean('feeds.'.($feed['key'] ?? $i));
                }

                return array_values($feeds);
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function parseList(string $raw): array
    {
        $items = preg_split('/[\s,;]+/', $raw) ?: [];

        return array_slice(array_values(array_unique(array_filter(array_map(
            static fn (string $item): string => mb_substr(trim($item), 0, 255),
            $items,
        ), static fn (string $item): bool => $item !== ''))), 0, 500);
    }
}
