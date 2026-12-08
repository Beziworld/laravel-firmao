<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * Retry rules for transient failures.
 *
 * A request is repeated only after a connection error, HTTP 429 or a 5xx
 * response. The delay doubles with every attempt unless Firmao sends a
 * Retry-After header, and it never exceeds the configured maximum wait.
 * The client applies the policy only to reads (GET), which are safe to
 * repeat; writes create or change records without an idempotency key.
 *
 * @internal
 */
final readonly class RetryPolicy
{
    /**
     * @param int $attempts Total number of attempts, 1 disables retrying.
     * @param int $sleepMilliseconds Delay before the first retry, doubled for every next one.
     * @param int $maxWaitSeconds Upper bound of a single delay, including Retry-After.
     */
    public function __construct(
        public int $attempts = 3,
        public int $sleepMilliseconds = 200,
        public int $maxWaitSeconds = 60,
    ) {}

    /**
     * Whether another attempt follows the given one; a null status stands for a connection error.
     */
    public function shouldRetry(int $attempt, ?int $status): bool
    {
        return $attempt < $this->attempts && ($status === null || self::isTransientStatus($status));
    }

    /**
     * Delay in milliseconds before the attempt that follows the given one.
     */
    public function delay(int $attempt, ?int $retryAfterSeconds = null): int
    {
        $milliseconds = $retryAfterSeconds !== null
            ? $retryAfterSeconds * 1000
            : $this->sleepMilliseconds * 2 ** max(0, $attempt - 1);

        return max(0, min($milliseconds, $this->maxWaitSeconds * 1000));
    }

    public static function isTransientStatus(int $status): bool
    {
        return $status === 429 || $status >= 500;
    }

    public static function isTransient(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        if ($exception instanceof RequestException) {
            return self::isTransientStatus($exception->response->status());
        }

        return false;
    }
}
