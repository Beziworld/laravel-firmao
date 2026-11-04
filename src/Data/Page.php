<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Closure;

/**
 * One page of a list response ({"data": [...], "totalSize": 762, "sort": "id", "dir": "DESC"}).
 *
 * Firmao sometimes reports totalSize = -1, meaning "at least as many
 * records as the limit"; total() is then null and hasMore() assumes a
 * further page whenever the page is full.
 *
 * @template TItem
 */
final readonly class Page
{
    /**
     * @param list<TItem> $items
     * @param array<string, mixed> $raw Response without the "data" list.
     */
    public function __construct(
        public array $items,
        public ?int $totalSize,
        public int $start,
        public ?int $limit,
        public ?string $sort,
        public ?string $direction,
        public array $raw = [],
    ) {}

    /**
     * @template TMapped
     *
     * @param array<array-key, mixed> $response
     * @param Closure(array<string, mixed>): TMapped $map
     * @return self<TMapped>
     */
    public static function fromResponse(array $response, int $start, ?int $limit, Closure $map): self
    {
        $items = array_map($map, Cast::rows($response['data'] ?? null));
        $total = Cast::int($response['totalSize'] ?? null);
        unset($response['data']);

        /** @var array<string, mixed> $response */
        return new self(
            items: $items,
            totalSize: $total !== null && $total >= 0 ? $total : null,
            start: $start,
            limit: $limit,
            sort: Cast::string($response['sort'] ?? null),
            direction: Cast::string($response['dir'] ?? null),
            raw: $response,
        );
    }

    /**
     * Total number of matching records; null when Firmao did not report it (totalSize -1).
     */
    public function total(): ?int
    {
        return $this->totalSize;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * Whether another page probably exists.
     */
    public function hasMore(): bool
    {
        if ($this->items === []) {
            return false;
        }

        if ($this->totalSize !== null) {
            return $this->start + count($this->items) < $this->totalSize;
        }

        return $this->limit !== null && count($this->items) >= $this->limit;
    }

    public function nextStart(): int
    {
        return $this->start + count($this->items);
    }

    /**
     * @return TItem|null
     */
    public function first(): mixed
    {
        return $this->items[0] ?? null;
    }
}
