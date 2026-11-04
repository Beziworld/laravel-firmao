<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Support;

use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Builder of list parameters: paging (start, limit), sorting (sort, dir) and filters.
 *
 * Filters use the documented syntax field(operator)=value, for example
 * name(contains)=proj, id(ge)=15 or customer(eq)=10. Lists are joined with
 * semicolons (id(in)=1;3;5). Dates are sent as UTC ISO 8601 date-times
 * ("2026-01-16T09:45:14Z"), the format in which Firmao returns them.
 * Custom fields are addressed as "customFields.custom5".
 */
final class Query
{
    private ?int $start = null;

    private ?int $limit = null;

    private ?string $sort = null;

    private ?string $direction = null;

    /** @var array<string, string> */
    private array $filters = [];

    /** @var array<string, string> */
    private array $parameters = [];

    public static function make(): self
    {
        return new self();
    }

    /**
     * Builds a query from an array of raw parameters ("start", "limit", "sort", "dir", "name(contains)", ...).
     *
     * @param array<array-key, mixed> $parameters
     */
    public static function fromArray(array $parameters): self
    {
        $query = new self();

        foreach ($parameters as $key => $value) {
            $key = (string) $key;

            match ($key) {
                'start' => $query->start = is_numeric($value) ? (int) $value : null,
                'limit' => $query->limit = is_numeric($value) ? (int) $value : null,
                'sort' => $query->sort = is_string($value) && $value !== '' ? $value : null,
                'dir' => $query->direction = is_string($value) && $value !== '' ? strtoupper($value) : null,
                default => $query->parameters[$key] = self::encodeValue($value),
            };
        }

        return $query;
    }

    /**
     * @param Query|array<array-key, mixed> $query
     */
    public static function of(self|array $query): self
    {
        return $query instanceof self ? clone $query : self::fromArray($query);
    }

    /**
     * Adds a filter: where('name', 'contains', 'proj'), where('id', '>=', 15) or where('customer', 10) for equality.
     */
    public function where(string $field, mixed $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = Operator::Eq;
        }

        $operator = Operator::parse($operator instanceof Operator ? $operator : (is_string($operator) ? $operator : 'eq'));
        $this->filters[$field . '(' . $operator->value . ')'] = self::encodeValue($value);

        return $this;
    }

    /**
     * @param iterable<mixed> $values
     */
    public function whereIn(string $field, iterable $values): self
    {
        return $this->where($field, Operator::In, $values);
    }

    /**
     * @param iterable<mixed> $values
     */
    public function whereNotIn(string $field, iterable $values): self
    {
        return $this->where($field, Operator::NotIn, $values);
    }

    public function whereContains(string $field, string $value): self
    {
        return $this->where($field, Operator::Contains, $value);
    }

    /**
     * Inclusive range of a numeric or date field.
     */
    public function whereBetween(string $field, mixed $from, mixed $to): self
    {
        return $this->where($field, Operator::Ge, $from)->where($field, Operator::Le, $to);
    }

    /**
     * Records modified at or after the given moment (lastUpdateDate(ge)).
     */
    public function modifiedSince(DateTimeInterface|string $moment): self
    {
        return $this->where('lastUpdateDate', Operator::Ge, $moment);
    }

    public function whereCustomField(int|string $field, mixed $operator, mixed $value = null): self
    {
        $name = 'customFields.' . (is_int($field) ? 'custom' . $field : $field);

        return func_num_args() === 2 ? $this->where($name, $operator) : $this->where($name, $operator, $value);
    }

    public function orderBy(string $field, string $direction = 'ASC'): self
    {
        $this->sort = $field;
        $this->direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';

        return $this;
    }

    public function orderByDesc(string $field): self
    {
        return $this->orderBy($field, 'DESC');
    }

    public function start(int $start): self
    {
        $this->start = max(0, $start);

        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = max(1, $limit);

        return $this;
    }

    /**
     * Any other query parameter, for example dataFormat.
     */
    public function with(string $name, mixed $value): self
    {
        $this->parameters[$name] = self::encodeValue($value);

        return $this;
    }

    public function getStart(): int
    {
        return $this->start ?? 0;
    }

    public function getLimit(): ?int
    {
        return $this->limit;
    }

    public function hasParameter(string $name): bool
    {
        return array_key_exists($name, $this->parameters) || array_key_exists($name, $this->filters);
    }

    /**
     * Parameters in the order Firmao documents them: paging, sorting, filters, others.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $parameters = [];

        if ($this->start !== null) {
            $parameters['start'] = (string) $this->start;
        }

        if ($this->limit !== null) {
            $parameters['limit'] = (string) $this->limit;
        }

        if ($this->sort !== null) {
            $parameters['sort'] = $this->sort;
            $parameters['dir'] = $this->direction ?? 'ASC';
        }

        return $parameters + $this->filters + $this->parameters;
    }

    /**
     * Query string with literal parentheses in filter names, as shown in the Firmao documentation.
     */
    public function toQueryString(): string
    {
        return self::build($this->toArray());
    }

    /**
     * @param array<string, string> $parameters
     */
    public static function build(array $parameters): string
    {
        $parts = [];

        foreach ($parameters as $key => $value) {
            $parts[] = str_replace(['%28', '%29'], ['(', ')'], rawurlencode($key)) . '=' . str_replace(['%3B', '%3A'], [';', ':'], rawurlencode($value));
        }

        return implode('&', $parts);
    }

    private static function encodeValue(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof DateTimeInterface => CarbonImmutable::instance($value)->utc()->format('Y-m-d\TH:i:s\Z'),
            $value instanceof BackedEnum => (string) $value->value,
            is_iterable($value) => implode(';', array_map(self::encodeValue(...), [...$value])),
            is_scalar($value) => (string) $value,
            $value instanceof \Stringable => (string) $value,
            default => '',
        };
    }
}
