<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Sync;

use Carbon\CarbonImmutable;

/**
 * Outcome of one synchronisation run of a resource.
 */
final readonly class SyncResult
{
    public function __construct(
        public string $connection,
        public string $resource,
        public int $changed,
        public CarbonImmutable $from,
        public ?CarbonImmutable $cursor,
        public bool $skipped = false,
    ) {}
}
