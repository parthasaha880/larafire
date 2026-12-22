<?php

namespace Larafire\Support;

use Dotenv\Dotenv;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Larafire\Models\FirewallSetting;
use Throwable;

/**
 * Picks the mailer that LaraFire's reports, alerts and test emails go out with.
 *
 * Settings → Email delivery chooses the source:
 *  - auto (default): the app's mail gateway when it has one (Foundation's email_mailer setting,
 *    or anything else that replaces the mail config at runtime), otherwise the app's .env mail
 *    settings exactly as they are: log, smtp, ses, …
 *  - env: always the .env mail settings, even when the app has a gateway.
 *  - larafire: LaraFire's own SMTP server, set in Settings.
 */
final class FirewallMailer
{
    public const SOURCE_AUTO = 'auto';

    public const SOURCE_ENV = 'env';

    public const SOURCE_LARAFIRE = 'larafire';

    public const SOURCES = [self::SOURCE_AUTO, self::SOURCE_ENV, self::SOURCE_LARAFIRE];

    public const ENCRYPTIONS = ['tls', 'ssl', 'none'];

    /** The mailer registered from the .env values when a gateway has replaced the app's own. */
    public const ENV_MAILER = 'larafire_env';

    /** The mailer registered from LaraFire's SMTP settings. */
    public const SMTP_MAILER = 'larafire_smtp';

    /** Mailers that keep the message instead of sending it. */
    private const NOT_SENDING = ['log', 'array', 'null'];

    /** @var array<string, string>|null */
    private ?array $fileValues = null;

    /**
     * @param  array<string, mixed>|null  $settings  Settings to use instead of the saved ones (a test with unsaved values).
     */
    public function __construct(private ?array $settings = null) {}

    /**
     * The saved delivery settings, the SMTP password still encrypted.
     *
     * @return array{source: string, smtp: array<string, mixed>}
     */
    public static function saved(): array
    {
        $value = FirewallSetting::getValue('mail.delivery');
        $value = is_array($value) ? $value : [];
        $source = (string) ($value['source'] ?? config('firewall.notifications.mail.source', self::SOURCE_AUTO));

        return [
            'source' => in_array($source, self::SOURCES, true) ? $source : self::SOURCE_AUTO,
            'smtp' => array_replace([
                'host' => '',
                'port' => 587,
                'encryption' => 'tls',
                'username' => '',
                'password' => '',
                'from_address' => '',
                'from_name' => '',
            ], is_array($value['smtp'] ?? null) ? $value['smtp'] : []),
        ];
    }

    public static function encryptPassword(string $password): string
    {
        return $password === '' ? '' : Crypt::encryptString($password);
    }

    /**
     * What the mail will be sent with.
     *
     * @return array{source: string, kind: string, mailer: ?string, transport: ?string, host: ?string, gateway: ?string, from: ?array{address: string, name: ?string}, error: ?string}
     */
    public function resolve(): array
    {
        $settings = $this->settings ?? self::saved();
        $source = $settings['source'];

        if ($source === self::SOURCE_LARAFIRE) {
            $smtp = $this->smtpConfig($settings['smtp']);

            if ($smtp === null) {
                return $this->choice($source, 'larafire', null, null, null, null, null,
                    larafire_t('LaraFire SMTP is not set up. Enter the SMTP host and sender address in Settings.'));
            }

            return $this->choice($source, 'larafire', self::SMTP_MAILER, 'smtp', $smtp['host'], null, $this->smtpFrom($settings['smtp']));
        }

        $gateway = $this->hostGateway();
        $default = (string) config('mail.default');

        if ($source === self::SOURCE_AUTO || $gateway === null) {
            return $gateway !== null
                ? $this->choice($source, 'gateway', $default, $this->transportOf($default), $this->hostOf($default), $gateway, null)
                : $this->choice($source, 'env', $default, $this->transportOf($default), $this->hostOf($default), null, null);
        }

        // "App .env" while a gateway has replaced the app's mail config: rebuild the .env mailer.
        $envMailer = strtolower((string) ($this->env('MAIL_MAILER') ?? 'log'));

        if ($envMailer === 'smtp') {
            $smtp = $this->envSmtp();

            return $this->choice($source, 'env', self::ENV_MAILER, 'smtp', $smtp['host'] ?? null, null, $this->envFrom());
        }

        return $this->choice($source, 'env', $envMailer, $this->transportOf($envMailer), $this->hostOf($envMailer), null, $this->envFrom());
    }

