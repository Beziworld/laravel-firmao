<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * Stock document (dokument magazynowy).
 *
 * "type" is OUTSIDE_INCOME (PZ), OUTSIDE_RELEASE (WZ), INSIDE_INCOME (PW),
 * INSIDE_RELEASE (RW), WAREHOUSE_TRANSFER (MM), OUTSIDE_INCOME_CORRECTION
 * or OUTSIDE_RELEASE_CORRECTION.
 */
final readonly class StorageDoc
{
    /**
     * @param list<TransactionEntry> $entries
     * @param array<string, string> $customFields
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $number,
        public ?string $type,
        public ?Reference $warehouse,
        public ?Reference $sourceWarehouse,
        public ?Reference $customer,
        public ?string $customerName,
        public ?string $nip,
        public ?string $currency,
        public ?string $netTotal,
        public ?string $vatTotal,
        public ?string $grossTotal,
        public ?CarbonImmutable $date,
        public ?CarbonImmutable $invoiceDate,
        public ?string $issuingPerson,
        public ?string $stockUpdate,
        public array $entries,
        public array $customFields,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $updatedAt,
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $timezone = Cast::TIMEZONE): self
    {
        return new self(
            id: Cast::int($data['id'] ?? null) ?? 0,
            number: Cast::string($data['storageDocNumber'] ?? $data['documentNumber'] ?? null),
            type: Cast::string($data['type'] ?? null),
            warehouse: Cast::reference($data['warehouse'] ?? null),
            sourceWarehouse: Cast::reference($data['sourceWarehouse'] ?? null),
            customer: Cast::reference($data['customer'] ?? null),
            customerName: Cast::string($data['customerName'] ?? null),
            nip: Cast::string($data['nipNumber'] ?? null),
            currency: Cast::string($data['currency'] ?? null),
            netTotal: Cast::decimal($data['storageDocNettoPrice'] ?? null),
            vatTotal: Cast::decimal($data['storageDocVatPrice'] ?? null),
            grossTotal: Cast::decimal($data['storageDocBruttoPrice'] ?? null),
            date: Cast::date($data['storagedocDate'] ?? $data['documentDate'] ?? null, $timezone),
            invoiceDate: Cast::date($data['invoiceDate'] ?? null, $timezone),
            issuingPerson: Cast::string($data['issuingPerson'] ?? null),
            stockUpdate: Cast::string($data['storageStateUpdate'] ?? null),
            entries: TransactionEntry::listFrom($data['transactionEntries'] ?? null, $timezone),
            customFields: Cast::customFields($data['customFields'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }
}
