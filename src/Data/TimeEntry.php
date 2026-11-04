<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;
use Carbon\CarbonImmutable;

/**
 * Working time or leave entry (czas pracy) of a user.
 *
 * "type" is TASK, LEAVE or another organization-specific type. An entry
 * started without an end ("dateTimeTo" null) is still running.
 */
final readonly class TimeEntry
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public int $id,
        public ?string $type,
        public ?Reference $user,
        public ?Reference $task,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public ?int $durationSeconds,
        public ?string $leaveType,
        public ?string $leaveStatus,
        public ?string $description,
        public ?bool $remote,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $updatedAt,
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $timezone = Cast::TIMEZONE): self
    {
        $duration = $data['duration'] ?? null;
        $millis = is_array($duration) ? Cast::int($duration['millis'] ?? null) : Cast::int($duration);

        return new self(
            id: Cast::int($data['id'] ?? null) ?? 0,
            type: Cast::string($data['type'] ?? null),
            user: Cast::reference($data['user'] ?? null),
            task: Cast::reference($data['task'] ?? null),
            from: Cast::dateTime($data['dateTimeFrom'] ?? null, $timezone),
            to: Cast::dateTime($data['dateTimeTo'] ?? null, $timezone),
            durationSeconds: $millis !== null ? intdiv($millis, 1000) : null,
            leaveType: Cast::string($data['leaveType'] ?? null),
            leaveStatus: Cast::string($data['leaveStatus'] ?? null),
            description: Cast::string($data['description'] ?? null),
            remote: Cast::bool($data['remote'] ?? null),
            createdAt: Cast::dateTime($data['creationDate'] ?? null, $timezone),
            updatedAt: Cast::dateTime($data['lastUpdateDate'] ?? null, $timezone),
            raw: $data,
        );
    }

    public function isRunning(): bool
    {
        return $this->from !== null && $this->to === null;
    }
}
