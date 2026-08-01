<?php

namespace GlpiPlugin\Digisac\Webhook;

/**
 * Simple fixed-window rate limiter. Pure logic against an injected
 * RateLimitStore, unit-testable without any real cache backend.
 */
class RateLimiter
{
    public function __construct(
        private RateLimitStore $store,
        private int $maxRequests,
        private int $windowSeconds
    ) {
    }

    public function allow(string $key): bool
    {
        return $this->store->increment($key, $this->windowSeconds) <= $this->maxRequests;
    }
}
