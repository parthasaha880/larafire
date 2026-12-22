<?php

namespace Larafire\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Cookie;
use Throwable;

/**
 * Browser verification: a visitor the firewall finds suspicious gets a page that a real browser
 * passes on its own (a short JavaScript proof of work, and no automation flag) or with a CAPTCHA
 * (Cloudflare Turnstile, hCaptcha or reCAPTCHA). Passing sets a signed cookie bound to the
 * visitor's IP and browser, so they are not asked again for a few hours.
 */
final class ChallengeService
{
    public const COOKIE = 'larafire_clearance';

    public const PROVIDERS = ['pow', 'turnstile', 'hcaptcha', 'recaptcha'];

    private const CAPTCHA = [
        'turnstile' => ['script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js', 'class' => 'cf-turnstile', 'field' => 'cf-turnstile-response', 'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify'],
        'hcaptcha' => ['script' => 'https://js.hcaptcha.com/1/api.js', 'class' => 'h-captcha', 'field' => 'h-captcha-response', 'verify' => 'https://api.hcaptcha.com/siteverify'],
        'recaptcha' => ['script' => 'https://www.google.com/recaptcha/api.js', 'class' => 'g-recaptcha', 'field' => 'g-recaptcha-response', 'verify' => 'https://www.google.com/recaptcha/api/siteverify'],
    ];

