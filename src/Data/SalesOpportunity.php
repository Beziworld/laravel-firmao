<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * Sales opportunity (szansa sprzedaży, deal) moving through the stages of a selling process.
 */
final readonly class SalesOpportunity
{
    /**
     * @param list<Reference> $observers
     * @param list<Dictionary> $tags
     * @param array<string, string> $customFields
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $label,
        public ?string $status,
        public ?Dictionary $stage,
        public ?Dictionary $sellingProcess,
        public ?Dictionary $acquisitionMethod,
        public ?Reference $customer,
        public ?Reference $responsibleUser,
        public array $observers,
        public ?string $value,
        public ?string $netValue,
        public ?string $valueInPln,
        public ?string $currency,
        public ?CarbonImmutable $salesDate,
        public ?CarbonImmutable $nextContactDate,
        public ?string $resignationCause,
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
        $resignation = $data['resignationCause'] ?? null;

        return new self(
            id: Cast::int($data['id'] ?? null) ?? 0,
            label: Cast::string($data['label'] ?? null),
            status: Cast::string($data['status'] ?? null) ?? Cast::dictionary($data['status'] ?? null)?->key,
            stage: Cast::dictionary($data['stage'] ?? null),
            sellingProcess: Cast::dictionary($data['sellingProcess'] ?? null),
            acquisitionMethod: Cast::dictionary($data['acquisitionMethod'] ?? null),
            customer: Cast::reference($data['customer'] ?? null),
            responsibleUser: Cast::reference($data['responsibleUser'] ?? null),
            observers: Cast::references($data['observers'] ?? null),
            value: Cast::decimal($data['salesOpportunityValue'] ?? null),
            netValue: Cast::decimal($data['salesOpportunityNetValue'] ?? null),
            valueInPln: Cast::decimal($data['salesOpportunityValueInPLN'] ?? null),
            currency: Cast::string($data['currency'] ?? null),
            salesDate: Cast::date($data['salesDate'] ?? null, $timezone),
            nextContactDate: Cast::dateTime($data['nextContactDate'] ?? null, $timezone),
            resignationCause: Cast::string($resignation) ?? Cast::dictionary($resignation)?->label(),
            tags: Cast::dictionaries($data['tags'] ?? null),
            customFields: Cast::customFields($data['customFields'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }

    public function isOpen(): bool
    {
        return $this->status === 'OPEN';
    }
}
