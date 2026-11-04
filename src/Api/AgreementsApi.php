<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\DocumentLine;
use Beziworld\Firmao\Data\Offer;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Query;
use Illuminate\Support\LazyCollection;

/**
 * Agreements (umowy, /agreements); the payload has the shape of offers with type AGREEMENT.
 */
final class AgreementsApi extends OffersApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'agreements');
    }

    /**
     * @return LazyCollection<int, Offer>
     */
    public function forCustomer(int $customerId): LazyCollection
    {
        return $this->lazy(Query::make()->where('customer', 'eq', $customerId));
    }

    public function entries(int $id): array
    {
        return array_values($this->client->transactionEntries()->forAgreement($id)->all());
    }

    /**
     * Creates an agreement (type AGREEMENT) from lines, calculating the totals.
     *
     * @param array<string, mixed> $attributes
     * @param list<DocumentLine> $lines
     */
    public function createAgreement(array $attributes, array $lines = []): ChangeLog
    {
        return $this->createDocument(self::AGREEMENT, $attributes, $lines);
    }
}
