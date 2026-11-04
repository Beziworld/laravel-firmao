<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Events;

use Throwable;

/**
 * A synchronisation run of one resource failed; its cursor was left unchanged.
 */
final readonly class SyncFailed
{
    public function __construct(
        public string $connection,
        public string $resource,
        public Throwable $exception,
    ) {}
}
