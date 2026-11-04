<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Events;

use Beziworld\Firmao\Sync\SyncResult;

/**
 * A synchronisation run of one resource finished and its cursor was stored.
 */
final readonly class SyncCompleted
{
    public function __construct(public SyncResult $result) {}
}
