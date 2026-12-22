<?php

namespace Larafire\Support;

/**
 * One-line explanations of the rules on the Protection page, in English; the page passes them
 * through larafire_t().
 */
final class RuleDescriptions
{
    public static function for(string $rule): string
    {
        return match ($rule) {
            'rce' => 'Stops shell commands, code execution, template injection and Log4Shell in requests.',
            'traversal' => 'Stops ../ tricks that read files outside the web folder, also when encoded.',
            'xxe' => 'Stops XML bodies that declare external entities to read files or reach other servers.',
            'crlf' => 'Stops line breaks that add headers or split responses.',
            'deserialize' => 'Stops serialized PHP, Java and .NET objects that run code when unpacked.',
            'ssrf' => 'Stops fields that make your server fetch internal addresses or cloud metadata.',
            'upload' => 'Stops scripts disguised as uploads: double extensions, fake images, SVG with scripts, code in files.',
            'protocol' => 'Stops malformed requests: huge URLs or headers, request smuggling, odd methods.',
            'host' => 'Answers only requests for your own host names (stops host header attacks).',
            'csrf' => 'Refuses form posts from other websites, on top of Laravel’s CSRF token.',
            'heuristic' => 'Scores how much a value looks like an attack, to catch new tricks no pattern knows yet. Start with Monitor only.',
            'rate' => 'Limits requests per IP, with tighter limits for sign-in, password reset, codes and sign-up.',
            'stuffing' => 'Blocks an IP that tries many accounts, emails or phone numbers (credential stuffing and enumeration).',
            'automation' => 'Catches scripts, headless browsers, fake browsers and scrapers. Real search engines are verified and let through.',
            'challenge' => 'Shows a short browser check to risky visitors instead of blocking them. Turn it on to soften the bot checks.',
            'threat' => 'Blocks IPs and domains on public threat lists, updated every night.',
            'asn' => 'Blocks or allows whole networks, such as a hosting company that attacks you.',
            'reputation' => 'Adds points for every attack an IP makes; points fade over time and a high score bans the IP.',
            'behavior' => 'Blocks an IP that causes many “not found” pages, refused requests or errors, like a scanner does.',
            'headers' => 'Adds browser security headers to every response and removes headers that reveal the server.',
            default => '',
        };
    }

    /** Names of the rate-limit groups in the rate rule. */
    public static function route(string $name): string
    {
        return match ($name) {
            'login' => 'Sign-in',
            'password_reset' => 'Password reset',
            'otp' => 'Codes (OTP, two-factor)',
            'register' => 'Sign-up',
            'api' => 'API',
            default => ucfirst(str_replace('_', ' ', $name)),
        };
    }

    public static function option(string $value): string
    {
        return match ($value) {
            'pow' => 'Proof of work (built in, no account)',
            'turnstile' => 'Cloudflare Turnstile',
            'hcaptcha' => 'hCaptcha',
            'recaptcha' => 'Google reCAPTCHA v2',
            'SAMEORIGIN' => 'SAMEORIGIN (only your own pages)',
            'DENY' => 'DENY (no frames at all)',
            default => $value,
        };
    }
}
