<?php

declare(strict_types=1);

namespace Beziworld\Firmao;

use Beziworld\Firmao\Exceptions\InvalidConfiguration;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * Resolves Firmao clients for any number of organizations.
 *
 * Named connections are defined in config/firmao.php in the same way as
 * database connections; options outside "connections" are shared
 * defaults. Clients for credentials stored at runtime (for example per
 * tenant in the database) are created with using(). Calls made directly
 * on the manager go to the default connection.
 *
 * @mixin FirmaoClient
 */
final class FirmaoManager
{
    /** @var array<string, FirmaoClient> */
    private array $clients = [];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly ?RateLimiter $limiter = null,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Client of a configured connection; the default connection when no name is given.
     *
     * @throws InvalidConfiguration When the connection is not defined or incomplete.
     */
    public function connection(?string $name = null): FirmaoClient
    {
        $name ??= $this->getDefaultConnection();

        return $this->clients[$name] ??= new FirmaoClient($this->http, $this->configFor($name), $name, $this->limiter, $this->logger);
    }

    /**
     * Client for credentials provided at runtime, merged with the shared options.
     *
     * @param FirmaoConfig|array<string, mixed> $config Keys as in a connection: organization, login, password, ...
     */
    public function using(FirmaoConfig|array $config): FirmaoClient
    {
        return new FirmaoClient(
            $this->http,
            $config instanceof FirmaoConfig ? $config : FirmaoConfig::fromArray(self::merge($this->shared(), $config)),
            null,
            $this->limiter,
            $this->logger,
        );
    }

    public function getDefaultConnection(): string
    {
        $default = $this->config->get('firmao.default');

        return is_string($default) && $default !== '' ? $default : 'default';
    }

    /**
     * Names of the configured connections.
     *
     * @return list<string>
     */
    public function connectionNames(): array
    {
        $connections = $this->config->get('firmao.connections');

        if (! is_array($connections) || $connections === []) {
            return [$this->getDefaultConnection()];
        }

        return array_map(strval(...), array_keys($connections));
    }

    /**
     * Forgets resolved clients, for example after the configuration changed.
     */
    public function purge(?string $name = null): void
    {
        if ($name === null) {
            $this->clients = [];

            return;
        }

        unset($this->clients[$name]);
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        $callable = [$this->connection(), $method];

        if (! is_callable($callable)) {
            throw new \BadMethodCallException(sprintf('Method %s::%s does not exist.', FirmaoClient::class, $method));
        }

        return $callable(...$arguments);
    }

    private function configFor(string $name): FirmaoConfig
    {
        $connections = $this->config->get('firmao.connections');

        if (! is_array($connections) || $connections === []) {
            // Single-organization configuration with credentials at the top level.
            if ($name !== $this->getDefaultConnection()) {
                throw InvalidConfiguration::unknownConnection($name);
            }

            return FirmaoConfig::fromArray($this->shared());
        }

        $connection = $connections[$name] ?? null;

        if (! is_array($connection)) {
            throw InvalidConfiguration::unknownConnection($name);
        }

        return FirmaoConfig::fromArray(self::merge($this->shared(), $connection));
    }

    /**
     * Applies connection options over the shared ones; empty values (unset environment variables) do not override.
     *
     * @param array<string, mixed> $shared
     * @param array<array-key, mixed> $connection
     * @return array<string, mixed>
     */
    private static function merge(array $shared, array $connection): array
    {
        foreach ($connection as $key => $value) {
            if ($value !== null && $value !== '') {
                $shared[(string) $key] = $value;
            }
        }

        return $shared;
    }

    /**
     * Options shared by every connection: everything outside "default", "connections", "sync" and "log".
     *
     * @return array<string, mixed>
     */
    private function shared(): array
    {
        $config = $this->config->get('firmao', []);
        $config = is_array($config) ? $config : [];
        unset($config['default'], $config['connections'], $config['sync'], $config['log']);

        /** @var array<string, mixed> $config */
        return $config;
    }
}
