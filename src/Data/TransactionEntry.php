<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * Line of an invoice, offer, order, agreement or stock document (transactionentries).
 *
 * Amounts are decimal strings with two decimal places, quantities with three.
 */
final readonly class TransactionEntry
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public ?int $id,
        public ?Reference $product,
        public ?string $name,
        public ?string $productCode,
        public string $quantity,
        public ?string $unit,
        public ?string $unitNetPrice,
        public ?string $unitGrossPrice,
        public ?string $netPrice,
        public ?string $vatPrice,
        public ?string $grossPrice,
        public ?string $vatRate,
        public ?string $discount,
        public ?string $mode,
        public ?string $type,
        public ?Reference $transaction,
        public ?Reference $offer,
        public ?Reference $storageDoc,
        public ?Reference $warehouse,
        public ?CarbonImmutable $entryDate,
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $timezone = Cast::TIMEZONE): self
    {
        $product = $data['product'] ?? null;
        $name = Cast::string($data['name'] ?? null);

        if (is_string($product) && ! is_numeric($product)) {
            // A text product denotes a free-text line not linked to the catalogue.
            $name ??= $product;
            $product = null;
        }

        return new self(
            id: Cast::int($data['id'] ?? null),
            product: Cast::reference($product),
            name: $name ?? (is_array($product) ? Cast::string($product['name'] ?? $product['label'] ?? null) : null),
            productCode: Cast::string($data['productCode'] ?? null),
            quantity: Cast::decimal($data['quantity'] ?? null, 3) ?? '0.000',
            unit: Cast::string($data['unit'] ?? null),
            unitNetPrice: Cast::decimal($data['unitNettoPrice'] ?? null),
            unitGrossPrice: Cast::decimal($data['unitBruttoPrice'] ?? null),
            netPrice: Cast::decimal($data['nettoPrice'] ?? null),
            vatPrice: Cast::decimal($data['vatPrice'] ?? null),
            grossPrice: Cast::decimal($data['bruttoPrice'] ?? null),
            vatRate: Cast::decimal($data['vatPercent'] ?? null),
            discount: Cast::decimal($data['discount'] ?? null),
            mode: Cast::string($data['mode'] ?? null),
            type: Cast::string($data['type'] ?? null),
            transaction: Cast::reference($data['transaction'] ?? null),
            offer: Cast::reference($data['offer'] ?? null),
            storageDoc: Cast::reference($data['storageDoc'] ?? null),
            warehouse: Cast::reference($data['warehouse'] ?? null),
            entryDate: Cast::date($data['entryDate'] ?? null, $timezone),
            raw: $data,
        );
    }

    /**
     * @param mixed $rows Decoded "transactionEntries" or "entries" list.
     * @return list<self>
     */
    public static function listFrom(mixed $rows, string $timezone = Cast::TIMEZONE): array
    {
        return array_map(static fn(array $row): self => self::fromArray($row, $timezone), Cast::rows($rows));
    }
}
