<?php

namespace GlpiPlugin\Digisac\Webhook;

/**
 * A counter store used by RateLimiter: increments and returns the count
 * of hits for a key within a sliding time-to-live window.
 */
interface RateLimitStore
{
    /**
     * Increment the hit counter for $key, creating it with the given TTL
     * if it doesn't exist yet, and return the counter's new value.
     */
    public function increment(string $key, int $ttlSeconds): int;
}
