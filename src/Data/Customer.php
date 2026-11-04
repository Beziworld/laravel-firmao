<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * Customer (kontrahent): a company or a natural person with addresses, tax identifiers and contact data.
 */
final readonly class Customer
{
    /**
     * @param list<string> $emails
     * @param list<string> $phones
     * @param list<Reference> $customerGroups
     * @param list<Dictionary> $tags
     * @param array<string, string> $customFields
     * @param list<Contact> $contacts Contact persons, filled by CustomersApi::withContacts().
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $name,
        public ?string $label,
        public ?string $nip,
        public ?string $vatUe,
        public ?string $regon,
        public ?string $krs,
        public ?Dictionary $customerType,
        public ?Dictionary $status,
        public ?Dictionary $industry,
        public ?string $ownership,
        public ?bool $naturalPerson,
        public ?Address $officeAddress,
        public ?Address $correspondenceAddress,
        public ?string $voivodeship,
        public array $emails,
        public array $phones,
        public ?string $website,
        public ?string $bankAccountNumber,
        public ?string $salePriceGroup,
        public ?string $description,
        public array $customerGroups,
        public array $tags,
        public array $customFields,
        public ?Reference $createdBy,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $updatedAt,
        public array $contacts = [],
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $timezone = Cast::TIMEZONE): self
    {
        $emails = Cast::strings($data['emails'] ?? null);
        $phones = Cast::strings($data['phones'] ?? null);

        return new self(
            id: Cast::int($data['id'] ?? null) ?? 0,
            name: Cast::string($data['name'] ?? null),
            label: Cast::string($data['label'] ?? null),
            nip: Cast::string($data['nipNumber'] ?? null),
            vatUe: Cast::string($data['vatUE'] ?? null),
            regon: Cast::string($data['identificationNumber'] ?? null),
            krs: Cast::string($data['krs'] ?? null),
            customerType: Cast::dictionary($data['customerType'] ?? null),
            status: Cast::dictionary($data['status'] ?? null),
            industry: Cast::dictionary($data['industry'] ?? null),
            ownership: Cast::string($data['ownership'] ?? null),
            naturalPerson: Cast::bool($data['naturalPerson'] ?? null),
            officeAddress: Address::fromArray($data['officeAddress'] ?? null),
            correspondenceAddress: Address::fromArray($data['correspondenceAddress'] ?? null),
            voivodeship: Cast::string($data['voivodeship'] ?? null),
            emails: $emails !== [] ? $emails : Cast::strings([$data['email'] ?? null, $data['email2'] ?? null, $data['email3'] ?? null]),
            phones: $phones !== [] ? $phones : Cast::strings([$data['phone'] ?? null, $data['phoneOther'] ?? null, $data['phoneOther2'] ?? null]),
            website: Cast::string($data['website'] ?? null),
            bankAccountNumber: Cast::string($data['bankAccountNumber'] ?? null),
            salePriceGroup: Cast::string($data['salePriceGroup'] ?? null),
            description: Cast::string($data['description'] ?? null),
            customerGroups: Cast::references($data['customerGroups'] ?? null),
            tags: Cast::dictionaries($data['tags'] ?? null),
            customFields: Cast::customFields($data['customFields'] ?? null),
            createdBy: Cast::reference($data['createdBy'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }

    /**
     * Copy with the given contact persons attached.
     *
     * @param list<Contact> $contacts
     */
    public function withContacts(array $contacts): self
    {
        return new self(...[...get_object_vars($this), 'contacts' => $contacts]);
    }

    /**
     * NIP without separators or the country prefix ("106-00-00-062" gives "1060000062").
     */
    public function normalizedNip(): ?string
    {
        if ($this->nip === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $this->nip) ?? '';

        return $digits !== '' ? $digits : null;
    }

    public function primaryEmail(): ?string
    {
        return $this->emails[0] ?? null;
    }

    public function primaryPhone(): ?string
    {
        return $this->phones[0] ?? null;
    }

    public function displayName(): string
    {
        return $this->label ?? $this->name ?? (string) $this->id;
    }
}
