<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\Contact;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Query;
use Illuminate\Support\LazyCollection;

/**
 * Contact persons (osoby kontaktowe, /contacts). A new contact requires the "customer" id.
 *
 * @extends ResourceApi<Contact>
 */
final class ContactsApi extends ResourceApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'contacts', static fn(array $data): Contact => Contact::fromArray($data, $client->config()->timezone));
    }

    /**
     * @return LazyCollection<int, Contact>
     */
    public function forCustomer(int $customerId): LazyCollection
    {
        return $this->lazy(Query::make()->where('customer', 'eq', $customerId));
    }

    /**
     * Contact with the given e-mail address.
     */
    public function findByEmail(string $email): ?Contact
    {
        return $this->first(Query::make()->whereContains('emails', $email));
    }
}
