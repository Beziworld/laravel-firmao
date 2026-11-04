<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Beziworld\Firmao\Support\Vat;
use Carbon\CarbonImmutable;

/**
 * Offer, order or agreement (oferta, zamówienie, umowa).
 *
 * "type" is OFFER, ORDER or AGREEMENT and "mode" SALE or PURCHASE. The
 * status ("offerStatus", or "agreementStatus" for agreements) is either a
 * plain key (NEW, SENT, DURING_NEGOTIATIONS, ACCEPTED, REJECTED, EXECUTED)
 * or an organization-specific dictionary entry.
 */
final readonly class Offer
{
    /**
     * @param list<TransactionEntry> $entries
     * @param list<Dictionary> $tags
     * @param array<string, string> $customFields
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $number,
        public ?string $type,
        public ?string $mode,
        public ?Dictionary $status,
        public ?Reference $customer,
        public ?string $customerName,
        public ?string $nip,
        public ?Address $customerAddress,
        public ?Reference $contact,
        public ?string $currency,
        public ?string $netTotal,
        public ?string $vatTotal,
        public ?string $grossTotal,
        public ?string $paymentType,
        public ?int $daysToDueDate,
        public ?CarbonImmutable $date,
        public ?CarbonImmutable $validFrom,
        public ?CarbonImmutable $validTo,
        public ?CarbonImmutable $paymentDate,
        public ?string $issuingPerson,
        public ?string $template,
        public ?Reference $salesOpportunity,
        public ?Reference $warehouse,
        public array $entries,
        public array $tags,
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
            number: Cast::string($data['number'] ?? $data['documentNumber'] ?? null),
            type: Cast::string($data['type'] ?? null),
            mode: Cast::string($data['mode'] ?? null),
            status: Cast::dictionary($data['offerStatus'] ?? $data['agreementStatus'] ?? null),
            customer: Cast::reference($data['customer'] ?? null),
            customerName: Cast::string($data['customerName'] ?? null),
            nip: Cast::string($data['nipNumber'] ?? null),
            customerAddress: Address::fromArray($data['customerAddress'] ?? null),
            contact: Cast::reference($data['contact'] ?? null),
            currency: Cast::string($data['currency'] ?? null),
            netTotal: Cast::decimal($data['nettoPrice'] ?? null),
            vatTotal: Cast::decimal($data['vatPrice'] ?? null),
            grossTotal: Cast::decimal($data['bruttoPrice'] ?? null),
            paymentType: Cast::string($data['paymentType'] ?? null),
            daysToDueDate: Cast::int($data['daysToDueDate'] ?? null),
            date: Cast::date($data['offerDate'] ?? $data['agreementDate'] ?? $data['documentDate'] ?? null, $timezone),
            validFrom: Cast::date($data['validFrom'] ?? null, $timezone),
            validTo: Cast::date($data['validTo'] ?? null, $timezone),
            paymentDate: Cast::date($data['paymentDate'] ?? null, $timezone),
            issuingPerson: Cast::string($data['issuingPerson'] ?? null),
            template: Cast::string($data['lastSelectedInvoiceReport'] ?? null),
            salesOpportunity: Cast::reference($data['salesOpportunity'] ?? null),
            warehouse: Cast::reference($data['warehouse'] ?? null),
            entries: TransactionEntry::listFrom($data['entries'] ?? $data['transactionEntries'] ?? null, $timezone),
            tags: Cast::dictionaries($data['tags'] ?? null),
            customFields: Cast::customFields($data['customFields'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }

    /**
     * Copy with the given lines.
     *
     * @param list<TransactionEntry> $entries
     */
    public function withEntries(array $entries): self
    {
        return new self(...[...get_object_vars($this), 'entries' => $entries]);
    }

    public function isOrder(): bool
    {
        return $this->type === 'ORDER';
    }

    public function isAgreement(): bool
    {
        return $this->type === 'AGREEMENT';
    }

    /**
     * Totals per VAT rate calculated from the lines.
     *
     * @return list<VatRateTotal>
     */
    public function vatSummary(): array
    {
        return Vat::summarize($this->entries);
    }
}