    public function canSend(): bool
    {
        return $this->resolve()['error'] === null;
    }

    /**
     * Whether the chosen mailer keeps the message (log, array) instead of sending it.
     */
    public function onlyLogs(): bool
    {
        $choice = $this->resolve();

        return $choice['error'] === null && in_array((string) $choice['transport'], self::NOT_SENDING, true);
    }

    /**
     * Point a mailable or mail message at the chosen mailer, registering it when LaraFire builds it.
     */
    public function prepare(Mailable|MailMessage $mail): Mailable|MailMessage
    {
        $choice = $this->resolve();

        if ($choice['mailer'] === self::SMTP_MAILER) {
            $this->register(self::SMTP_MAILER, $this->smtpConfig(($this->settings ?? self::saved())['smtp']));
        } elseif ($choice['mailer'] === self::ENV_MAILER) {
            $this->register(self::ENV_MAILER, $this->envSmtp());
        }

        if ($choice['mailer'] !== null && $choice['mailer'] !== (string) config('mail.default')) {
            $mail->mailer($choice['mailer']);
        }

        if ($choice['from'] !== null) {
            $mail->from($choice['from']['address'], $choice['from']['name']);
        }

        return $mail;
    }

    /**
     * One line for the admin: what the mail will be sent with.
     */
    public function describe(): string
    {
        $choice = $this->resolve();

        if ($choice['error'] !== null) {
            return $choice['error'];
        }

        $detail = (string) $choice['mailer'];
        if ($choice['mailer'] === self::ENV_MAILER || $choice['mailer'] === self::SMTP_MAILER) {
            $detail = 'smtp';
        }
        if ($choice['host']) {
            $detail .= ' · '.$choice['host'];
        }

        return match ($choice['kind']) {
            'larafire' => larafire_t('LaraFire SMTP (:detail)', ['detail' => (string) $choice['host']]),
            'gateway' => larafire_t('App mail gateway (:detail)', [
                'detail' => ($choice['gateway'] !== $choice['mailer'] ? $choice['gateway'].' · ' : '').$detail,
            ]),
            default => larafire_t('App .env mail settings (:detail)', ['detail' => $detail]),
        };
    }

    /**
     * The name of the app's mail gateway, when it has one.
     */
    public function hostGateway(): ?string
    {
        // Foundation (and apps built like it) keep mailers in their settings table and apply the
        // active one onto mail.* at boot.
        $settingClass = 'Modules\\Settings\\Models\\Setting';

        if (class_exists($settingClass)) {
            try {
                $active = $settingClass::query()->where('key', 'email_mailer')->value('value');
                $mailers = $settingClass::query()->where('key', 'email_mailers')->value('value');
                $active = is_string($active) ? json_decode($active, true) ?? $active : $active;
                $mailers = is_string($mailers) ? json_decode($mailers, true) : $mailers;

                if (is_string($active) && $active !== '' && is_array($mailers)) {
                    foreach ($mailers as $mailer) {
                        if (is_array($mailer) && ($mailer['TYPE'] ?? null) === $active) {
                            return $active;
                        }
                    }
                }
            } catch (Throwable) {
                // No settings table yet.
            }
        }

        // Anything else that replaced the .env mail settings at runtime.
        $envMailer = $this->env('MAIL_MAILER');
        $default = (string) config('mail.default');

        if ($envMailer !== null && strtolower($envMailer) !== strtolower($default)) {
            return $default;
        }

        if ($envMailer !== null && $this->transportOf($default) === 'smtp') {
            $envHost = $this->env('MAIL_HOST');
            $host = $this->hostOf($default);

            if ($envHost !== null && $host !== null && strcasecmp($envHost, $host) !== 0) {
                return $default;
            }
        }

        return null;
    }

    /**
     * @return array{source: string, kind: string, mailer: ?string, transport: ?string, host: ?string, gateway: ?string, from: ?array{address: string, name: ?string}, error: ?string}
     */
    private function choice(string $source, string $kind, ?string $mailer, ?string $transport, ?string $host, ?string $gateway, ?array $from, ?string $error = null): array
    {
        return compact('source', 'kind', 'mailer', 'transport', 'host', 'gateway', 'from', 'error');
    }

    private function transportOf(string $mailer): string
    {
        return strtolower((string) (config("mail.mailers.{$mailer}.transport") ?? $mailer));
    }

