<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Exceptions;

/**
 * Raised when Firmao answers HTTP 429 (more than 60 requests per minute or more than 5 concurrent requests).
 *
 * Read requests are retried automatically before this exception is thrown;
 * write requests never are, so the caller decides whether to repeat them.
 */
final class RateLimitExceeded extends ApiException
{
    private ?int $retryAfter = null;

    /**
     * @param array<array-key, mixed> $body
     */
    public static function create(string $operation, ?int $retryAfter, array $body = []): self
    {
        $exception = self::fromResponse($operation, 429, $body);
        $exception->retryAfter = $retryAfter;

        return $exception;
    }

    /**
     * Seconds to wait before the next request, from the Retry-After header; null when the header was absent.
     */
    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
