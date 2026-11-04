<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\NumberingSeries;
use Beziworld\Firmao\Exceptions\ApiException;
use Beziworld\Firmao\FirmaoClient;

/**
 * Document numbering series (/invoicenumbers) and the next free number of a series.
 *
 * Object classes and their types for next(): transaction (invoice,
 * receipt, proforma, correction, bill, invoicemargin, advance_invoice),
 * agreement (agreement), offer (offer, order), storagedoc
 * (outside_income, outside_release, inside_release, inside_income,
 * warehouse_transfer). Mode is SALE or PURCHASE.
 *
 * @extends ResourceApi<NumberingSeries>
 */
final class InvoiceNumbersApi extends ResourceApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'invoicenumbers', static fn(array $data): NumberingSeries => NumberingSeries::fromArray($data));
    }

    /**
     * Next number of a series, for example next('transaction', 'proforma', 'SALE', 2).
     */
    public function next(string $objectClass, string $type, string $mode = 'SALE', int $seriesId = 1): string
    {
        $body = trim($this->client->raw('GET', 'invoicenumbers/next', [
            'objectClass' => $objectClass,
            'type' => $type,
            'mode' => strtoupper($mode),
            'id' => $seriesId,
        ])->body());
        $response = json_decode($body, true);

        if (! is_array($response)) {
            $text = is_scalar($response) ? (string) $response : trim($body, "\" \n\r\t");

            if ($text !== '') {
                return $text;
            }

            $response = [];
        }

        foreach (['number', 'nextNumber', 'value', 'data'] as $key) {
            if (is_scalar($response[$key] ?? null) && (string) $response[$key] !== '') {
                return (string) $response[$key];
            }
        }

        foreach ($response as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        throw ApiException::invalidResponse('GET invoicenumbers/next', 200, 'no number in the response');
    }

    public function nextInvoiceNumber(int $seriesId = 1): string
    {
        return $this->next('transaction', 'invoice', 'SALE', $seriesId);
    }
}
