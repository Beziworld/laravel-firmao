<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Events;

use Carbon\CarbonImmutable;

/**
 * A record created or modified in Firmao since the previous synchronisation run.
 *
 * Delivery is at least once: the overlap window of consecutive runs may
 * report the same record again, so listeners should upsert by id.
 */
final readonly class RecordChanged
{
    /**
     * @param mixed $record Typed data object (Customer, Product, Transaction, ...) or the raw row of other resources.
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public string $connection,
        public string $resource,
        public int $id,
        public mixed $record,
        public ?CarbonImmutable $updatedAt,
        public array $raw = [],
    ) {}
}
