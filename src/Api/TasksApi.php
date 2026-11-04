<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Api;

use Beziworld\Firmao\Data\ChangeLog;
use Beziworld\Firmao\Data\Task;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\Support\Query;
use Illuminate\Support\LazyCollection;

/**
 * Tasks (zadania, /tasks).
 *
 * Creating a task for a project that does not exist fails with HTTP 400
 * entityNotFoundForId (field "project").
 *
 * @extends ResourceApi<Task>
 */
final class TasksApi extends ResourceApi
{
    public function __construct(FirmaoClient $client)
    {
        parent::__construct($client, 'tasks', static fn(array $data): Task => Task::fromArray($data, $client->config()->timezone));
    }

    /**
     * @return LazyCollection<int, Task>
     */
    public function forProject(int $projectId): LazyCollection
    {
        return $this->lazy(Query::make()->where('project', 'eq', $projectId));
    }

    /**
     * @return LazyCollection<int, Task>
     */
    public function forCustomer(int $customerId): LazyCollection
    {
        return $this->lazy(Query::make()->where('customer', 'eq', $customerId));
    }

    /**
     * Changes the status key of a task (WAITING, IN_PROGRESS, CLOSED or an organization-specific key).
     */
    public function setStatus(int $taskId, string $status): ChangeLog
    {
        return $this->update($taskId, ['status' => $status]);
    }
}
