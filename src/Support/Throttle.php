<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Sleep;

/**
 * Client-side request budget per organization and API login.
 *
 * Firmao answers HTTP 429 above 60 requests per minute. Counting requests
 * in the cache (shared by queue workers and scheduled commands using the
 * same store) and waiting for the next window avoids most rejections.
 *
 * @internal
 */
final readonly class Throttle
{
    public function __construct(
        private RateLimiter $limiter,
        private string $key,
        private int $perMinute,
    ) {}

    /**
     * Waits until a request may be sent and records it.
     */
    public function wait(): void
    {
        if ($this->limiter->tooManyAttempts($this->key, $this->perMinute)) {
            // The counter window ends after availableIn() seconds; waiting that long frees the budget.
            Sleep::for(max(1, $this->limiter->availableIn($this->key)))->seconds();
            $this->limiter->clear($this->key);
        }

        $this->limiter->hit($this->key, 60);
    }
}
