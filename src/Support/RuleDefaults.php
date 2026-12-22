<?php

namespace Larafire\Support;

/**
 * Defaults for the detectors added after config/firewall.php was first published. An app that
 * published an older config file has no entry for them, so FirewallConfig merges these under
 * whatever the file and Settings say. Values in config/firewall.php or Settings always win.
 */
final class RuleDefaults
{
    /**
     * firewall.all order. Rules missing from an older published all_middleware list are added
     * in this order; rules an admin removed from the list stay out.
     *
     * @var list<string>
     */
    public const ORDER = [
        'ip', 'custom', 'threat', 'asn', 'country', 'vpn', 'reputation', 'protocol', 'host', 'rate',
        'agent', 'bot', 'automation', 'challenge', 'csrf', 'upload', 'lfi', 'traversal', 'php',
        'rce', 'referrer', 'rfi', 'ssrf', 'session', 'sqli', 'swear', 'url', 'xss', 'xxe',
        'crlf', 'deserialize', 'stuffing', 'heuristic',
    ];

    /**
     * Rules this class adds (not in configs published before them).
     *
     * @var list<string>
     */
    public const ADDED = [
        'threat', 'asn', 'reputation', 'protocol', 'host', 'rate', 'automation', 'challenge',
        'csrf', 'upload', 'traversal', 'rce', 'ssrf', 'xxe', 'crlf', 'deserialize', 'stuffing',
        'heuristic', 'behavior', 'headers', 'custom',
    ];

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'custom' => 'Custom rules (Your Own Conditions)',
            'rce' => 'RCE (Command / Code Execution)',
            'traversal' => 'Traversal (Directory / Path Traversal)',
            'xxe' => 'XXE (XML External Entity)',
            'ssrf' => 'SSRF (Server-Side Request Forgery)',
            'crlf' => 'CRLF (HTTP Header Injection)',
            'deserialize' => 'Deserialization (Serialized Object Attack)',
            'protocol' => 'Protocol (HTTP Protocol Anomaly)',
            'host' => 'Host (Host Header Validation)',
            'upload' => 'Upload (Malicious File Upload)',
            'csrf' => 'Cross-origin (CSRF / CORS)',
            'rate' => 'Rate (Rate Limiting)',
            'stuffing' => 'Stuffing (Credential Stuffing / Enumeration)',
            'automation' => 'Automation (Scraper / Headless / Script)',
            'challenge' => 'Challenge (Browser Verification)',
            'asn' => 'ASN (Network Operator Filter)',
            'threat' => 'Threat feed (Known Malicious IP)',
            'reputation' => 'Reputation (Risk Score)',
            'behavior' => 'Behavior (Abnormal Behaviour)',
            'heuristic' => 'Heuristic (Suspicious Payload)',
            'multistage' => 'Multi-stage (Attack Sequence)',
            'headers' => 'Security headers',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function for(string $rule): array
    {
        return self::all()[$rule] ?? [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        static $all = null;

        return $all ??= self::build();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function build(): array
    {
        $ban = static fn (int $attempts, int $window, int $period): array => ['attempts' => $attempts, 'frequency' => $window, 'period' => $period];

        return [
            // The admin's own rules (Rules page, group Custom). Off-by-default auto-block: a Block
            // rule already refuses; use the Temporary ban action to ban.
            'custom' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['*'],
                'auto_block' => $ban(0, 300, 1800),
            ],
            'rce' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['*'],
                'patterns' => [
                    // A shell separator followed by a command: "; cat /etc/passwd", "| id", "$(whoami)".
                    // Backticks are left out: Markdown wraps commands in them (`ls -la`).
                    '/(?:;|&&|\|\||\||\$\()\s*(?:\/(?:usr\/)?(?:local\/)?s?bin\/)?(?:cat|ls|id|whoami|uname|pwd|wget|curl|nc|ncat|netcat|bash|sh|zsh|ksh|python[23]?|perl|ruby|php|powershell|cmd|ping|nslookup|dig|chmod|chown|rm|base64|sleep|telnet|tftp|socat|ifconfig|ipconfig|net\s+user|systeminfo)(?:\s|$|[;&|<>`)\'"])/i',
                    '/\$\{IFS\}|\$IFS\b|\$\{PATH:0:1\}/',
                    '/\b(?:system|exec|shell_exec|passthru|popen|proc_open|pcntl_exec|create_function)\s*\(/i',
                    '/\b(?:Runtime\.getRuntime\(\)\.exec|java\.lang\.ProcessBuilder|os\.system|os\.popen|subprocess\.(?:call|run|Popen|check_output)|child_process|__import__\s*\(\s*[\'"]os)/i',
                    '/\/(?:usr\/)?bin\/(?:ba|z|k|da|c)?sh\b/i',
                    '/\bcmd(?:\.exe)?\s+\/[ck]\s/i',
                    '/\bpowershell(?:\.exe)?\s+-(?:e|enc|encodedcommand|c|command|nop|noprofile|w|windowstyle)\b/i',
                    // Log4Shell and friends.
                    '/\$\{\s*(?:jndi|\$\{[^}]*\}|lower|upper|env|sys|java|base64|main|date|ctx)\s*:/i',
                    // Template injection probes and payloads.
                    '/\{\{[^}]{0,80}(?:__class__|__globals__|__builtins__|__subclasses__|__import__|request\.application|config\.items|self\._TemplateReference)[^}]{0,80}\}\}/i',
                    '/(?:\{\{|\$\{|<%=|#\{)\s*\d{1,4}\s*\*\s*\d{1,4}\s*(?:\}\}|\}|%>)/',
                    // Shellshock.
                    '/\(\)\s*\{\s*[^}]*;\s*\}\s*;/',
                ],
                'auto_block' => $ban(3, 300, 1800),
            ],
            'traversal' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['*'],
                'patterns' => [
                    '/(?:\.\.[\/\\\\]){2,}/',
                    '/(?:^|[\/\\\\=:\'"])\.\.[\/\\\\](?:etc|proc|windows|winnt|boot|var|usr|root|home|tmp|\.env|\.git|\.ssh|config|storage|vendor|bootstrap|app)\b/i',
                    '/%(?:25)*2e%(?:25)*2e(?:%(?:25)*2f|%(?:25)*5c|\/|\\\\)/i',
                    '/%c0%ae|%c0%af|%c1%9c|%e0%80%ae|%c1%1c/i',
                    '/%00|\x00/',
                    '/\b[a-z]:\\\\+(?:windows|winnt|boot\.ini|inetpub)\b/i',
                    '/(?:^|[\/\\\\])\.(?:env|git\/config|htpasswd|ssh\/id_rsa)\b/i',
                ],
                'auto_block' => $ban(3, 300, 1800),
            ],
            'xxe' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['POST', 'PUT', 'PATCH'],
                'patterns' => [
                    '/<!ENTITY\s+%?\s*[\w.:-]+\s+(?:SYSTEM|PUBLIC)\b/i',
                    '/<!ENTITY\s+%\s*[\w.:-]+/i',
                    '/<!DOCTYPE\s+[\w:.-]+\s*(?:SYSTEM|PUBLIC)\s+["\'](?:file|https?|ftp|php|expect|gopher|jar|netdoc|data):/i',
                    '/<!DOCTYPE[^>]*\[\s*<!ENTITY/is',
                    '/<xi:include\b[^>]*href\s*=/i',
                ],
                'auto_block' => $ban(2, 600, 3600),
            ],
            'ssrf' => [
                'enabled' => false,
                'mode' => 'block',
                'methods' => ['*'],
                'block_private' => true,
                'blocked_schemes' => ['file', 'gopher', 'dict', 'ldap', 'ldaps', 'tftp', 'jar', 'netdoc', 'php', 'expect', 'phar', 'smb', 'sftp'],
                'blocked_hosts' => ['metadata.google.internal', 'metadata.azure.com', 'metadata', '*.internal', '*.localhost', 'localhost', '*.local', 'instance-data', '*.nip.io', '*.xip.io', '*.sslip.io', 'localtest.me', '*.localtest.me', 'lvh.me', '*.lvh.me'],
                'allow_hosts' => [],
                'auto_block' => $ban(3, 300, 1800),
            ],
            'crlf' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['*'],
                // Checked on the URL, query string, cookies and header values.
                'patterns' => [
                    '/(?:%0d|%0a|\r|\n)+\s*(?:set-cookie|location|refresh|content-(?:type|length|disposition)|access-control-[\w-]+|x-[\w-]+|link)\s*:/i',
                    '/(?:%0d|%0a)+\s*http\/\d(?:\.\d)?\s+\d{3}/i',
                ],
                // Form fields legitimately hold line breaks: only these header names count there.
                'input_patterns' => [
                    '/(?:\r|\n|%0d|%0a)\s*(?:set-cookie|content-length|access-control-allow-[\w-]+)\s*:/i',
                    '/(?:\r|\n|%0d|%0a)\s*http\/\d(?:\.\d)?\s+\d{3}\b/i',
                ],
                'auto_block' => $ban(3, 300, 1800),
            ],
            'deserialize' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['*'],
                'patterns' => [
                    '/(?:^|[;{}"\'\s=&|])[OC]:\+?\d+:"[A-Za-z_\\\\][\w\\\\]*":\d+:\{/',
                    '/__PHP_Incomplete_Class/',
                    '/\bphar:\/\//i',
                    '/\brO0AB[A-Za-z0-9+\/=]{8,}/',
                    '/\xac\xed\x00\x05|\baced0005[0-9a-f]{8,}/i',
                    '/\bAAEAAAD\/{4,}[A-Za-z0-9+\/=]{8,}/',
                    '/"\$type"\s*:\s*"[^"]*(?:ObjectDataProvider|System\.Diagnostics\.Process|WindowsIdentity|PSObject|TypeConfuseDelegate)/i',
                    '/\bc(?:os|posix|subprocess|builtins|__builtin__)\s*\n\s*(?:system|popen|exec|getoutput)\b/',
                    '/!!python\/(?:object|apply|name|module)\b/i',
                    '/!ruby\/(?:object|hash|struct):/i',
                    '/_\$\$ND_FUNC\$\$_/',
                ],
                'auto_block' => $ban(2, 600, 3600),
            ],
            'protocol' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['*'],
                'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
                'max_uri_length' => 4096,
                'max_header_count' => 100,
                'max_header_length' => 8192,
                'max_params' => 1000,
                // Largest request body in KB; 0 = no limit (PHP's post_max_size still applies).
                'max_body_kb' => 0,
                // Body content types accepted for POST/PUT/PATCH; empty = any.
                'allowed_content_types' => [],
                'auto_block' => $ban(10, 300, 900),
            ],
            'host' => [
                'enabled' => false,
                'mode' => 'block',
                'methods' => ['*'],
                // Besides the host of APP_URL. Wildcards allowed: *.example.com
                'allowed_hosts' => [],
                'block_ip_hosts' => false,
                'auto_block' => $ban(10, 300, 900),
            ],
            'upload' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['POST', 'PUT', 'PATCH'],
                'blocked_extensions' => [
                    'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phtml', 'phar', 'phps', 'pgif',
                    'shtml', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'bat', 'cmd', 'ps1', 'vbs', 'exe', 'com',
                    'scr', 'msi', 'dll', 'jsp', 'jspx', 'asp', 'aspx', 'ashx', 'asmx', 'cer', 'htaccess', 'htpasswd',
                ],
                'blocked_names' => ['.htaccess', '.user.ini', 'web.config', '.env'],
                // Only these extensions; empty = any not blocked above.
                'allowed_extensions' => [],
                'check_mime' => true,
                'scan_content' => true,
                'block_svg_scripts' => true,
                // Largest file in KB; 0 = no limit.
                'max_file_kb' => 0,
                'auto_block' => $ban(2, 600, 3600),
            ],
            'csrf' => [
                'enabled' => false,
                'mode' => 'block',
                'methods' => ['POST', 'PUT', 'PATCH', 'DELETE'],
                // Other sites allowed to post forms here (payment gateways, SSO): https://pay.example.com
                'trusted_origins' => [],
                // Origins allowed to call the API from a browser; empty = not enforced.
                'api_origins' => [],
                'auto_block' => $ban(10, 600, 900),
            ],
            'rate' => [
                'enabled' => false,
                'mode' => 'block',
                'methods' => ['*'],
                'global' => ['limit' => 600, 'window' => 60],
                'routes' => [
                    ['name' => 'login', 'paths' => ['login', '*/login', 'auth/login', 'api/login', 'api/*/login'], 'methods' => ['POST'], 'limit' => 10, 'window' => 60],
                    ['name' => 'password_reset', 'paths' => ['forgot-password', 'reset-password', 'password/email', 'password/reset', '*/forgot-password', 'api/*/password/*'], 'methods' => ['POST'], 'limit' => 5, 'window' => 300],
                    ['name' => 'otp', 'paths' => ['*otp*', 'two-factor-challenge', 'two-factor*', '*verify-code*', 'email/verification-notification', '*/2fa*'], 'methods' => ['POST'], 'limit' => 5, 'window' => 300],
                    ['name' => 'register', 'paths' => ['register', '*/register', 'api/register'], 'methods' => ['POST'], 'limit' => 5, 'window' => 600],
                    ['name' => 'api', 'paths' => ['api/*'], 'methods' => ['*'], 'limit' => 120, 'window' => 60],
                ],
                // Times a limit is exceeded before the IP is banned.
                'auto_block' => $ban(5, 1800, 3600),
            ],
            'stuffing' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['POST'],
                // Different accounts one IP may fail to sign in to within the window.
                'max_accounts' => 5,
                'window' => 600,
                // Different emails / phone numbers one IP may ask a reset, OTP or sign-up for.
                'max_identifiers' => 5,
                'identifier_paths' => ['forgot-password', 'password/email', 'reset-password', '*otp*', 'register', '*/register', 'two-factor*'],
                'auto_block' => $ban(1, 600, 3600),
            ],
            'automation' => [
                'enabled' => false,
                'mode' => 'block',
                'methods' => ['GET', 'HEAD'],
                'tools' => ['python-requests', 'python-urllib', 'python-httpx', 'aiohttp', 'Go-http-client', 'curl/', 'Wget', 'libwww-perl', 'Scrapy', 'node-fetch', 'axios/', 'Java/', 'Apache-HttpClient', 'okhttp', 'PostmanRuntime', 'httpie', 'Mechanize', 'Nikto', 'sqlmap', 'nmap', 'masscan', 'zgrab', 'Nuclei', 'WPScan', 'dirbuster', 'gobuster', 'ffuf'],
                'headless' => ['HeadlessChrome', 'PhantomJS', 'SlimerJS', 'Puppeteer', 'Playwright', 'Selenium', 'webdriver', 'Nightmare', 'Splash'],
                // A browser user agent without the headers every browser sends.
                'check_browser_headers' => true,
                // Different pages one IP may open per minute before it counts as scraping; 0 = off.
                'pages_per_minute' => 120,
                'auto_block' => $ban(5, 600, 1800),
            ],
            'challenge' => [
                'enabled' => false,
                'methods' => ['GET', 'HEAD'],
                // pow (built-in JavaScript proof of work) | turnstile | hcaptcha | recaptcha
                'provider' => 'pow',
                'site_key' => '',
                'secret_key' => '',
                // Leading zero hex digits the proof of work needs (4 ≈ 65k hashes, under a second).
                'difficulty' => 4,
                'valid_hours' => 12,
                // Risk score that sends a visitor to the check (see reputation).
                'score' => 40,
                // Pages that always ask for the check, e.g. register, contact.
                'paths' => [],
                // Under attack: every visitor gets the check once.
                'everyone' => false,
            ],
            'asn' => [
                'enabled' => false,
                'mode' => 'block',
                'methods' => ['*'],
                // AS numbers: AS14061 or 14061.
                'block' => [],
                // When set, only these networks may connect.
                'allow' => [],
                'auto_block' => $ban(1, 60, 86400),
            ],
            'threat' => [
                'enabled' => false,
                'mode' => 'block',
                'methods' => ['*'],
                'feeds' => [
                    ['key' => 'firehol_level1', 'name' => 'FireHOL Level 1', 'url' => 'https://iplists.firehol.org/files/firehol_level1.netset', 'type' => 'ip', 'enabled' => true],
                    ['key' => 'spamhaus_drop', 'name' => 'Spamhaus DROP', 'url' => 'https://www.spamhaus.org/drop/drop.txt', 'type' => 'ip', 'enabled' => true],
                    ['key' => 'blocklist_de', 'name' => 'blocklist.de (all attacks)', 'url' => 'https://lists.blocklist.de/lists/all.txt', 'type' => 'ip', 'enabled' => false],
                    ['key' => 'tor_exits', 'name' => 'Tor exit nodes', 'url' => 'https://check.torproject.org/torbulkexitlist', 'type' => 'tor', 'enabled' => true],
                    ['key' => 'urlhaus_domains', 'name' => 'URLhaus malware domains', 'url' => 'https://urlhaus.abuse.ch/downloads/hostfile/', 'type' => 'domain', 'enabled' => false],
                ],
                'block_ips' => true,
                // Tor exit nodes (from the Tor feed above).
                'block_tor' => false,
                // Requests that link to a domain on a domain feed (Referer and URL fields).
                'block_domains' => true,
                'auto_block' => $ban(1, 60, 86400),
            ],
            'reputation' => [
                'enabled' => true,
                'mode' => 'block',
                'methods' => ['*'],
                // Score at which the IP is banned; points fade by half every half_life seconds.
                'block_score' => 100,
                'half_life' => 3600,
                'ban_seconds' => 3600,
                'weights' => ['high' => 30, 'medium' => 15, 'low' => 5, 'monitor' => 3],
                // Points a request carries for where it comes from (used by the browser check).
                'factors' => ['tor' => 30, 'vpn' => 15, 'proxy' => 15, 'hosting' => 10, 'threat_feed' => 50, 'fake_bot' => 50, 'automation' => 25],
                // Different attack stages (scan, inject, abuse access, upload) from one IP that make a multi-stage attack.
                'multistage' => ['stages' => 3, 'window' => 3600],
            ],
            'behavior' => [
                'enabled' => false,
                'mode' => 'block',
                'not_found' => ['limit' => 40, 'window' => 300],
                'forbidden' => ['limit' => 30, 'window' => 300],
                'errors' => ['limit' => 20, 'window' => 300],
                // Requests slower than this many seconds, repeatedly, look like resource exhaustion.
                'slow' => ['seconds' => 10, 'limit' => 5, 'window' => 600],
                'auto_block' => $ban(1, 600, 1800),
            ],
            'heuristic' => [
                'enabled' => false,
                // monitor: only log, so you can see what it would block before turning blocking on.
                'mode' => 'monitor',
                'methods' => ['*'],
                'min_length' => 12,
                // 0–1: how suspicious a value must look.
                'threshold' => 0.7,
                'auto_block' => $ban(5, 600, 1800),
            ],
            'headers' => [
                'enabled' => true,
                'hsts' => ['enabled' => true, 'max_age' => 31536000, 'include_subdomains' => true, 'preload' => false],
                'nosniff' => true,
                'frame_options' => 'SAMEORIGIN',
                'referrer_policy' => 'strict-origin-when-cross-origin',
                'permissions_policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
                'cross_origin_opener_policy' => 'same-origin',
                // Content-Security-Policy; empty = not sent (a wrong policy breaks pages, so set it yourself).
                'csp' => '',
                'csp_report_only' => false,
                'remove' => ['X-Powered-By', 'Server'],
                'cors' => ['enabled' => false, 'origins' => [], 'methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], 'headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'X-CSRF-TOKEN'], 'credentials' => false, 'max_age' => 600],
            ],
        ];
    }
}
