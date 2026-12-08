<?php

declare(strict_types=1);

namespace Beziworld\Firmao;

use Beziworld\Firmao\Exceptions\InvalidConfiguration;
use Beziworld\Firmao\Support\RetryPolicy;

/**
 * Validated, immutable settings of one Firmao organization.
 *
 * The organization identifier is the first path segment shown in the
 * browser after logging in to Firmao (https://system.firmao.pl/{organization}/...).
 * A full URL copied from the browser is accepted as well; its host then
 * becomes the base URL. The API login and password are generated in
 * Firma > Ustawienia > API and are sent with HTTP Basic authentication.
 */
final readonly class FirmaoConfig
{
    public const string DEFAULT_BASE_URL = 'https://system.firmao.pl';

    public function __construct(
        public string $organization,
        public string $login,
        #[\SensitiveParameter]
        public string $password,
        public string $baseUrl = self::DEFAULT_BASE_URL,
        public int $timeout = 30,
        public int $connectTimeout = 10,
        public int $retries = 2,
        public int $retryDelay = 1000,
        public int $maxRetryWait = 60,
        public int $pageSize = 500,
        public ?string $dataFormat = 'MEDIUM',
        public string $timezone = 'Europe/Warsaw',
        public ?int $throttlePerMinute = 60,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $organization = self::string($config['organization'] ?? null) ?? throw InvalidConfiguration::missing('organization', 'FIRMAO_ORGANIZATION');
        $baseUrl = self::string($config['base_url'] ?? null) ?? self::DEFAULT_BASE_URL;

        if (preg_match('#^(https?://[^/]+)/([^/?\#]+)#i', $organization, $match) === 1) {
            $baseUrl = $match[1];
            $organization = $match[2];
        }

        if (str_contains($organization, '/')) {
            throw InvalidConfiguration::invalid('organization', $organization);
        }

        $dataFormat = $config['data_format'] ?? 'MEDIUM';
        $retry = is_array($config['retry'] ?? null) ? $config['retry'] : [];
        $throttle = $config['throttle'] ?? 60;

        return new self(
            organization: $organization,
            login: self::string($config['login'] ?? null) ?? throw InvalidConfiguration::missing('login', 'FIRMAO_LOGIN'),
            password: self::string($config['password'] ?? null) ?? throw InvalidConfiguration::missing('password', 'FIRMAO_PASSWORD'),
            baseUrl: rtrim($baseUrl, '/'),
            timeout: self::positive($config['timeout'] ?? null, 30),
            connectTimeout: self::positive($config['connect_timeout'] ?? null, 10),
            // The former "retries" and "retry_delay" keys take precedence when a published configuration still has them.
            retries: isset($config['retries'])
                ? self::natural($config['retries'], 2)
                : self::positive($retry['attempts'] ?? null, 3) - 1,
            retryDelay: self::natural($config['retry_delay'] ?? $retry['sleep'] ?? null, 1000),
            maxRetryWait: self::natural($config['max_retry_wait'] ?? null, 60),
            pageSize: self::positive($config['page_size'] ?? null, 500),
            dataFormat: is_string($dataFormat) && trim($dataFormat) !== '' ? trim($dataFormat) : null,
            timezone: self::string($config['timezone'] ?? null) ?? 'Europe/Warsaw',
            throttlePerMinute: is_numeric($throttle) && (int) $throttle > 0 ? (int) $throttle : null,
        );
    }

    /**
     * Root of the REST API of the organization, for example https://system.firmao.pl/acme/svc/v1.
     */
    public function apiUrl(): string
    {
        return $this->baseUrl . '/' . rawurlencode($this->organization) . '/svc/v1';
    }

    /**
     * Retry rules of read requests: the first attempt plus the configured retries.
     */
    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retries + 1, $this->retryDelay, $this->maxRetryWait);
    }

    private static function string(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function positive(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : $default;
    }

    private static function natural(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value >= 0 ? (int) $value : $default;
    }
}
