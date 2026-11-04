<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Console;

use Beziworld\Firmao\Sync\ChangeSynchronizer;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Throwable;

/**
 * Dispatches RecordChanged events for Firmao records modified since the previous run; meant for the scheduler.
 */
final class SyncCommand extends Command
{
    /** @var string */
    protected $signature = 'firmao:sync
        {resource?* : Resources to poll (customers, products, transactions, ...); firmao.sync.resources when omitted}
        {--connection= : Connection name; the default connection when omitted}
        {--since= : Read changes from this date-time instead of the stored cursor}
        {--reset : Forget the stored cursors before running}';

    /** @var string */
    protected $description = 'Poll Firmao for changed records and dispatch RecordChanged events';

    public function handle(ChangeSynchronizer $synchronizer, Config $config): int
    {
        $argument = $this->argument('resource');
        $resources = is_array($argument) && $argument !== [] ? $argument : $config->get('firmao.sync.resources', []);
        $connection = $this->option('connection');
        $connection = is_string($connection) && $connection !== '' ? $connection : null;
        $sinceOption = $this->option('since');
        $since = is_string($sinceOption) && $sinceOption !== '' ? CarbonImmutable::parse($sinceOption) : null;
        $failed = false;

        foreach (is_array($resources) ? $resources : [] as $resource) {
            if (! is_string($resource) || $resource === '') {
                continue;
            }

            try {
                if ($this->option('reset') === true) {
                    $synchronizer->reset($resource, $connection);
                }

                $result = $synchronizer->sync($resource, $connection, $since);

                $this->line($result->skipped
                    ? sprintf('%s/%s: another run is in progress; skipped.', $result->connection, $resource)
                    : sprintf('%s/%s: %d changed records since %s.', $result->connection, $resource, $result->changed, $result->from->toIso8601String()));
            } catch (Throwable $exception) {
                $failed = true;
                $this->error(sprintf('%s: %s', $resource, $exception->getMessage()));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
