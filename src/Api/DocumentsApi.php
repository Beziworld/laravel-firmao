<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\Document;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Query;
use Illuminate\Support\LazyCollection;

/**
 * Files and attachments (/documents). Attachments are removed with DELETE (destroy()) and cannot be restored.
 *
 * @extends ResourceApi<Document>
 */
final class DocumentsApi extends ResourceApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'documents', static fn(array $data): Document => Document::fromArray($data, $client->config()->timezone));
    }

    /**
     * Attachments of one record, for example forObject('customer', 51).
     *
     * @return LazyCollection<int, Document>
     */
    public function forObject(string $objectClass, int $objectId): LazyCollection
    {
        return $this->lazy(Query::make()->where('objectClass', 'eq', $objectClass)->where('objectId', 'eq', $objectId));
    }
}
