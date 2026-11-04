<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * Sales note (notatka handlowa): a note, meeting, call or other activity recorded for a customer.
 */
final readonly class SalesNote
{
    /**
     * @param list<Dictionary> $tags
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?Dictionary $type,
        public ?string $description,
        public ?CarbonImmutable $date,
        public ?Reference $customer,
        public ?Reference $contact,
        public ?Reference $offer,
        public ?Reference $transaction,
        public ?Reference $project,
        public ?Reference $task,
        public array $tags,
        public ?Reference $createdBy,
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
            type: Cast::dictionary($data['type'] ?? null),
            description: Cast::string($data['description'] ?? null),
            date: Cast::dateTime($data['date'] ?? null, $timezone),
            customer: Cast::reference($data['customer'] ?? null),
            contact: Cast::reference($data['contact'] ?? null),
            offer: Cast::reference($data['offer'] ?? null),
            transaction: Cast::reference($data['transaction'] ?? null),
            project: Cast::reference($data['project'] ?? null),
            task: Cast::reference($data['task'] ?? null),
            tags: Cast::dictionaries($data['tags'] ?? null),
            createdBy: Cast::reference($data['createdBy'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }
}
