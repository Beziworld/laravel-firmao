<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\DocumentLine;
use Beziworld\Firmao\Data\Offer;
use Beziworld\Firmao\Data\Pdf;
use Beziworld\Firmao\Data\TransactionEntry;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\DocumentTotals;
use Beziworld\Firmao\Support\Query;
use Illuminate\Support\LazyCollection;

/**
 * Offers and orders (/offers). The document "number" is required and must be unique.
 *
 * @extends ResourceApi<Offer>
 */
class OffersApi extends ResourceApi
{
    public const string OFFER = 'OFFER';

    public const string ORDER = 'ORDER';

    public const string AGREEMENT = 'AGREEMENT';

    /** Statuses documented for offers: NEW, SENT, DURING_NEGOTIATIONS, ACCEPTED, REJECTED, EXECUTED. */
    public const array STATUSES = ['NEW', 'SENT', 'DURING_NEGOTIATIONS', 'ACCEPTED', 'REJECTED', 'EXECUTED'];

    public function __construct(FirmaoClient $client, string $path = 'offers')
    {
        parent::__construct($client, $path, static fn(array $data): Offer => Offer::fromArray($data, $client->config()->timezone));
    }

    /**
     * Offers and orders of a customer, newest first.
     *
     * @return LazyCollection<int, Offer>
     */
    public function forCustomer(int $customerId): LazyCollection
    {
        return $this->lazy(Query::make()->where('customer', 'eq', $customerId)->orderByDesc('offerDate'));
    }

    /**
     * Orders only (type ORDER).
     *
     * @param Query|array<array-key, mixed> $query
     * @return LazyCollection<int, Offer>
     */
    public function orders(Query|array $query = []): LazyCollection
    {
        return $this->lazy(Query::of($query)->where('type', 'eq', self::ORDER));
    }

    /**
     * Lines of the document.
     *
     * @return list<TransactionEntry>
     */
    public function entries(int $id): array
    {
        return array_values($this->client->transactionEntries()->forOffer($id)->all());
    }

    public function withEntries(Offer $offer): Offer
    {
        return $offer->withEntries($this->entries($offer->id));
    }

    /**
     * Creates an offer (type OFFER) from lines, calculating the totals.
     *
     * @param array<string, mixed> $attributes number (required, unique), customer or customerName, offerDate, validFrom, ...
     * @param list<DocumentLine> $lines
     */
    public function createOffer(array $attributes, array $lines = []): ChangeLog
    {
        return $this->createDocument(self::OFFER, $attributes, $lines);
    }

    /**
     * Creates an order (type ORDER) from lines, calculating the totals.
     *
     * @param array<string, mixed> $attributes
     * @param list<DocumentLine> $lines
     */
    public function createOrder(array $attributes, array $lines = []): ChangeLog
    {
        return $this->createDocument(self::ORDER, $attributes, $lines);
    }

    /**
     * @param array<string, mixed> $attributes
     * @param list<DocumentLine> $lines
     */
    public function createDocument(string $type, array $attributes, array $lines = []): ChangeLog
    {
        $payload = ['type' => $type, 'mode' => 'SALE', 'currency' => 'PLN'];

        if ($lines !== []) {
            $totals = DocumentTotals::of($lines);
            $payload += ['nettoPrice' => $totals->net, 'vatPrice' => $totals->vat, 'bruttoPrice' => $totals->gross];
        }

        $payload = [...$payload, ...$attributes];

        if ($lines !== []) {
            $payload['entries'] = array_map(static fn(DocumentLine $line): array => $line->toArray(), $lines);
        }

        return $this->create($payload);
    }

    /**
     * Changes the status (offerStatus) of an offer or order.
     */
    public function setStatus(int $id, string $status): ChangeLog
    {
        return $this->update($id, ['offerStatus' => $status]);
    }

    /**
     * Downloads the PDF of an offer, order or agreement
     * (GET reports/invoices/offer/{template}/{fileName}.pdf?id={id}).
     */
    public function pdf(int $id, string $template = 'Oferta', ?string $fileName = null): Pdf
    {
        $fileName = TransactionsApi::fileName($fileName ?? 'oferta-' . $id);

        return $this->client->pdf(
            'reports/invoices/offer/' . rawurlencode($template) . '/' . rawurlencode($fileName),
            ['id' => $id],
            $fileName,
        );
    }

    /**
     * Downloads the PDF with the last template used for the document and its number as the file name.
     */
    public function pdfFor(Offer $offer): Pdf
    {
        return $this->pdf($offer->id, $offer->template ?? 'Oferta', $offer->number !== null ? 'oferta-' . $offer->number : null);
    }
}
