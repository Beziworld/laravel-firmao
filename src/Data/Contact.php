<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * Contact person (osoba kontaktowa) of a customer.
 */
final readonly class Contact
{
    /**
     * @param list<string> $emails
     * @param list<string> $phones
     * @param list<Dictionary> $tags
     * @param array<string, string> $customFields
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $label,
        public ?string $position,
        public ?string $department,
        public ?Reference $customer,
        public array $emails,
        public array $phones,
        public ?string $description,
        public ?Address $address,
        public array $tags,
        public array $customFields,
        public ?CarbonImmutable $nextContactDate,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $updatedAt,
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
            firstName: Cast::string($data['firstName'] ?? null),
            lastName: Cast::string($data['lastName'] ?? null),
            label: Cast::string($data['label'] ?? null),
            position: Cast::string($data['position'] ?? null),
            department: Cast::string($data['departament'] ?? $data['department'] ?? null),
            customer: Cast::reference($data['customer'] ?? null),
            emails: $emails !== [] ? $emails : Cast::strings([$data['email'] ?? null, $data['email2'] ?? null, $data['email3'] ?? null]),
            phones: $phones !== [] ? $phones : Cast::strings([$data['phone'] ?? null, $data['phoneOther'] ?? null, $data['phoneOther2'] ?? null]),
            description: Cast::string($data['description'] ?? null),
            address: Address::fromArray($data['address'] ?? null),
            tags: Cast::dictionaries($data['tags'] ?? null),
            customFields: Cast::customFields($data['customFields'] ?? null),
            nextContactDate: Cast::dateTime($data['nextContactDate'] ?? null, $timezone),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }

    public function fullName(): string
    {
        $name = trim(($this->firstName ?? '') . ' ' . ($this->lastName ?? ''));

        return $name !== '' ? $name : ($this->label ?? (string) $this->id);
    }
}
