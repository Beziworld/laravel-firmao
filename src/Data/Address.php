<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;

/**
 * Postal address (officeAddress, correspondenceAddress, customerAddress, ...).
 */
final readonly class Address
{
    public function __construct(
        public ?string $street,
        public ?string $postCode,
        public ?string $city,
        public ?string $country,
        public ?string $county,
    ) {}

    public static function fromArray(mixed $data): ?self
    {
        if (! is_array($data) || $data === []) {
            return null;
        }

        return new self(
            street: Cast::string($data['street'] ?? null),
            postCode: Cast::string($data['postCode'] ?? null),
            city: Cast::string($data['city'] ?? null),
            country: Cast::string($data['country'] ?? null),
            county: Cast::string($data['county'] ?? null),
        );
    }

    /**
     * Payload keys of the address under a prefix, for example ["officeAddress.city" => "Pruszków", ...].
     *
     * @return array<string, string|null>
     */
    public function toPayload(string $prefix): array
    {
        return [
            $prefix . '.street' => $this->street,
            $prefix . '.postCode' => $this->postCode,
            $prefix . '.city' => $this->city,
            $prefix . '.country' => $this->country,
            $prefix . '.county' => $this->county,
        ];
    }

    public function __toString(): string
    {
        return trim(implode(', ', array_filter([$this->street, trim(($this->postCode ?? '') . ' ' . ($this->city ?? '')), $this->country], static fn(?string $part): bool => $part !== null && $part !== '')));
    }
}
