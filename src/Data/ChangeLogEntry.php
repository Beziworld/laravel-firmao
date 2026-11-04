<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;

/**
 * One change reported by Firmao after a write: a created object (CREATE), a changed property (CHANGE) or a link (ATTACH).
 */
final readonly class ChangeLogEntry
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public string $modification,
        public ?string $objectClass,
        public ?int $objectId,
        public ?string $objectLabel,
        public ?string $property,
        public ?string $oldValue,
        public ?string $newValue,
        public ?int $newValueId,
        public ?string $newValueClass,
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $newValueId = Cast::int($data['newValueId'] ?? null);

        return new self(
            modification: Cast::string($data['modification'] ?? null) ?? '',
            objectClass: Cast::string($data['objectClass'] ?? null),
            objectId: Cast::int($data['objectId'] ?? null),
            objectLabel: Cast::string($data['objectLabel'] ?? null),
            property: Cast::string($data['property'] ?? null),
            oldValue: Cast::string($data['oldValueDisplay'] ?? null),
            newValue: Cast::string($data['newValueDisplay'] ?? null),
            newValueId: $newValueId !== null && $newValueId > 0 ? $newValueId : null,
            newValueClass: Cast::string($data['newValueClass'] ?? null),
            raw: $data,
        );
    }
}
