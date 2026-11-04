<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\DocumentLine;
use Beziworld\Firmao\Data\TransactionEntry;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Query;
use Illuminate\Support\LazyCollection;

/**
 * Lines of documents (/transactionentries): invoices, offers, orders, agreements and stock documents.
 *
 * New lines are added to an existing document with POST; they are removed
 * with DELETE (destroy()) and cannot be restored.
 *
 * @extends ResourceApi<TransactionEntry>
 */
final class TransactionEntriesApi extends ResourceApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'transactionentries', static fn(array $data): TransactionEntry => TransactionEntry::fromArray($data, $client->config()->timezone));
    }

    /**
     * @return LazyCollection<int, TransactionEntry>
     */
    public function forTransaction(int $transactionId): LazyCollection
    {
        return $this->lazy(Query::make()->where('transaction', 'eq', $transactionId));
    }

    /**
     * @return LazyCollection<int, TransactionEntry>
     */
    public function forOffer(int $offerId): LazyCollection
    {
        return $this->lazy(Query::make()->where('offer', 'eq', $offerId));
    }

    /**
     * @return LazyCollection<int, TransactionEntry>
     */
    public function forAgreement(int $agreementId): LazyCollection
    {
        return $this->lazy(Query::make()->where('agreement', 'eq', $agreementId));
    }

    /**
     * @return LazyCollection<int, TransactionEntry>
     */
    public function forStorageDoc(int $storageDocId): LazyCollection
    {
        return $this->lazy(Query::make()->where('storageDoc', 'eq', $storageDocId));
    }

    /**
     * Adds a line to an existing document.
     *
     * @param string $documentField One of "transaction", "offer", "agreement" or "storageDoc".
     * @param array<string, mixed> $attributes Further entry fields: entryDate (the document date), warehouse, mode (SALE or PURCHASE).
     */
    public function addTo(string $documentField, int $documentId, DocumentLine $line, array $attributes = []): ChangeLog
    {
        return $this->create([$documentField => $documentId, ...$line->toArray(), ...$attributes]);
    }
}