    public function __construct(private readonly FirewallConfig $config) {}

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return $this->config->middleware('challenge');
    }

    /**
     * The CAPTCHA secret: Settings keep it encrypted ("enc:…"), config/firewall.php as plain text.
     */
    public function secretKey(): string
    {
        $secret = (string) ($this->settings()['secret_key'] ?? '');

        if (str_starts_with($secret, 'enc:')) {
            try {
                return \Illuminate\Support\Facades\Crypt::decryptString(substr($secret, 4));
            } catch (\Throwable) {
                return '';
            }
        }

        return $secret;
    }

    /**
     * The provider in use: a CAPTCHA only when its keys are set, else the proof of work.
     */
    public function provider(): string
    {
        $settings = $this->settings();
        $provider = (string) ($settings['provider'] ?? 'pow');

        if ($provider !== 'pow' && (empty($settings['site_key']) || empty($settings['secret_key']) || ! isset(self::CAPTCHA[$provider]))) {
            return 'pow';
        }

        return in_array($provider, self::PROVIDERS, true) ? $provider : 'pow';
    }

    /**
     * @return array{script: string, class: string, field: string, verify: string}|null
     */
    public function captcha(): ?array
    {
        return self::CAPTCHA[$this->provider()] ?? null;
    }

    /**
     * The CAPTCHA provider set up in Settings (keys present), or null.
     */
    public function captchaProvider(): ?string
    {
        $provider = $this->provider();

        return $provider === 'pow' ? null : $provider;
    }

    /**
     * Whether the visitor passed a check. With $captcha, only a CAPTCHA pass counts (a rule with
     * the CAPTCHA action asks for one even after a proof-of-work pass), unless none is set up.
     */
    public function passed(Request $request, bool $captcha = false): bool
    {
        $value = (string) $request->cookies->get(self::COOKIE, '');
        $parts = explode('.', $value);

        // expires.signature (proof of work, older passes) or expires.kind.signature.
        if (count($parts) === 2) {
            [$expires, $signature] = $parts;
            $kind = 'w';
            $signed = 'pass|'.$expires.'|'.$this->visitor($request);
        } elseif (count($parts) === 3 && in_array($parts[1], ['w', 'c'], true)) {
            [$expires, $kind, $signature] = $parts;
            $signed = 'pass|'.$expires.'|'.$kind.'|'.$this->visitor($request);
        } else {
            return false;
        }

        if (! ctype_digit($expires) || (int) $expires < time() || ! hash_equals($this->sign($signed), $signature)) {
            return false;
        }

        return ! $captcha || $kind === 'c' || $this->captchaProvider() === null;
    }

    /**
     * The check page. $mode: auto (the provider in Settings), pow (always the invisible proof of
     * work) or captcha (the CAPTCHA, or the proof of work when none is set up).
     */
    public function page(Request $request, string $mode = 'auto'): \Symfony\Component\HttpFoundation\Response
    {
        $provider = match ($mode) {
            'pow' => 'pow',
            'captcha' => $this->captchaProvider() ?? 'pow',
            default => $this->provider(),
        };
        $settings = $this->settings();

        return response()
            ->view('firewall::challenge', [
                'token' => $this->issue($request, $request->getRequestUri(), $provider),
                'provider' => $provider,
                'captcha' => self::CAPTCHA[$provider] ?? null,
                'siteKey' => (string) ($settings['site_key'] ?? ''),
                'difficulty' => $this->difficulty(),
                'action' => route('larafire.challenge.verify'),
                'failed' => $request->query('larafire_check') === 'failed',
            ], 403)
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    /**
     * A token the challenge page sends back: binds the answer to this visitor and expires.
     */
    public function issue(Request $request, string $return, ?string $provider = null): string
    {
        $payload = base64_encode(json_encode([
            'p' => $provider ?? $this->provider(),
            'v' => $this->visitor($request),
            'e' => time() + 600,
            'n' => bin2hex(random_bytes(8)),
            'r' => $this->safeReturn($request, $return),
        ]) ?: '');

        return $payload.'.'.$this->sign('token|'.$payload);
    }

    /**
     * Check an answer. Returns the page to return to, or null when it failed.
     */
    public function verify(Request $request): ?string
    {
        $token = (string) $request->input('token', '');

        if (! str_contains($token, '.')) {
            return null;
        }

        [$payload, $signature] = explode('.', $token, 2);

        if (! hash_equals($this->sign('token|'.$payload), $signature)) {
            return null;
        }

        $data = json_decode((string) base64_decode($payload, true), true);

        if (! is_array($data) || (int) ($data['e'] ?? 0) < time() || ! hash_equals((string) ($data['v'] ?? ''), $this->visitor($request))) {
            return null;
        }

        // A browser driven by automation says so.
        if ($request->boolean('webdriver')) {
            return null;
        }

        // The check the page asked for (signed in the token); older tokens: the one in Settings.
        $provider = (string) ($data['p'] ?? $this->provider());
        $provider = $provider === 'pow' || $provider === $this->captchaProvider() ? $provider : $this->provider();

        $ok = $provider === 'pow'
            ? $this->proofOfWork($token, (string) $request->input('nonce', ''))
            : $this->captchaPasses($request, $provider);

        $this->verifiedKind = $ok ? ($provider === 'pow' ? 'w' : 'c') : null;

        return $ok ? (string) ($data['r'] ?? '/') : null;
    }

    public function difficulty(): int
    {
        return max(1, min(6, (int) ($this->settings()['difficulty'] ?? 4)));
    }

    /** w (proof of work) or c (CAPTCHA): what the last verify() passed. */
    private ?string $verifiedKind = null;

    public function passCookie(Request $request): Cookie
    {
        $hours = max(1, (int) ($this->settings()['valid_hours'] ?? 12));
        $expires = time() + $hours * 3600;
        $kind = $this->verifiedKind ?? ($this->provider() === 'pow' ? 'w' : 'c');
        $value = $expires.'.'.$kind.'.'.$this->sign('pass|'.$expires.'|'.$kind.'|'.$this->visitor($request));

        return Cookie::create(self::COOKIE, $value, $expires, '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
    }

    private function proofOfWork(string $token, string $nonce): bool
    {
        if ($nonce === '' || strlen($nonce) > 32 || ! ctype_alnum($nonce)) {
            return false;
        }

        return str_starts_with(hash('sha256', $token.$nonce), str_repeat('0', $this->difficulty()));
    }

    private function captchaPasses(Request $request, ?string $provider = null): bool
    {
        $captcha = $provider !== null ? (self::CAPTCHA[$provider] ?? null) : $this->captcha();
        $response = (string) $request->input($captcha['field'] ?? '', '');

        if ($captcha === null || $response === '') {
            return false;
        }

        try {
            $result = Http::asForm()->timeout(8)->post($captcha['verify'], [
                'secret' => $this->secretKey(),
                'response' => $response,
                'remoteip' => $request->ip(),
            ])->json();

            return is_array($result) && ($result['success'] ?? false) === true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Who the pass is for: the IP and the browser.
     */
    private function visitor(Request $request): string
    {
        return hash('sha256', (string) $request->ip().'|'.(string) $request->userAgent());
    }

    private function sign(string $value): string
    {
        $key = (string) config('app.key');

        return hash_hmac('sha256', $value, $key !== '' ? $key : 'larafire');
    }

    /**
     * Only a path on this site: never an open redirect.
     */
    private function safeReturn(Request $request, string $return): string
    {
        $parts = parse_url($return);

        if ($parts === false || (isset($parts['host']) && strcasecmp((string) $parts['host'], $request->getHost()) !== 0)) {
            return '/';
        }

        $path = '/'.ltrim((string) ($parts['path'] ?? '/'), '/');

        if (str_starts_with($path, '//')) {
            return '/';
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
