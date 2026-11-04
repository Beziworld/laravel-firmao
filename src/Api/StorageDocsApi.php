<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\DocumentLine;
use Beziworld\Firmao\Data\StorageDoc;
use Beziworld\Firmao\Data\TransactionEntry;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\DocumentTotals;
use Beziworld\Firmao\Support\Query;

/**
 * Stock documents (dokumenty magazynowe, /storagedocs): PZ, WZ, PW, RW, MM and corrections.
 *
 * "warehouse" is required when the organization uses several warehouses;
 * a transfer (WAREHOUSE_TRANSFER) also needs "sourceWarehouse". Customer
 * fields are ignored for internal documents.
 *
 * @extends ResourceApi<StorageDoc>
 */
final class StorageDocsApi extends ResourceApi
{
    public const string OUTSIDE_INCOME = 'OUTSIDE_INCOME';

    public const string OUTSIDE_RELEASE = 'OUTSIDE_RELEASE';

    public const string INSIDE_INCOME = 'INSIDE_INCOME';

    public const string INSIDE_RELEASE = 'INSIDE_RELEASE';

    public const string WAREHOUSE_TRANSFER = 'WAREHOUSE_TRANSFER';

    public const string OUTSIDE_INCOME_CORRECTION = 'OUTSIDE_INCOME_CORRECTION';

    public const string OUTSIDE_RELEASE_CORRECTION = 'OUTSIDE_RELEASE_CORRECTION';

    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'storagedocs', static fn(array $data): StorageDoc => StorageDoc::fromArray($data, $client->config()->timezone));
    }

    /**
     * Creates a stock document from lines, calculating the totals.
     *
     * @param array<string, mixed> $attributes storageDocNumber, storagedocDate, invoiceDate, warehouse, customer, ...
     * @param list<DocumentLine> $lines
     */
    public function createDocument(string $type, array $attributes, array $lines): ChangeLog
    {
        $totals = DocumentTotals::of($lines);

        $payload = [
            'type' => $type,
            'currency' => 'PLN',
            'storageDocNettoPrice' => $totals->net,
            'storageDocVatPrice' => $totals->vat,
            'storageDocBruttoPrice' => $totals->gross,
            ...$attributes,
        ];
        $payload['transactionEntries'] = array_map(static fn(DocumentLine $line): array => $line->toArray(), $lines);

        return $this->create($payload);
    }

    /**
     * Moves goods between warehouses (MM).
     *
     * @param array<string, mixed> $attributes
     * @param list<DocumentLine> $lines
     */
    public function transfer(int $fromWarehouse, int $toWarehouse, array $attributes, array $lines): ChangeLog
    {
        return $this->createDocument(self::WAREHOUSE_TRANSFER, ['sourceWarehouse' => $fromWarehouse, 'warehouse' => $toWarehouse, ...$attributes], $lines);
    }

    /**
     * @return list<TransactionEntry>
     */
    public function entries(int $storageDocId): array
    {
        return array_values($this->client->transactionEntries()->forStorageDoc($storageDocId)->all());
    }

    /**
     * Documents of one warehouse, newest first.
     *
     * @return \Illuminate\Support\LazyCollection<int, StorageDoc>
     */
    public function forWarehouse(int $warehouseId): \Illuminate\Support\LazyCollection
    {
        return $this->lazy(Query::make()->where('warehouse', 'eq', $warehouseId)->orderByDesc('storagedocDate'));
    }
}
