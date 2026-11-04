<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Beziworld\Firmao\Support\Vat;
use Carbon\CarbonImmutable;

/**
 * Sales or purchase document (transakcja): invoice, receipt, pro forma, correction, bill, margin or advance invoice.
 *
 * "type" holds INVOICE, RECEIPT, PROFORMA, CORRECTION, BILL, INVOICEMARGIN
 * or ADVANCE_INVOICE; "mode" SALE or PURCHASE. Lines are present when the
 * response embeds "transactionEntries"; TransactionsApi::withEntries()
 * loads them otherwise.
 */
final readonly class Transaction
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
        public ?Reference $customer,
        public ?string $customerName,
        public ?string $nip,
        public ?Address $customerAddress,
        public ?string $currency,
        public ?string $netTotal,
        public ?string $vatTotal,
        public ?string $grossTotal,
        public ?string $paidValue,
        public ?string $remainingValue,
        public ?bool $paid,
        public ?string $paymentStatus,
        public ?string $paymentType,
        public ?bool $calculateFromGross,
        public ?CarbonImmutable $transactionDate,
        public ?CarbonImmutable $invoiceDate,
        public ?CarbonImmutable $paymentDate,
        public ?string $issuingPerson,
        public ?string $template,
        public ?string $correctedNumber,
        public ?string $correctionCause,
        public ?Reference $warehouse,
        public ?Reference $bankAccount,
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
            number: Cast::string($data['transactionNumber'] ?? $data['documentNumber'] ?? null),
            type: Cast::string($data['type'] ?? null),
            mode: Cast::string($data['mode'] ?? null),
            customer: Cast::reference($data['customer'] ?? null),
            customerName: Cast::string($data['customerName'] ?? null),
            nip: Cast::string($data['nipNumber'] ?? null),
            customerAddress: Address::fromArray($data['customerAddress'] ?? null),
            currency: Cast::string($data['currency'] ?? null),
            netTotal: Cast::decimal($data['transactionNettoPrice'] ?? null),
            vatTotal: Cast::decimal($data['transactionVatPrice'] ?? null),
            grossTotal: Cast::decimal($data['transactionBruttoPrice'] ?? null),
            paidValue: Cast::decimal($data['paidValue'] ?? null),
            remainingValue: Cast::decimal($data['restOfPaidValue'] ?? null),
            paid: Cast::bool($data['paid'] ?? null),
            paymentStatus: Cast::string($data['paymentStatus'] ?? null),
            paymentType: Cast::string($data['paymentType'] ?? null),
            calculateFromGross: Cast::bool($data['calculateFromGross'] ?? null),
            transactionDate: Cast::date($data['transactionDate'] ?? null, $timezone),
            invoiceDate: Cast::date($data['invoiceDate'] ?? null, $timezone),
            paymentDate: Cast::date($data['paymentDate'] ?? null, $timezone),
            issuingPerson: Cast::string($data['issuingPerson'] ?? null),
            template: Cast::string($data['lastSelectedInvoiceReport'] ?? null),
            correctedNumber: Cast::string($data['connectedDocNumber'] ?? null),
            correctionCause: Cast::string($data['correctionCause'] ?? null),
            warehouse: Cast::reference($data['warehouse'] ?? null),
            bankAccount: Cast::reference($data['bankAccount'] ?? null),
            entries: TransactionEntry::listFrom($data['transactionEntries'] ?? null, $timezone),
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

    public function isSale(): bool
    {
        return $this->mode === 'SALE';
    }

    public function isCorrection(): bool
    {
        return $this->type === 'CORRECTION';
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
