<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\TimeEntry;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Query;
use DateTimeInterface;
use Illuminate\Support\LazyCollection;

/**
 * Working time entries (czasy pracy, /timeentries).
 *
 * An entry may be created with a start only (a running timer), with an
 * end only, or with both; a running entry is finished by setting
 * "dateTimeTo". The id of a new entry is reported as the newValueId of the
 * ATTACH change (ChangeLog::createdId()).
 *
 * @extends ResourceApi<TimeEntry>
 */
final class TimeEntriesApi extends ResourceApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'timeentries', static fn(array $data): TimeEntry => TimeEntry::fromArray($data, $client->config()->timezone));
    }

    /**
     * Starts a working time entry of a user.
     *
     * @param array<string, mixed> $attributes Further fields, for example task or description.
     */
    public function start(int $userId, DateTimeInterface $from, string $type = 'TASK', array $attributes = []): ChangeLog
    {
        return $this->create(['type' => $type, 'user' => $userId, 'dateTimeFrom' => $from, ...$attributes]);
    }

    /**
     * Finishes a running entry.
     */
    public function stop(int $timeEntryId, DateTimeInterface $to): ChangeLog
    {
        return $this->update($timeEntryId, ['dateTimeTo' => $to]);
    }

    /**
     * Records a finished period of work.
     *
     * @param array<string, mixed> $attributes
     */
    public function log(int $userId, DateTimeInterface $from, DateTimeInterface $to, string $type = 'TASK', array $attributes = []): ChangeLog
    {
        return $this->create(['type' => $type, 'user' => $userId, 'dateTimeFrom' => $from, 'dateTimeTo' => $to, ...$attributes]);
    }

    /**
     * @return LazyCollection<int, TimeEntry>
     */
    public function forUser(int $userId): LazyCollection
    {
        return $this->lazy(Query::make()->where('user', 'eq', $userId)->orderByDesc('dateTimeFrom'));
    }
}
