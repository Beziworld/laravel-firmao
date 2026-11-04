<?php

declare(strict_types=1);

namespace Beziworld\Firmao;

use Beziworld\Firmao\Console\CheckCommand;
use Beziworld\Firmao\Console\SyncCommand;
use Beziworld\Firmao\Sync\CacheSyncStateStore;
use Beziworld\Firmao\Sync\ChangeSynchronizer;
use Beziworld\Firmao\Sync\SyncStateStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the Firmao connection manager, the client of the default connection and the change synchronizer.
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

            return new FirmaoManager($app->make(HttpFactory::class), $config, $limiter);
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
        }
    }
}
