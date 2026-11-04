<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * Project (projekt) with its team, budget and planned versus actual figures.
 */
final readonly class Project
{
    /**
     * @param list<Reference> $managers
     * @param list<Reference> $teamMembers
     * @param list<Dictionary> $tags
     * @param array<string, string> $customFields
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $name,
        public ?string $description,
        public ?Reference $customer,
        public array $managers,
        public array $teamMembers,
        public ?string $budget,
        public ?string $plannedCost,
        public ?string $plannedIncome,
        public ?string $actualCost,
        public ?string $income,
        public ?bool $approved,
        public ?CarbonImmutable $startDate,
        public ?CarbonImmutable $endDate,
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
            name: Cast::string($data['name'] ?? null),
            description: Cast::string($data['description'] ?? null),
            customer: Cast::reference($data['customer'] ?? null),
            managers: Cast::references($data['managers'] ?? null),
            teamMembers: Cast::references($data['teamMembers'] ?? null),
            budget: Cast::decimal($data['budget'] ?? null),
            plannedCost: Cast::decimal($data['plannedCost'] ?? null),
            plannedIncome: Cast::decimal($data['plannedIncome'] ?? null),
            actualCost: Cast::decimal($data['actualCost'] ?? null),
            income: Cast::decimal($data['income'] ?? null),
            approved: Cast::bool($data['approved'] ?? null),
            startDate: Cast::dateTime($data['startDate'] ?? null, $timezone),
            endDate: Cast::dateTime($data['endDate'] ?? null, $timezone),
            tags: Cast::dictionaries($data['tags'] ?? null),
            customFields: Cast::customFields($data['customFields'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }
}
