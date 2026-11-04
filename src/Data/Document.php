<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * File or attachment stored in Firmao (documents) and the record it belongs to.
 */
final readonly class Document
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public ?int $id,
        public ?string $name,
        public ?string $contentType,
        public ?int $size,
        public ?string $description,
        public ?string $objectClass,
        public ?int $objectId,
        public ?string $objectLabel,
        public ?bool $objectDeleted,
        public ?string $url,
        public ?CarbonImmutable $createdAt,
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $timezone = Cast::TIMEZONE): self
    {
        return new self(
            id: Cast::int($data['id'] ?? null),
            name: Cast::string($data['name'] ?? null),
            contentType: Cast::string($data['contentType'] ?? null),
            size: Cast::int($data['fileSize'] ?? null),
            description: Cast::string($data['description'] ?? null),
            objectClass: Cast::string($data['objectClass'] ?? null),
            objectId: Cast::int($data['objectId'] ?? null),
            objectLabel: Cast::string($data['objectLabel'] ?? null),
            objectDeleted: Cast::bool($data['objectDeleted'] ?? null),
            url: Cast::string($data['url'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            raw: $data,
        );
    }
}
