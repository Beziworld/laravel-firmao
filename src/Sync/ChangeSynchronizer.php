<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Sync;

use Beziworld\Firmao\Events\RecordChanged;
use Beziworld\Firmao\Events\SyncCompleted;
use Beziworld\Firmao\Events\SyncFailed;
use Beziworld\Firmao\FirmaoManager;
use Beziworld\Firmao\Support\Cast;
use Beziworld\Firmao\Support\Query;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Events\Dispatcher;
use Throwable;

/**
 * Polls Firmao for records changed since the previous run and dispatches a RecordChanged event for each of them.
 *
 * Firmao has no webhooks, so changes are detected by the modification date:
 * every run reads lastUpdateDate(ge)={cursor minus overlap} sorted by
 * lastUpdateDate and stores the newest modification date seen as the next
 * cursor. The overlap makes delivery at least once; listeners should be
 * idempotent. A run of the same connection and resource is skipped while
 * another one holds the lock.
 */
final readonly class ChangeSynchronizer
{
    public function __construct(
        private FirmaoManager $firmao,
        private SyncStateStore $store,
        private Dispatcher $events,
        private ?LockProvider $locks = null,
        private int $overlapMinutes = 5,
        private int $initialDays = 1,
        private int $lockSeconds = 3600,
    ) {}

    /**
     * Synchronises one resource ("customers", "products", "transactions", ...).
     *
     * @param CarbonImmutable|null $since Reads changes from this moment instead of the stored cursor.
     *
     * @throws Throwable The failure of the run, after dispatching SyncFailed.
     */
    public function sync(string $resource, ?string $connection = null, ?CarbonImmutable $since = null): SyncResult
    {
        $client = $this->firmao->connection($connection);
        $name = $client->connectionName() ?? 'default';
        $resource = strtolower(trim($resource, '/'));
        $cursor = $this->store->get($name, $resource);
        $from = $since ?? ($cursor !== null
            ? $cursor->subMinutes($this->overlapMinutes)
            : CarbonImmutable::now($client->config()->timezone)->subDays($this->initialDays));

        $lock = $this->locks?->lock('firmao:sync:' . $name . ':' . $resource, $this->lockSeconds);

        if ($lock !== null && $lock->get() !== true) {
            return new SyncResult($name, $resource, 0, $from, $cursor, skipped: true);
        }

        try {
            $api = $client->api($resource);
            $query = Query::make()->modifiedSince($from)->orderBy('lastUpdateDate');
            $rows = $client->lazy($resource, $query, static fn(array $row): array => $row);
            $newest = $cursor;
            $changed = 0;

            foreach ($rows as $row) {
                $updatedAt = Cast::dateTime($row['lastUpdateDate'] ?? null, $client->config()->timezone);

                $this->events->dispatch(new RecordChanged($name, $resource, Cast::int($row['id'] ?? null) ?? 0, $api->map($row), $updatedAt, $row));
                $changed++;

                if ($updatedAt !== null && ($newest === null || $updatedAt->greaterThan($newest))) {
                    $newest = $updatedAt;
                }
            }

            if ($newest !== null && ($cursor === null || ! $newest->equalTo($cursor))) {
                $this->store->put($name, $resource, $newest);
            }

            $result = new SyncResult($name, $resource, $changed, $from, $newest);
            $this->events->dispatch(new SyncCompleted($result));

            return $result;
        } catch (Throwable $exception) {
            $this->events->dispatch(new SyncFailed($name, $resource, $exception));

            throw $exception;
        } finally {
            $lock?->release();
        }
    }

    /**
     * Forgets the stored cursor, so the next run starts from the initial look-back window.
     */
    public function reset(string $resource, ?string $connection = null): void
    {
        $name = $this->firmao->connection($connection)->connectionName() ?? 'default';
        $this->store->forget($name, strtolower(trim($resource, '/')));
    }
}
