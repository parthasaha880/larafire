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

    public function passed(Request $request): bool
    {
        $value = (string) $request->cookies->get(self::COOKIE, '');

        if (! str_contains($value, '.')) {
            return false;
        }

        [$expires, $signature] = explode('.', $value, 2);

        if (! ctype_digit($expires) || (int) $expires < time()) {
            return false;
        }

        return hash_equals($this->sign('pass|'.$expires.'|'.$this->visitor($request)), $signature);
    }

    /**
     * A token the challenge page sends back: binds the answer to this visitor and expires.
     */
    public function issue(Request $request, string $return): string
    {
        $payload = base64_encode(json_encode([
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

        $ok = $this->provider() === 'pow'
            ? $this->proofOfWork($token, (string) $request->input('nonce', ''))
            : $this->captchaPasses($request);

        return $ok ? (string) ($data['r'] ?? '/') : null;
    }

    public function difficulty(): int
    {
        return max(1, min(6, (int) ($this->settings()['difficulty'] ?? 4)));
    }

    public function passCookie(Request $request): Cookie
    {
        $hours = max(1, (int) ($this->settings()['valid_hours'] ?? 12));
        $expires = time() + $hours * 3600;
        $value = $expires.'.'.$this->sign('pass|'.$expires.'|'.$this->visitor($request));

        return Cookie::create(self::COOKIE, $value, $expires, '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
    }

    private function proofOfWork(string $token, string $nonce): bool
    {
        if ($nonce === '' || strlen($nonce) > 32 || ! ctype_alnum($nonce)) {
            return false;
        }

        return str_starts_with(hash('sha256', $token.$nonce), str_repeat('0', $this->difficulty()));
    }

    private function captchaPasses(Request $request): bool
    {
        $captcha = $this->captcha();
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
