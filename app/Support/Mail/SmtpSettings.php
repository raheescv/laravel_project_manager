<?php

namespace App\Support\Mail;

use App\Models\Configuration;
use App\Services\TenantService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The tenant's own outgoing mail server (Settings → System → Email (SMTP)).
 *
 * Tenants share one .env, so MAIL_* would send every tenant's email from the
 * same server and address. When a tenant switches this on, TenantMailManager
 * sends that tenant's mail through the server saved here instead; switched off
 * (or incomplete), the .env mailer stays in use.
 *
 * Read straight from `configurations` for an explicit tenant — never unscoped,
 * so a request or job without a tenant can't pick up another tenant's server.
 * The password is stored encrypted with the app key and only decrypted here.
 */
final class SmtpSettings
{
    public const KEY = 'smtp_mail';

    public const PASSWORD_KEY = 'smtp_mail_password';

    public const DEFAULT_PORT = 587;

    /** @var array<string, string> */
    public const ENCRYPTIONS = [
        'tls' => 'STARTTLS',
        'ssl' => 'SSL / TLS',
        'none' => 'None',
    ];

    public function __construct(
        public readonly bool $enabled = false,
        public readonly ?string $host = null,
        public readonly int $port = self::DEFAULT_PORT,
        public readonly string $encryption = 'tls',
        public readonly ?string $username = null,
        public readonly ?string $password = null,
        public readonly ?string $fromAddress = null,
        public readonly ?string $fromName = null,
        public readonly ?int $tenantId = null,
    ) {}

    public static function current(): self
    {
        return self::forTenant(app(TenantService::class)->getCurrentTenantId());
    }

    public static function forTenant(?int $tenantId): self
    {
        if (! $tenantId) {
            return new self();
        }

        $values = Configuration::withTenant($tenantId)
            ->whereIn('key', [self::KEY, self::PASSWORD_KEY])
            ->pluck('value', 'key');
        $config = json_decode((string) ($values[self::KEY] ?? ''), true) ?: [];

        return new self(
            enabled: (bool) ($config['enabled'] ?? false),
            host: self::text($config['host'] ?? null),
            port: (int) ($config['port'] ?? 0) ?: self::DEFAULT_PORT,
            encryption: array_key_exists((string) ($config['encryption'] ?? ''), self::ENCRYPTIONS) ? (string) $config['encryption'] : 'tls',
            username: self::text($config['username'] ?? null),
            password: self::decrypt($values[self::PASSWORD_KEY] ?? null),
            fromAddress: self::text($config['from_address'] ?? null),
            fromName: self::text($config['from_name'] ?? null),
            tenantId: $tenantId,
        );
    }

    /** Switched on, with enough to connect and to sign the From line. */
    public function isReady(): bool
    {
        return $this->enabled && $this->host && $this->fromAddress;
    }

    /**
     * A mailer config in the shape of config/mail.php's `mailers.smtp`, plus
     * the From address the mailer stamps on every message it sends.
     *
     * @return array{transport: string, scheme: string, host: ?string, port: int, username: ?string, password: ?string, timeout: int, local_domain: mixed, auto_tls: bool, require_tls: bool, from: array{address: ?string, name: string}}
     */
    public function mailerConfig(): array
    {
        return [
            'transport' => 'smtp',
            'scheme' => $this->encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $this->host,
            'port' => $this->port,
            'username' => $this->username,
            'password' => $this->password,
            'timeout' => 30,
            'local_domain' => config('mail.mailers.smtp.local_domain'),
            'auto_tls' => $this->encryption !== 'none',
            'require_tls' => $this->encryption === 'tls',
            'from' => [
                'address' => $this->fromAddress,
                'name' => $this->fromName ?: (string) config('app.name'),
            ],
        ];
    }

    /** Changes whenever any saved value does, so a cached mailer is rebuilt after an edit. */
    public function fingerprint(): string
    {
        return sha1(json_encode([$this->tenantId, $this->mailerConfig()]) ?: '');
    }

    public static function encryptSecret(string $secret): string
    {
        return Crypt::encryptString($secret);
    }

    public static function hint(?string $secret): ?string
    {
        return $secret ? '…'.substr($secret, -2) : null;
    }

    private static function text(mixed $value): ?string
    {
        return filled($value) ? trim((string) $value) : null;
    }

    private static function decrypt(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }
}
