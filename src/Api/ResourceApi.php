<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\Page;
use Beziworld\Firmao\Data\UploadForm;
use Beziworld\Firmao\Exceptions\RecordNotFound;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Payload;
use Beziworld\Firmao\Support\Query;
use Closure;
use Illuminate\Support\LazyCollection;

/**
 * Generic operations of one Firmao resource ("customers", "products", ...).
 *
 * Reads: GET {resource} with paging (start, limit), sorting (sort, dir)
 * and filters (field(operator)=value). Writes: POST {resource} creates,
 * PUT {resource}/{id} updates, PUT with "deleted": true marks a record as
 * deleted (most objects), DELETE {resource}/{id} removes objects without
 * a "deleted" flag (reminders, attachments, document lines). Writes return
 * the change log Firmao sends instead of the saved object.
 *
 * @template TModel
 */
class ResourceApi
{
    /**
     * @param Closure(array<string, mixed>): TModel $map
     */
    public function __construct(
        protected readonly FirmaoClient $client,
        protected readonly string $path,
        protected readonly Closure $map,
    ) {}

    public function path(): string
    {
        return $this->path;
    }

    /**
     * Fluent query bound to this resource: where(), orderBy(), limit() and then get(), page(), lazy() or first().
     *
     * @return ResourceQuery<TModel>
     */
    public function query(): ResourceQuery
    {
        return new ResourceQuery($this);
    }

    /**
     * Starts a fluent query with a filter; see Query::where().
     *
     * @return ResourceQuery<TModel>
     */
    public function where(string $field, mixed $operator, mixed $value = null): ResourceQuery
    {
        $query = $this->query();

        return func_num_args() === 2 ? $query->where($field, $operator) : $query->where($field, $operator, $value);
    }

    /**
     * One page of records.
     *
     * @param Query|array<array-key, mixed> $query
     * @return Page<TModel>
     */
    public function page(Query|array $query = []): Page
    {
        return $this->client->page($this->path, Query::of($query), $this->map);
    }

    /**
     * Records of one page as a list.
     *
     * @param Query|array<array-key, mixed> $query
     * @return list<TModel>
     */
    public function list(Query|array $query = []): array
    {
        return $this->page($query)->items;
    }

    /**
     * Every matching record, fetched page by page while iterating.
     *
     * @param Query|array<array-key, mixed> $query
     * @return LazyCollection<int, TModel>
     */
    public function lazy(Query|array $query = [], ?int $pageSize = null): LazyCollection
    {
        return $this->client->lazy($this->path, Query::of($query), $this->map, $pageSize);
    }

    /**
     * Raw rows (decoded arrays) of one page.
     *
     * @param Query|array<array-key, mixed> $query
     * @return Page<array<string, mixed>>
     */
    public function rows(Query|array $query = []): Page
    {
        return $this->client->page($this->path, Query::of($query), static fn(array $row): array => $row);
    }

    /**
     * First matching record.
     *
     * @param Query|array<array-key, mixed> $query
     * @return TModel|null
     */
    public function first(Query|array $query = []): mixed
    {
        return $this->page(Query::of($query)->start(0)->limit(1))->first();
    }

    /**
     * Record by id, read with the documented id(eq) filter; null when it does not exist.
     *
     * @return TModel|null
     */
    public function find(int $id): mixed
    {
        return $this->first(Query::make()->where('id', 'eq', $id));
    }

    /**
     * @return TModel
     *
     * @throws RecordNotFound
     */
    public function findOrFail(int $id): mixed
    {
        return $this->find($id) ?? throw RecordNotFound::for($this->path, $id);
    }

    /**
     * Number of matching records from totalSize; null when Firmao does not report it.
     *
     * @param Query|array<array-key, mixed> $query
     */
    public function count(Query|array $query = []): ?int
    {
        return $this->page(Query::of($query)->start(0)->limit(1))->total();
    }

    /**
     * Creates a record (POST). Nested arrays become dotted keys ("officeAddress.city"); dates are formatted.
     *
     * @param array<array-key, mixed> $attributes
     */
    public function create(array $attributes): ChangeLog
    {
        return ChangeLog::fromArray($this->client->post($this->path, Payload::prepare($attributes, $this->client->config()->timezone)));
    }

    /**
     * Creates a record and reads it back.
     *
     * @param array<array-key, mixed> $attributes
     * @return TModel|null Null when the id of the new record cannot be determined from the change log.
     */
    public function createAndFetch(array $attributes): mixed
    {
        $id = $this->create($attributes)->createdId();

        return $id !== null ? $this->find($id) : null;
    }

    /**
     * Updates fields of a record (PUT {resource}/{id}).
     *
     * Firmao recommends changing one field per request: several fields are
     * accepted but tested mainly one at a time.
     *
     * @param array<array-key, mixed> $attributes
     */
    public function update(int $id, array $attributes): ChangeLog
    {
        return ChangeLog::fromArray($this->client->put($this->path . '/' . $id, Payload::prepare($attributes, $this->client->config()->timezone)));
    }

    /**
     * Marks a record as deleted ("deleted": true); it can be restored afterwards.
     */
    public function markDeleted(int $id): ChangeLog
    {
        return $this->update($id, ['deleted' => true]);
    }

    /**
     * Restores a record marked as deleted ("deleted": false).
     */
    public function restore(int $id): ChangeLog
    {
        return $this->update($id, ['deleted' => false]);
    }

    /**
     * Permanently removes an object that has no "deleted" flag (DELETE {resource}/{id}).
     */
    public function destroy(int $id): ChangeLog
    {
        return ChangeLog::fromArray($this->client->delete($this->path . '/' . $id));
    }

    /**
     * Uploads an attachment to a record (multipart POST {resource}/{id}/documentsUpload).
     */
    public function uploadAttachment(int $id, string $contents, string $fileName, ?string $description = null): ChangeLog
    {
        $fields = $description !== null ? ['description' => $description] : [];

        return ChangeLog::fromArray($this->client->upload($this->path . '/' . $id . '/documentsUpload', $contents, $fileName, $fields));
    }

    /**
     * Registers an attachment and returns the pre-signed form the file must then be posted to
     * (POST {resource}/{id}/documents/{fileName}).
     */
    public function registerAttachment(int $id, string $fileName, int $size, string $description = ''): UploadForm
    {
        $response = $this->client->post($this->path . '/' . $id . '/documents/' . rawurlencode($fileName), [
            'description' => $description,
            'isFile' => 'true',
            'name' => $fileName,
            'origin' => 'FILE',
            'size' => $size,
            'url' => '',
        ]);

        /** @var array<string, mixed> $response */
        return UploadForm::fromArray($response);
    }

    /**
     * Maps a decoded row with this resource's mapper.
     *
     * @param array<string, mixed> $row
     * @return TModel
     */
    public function map(array $row): mixed
    {
        return ($this->map)($row);
    }
}
