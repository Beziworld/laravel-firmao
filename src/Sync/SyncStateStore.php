<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Sync;

use Carbon\CarbonImmutable;

/**
 * Storage of the change synchronisation cursor per connection and resource.
 *
 * The package binds CacheSyncStateStore; bind another implementation (for
 * example one backed by a database table) when the cursor must survive a
 * cache flush.
 */
interface SyncStateStore
{
    /**
     * Last modification date seen for the resource; null before the first successful run.
     */
    public function get(string $connection, string $resource): ?CarbonImmutable;

    public function put(string $connection, string $resource, CarbonImmutable $cursor): void;

    public function forget(string $connection, string $resource): void;
}
