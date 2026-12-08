<?php

declare(strict_types=1);

namespace Beziworld\Firmao;

use Beziworld\Firmao\Console\CheckCommand;
use Beziworld\Firmao\Console\SyncCommand;
use Beziworld\Firmao\Sync\CacheSyncStateStore;
use Beziworld\Firmao\Sync\ChangeSynchronizer;
use Beziworld\Firmao\Sync\SyncStateStore;
use Composer\InstalledVersions;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the Firmao connection manager, the client of the default connection,
 * the change synchronizer, the console commands and the "about" section.
 */
final class FirmaoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/firmao.php', 'firmao');

        $this->app->singleton(FirmaoManager::class, static function (Application $app): FirmaoManager {
            $config = $app->make(Config::class);
            $throttle = $config->get('firmao.throttle');
            $limiter = null;

            if (is_numeric($throttle) && (int) $throttle > 0) {
                $store = $config->get('firmao.throttle_cache_store');
                $limiter = new RateLimiter($app->make(CacheFactory::class)->store(is_string($store) && $store !== '' ? $store : null));
            }

            $channel = $config->get('firmao.log.channel');
            $logger = is_string($channel) && $channel !== '' ? $app->make('log')->channel($channel) : null;

            return new FirmaoManager(
                $app->make(HttpFactory::class),
                $config,
                $limiter,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });

        // The client and configuration of the default connection.
        $this->app->bind(FirmaoClient::class, static fn(Application $app): FirmaoClient => $app->make(FirmaoManager::class)->connection());
        $this->app->bind(FirmaoConfig::class, static fn(Application $app): FirmaoConfig => $app->make(FirmaoClient::class)->config());

        // Applications may bind their own store, for example one backed by a database table.
        $this->app->singletonIf(SyncStateStore::class, static function (Application $app): SyncStateStore {
            $store = $app->make(Config::class)->get('firmao.sync.cache_store');

            return new CacheSyncStateStore($app->make(CacheFactory::class)->store(is_string($store) && $store !== '' ? $store : null));
        });

        $this->app->bind(ChangeSynchronizer::class, static function (Application $app): ChangeSynchronizer {
            $config = $app->make(Config::class);
            $store = $config->get('firmao.sync.cache_store');
            $locks = $app->make(CacheFactory::class)->store(is_string($store) && $store !== '' ? $store : null)->getStore();
            $int = static fn(mixed $value, int $default): int => is_numeric($value) && (int) $value >= 0 ? (int) $value : $default;

            return new ChangeSynchronizer(
                $app->make(FirmaoManager::class),
                $app->make(SyncStateStore::class),
                $app->make(Dispatcher::class),
                $locks instanceof LockProvider ? $locks : null,
                $int($config->get('firmao.sync.overlap_minutes'), 5),
                $int($config->get('firmao.sync.initial_days'), 1),
                $int($config->get('firmao.sync.lock_seconds'), 3600),
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/firmao.php' => $this->app->configPath('firmao.php')], 'firmao-config');

            $this->commands([CheckCommand::class, SyncCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds a "Firmao" section to "php artisan about" without revealing any credential.
     *
     * The raw configuration is read, so an incomplete connection never throws here.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('Firmao', function (): array {
            $config = $this->app->make(Config::class);
            $filled = static fn(mixed $value): bool => (is_string($value) && trim($value) !== '') || is_int($value);
            $default = $config->get('firmao.default');
            $default = is_string($default) && $default !== '' ? $default : 'default';
            $connections = $config->get('firmao.connections');
            $connections = is_array($connections) && $connections !== [] ? $connections : [$default => $config->get('firmao')];
            $connection = is_array($connections[$default] ?? null) ? $connections[$default] : [];
            $credential = static fn(string $key): mixed => $filled($connection[$key] ?? null) ? $connection[$key] : $config->get('firmao.' . $key);
            $throttle = $config->get('firmao.throttle');
            $channel = $config->get('firmao.log.channel');

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-firmao')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-firmao')
                    : 'unknown',
                'Default connection' => $default,
                'Connections' => count($connections),
                'Credentials' => $filled($credential('organization')) && $filled($credential('login')) && $filled($credential('password'))
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Throttle' => is_numeric($throttle) && (int) $throttle > 0 ? (int) $throttle . ' requests per minute' : 'disabled',
                'Log channel' => is_string($channel) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
