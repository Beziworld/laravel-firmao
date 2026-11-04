<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * Task (zadanie), optionally linked to a project, customer or sales opportunity.
 *
 * The status is a dictionary entry whose key is WAITING, IN_PROGRESS,
 * CLOSED or an organization-specific value; its group (OPEN or CLOSED)
 * tells whether the task is finished. Priority is numeric (100, 200, 300).
 */
final readonly class Task
{
    /**
     * @param list<Reference> $responsibleUsers
     * @param list<Dictionary> $tags
     * @param array<string, string> $customFields
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $name,
        public ?string $description,
        public ?Dictionary $status,
        public ?Dictionary $category,
        public ?string $taskType,
        public ?int $priority,
        public ?int $percentDone,
        public ?Reference $project,
        public ?Reference $customer,
        public ?Reference $contact,
        public ?Reference $salesOpportunity,
        public ?Reference $parent,
        public array $responsibleUsers,
        public ?string $estimatedHours,
        public ?CarbonImmutable $plannedStart,
        public ?CarbonImmutable $plannedEnd,
        public ?CarbonImmutable $actualStart,
        public ?CarbonImmutable $actualEnd,
        public array $tags,
        public array $customFields,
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
            name: Cast::string($data['name'] ?? null),
            description: Cast::string($data['description'] ?? null),
            status: Cast::dictionary($data['status'] ?? null),
            category: Cast::dictionary($data['category'] ?? null),
            taskType: Cast::string($data['taskType'] ?? null),
            priority: Cast::int($data['priority'] ?? null),
            percentDone: Cast::int($data['percentDone'] ?? null),
            project: Cast::reference($data['project'] ?? null),
            customer: Cast::reference($data['customer'] ?? null),
            contact: Cast::reference($data['contact'] ?? null),
            salesOpportunity: Cast::reference($data['salesOpportunity'] ?? null),
            parent: Cast::reference($data['parent'] ?? null),
            responsibleUsers: Cast::references($data['responsibleUsers'] ?? null),
            estimatedHours: Cast::decimal($data['estimatedHours'] ?? null),
            plannedStart: Cast::dateTime($data['plannedStartDate'] ?? null, $timezone),
            plannedEnd: Cast::dateTime($data['plannedEndDate'] ?? null, $timezone),
            actualStart: Cast::dateTime($data['actualStartDate'] ?? null, $timezone),
            actualEnd: Cast::dateTime($data['actualEndDate'] ?? null, $timezone),
            tags: Cast::dictionaries($data['tags'] ?? null),
            customFields: Cast::customFields($data['customFields'] ?? null),
            createdBy: Cast::reference($data['createdBy'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }

    /**
     * Whether the status belongs to the CLOSED group.
     */
    public function isClosed(): bool
    {
        return $this->status?->group === 'CLOSED' || $this->status?->is('CLOSED') === true;
    }
}