    private function hostOf(string $mailer): ?string
    {
        $host = config("mail.mailers.{$mailer}.host");

        return is_string($host) && $host !== '' ? $host : null;
    }

    /**
     * @param  array<string, mixed>  $smtp
     * @return array<string, mixed>|null
     */
    private function smtpConfig(array $smtp): ?array
    {
        $host = trim((string) ($smtp['host'] ?? ''));

        if ($host === '' || $this->smtpFrom($smtp) === null) {
            return null;
        }

        $encryption = (string) ($smtp['encryption'] ?? 'tls');
        $port = (int) ($smtp['port'] ?? 0) ?: ($encryption === 'ssl' ? 465 : 587);
        $password = (string) ($smtp['password'] ?? '');

        if ($password !== '') {
            try {
                $password = Crypt::decryptString($password);
            } catch (Throwable) {
                $password = '';
            }
        }

        return [
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $host,
            'port' => $port,
            'encryption' => $encryption === 'none' ? null : $encryption,
            'username' => trim((string) ($smtp['username'] ?? '')) ?: null,
            'password' => $password !== '' ? $password : null,
            'timeout' => 30,
            'auto_tls' => $encryption !== 'none',
            'local_domain' => parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST),
        ];
    }

    /**
     * @param  array<string, mixed>  $smtp
     * @return array{address: string, name: ?string}|null
     */
    private function smtpFrom(array $smtp): ?array
    {
        $address = trim((string) ($smtp['from_address'] ?? ''));

        if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $name = trim((string) ($smtp['from_name'] ?? ''));

        return ['address' => $address, 'name' => $name !== '' ? $name : (string) config('app.name')];
    }

    /**
     * The SMTP mailer described by .env.
     *
     * @return array<string, mixed>
     */
    private function envSmtp(): array
    {
        $port = (int) ($this->env('MAIL_PORT') ?? 0);
        $scheme = $this->env('MAIL_SCHEME');
        $encryption = $this->env('MAIL_ENCRYPTION');

        if ($scheme === null) {
            $scheme = in_array(strtolower((string) $encryption), ['ssl', 'smtps'], true) || $port === 465 ? 'smtps' : 'smtp';
        }

        return [
            'transport' => 'smtp',
            'url' => $this->env('MAIL_URL'),
            'scheme' => $scheme,
            'host' => $this->env('MAIL_HOST') ?? '127.0.0.1',
            'port' => $port > 0 ? $port : ($scheme === 'smtps' ? 465 : 587),
            'encryption' => $encryption,
            'username' => $this->env('MAIL_USERNAME'),
            'password' => $this->env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => $this->env('MAIL_EHLO_DOMAIN') ?? parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST),
        ];
    }

    /**
     * @return array{address: string, name: ?string}|null
     */
    private function envFrom(): ?array
    {
        $address = $this->env('MAIL_FROM_ADDRESS');

        if ($address === null || ! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return ['address' => $address, 'name' => $this->env('MAIL_FROM_NAME') ?? (string) config('app.name')];
    }

    /**
     * @param  array<string, mixed>|null  $config
     */
    private function register(string $name, ?array $config): void
    {
        if ($config === null) {
            return;
        }

        config(["mail.mailers.{$name}" => $config]);
        Mail::purge($name);
    }

    /**
     * A value from the real environment, else from the .env file (read directly, so it is found
     * with a cached config too). Empty and "null" count as unset.
     */
    private function env(string $key): ?string
    {
        $value = Env::get($key);

        if ($value === null || $value === '') {
            $value = $this->fileValues()[$key] ?? null;
        }

        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }

        $value = trim((string) $value);

        return in_array(strtolower($value), ['', 'null', '(null)'], true) ? null : $value;
    }

    /**
     * @return array<string, string>
     */
    private function fileValues(): array
    {
        if ($this->fileValues !== null) {
            return $this->fileValues;
        }

        $this->fileValues = [];
        $path = app()->environmentFilePath();

        try {
            if (is_file($path) && is_readable($path)) {
                $this->fileValues = array_map(
                    static fn ($value): string => (string) $value,
                    Dotenv::parse((string) file_get_contents($path)),
                );
            }
        } catch (Throwable) {
            // A .env Dotenv cannot parse leaves only the real environment.
        }

        return $this->fileValues;
    }
}
