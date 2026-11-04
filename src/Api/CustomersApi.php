<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\Contact;
use Beziworld\Firmao\Data\Customer;
use Beziworld\Firmao\Data\Transaction;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Query;
use Illuminate\Support\LazyCollection;

/**
 * Customers (kontrahenci, /customers).
 *
 * Creating a customer whose NIP or identifier already exists fails with
 * HTTP 409 duplicateValueFoundException; ApiException::duplicateIds()
 * then holds the id of the existing customer.
 *
 * @extends ResourceApi<Customer>
 */
final class CustomersApi extends ResourceApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'customers', static fn(array $data): Customer => Customer::fromArray($data, $client->config()->timezone));
    }

    /**
     * Customer by NIP; separators and a country prefix are ignored ("PL 729-107-78-43" finds "7291077843").
     */
    public function findByNip(string $nip): ?Customer
    {
        $digits = preg_replace('/\D+/', '', $nip) ?? '';

        if ($digits === '') {
            return null;
        }

        return $this->first(Query::make()->where('nipNumber', 'eq', $digits));
    }

    /**
     * Customers whose name contains the given text.
     *
     * @return LazyCollection<int, Customer>
     */
    public function search(string $name): LazyCollection
    {
        return $this->lazy(Query::make()->whereContains('name', $name));
    }

    /**
     * Contact persons of a customer.
     *
     * @return list<Contact>
     */
    public function contacts(int $customerId): array
    {
        return array_values($this->client->contacts()->forCustomer($customerId)->all());
    }

    /**
     * Copy of the customer with its contact persons loaded.
     */
    public function withContacts(Customer $customer): Customer
    {
        return $customer->withContacts($this->contacts($customer->id));
    }

    /**
     * Documents (invoices, receipts, ...) of a customer, newest first.
     *
     * @return LazyCollection<int, Transaction>
     */
    public function transactions(int $customerId): LazyCollection
    {
        return $this->client->transactions()->forCustomer($customerId);
    }
}
