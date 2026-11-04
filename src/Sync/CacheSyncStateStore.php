<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Sync;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Throwable;

/**
 * Synchronisation cursors kept forever in a cache store.
 *
 * A cleared cache only makes the next run start from the initial look-back
 * window again; no Firmao data is affected.
 */
final readonly class CacheSyncStateStore implements SyncStateStore
{
    public function __construct(
        private Repository $cache,
        private string $prefix = 'firmao:sync',
    ) {}

    public function get(string $connection, string $resource): ?CarbonImmutable
    {
        $value = $this->cache->get($this->key($connection, $resource));

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    public function put(string $connection, string $resource, CarbonImmutable $cursor): void
    {
        $this->cache->forever($this->key($connection, $resource), $cursor->toIso8601String());
    }

    public function forget(string $connection, string $resource): void
    {
        $this->cache->forget($this->key($connection, $resource));
    }

    private function key(string $connection, string $resource): string
    {
        return sprintf('%s:%s:%s', $this->prefix, $connection, $resource);
    }
}
