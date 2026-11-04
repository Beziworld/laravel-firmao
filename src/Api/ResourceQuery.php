<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\Page;
use Beziworld\Firmao\Support\Query;
use DateTimeInterface;
use Illuminate\Support\LazyCollection;

/**
 * Fluent query of one resource: Firmao::customers()->where('name', 'contains', 'Kowalski')->orderBy('name')->get().
 *
 * @template TModel
 */
final class ResourceQuery
{
    private Query $query;

    /**
     * @param ResourceApi<TModel> $resource
     */
    public function __construct(private readonly ResourceApi $resource)
    {
        $this->query = Query::make();
    }

    /**
     * @return $this
     */
    public function where(string $field, mixed $operator, mixed $value = null): self
    {
        func_num_args() === 2 ? $this->query->where($field, $operator) : $this->query->where($field, $operator, $value);

        return $this;
    }

    /**
     * @param iterable<mixed> $values
     * @return $this
     */
    public function whereIn(string $field, iterable $values): self
    {
        $this->query->whereIn($field, $values);

        return $this;
    }

    /**
     * @return $this
     */
    public function whereContains(string $field, string $value): self
    {
        $this->query->whereContains($field, $value);

        return $this;
    }

    /**
     * @return $this
     */
    public function whereBetween(string $field, mixed $from, mixed $to): self
    {
        $this->query->whereBetween($field, $from, $to);

        return $this;
    }

    /**
     * @return $this
     */
    public function whereCustomField(int|string $field, mixed $operator, mixed $value = null): self
    {
        func_num_args() === 2 ? $this->query->whereCustomField($field, $operator) : $this->query->whereCustomField($field, $operator, $value);

        return $this;
    }

    /**
     * @return $this
     */
    public function modifiedSince(DateTimeInterface|string $moment): self
    {
        $this->query->modifiedSince($moment);

        return $this;
    }

    /**
     * @return $this
     */
    public function orderBy(string $field, string $direction = 'ASC'): self
    {
        $this->query->orderBy($field, $direction);

        return $this;
    }

    /**
     * @return $this
     */
    public function orderByDesc(string $field): self
    {
        $this->query->orderByDesc($field);

        return $this;
    }

    /**
     * @return $this
     */
    public function start(int $start): self
    {
        $this->query->start($start);

        return $this;
    }

    /**
     * @return $this
     */
    public function limit(int $limit): self
    {
        $this->query->limit($limit);

        return $this;
    }

    /**
     * @return $this
     */
    public function with(string $name, mixed $value): self
    {
        $this->query->with($name, $value);

        return $this;
    }

    public function toQuery(): Query
    {
        return clone $this->query;
    }

    /**
     * @return list<TModel>
     */
    public function get(): array
    {
        return $this->resource->list($this->toQuery());
    }

    /**
     * @return Page<TModel>
     */
    public function page(): Page
    {
        return $this->resource->page($this->toQuery());
    }

    /**
     * @return LazyCollection<int, TModel>
     */
    public function lazy(?int $pageSize = null): LazyCollection
    {
        return $this->resource->lazy($this->toQuery(), $pageSize);
    }

    /**
     * @return TModel|null
     */
    public function first(): mixed
    {
        return $this->resource->first($this->toQuery());
    }

    public function count(): ?int
    {
        return $this->resource->count($this->toQuery());
    }
}
