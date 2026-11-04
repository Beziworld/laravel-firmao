<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\SalesOpportunity;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Query;
use Illuminate\Support\LazyCollection;

/**
 * Sales opportunities (szanse sprzedaży, /salesopportunities). "label" and "currency" are required.
 *
 * @extends ResourceApi<SalesOpportunity>
 */
final class SalesOpportunitiesApi extends ResourceApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'salesopportunities', static fn(array $data): SalesOpportunity => SalesOpportunity::fromArray($data, $client->config()->timezone));
    }

    /**
     * @return LazyCollection<int, SalesOpportunity>
     */
    public function forCustomer(int $customerId): LazyCollection
    {
        return $this->lazy(Query::make()->where('customer', 'eq', $customerId));
    }

    /**
     * @return LazyCollection<int, SalesOpportunity>
     */
    public function open(): LazyCollection
    {
        return $this->lazy(Query::make()->where('status', 'eq', 'OPEN'));
    }

    /**
     * Moves the opportunity to another stage of its selling process (stage key, for example "2").
     */
    public function moveToStage(int $id, string $stage): ChangeLog
    {
        return $this->update($id, ['stage' => $stage]);
    }
}
